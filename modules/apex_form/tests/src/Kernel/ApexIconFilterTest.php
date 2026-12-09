<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\Core\Extension\Dependency;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;

/**
 * An APEX icon element renders the active theme's SVG on APEX pages only.
 *
 * Real `processed_text` through a real format holding only the
 * `apex_form_icon` filter, rendered under the fixture sub-theme
 * apex_form_icon_sub_test (an apex_theme descendant whose `home` replaces its
 * parent's) and then under Stark (rule 12b negative control). Each method
 * runs in its own process, so the theme detection memo never carries across
 * themes. Nothing here depends on apex_theme shipping icons.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class ApexIconFilterTest extends KernelTestBase {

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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system', 'filter']);
    FilterFormat::create([
      'format' => 'apex_icon_test',
      'name' => 'APEX icon test',
      'filters' => [
        'apex_form_icon' => ['status' => TRUE, 'weight' => 100],
      ],
    ])->save();
  }

  /**
   * The fixture sub-theme.
   */
  private const SUB = 'apex_form_icon_sub_test';

  /**
   * A discovered name renders its SVG; nothing else renders anything.
   */
  public function testRendersCatalogueIconsOnlyUnderApexTheme(): void {
    $this->activateTheme(self::SUB);
    // The sub-theme's own home, not its parent's: the child wins.
    $home = $this->catalogueSvg('home');
    $this->assertNotSame($home, $this->fixtureFile('apex_form_icon_base_test', 'home'), 'Control: the two homes differ.');

    [$output, $build] = $this->renderText('<p>Go <apex-icon name="home"></apex-icon> now</p>');
    $this->assertSame('<p>Go ' . $home . ' now</p>', $output);
    $this->assertStringContainsString('class="apex-wysiwyg-icon"', $output);
    $this->assertStringNotContainsString('apex-icon"', $output, 'The shared rule 39 class is not used.');
    // The 1em sizing comes with the icon.
    $this->assertContains('apex_form/content-styles', $build['#attached']['library'] ?? []);
    $this->assertContains('theme', $build['#cache']['contexts'] ?? []);
    // Dropped with the discovered set when a theme is installed or removed.
    $this->assertContains('config:core.extension', $build['#cache']['tags'] ?? []);

    // Extra attributes and children never reach the output.
    [$output] = $this->renderText('<p><apex-icon name="home" onload="alert(1)" class="x"><script>alert(1)</script></apex-icon></p>');
    $this->assertSame('<p>' . $home . '</p>', $output);

    $refused = [
      'parent path' => '<p>a<apex-icon name="../x"></apex-icon>b</p>',
      'path to a real icon' => '<p>a<apex-icon name="../wysiwyg-icons/home"></apex-icon>b</p>',
      'bad file name' => '<p>a<apex-icon name="Bad-Name"></apex-icon>b</p>',
      'bad sub-theme file name' => '<p>a<apex-icon name="9lives"></apex-icon>b</p>',
      'unsafe file' => '<p>a<apex-icon name="evil_script"></apex-icon>b</p>',
      'unsafe attribute file' => '<p>a<apex-icon name="evil_onload"></apex-icon>b</p>',
      'oversized file' => '<p>a<apex-icon name="too_big"></apex-icon>b</p>',
      'not an svg' => '<p>a<apex-icon name="notes"></apex-icon>b</p>',
      'file name' => '<p>a<apex-icon name="home.svg"></apex-icon>b</p>',
      'event handler' => '<p>a<apex-icon name="x onload=alert(1)"></apex-icon>b</p>',
      'script' => '<p>a<apex-icon name="&lt;script&gt;alert(1)&lt;/script&gt;"></apex-icon>b</p>',
      'unknown' => '<p>a<apex-icon name="nope"></apex-icon>b</p>',
      'case' => '<p>a<apex-icon name="HOME"></apex-icon>b</p>',
      'empty' => '<p>a<apex-icon name=""></apex-icon>b</p>',
      'missing' => '<p>a<apex-icon></apex-icon>b</p>',
      'licence file' => '<p>a<apex-icon name="LICENSE-APACHE"></apex-icon>b</p>',
    ];
    foreach ($refused as $case => $text) {
      [$output] = $this->renderText($text);
      $this->assertSame('<p>ab</p>', $output, "Case '$case' rendered something.");
    }

    // Text without the element passes through untouched, and does not vary
    // by theme.
    [$output] = $this->renderText('<p>No icons here.</p>');
    $this->assertSame('<p>No icons here.</p>', $output);
    $this->assertNotContains('theme', $this->filterContexts('<p>No icons here.</p>'));
    $this->assertContains('theme', $this->filterContexts('<p><apex-icon name="home"></apex-icon></p>'), 'Control: icon text varies by theme.');
  }

  /**
   * A directional icon carries the RTL mirror class; others do not.
   */
  public function testDirectionalIconsCarryTheMirrorClass(): void {
    $this->activateTheme(self::SUB);
    [$output, $build] = $this->renderText('<p><apex-icon name="arrow_forward"></apex-icon></p>');
    $this->assertStringContainsString('class="apex-wysiwyg-icon apex-wysiwyg-icon--flip-rtl"', $output);
    // The filter attaches the content styles holding the `:dir(rtl)` rule.
    $this->assertContains('apex_form/content-styles', $build['#attached']['library'] ?? []);
    $this->assertSame(
      str_replace('class="apex-wysiwyg-icon"', 'class="apex-wysiwyg-icon apex-wysiwyg-icon--flip-rtl"', $this->catalogueSvg('arrow_forward')),
      substr($output, 3, -4),
      'Only the class changed.',
    );
    [$output] = $this->renderText('<p><apex-icon name="home"></apex-icon></p>');
    $this->assertStringNotContainsString('flip-rtl', $output, 'Control: a non-directional icon is not mirrored.');
  }

  /**
   * Unknown names are logged once per text, each name bounded.
   */
  public function testUnknownNamesAreLoggedOncePerTextAndTruncated(): void {
    $this->activateTheme(self::SUB);
    $logger = new class() extends AbstractLogger {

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
    $this->container->get('logger.factory')->addLogger($logger);

    $long = str_repeat('x', 300);
    $this->renderText('<p><apex-icon name="' . $long . '"></apex-icon><apex-icon name="nope"></apex-icon><apex-icon name="home"></apex-icon></p>');
    $mine = array_values(array_filter($logger->messages, static fn (string $m): bool => str_contains($m, 'APEX icon')));
    $this->assertCount(1, $mine, 'One message per text.');
    $this->assertStringContainsString('2 APEX icon name(s)', $mine[0]);
    $this->assertStringNotContainsString(str_repeat('x', 65), $mine[0], 'The logged name is bounded.');
    $this->assertStringContainsString(str_repeat('x', 60), $mine[0], 'Control: the name was logged.');
  }

  /**
   * The cache contexts the filter itself adds to a text.
   *
   * @return list<string>
   *   The contexts.
   */
  private function filterContexts(string $text): array {
    $filter = $this->container->get('plugin.manager.filter')->createInstance('apex_form_icon', ['status' => TRUE]);
    return $filter->process($text, 'en')->getCacheContexts();
  }

  /**
   * Under a non-APEX theme a valid icon renders nothing.
   */
  public function testRendersNothingUnderNonApexTheme(): void {
    $this->activateTheme('stark');
    [$output, $build] = $this->renderText('<p>Go <apex-icon name="home"></apex-icon> now</p>');
    $this->assertSame('<p>Go  now</p>', $output);
    $this->assertContains('theme', $build['#cache']['contexts'] ?? []);
    // Control: no icon rendered, so no icon styles attached.
    $this->assertNotContains('apex_form/content-styles', $build['#attached']['library'] ?? []);
  }

  /**
   * The fixture file the filter must emit for a name under the sub-theme.
   *
   * The fixtures are stored already normalized, so the file is the output.
   */
  private function catalogueSvg(string $name): string {
    $own = __DIR__ . '/../../themes/' . self::SUB . "/wysiwyg-icons/$name.svg";
    return is_file($own) ? $this->fixtureFile(self::SUB, $name) : $this->fixtureFile('apex_form_icon_base_test', $name);
  }

  /**
   * A fixture theme's icon file, trimmed.
   */
  private function fixtureFile(string $theme, string $name): string {
    $svg = trim((string) file_get_contents(__DIR__ . "/../../themes/$theme/wysiwyg-icons/$name.svg"));
    $this->assertStringStartsWith('<svg ', $svg, 'Control: the fixture file exists.');
    return $svg;
  }

  /**
   * Installs a theme, with apex_theme's module dependencies, as default.
   */
  private function activateTheme(string $theme): void {
    $apex = $theme !== 'stark';
    if ($apex) {
      $all = $this->container->get('extension.list.theme')->getAllAvailableInfo();
      $modules = [];
      foreach ($all['apex_theme']['dependencies'] ?? [] as $dependency) {
        $modules[] = Dependency::createFromString($dependency)->getName();
      }
      $this->container->get('module_installer')->install($modules);
    }
    $this->container->get('theme_installer')->install([$theme]);
    $this->config('system.theme')->set('default', $theme)->save();
    $this->container->get('theme.manager')->resetActiveTheme();
    $this->assertSame($theme, $this->container->get('theme.manager')->getActiveTheme()->getName());
    $this->assertSame($apex, $this->container->get('apex.theme_detection')->isApexTheme(), 'Control: theme detection agrees.');
  }

  /**
   * Renders text through the test format.
   *
   * @return array{0: string, 1: array<string, mixed>}
   *   The markup, and the element carrying its bubbled metadata.
   */
  private function renderText(string $text): array {
    $build = [
      '#type' => 'processed_text',
      '#text' => $text,
      '#format' => 'apex_icon_test',
    ];
    $output = trim((string) $this->container->get('renderer')->renderInIsolation($build));
    return [$output, $build];
  }

}
