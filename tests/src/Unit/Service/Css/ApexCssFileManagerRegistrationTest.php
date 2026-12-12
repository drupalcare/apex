<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Css;

use Drupal\apex\Service\Css\ApexCssFileManager;
use Drupal\Core\Asset\AssetQueryStringInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Covers the registration half of the generated-asset contract.
 *
 * `GeneratedAssetContractTest` greps the source to prove no module
 * hand-writes these steps any more. This proves the one implementation
 * they all now share actually does what those copies did — including the
 * two cases that only ever appear on a site nobody tests: an asset that
 * has not been generated yet, and a `css_alter` run in which our file is
 * not present at all.
 *
 * @group apex
 */
#[Group('apex')]
#[CoversClass(ApexCssFileManager::class)]
final class ApexCssFileManagerRegistrationTest extends UnitTestCase {

  /**
   * The manager under test.
   *
   * @var \Drupal\apex\Service\Css\ApexCssFileManager
   */
  private ApexCssFileManager $manager;

  /**
   * The file system, which only ::registerJs() consults.
   *
   * @var \Drupal\Core\File\FileSystemInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private FileSystemInterface $fileSystem;

  /**
   * The docroot the fixture pretends to run in.
   */
  private const ROOT = '/var/www/html';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Stylesheet registration is pure array work: it touches no
    // collaborator, which is itself worth pinning — a swap that hit the
    // filesystem would run on every library rebuild. Script
    // registration is the one exception, and ::realpath() is why.
    $this->fileSystem = $this->createMock(FileSystemInterface::class);
    $this->fileSystem->method('realpath')->willReturnMap([
      [self::ROOT, self::ROOT],
      [
        'public://apex_injector/dynamic.js',
        self::ROOT . '/sites/default/files/apex_injector/dynamic.js',
      ],
      ['public://outside/dynamic.js', '/somewhere/else/dynamic.js'],
    ]);

    $this->manager = new ApexCssFileManager(
      $this->fileSystem,
      $this->createMock(AssetQueryStringInterface::class),
      $this->createMock(LoggerInterface::class),
      self::ROOT,
    );

    if (!defined('CSS_AGGREGATE_THEME')) {
      define('CSS_AGGREGATE_THEME', 100);
    }
  }

  /**
   * The placeholder goes, the URI arrives with its weight.
   */
  public function testRegisterCssSwapsThePlaceholder(): void {
    $libraries = [
      'region-colors' => [
        'css' => [
          'theme' => [
            'css/region-colors-placeholder.css' => [],
          ],
        ],
      ],
    ];

    $this->manager->registerCss(
      $libraries,
      'region-colors',
      'css/region-colors-placeholder.css',
      'public://apex/region-colors.css',
      999,
    );

    $this->assertSame(
      ['public://apex/region-colors.css' => ['apex_weight' => 999]],
      $libraries['region-colors']['css']['theme'],
    );
  }

  /**
   * The `preprocess` key is never written.
   *
   * Core discards `'preprocess' => TRUE`, and restating a default is how a
   * value drifts from it, so the implementation omits it.
   */
  public function testRegisterCssNeverStatesPreprocess(): void {
    $libraries = [
      'css-dynamic' => [
        'css' => ['theme' => ['css/css-dynamic-placeholder.css' => []]],
      ],
    ];

    $this->manager->registerCss(
      $libraries,
      'css-dynamic',
      'css/css-dynamic-placeholder.css',
      'public://apex_injector/dynamic.css',
      950,
    );

    $this->assertArrayNotHasKey(
      'preprocess',
      $libraries['css-dynamic']['css']['theme']['public://apex_injector/dynamic.css'],
    );
  }

  /**
   * A missing asset leaves the placeholder alone.
   *
   * This is the fresh-install state, not an error: nothing has been
   * generated, and a library with no assets at all is not a library.
   */
  public function testRegisterCssLeavesThePlaceholderWhenNothingIsGenerated(): void {
    $libraries = [
      'region-colors' => [
        'css' => ['theme' => ['css/region-colors-placeholder.css' => []]],
      ],
    ];
    $before = $libraries;

    $this->manager->registerCss(
      $libraries,
      'region-colors',
      'css/region-colors-placeholder.css',
      NULL,
      999,
    );

    $this->assertSame($before, $libraries);
  }

  /**
   * An unknown library is left untouched.
   */
  public function testRegisterCssIgnoresALibraryItDoesNotFind(): void {
    $libraries = ['other' => ['css' => ['theme' => ['x.css' => []]]]];
    $before = $libraries;

    $this->manager->registerCss(
      $libraries,
      'region-colors',
      'css/region-colors-placeholder.css',
      'public://apex/region-colors.css',
      999,
    );

    $this->assertSame($before, $libraries);
  }

  /**
   * A script is registered by DOCROOT-RELATIVE PATH, never by stream URI.
   *
   * Core's `locale` module hands every `type: file` script's `data` to
   * `_locale_parse_js_file()`, which throws on any path containing a colon,
   * so registering `public://…` returns HTTP 500 on every page.
   *
   * The leading slash is equally load-bearing: an altered key is resolved
   * like a `.libraries.yml` key, so without it core prefixes the registering
   * extension's directory and the script 404s.
   */
  public function testRegisterJsSwapsThePlaceholderForARelativePath(): void {
    $libraries = [
      'js-dynamic' => ['js' => ['js/js-dynamic-placeholder.js' => []]],
    ];

    $this->manager->registerJs(
      $libraries,
      'js-dynamic',
      'js/js-dynamic-placeholder.js',
      'public://apex_injector/dynamic.js',
    );

    $this->assertSame(
      ['/sites/default/files/apex_injector/dynamic.js' => []],
      $libraries['js-dynamic']['js'],
    );
  }

  /**
   * A registered script path is root-relative, never extension-relative.
   *
   * Pins the leading slash as a property rather than as a literal, for
   * the same reason as the colon assertion below: a future change of
   * shape must not be able to re-introduce the 404.
   */
  public function testARegisteredScriptPathIsRootRelative(): void {
    $libraries = [
      'js-dynamic' => ['js' => ['js/js-dynamic-placeholder.js' => []]],
    ];

    $this->manager->registerJs(
      $libraries,
      'js-dynamic',
      'js/js-dynamic-placeholder.js',
      'public://apex_injector/dynamic.js',
    );

    foreach (array_keys($libraries['js-dynamic']['js']) as $path) {
      $this->assertStringStartsWith(
        '/',
        (string) $path,
        'Without this core prefixes the extension directory; see '
        . 'LibraryDiscoveryParser.php:172-185 versus :205.',
      );
    }
  }

  /**
   * No registered script path may contain a colon.
   *
   * The assertion above pins the exact path; this pins the PROPERTY that
   * makes it safe, so a future change of shape cannot re-open the fatal
   * while still passing a literal comparison.
   */
  public function testARegisteredScriptPathHasNoStreamPrefix(): void {
    $libraries = [
      'js-dynamic' => ['js' => ['js/js-dynamic-placeholder.js' => []]],
    ];

    $this->manager->registerJs(
      $libraries,
      'js-dynamic',
      'js/js-dynamic-placeholder.js',
      'public://apex_injector/dynamic.js',
    );

    foreach (array_keys($libraries['js-dynamic']['js']) as $path) {
      $this->assertStringNotContainsString(
        ':',
        (string) $path,
        'core/modules/locale/locale.module:786-789 throws on this.',
      );
    }
  }

  /**
   * A file outside the docroot is not registered at all.
   *
   * There is no path core would accept, and a missing script is
   * recoverable where a fatal on every page is not.
   */
  public function testRegisterJsSkipsAFileOutsideTheDocroot(): void {
    $libraries = [
      'js-dynamic' => ['js' => ['js/js-dynamic-placeholder.js' => []]],
    ];
    $before = $libraries;

    $this->manager->registerJs(
      $libraries,
      'js-dynamic',
      'js/js-dynamic-placeholder.js',
      'public://outside/dynamic.js',
    );

    $this->assertSame($before, $libraries);
  }

  /**
   * The pin matches the exact URI and moves only that item.
   */
  public function testPinMatchesByIdentity(): void {
    $css = [
      'themes/apex_theme/css/base.css' => [
        'data' => 'themes/apex_theme/css/base.css',
        'group' => 0,
        'weight' => 0,
      ],
      'public://apex/region-colors.css' => [
        'data' => 'public://apex/region-colors.css',
        'group' => 0,
        'weight' => 0,
      ],
    ];

    $this->manager->pin($css, 'public://apex/region-colors.css', 999);

    $this->assertSame(
      CSS_AGGREGATE_THEME,
      $css['public://apex/region-colors.css']['group'],
    );
    $this->assertSame(999, $css['public://apex/region-colors.css']['weight']);
    $this->assertSame(0, $css['themes/apex_theme/css/base.css']['group']);
    $this->assertSame(0, $css['themes/apex_theme/css/base.css']['weight']);
  }

  /**
   * An unmarked asset stays aggregatable and unlabelled.
   *
   * This is the case that pays for the marker: `apex_injector` and
   * `apex_region_backgrounds` pin without one, and they must keep folding
   * into `css_<hash>.css`. Asserting the keys are *absent* rather than
   * falsy matters — core reads `$item['preprocess']` as the group key and
   * merges `attributes` onto the rendered element, so writing either one
   * unconditionally would cost every APEX site an extra request.
   */
  public function testPinLeavesAnUnmarkedAssetAggregated(): void {
    $css = [
      'public://apex/region-backgrounds.css' => [
        'data' => 'public://apex/region-backgrounds.css',
        'group' => 0,
        'weight' => 0,
      ],
    ];

    $this->manager->pin($css, 'public://apex/region-backgrounds.css', 1000);

    $this->assertArrayNotHasKey(
      'preprocess',
      $css['public://apex/region-backgrounds.css'],
    );
    $this->assertArrayNotHasKey(
      'attributes',
      $css['public://apex/region-backgrounds.css'],
    );
  }

  /**
   * A marked asset leaves the aggregate and carries its handle.
   *
   * Both halves or neither. `preprocess => FALSE` is what
   * `CssCollectionGrouper::group()` treats as ungroupable, so the sheet
   * gets a `<link>` of its own; the attribute is what
   * `CssCollectionRenderer` merges onto that link, and it is the handle
   * `live-editor.js` swaps on. With only the flag the editor is back to
   * matching a filename it does not own; with only the attribute there is
   * no element to put it on. Pinned end-to-end by
   * `RegionColorStylesheetAddressabilityTest`.
   */
  public function testPinMarksAnAssetTheBrowserHasToFind(): void {
    $css = [
      'public://apex/region-colors.css' => [
        'data' => 'public://apex/region-colors.css',
        'group' => 0,
        'weight' => 0,
      ],
    ];

    $this->manager->pin(
      $css,
      'public://apex/region-colors.css',
      999,
      'region-colors',
    );

    $this->assertFalse(
      $css['public://apex/region-colors.css']['preprocess'],
      'The sheet is still aggregatable, so on a production site it has no '
      . 'element of its own and the Live Editor cannot address it.',
    );
    $this->assertSame(
      'region-colors',
      $css['public://apex/region-colors.css']['attributes']['data-apex-generated'],
    );
  }

  /**
   * A near-miss path is not pinned.
   *
   * The whole reason `::pin()` exists is that three modules matched on a
   * substring and one of them could never match at all. A URI that
   * merely contains ours must not be moved.
   */
  public function testPinDoesNotMatchASubstring(): void {
    $css = [
      'public://apex/region-colors.css.map' => [
        'data' => 'public://apex/region-colors.css.map',
        'group' => 0,
        'weight' => 0,
      ],
    ];

    $this->manager->pin($css, 'public://apex/region-colors.css', 999);

    $this->assertSame(0, $css['public://apex/region-colors.css.map']['group']);
  }

  /**
   * Nothing generated, nothing pinned.
   */
  public function testPinIgnoresAMissingAsset(): void {
    $css = [
      'a.css' => ['data' => 'a.css', 'group' => 0, 'weight' => 0],
    ];
    $before = $css;

    $this->manager->pin($css, NULL, 999);

    $this->assertSame($before, $css);
  }

}
