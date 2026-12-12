<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex_form\Hook\ApexFormIconHooks;
use Drupal\apex_form\Service\Editor\WysiwygIconDiscoveryInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Extension\Dependency;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;

/**
 * The editor's icons are exactly what the theme chain's folders hold.
 *
 * Two fixture themes under tests/themes: apex_form_icon_base_test (a
 * sub-theme of apex_theme holding the 24 starter icons and the edge cases)
 * and apex_form_icon_sub_test (its sub-theme: replaces `home`, adds
 * `sub_only`). Nothing here depends on apex_theme shipping a folder: what
 * apex_theme contributes, if anything, is read from disk and only ever
 * allowed, never required.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class WysiwygIconDiscoveryTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * The base fixture theme.
   */
  private const BASE = 'apex_form_icon_base_test';

  /**
   * The sub fixture theme.
   */
  private const SUB = 'apex_form_icon_sub_test';

  /**
   * Every fixture icon that must be offered under the sub-theme.
   *
   * @var list<string>
   */
  private const OFFERED = [
    'arrow_back', 'arrow_forward', 'calendar_month', 'call', 'chat', 'check',
    'close', 'colored', 'download', 'error', 'help', 'home', 'info',
    'lightbulb', 'link', 'location_on', 'lock', 'mail', 'no_paint',
    'open_in_new', 'person', 'schedule', 'search', 'shopping_cart', 'star',
    'sub_only', 'warning',
  ];

  /**
   * Fixture files that must never be offered, with why.
   *
   * @var array<string, string>
   */
  private const REFUSED = [
    'Bad-Name' => 'name',
    '9lives' => 'name',
    'evil_script' => 'unsafe',
    'evil_onload' => 'unsafe',
    'too_big' => 'size',
  ];

  /**
   * Messages the site logged.
   */
  private AbstractLogger $log;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system']);
    $all = $this->container->get('extension.list.theme')->getAllAvailableInfo();
    $modules = [];
    foreach ($all['apex_theme']['dependencies'] ?? [] as $dependency) {
      $modules[] = Dependency::createFromString($dependency)->getName();
    }
    $this->container->get('module_installer')->install($modules);
    $this->container->get('theme_installer')->install(['stark', self::SUB]);
    $this->log = new class() extends AbstractLogger {

      /**
       * Messages logged, rendered.
       *
       * @var list<string>
       */
      public array $messages = [];

      /**
       * {@inheritdoc}
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        $this->messages[] = strtr((string) $message, array_map('strval', array_filter($context, 'is_scalar')));
      }

    };
    $this->container->get('logger.factory')->addLogger($this->log);
  }

  /**
   * The discovery service.
   */
  private function discovery(): WysiwygIconDiscoveryInterface {
    // The live container: a theme install rebuilds it.
    return \Drupal::service(WysiwygIconDiscoveryInterface::class);
  }

  /**
   * A fixture file, trimmed.
   */
  private function fixture(string $theme, string $name): string {
    $path = __DIR__ . "/../../themes/$theme/" . WysiwygIconDiscoveryInterface::DIRECTORY . "/$name.svg";
    $this->assertFileExists($path, 'Control: the fixture exists.');
    return trim((string) file_get_contents($path));
  }

  /**
   * The valid icon names apex_theme's own folder holds, if it has one.
   *
   * @return list<string>
   *   Names; empty while apex_theme ships no folder.
   */
  private function apexThemeNames(): array {
    $dir = $this->root . '/' . $this->container->get('extension.list.theme')->getPath('apex_theme') . '/' . WysiwygIconDiscoveryInterface::DIRECTORY;
    $names = [];
    foreach (glob($dir . '/*.svg') ?: [] as $file) {
      $name = basename($file, '.svg');
      if (preg_match(WysiwygIconDiscoveryInterface::NAME_PATTERN, $name) === 1) {
        $names[] = $name;
      }
    }
    return $names;
  }

  /**
   * The sub-theme offers its own, its parent's, and replaces by name.
   */
  public function testTheChildWinsAndInheritsByName(): void {
    $sub = $this->discovery()->getIcons(self::SUB);
    $base = $this->discovery()->getIcons(self::BASE);

    foreach (self::OFFERED as $name) {
      $this->assertArrayHasKey($name, $sub, "Not offered under the sub-theme: $name.");
    }
    // Only the fixtures and, once it has a folder, apex_theme's own.
    $extra = array_diff(array_keys($sub), self::OFFERED, $this->apexThemeNames());
    $this->assertSame([], array_values($extra), 'Icons from nowhere.');

    $this->assertSame($this->fixture(self::SUB, 'home'), $sub['home']['svg'], 'The sub-theme does not replace home.');
    $this->assertSame($this->fixture(self::BASE, 'home'), $base['home']['svg'], 'Control: the base keeps its own home.');
    $this->assertNotSame($sub['home']['svg'], $base['home']['svg'], 'Control: the two homes differ.');
    $this->assertSame($this->fixture(self::BASE, 'call'), $sub['call']['svg'], 'The sub-theme does not inherit call.');
    $this->assertArrayNotHasKey('sub_only', $base, 'A sub-theme icon leaked into its parent.');

    // In name order, so the picker order follows the folder, not the code.
    $names = array_keys($sub);
    $sorted = $names;
    sort($sorted, SORT_STRING);
    $this->assertSame($sorted, $names);
  }

  /**
   * Bad names, unsafe files and oversized files are skipped, logged once.
   */
  public function testRefusedFilesAreSkippedAndLoggedOnce(): void {
    $icons = $this->discovery()->getIcons(self::SUB);
    foreach (array_keys(self::REFUSED) as $name) {
      $this->assertArrayNotHasKey($name, $icons, "Offered although refused: $name.");
    }
    $this->assertArrayNotHasKey('notes', $icons, 'A non-SVG file was read.');

    // Built once and cached: the log already holds one line per file.
    $this->log->messages = [];
    $this->discovery()->getIcons(self::SUB);
    $this->assertSame([], $this->logged('wysiwyg-icons'), 'A cached set logged again.');

    // Invalidating the tag rebuilds, and each refused file is logged once.
    Cache::invalidateTags(['config:core.extension']);
    $this->discovery()->getIcons(self::SUB);
    foreach (self::REFUSED as $name => $reason) {
      $lines = $this->logged($name . '.svg');
      $this->assertCount(1, $lines, "$name.svg was not logged exactly once.");
      // The line names the theme and why.
      $this->assertStringContainsString('apex_form_icon_', $lines[0]);
      $this->assertStringContainsString(['name' => 'name', 'unsafe' => 'safe SVG', 'size' => 'KB'][$reason], $lines[0]);
    }
  }

  /**
   * The log lines that mention a needle, from this module's messages.
   *
   * @return list<string>
   *   The lines.
   */
  private function logged(string $needle): array {
    return array_values(array_filter(
      $this->log->messages,
      static fn (string $m): bool => str_contains($m, 'APEX editor icon') && str_contains($m, $needle),
    ));
  }

  /**
   * Each file is normalized per rule 39; its own colors are kept.
   */
  public function testEveryIconIsNormalizedAndKeepsItsOwnColors(): void {
    $icons = $this->discovery()->getIcons(self::SUB);

    // No paint of its own: classed, decorative, unsized, the text color.
    $this->assertSame(
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960" class="apex-wysiwyg-icon" aria-hidden="true" focusable="false" fill="currentColor"><path d="' . $this->pathData($this->fixture(self::BASE, 'no_paint')) . '"/></svg>',
      $icons['no_paint']['svg'],
    );

    // Its own colors: kept exactly, and no fill forced on the root.
    $colored = $icons['colored']['svg'];
    $this->assertStringContainsString('fill="#ff0000"', $colored);
    $this->assertStringContainsString('stroke="blue"', $colored);
    $this->assertStringContainsString('style="fill:green"', $colored);
    $this->assertSame(1, preg_match('/^<svg\b[^>]*>/', $colored, $tag));
    $this->assertStringNotContainsString('fill=', $tag[0], 'A colored icon was given the text color.');
    $this->assertStringContainsString('class="apex-wysiwyg-icon"', $tag[0]);

    // The cleaned starter set passes through byte for byte.
    foreach (['call', 'mail', 'arrow_forward', 'shopping_cart'] as $name) {
      $this->assertSame($this->fixture(self::BASE, $name), $icons[$name]['svg'], "$name changed in discovery.");
    }

    foreach ($icons as $name => $icon) {
      $this->assertSame(1, preg_match('/^<svg\b[^>]*>/', $icon['svg'], $open), "$name: not an svg.");
      $this->assertStringContainsString('class="' . WysiwygIconDiscoveryInterface::ICON_CLASS . '"', $open[0], "$name: no icon class.");
      $this->assertStringContainsString('aria-hidden="true"', $open[0], "$name: not decorative.");
      $this->assertStringContainsString('focusable="false"', $open[0], "$name: focusable.");
      $this->assertDoesNotMatchRegularExpression('/(?<![-\w])(width|height)\s*=/', $open[0], "$name: sized.");
      $this->assertDoesNotMatchRegularExpression('/<(script|title|desc)\b|\bon\w+=/i', $icon['svg'], "$name: unsafe or cruft.");
    }
  }

  /**
   * The path data of an SVG.
   */
  private function pathData(string $svg): string {
    $this->assertSame(1, preg_match('/ d="([^"]+)"/', $svg, $match));
    return $match[1];
  }

  /**
   * The label is the humanized name, plain text.
   */
  public function testLabelsAreTheHumanizedName(): void {
    $icons = $this->discovery()->getIcons(self::SUB);
    $this->assertSame('Shopping cart', $icons['shopping_cart']['label']);
    $this->assertSame('Location on', $icons['location_on']['label']);
    $this->assertSame('Sub only', $icons['sub_only']['label']);
    $this->assertSame('Home', $icons['home']['label']);
  }

  /**
   * A theme with no folder, or not installed, offers nothing.
   */
  public function testNoFolderMeansNoIcons(): void {
    $this->assertSame([], $this->discovery()->getIcons('stark'));
    $this->assertSame([], $this->discovery()->getIcons('not_a_theme'));
    // So the filter renders nothing there.
    $this->assertNull($this->discovery()->render('stark', 'home'));
    $this->assertNotNull($this->discovery()->render(self::SUB, 'home'), 'Control: the sub-theme renders home.');
    $this->assertNull($this->discovery()->render(self::SUB, '../wysiwyg-icons/home'));
    $this->assertStringContainsString(
      'class="' . WysiwygIconDiscoveryInterface::ICON_CLASS . ' ' . WysiwygIconDiscoveryInterface::FLIP_CLASS . '"',
      (string) $this->discovery()->render(self::SUB, 'arrow_back'),
    );
  }

  /**
   * The set is cached per theme and dropped on theme install and uninstall.
   */
  public function testTheCacheIsPerThemeAndClearedByThemeChanges(): void {
    $cache = $this->container->get('cache.default');
    $cid = WysiwygIconDiscoveryInterface::CACHE_ID_PREFIX . self::SUB;
    $this->assertFalse($cache->get($cid), 'Control: nothing cached yet.');

    $this->discovery()->getIcons(self::SUB);
    $item = $cache->get($cid);
    $this->assertNotFalse($item);
    $this->assertSame(['config:core.extension'], $item->tags);
    $this->assertSame($this->discovery()->getCacheTags(), $item->tags);
    $this->assertFalse($cache->get(WysiwygIconDiscoveryInterface::CACHE_ID_PREFIX . self::BASE), 'Cached for a theme nobody asked for.');

    // ThemeInstaller saves core.extension, which invalidates the tag, before
    // it rebuilds the container (ThemeInstaller.php:159, then :180), so the
    // bin read here is the one the set was written to. starterkit_theme ships
    // in core on Drupal 11 and 12; Claro, used before, left core in 12.
    \Drupal::service('theme_installer')->install(['starterkit_theme']);
    $this->assertFalse($cache->get($cid), 'A theme install did not clear the set.');

    $cache = \Drupal::service('cache.default');
    $this->discovery()->getIcons(self::SUB);
    $this->assertNotFalse($cache->get($cid), 'Control: cached again.');
    \Drupal::service('theme_installer')->uninstall(['starterkit_theme']);
    $this->assertFalse($cache->get($cid), 'A theme uninstall did not clear the set.');
  }

  /**
   * The editor offers the page theme's icons, even under an admin theme.
   */
  public function testTheEditorUsesTheApexPageThemeOrTheDefault(): void {
    $this->config('system.theme')->set('default', self::SUB)->save();
    $manager = $this->container->get('theme.manager');
    $init = $this->container->get('theme.initialization');

    $manager->setActiveTheme($init->getActiveThemeByName(self::BASE));
    $this->assertSame(self::BASE, $this->discovery()->getEditorTheme(), 'An APEX page edits with its own theme.');

    $manager->setActiveTheme($init->getActiveThemeByName('stark'));
    $this->assertSame(self::SUB, $this->discovery()->getEditorTheme(), 'An admin-theme page edits with the default theme.');
  }

  /**
   * With no icons the Icon button leaves the toolbar; the plugin stays.
   */
  public function testNoIconsTakesTheButtonOutOfTheToolbar(): void {
    $manager = $this->container->get('theme.manager');
    $manager->setActiveTheme($this->container->get('theme.initialization')->getActiveThemeByName('stark'));
    $hooks = new ApexFormIconHooks($this->discovery());

    $this->config('system.theme')->set('default', 'stark')->save();
    $settings = $this->settings();
    $hooks->editorJsSettingsAlter($settings);
    $format = $settings['editor']['formats']['full_html']['editorSettings'];
    $this->assertSame(['bold', '|', 'italic'], $format['toolbar']['items'], 'The Icon button is still offered with no icons.');
    $this->assertContains('apexFormIcons.ApexIcon', $format['plugins'], 'The plugin left: stored icons would be lost.');
    $this->assertSame($this->settings()['editor']['formats']['other'], $settings['editor']['formats']['other']);

    $this->config('system.theme')->set('default', self::SUB)->save();
    $settings = $this->settings();
    $hooks->editorJsSettingsAlter($settings);
    $this->assertSame($this->settings(), $settings, 'Control: with icons nothing changes.');
  }

  /**
   * The drupalSettings core builds for two formats.
   *
   * @return array<string, mixed>
   *   Settings shaped as EditorManager::getAttachments() builds them.
   */
  private function settings(): array {
    return [
      'editor' => [
        'formats' => [
          'full_html' => [
            'format' => 'full_html',
            'editor' => 'ckeditor5',
            'editorSettings' => [
              'toolbar' => ['items' => ['bold', '|', 'apexIcon', 'italic'], 'shouldNotGroupWhenFull' => TRUE],
              'plugins' => ['essentials.Essentials', 'apexFormIcons.ApexIcon'],
            ],
          ],
          'other' => [
            'format' => 'other',
            'editor' => 'some_other_editor',
            'editorSettings' => ['toolbar' => ['items' => ['apexIcon']]],
          ],
        ],
      ],
    ];
  }

}
