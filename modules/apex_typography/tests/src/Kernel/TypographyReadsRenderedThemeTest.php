<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Kernel;

use Drupal\apex_typography\Hook\ApexTypographyHooks;
use Drupal\apex_typography\Service\Typography\TypographyConfigInterface;
use Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that typography reads the theme being rendered, not the default theme.
 *
 * TypographyConfig used to read `system.theme:default` and that theme's raw
 * `<theme>.settings`, so a page rendered in another theme (a sub-theme chosen
 * per section by a theme negotiator) got the default theme's sizes while the
 * hook tagged the page with the rendered theme's settings. Here the default
 * theme (apex_theme) and the rendered theme (apex_corporate, a sub-theme)
 * store different values; every read must answer with the rendered one, and
 * the control reads apex_theme to prove the two fixtures really differ.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
#[RunTestsInSeparateProcesses]
final class TypographyReadsRenderedThemeTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_theme_settings',
    'apex_typography',
  ];

  /**
   * The site's default theme.
   */
  private const DEFAULT_THEME = 'apex_theme';

  /**
   * The theme actually rendered (a sub-theme of the default).
   */
  private const RENDERED_THEME = 'apex_corporate';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    // The rendered theme is an APEX sub-theme, a separate project the
    // pipeline does not install; without its schema the test cannot run.
    if (!$this->container->get('extension.list.theme')->exists(self::RENDERED_THEME)) {
      $this->markTestSkipped(self::RENDERED_THEME . ' is not available on this site.');
    }
    $this->installConfig(['system', 'apex_typography']);
    $this->config('core.extension')
      ->set('theme.' . self::DEFAULT_THEME, 0)
      ->set('theme.' . self::RENDERED_THEME, 0)
      ->save();
    $this->container->get('theme_handler')->reset();
    $this->container->get('config.typed')->clearCachedDefinitions();
    $this->config('system.theme')->set('default', self::DEFAULT_THEME)->save();

    $this->store(self::DEFAULT_THEME, [
      'typography__fluid_auto_on' => FALSE,
      'typography__site_name_auto_on' => FALSE,
      'typography__title_auto_on' => FALSE,
      'typography__base_size_value' => 14.0,
      'typography__base_size_unit' => 'px',
      'typography__line_height' => 1.2,
      'typography__site_name_font_size_sm' => 18.0,
      'typography__site_name_font_size_lg' => 22.0,
      'typography__site_name_unit' => 'px',
      'typography__title_font_size_sm' => 26.0,
      'typography__title_font_size_lg' => 30.0,
      'typography__title_unit' => 'px',
      'typography__date_format' => 'apex_date_s',
    ]);
    $this->store(self::RENDERED_THEME, [
      'typography__fluid_auto_on' => FALSE,
      'typography__site_name_auto_on' => FALSE,
      'typography__title_auto_on' => FALSE,
      'typography__base_size_value' => 20.0,
      'typography__base_size_unit' => 'px',
      'typography__line_height' => 1.8,
      'typography__site_name_font_size_sm' => 28.0,
      'typography__site_name_font_size_lg' => 44.0,
      'typography__site_name_unit' => 'px',
      'typography__title_font_size_sm' => 32.0,
      'typography__title_font_size_lg' => 48.0,
      'typography__title_unit' => 'px',
      'typography__date_format' => 'apex_date_l',
    ]);
  }

  /**
   * Every TypographyConfig getter answers for the theme it is given.
   */
  public function testConfigReadsTheGivenTheme(): void {
    $config = $this->container->get(TypographyConfigInterface::class);

    $this->assertSame(1.8, $config->getLineHeight(self::RENDERED_THEME));
    $this->assertSame('20px', $config->getGlobalFontSizeWithUnit(self::RENDERED_THEME));
    $this->assertSame('28px', $config->getSiteNameFontSizeSmWithUnit(self::RENDERED_THEME));
    $this->assertSame('44px', $config->getSiteNameFontSizeLgWithUnit(self::RENDERED_THEME));
    $this->assertSame('32px', $config->getPageTitleFontSizeSmWithUnit(self::RENDERED_THEME));
    $this->assertSame('48px', $config->getPageTitleFontSizeLgWithUnit(self::RENDERED_THEME));
    $this->assertSame('apex_date_l', $config->getDateFormat(self::RENDERED_THEME));

    // Control: the default theme's own values are different, so a read that
    // ignored the given theme could not pass the assertions above.
    $this->assertSame(1.2, $config->getLineHeight(self::DEFAULT_THEME));
    $this->assertSame('14px', $config->getGlobalFontSizeWithUnit(self::DEFAULT_THEME));
    $this->assertSame('apex_date_s', $config->getDateFormat(self::DEFAULT_THEME));
  }

  /**
   * The inline CSS for a rendered theme carries that theme's sizes.
   */
  public function testInlineCssUsesTheRenderedTheme(): void {
    $builder = $this->container->get(TypographyInlineCssBuilderInterface::class);

    $css = $builder->buildCss(self::RENDERED_THEME);
    $this->assertStringContainsString('body{--apex-text-base:20px}', $css);
    $this->assertStringNotContainsString('--apex-text-base:14px', $css);

    $elements = $builder->buildElementCss(self::RENDERED_THEME);
    foreach (['28px', '44px', '32px', '48px'] as $size) {
      $this->assertStringContainsString('font-size:' . $size . '}', $elements);
    }
    foreach (['18px', '22px', '26px', '30px'] as $size) {
      $this->assertStringNotContainsString('font-size:' . $size . '}', $elements);
    }

    // Control: the default theme still gets its own base size.
    $this->assertStringContainsString(
      'body{--apex-text-base:14px}',
      $builder->buildCss(self::DEFAULT_THEME)
    );
  }

  /**
   * The page hook builds and tags the CSS for the rendered theme.
   *
   * The hooks run with the sub-theme ACTIVE while apex_theme stays the
   * default, which is the case the old default-theme read got wrong.
   */
  public function testPageAttachmentsUsesTheActiveTheme(): void {
    $this->activate(self::RENDERED_THEME);

    $attachments = [];
    $this->container->get(ApexTypographyHooks::class)->pageAttachments($attachments);

    // Since 2026-10-07 the resolved width is read from the rendered theme
    // too, so the default theme's settings tag must not leak in.
    $this->assertContains('config:' . self::RENDERED_THEME . '.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertNotContains('config:' . self::DEFAULT_THEME . '.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('theme', $attachments['#cache']['contexts'] ?? []);
    $flat = serialize($attachments['#attached'] ?? []);
    $this->assertStringContainsString('body{--apex-text-base:20px}', $flat);
    // Control: the default theme's base is not what reached the page.
    $this->assertStringNotContainsString('--apex-text-base:14px', $flat);
  }

  /**
   * The node date uses the rendered theme's format and is tagged for it.
   *
   * Without the tag, saving the date format left rendered nodes on the old
   * one until an unrelated invalidation. Control: the default theme's format
   * gives a different string for the same time.
   */
  public function testPreprocessNodeUsesTheActiveThemesDateFormat(): void {
    $this->activate(self::RENDERED_THEME);
    $created = 1760000000;
    $node = $this->createMock(NodeInterface::class);
    $node->method('getCreatedTime')->willReturn($created);
    $variables = [
      'date' => 'unformatted',
      'display_submitted' => TRUE,
      'node' => $node,
    ];

    $this->container->get(ApexTypographyHooks::class)->preprocessNode($variables);

    $formatter = $this->container->get('date.formatter');
    $this->assertSame($formatter->format($created, 'apex_date_l'), $variables['date']);
    $this->assertNotSame($formatter->format($created, 'apex_date_s'), $variables['date']);
    $this->assertContains('config:' . self::RENDERED_THEME . '.settings', $variables['#cache']['tags'] ?? []);
    $this->assertNotContains('config:' . self::DEFAULT_THEME . '.settings', $variables['#cache']['tags'] ?? []);
    $this->assertContains('theme', $variables['#cache']['contexts'] ?? []);
  }

  /**
   * Makes a theme the active (rendered) theme for this request.
   *
   * @param string $theme
   *   The theme machine name.
   */
  private function activate(string $theme): void {
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme($theme)
    );
    $this->assertSame($theme, $this->container->get('theme.manager')->getActiveTheme()->getName());
    $this->assertNotSame($theme, $this->config('system.theme')->get('default'));
  }

  /**
   * Stores theme settings and drops the provider's memory cache.
   *
   * @param string $theme
   *   The theme machine name.
   * @param array<string, mixed> $settings
   *   Setting name => value.
   */
  private function store(string $theme, array $settings): void {
    $config = $this->config($theme . '.settings');
    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $this->container->get('cache.memory')->deleteAll();
  }

}
