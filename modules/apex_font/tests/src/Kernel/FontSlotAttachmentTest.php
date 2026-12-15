<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Kernel;

use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A font chosen for two slots loads one file library and sets both slots.
 *
 * Libraries carry the font file only; the slot variables are written inline.
 * So one font in two slots must attach one library, while the inline CSS
 * must name the font in both slots. A body font chosen in the heading slot
 * (its second list, FontDataProviderInterface::SLOT_LISTS) must resolve to the
 * global list's library and still set the heading variables.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[RunTestsInSeparateProcesses]
final class FontSlotAttachmentTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  private const THEME = 'apex_theme';

  /**
   * A body font, in the global list only.
   */
  private const BODY_FONT = 'roboto';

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
    'apex_font',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system']);
    $this->container->get('module_installer')->install($this->apexThemeModuleDependencies());
    $this->container = \Drupal::getContainer();
    $this->container->get('theme_installer')->install([self::THEME]);
    $this->config('system.theme')->set('default', self::THEME)->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme(self::THEME),
    );
  }

  /**
   * One body font in the global and heading slots: one library, two slots.
   */
  public function testBodyFontInTheGlobalAndHeadingSlotsLoadsOneLibrary(): void {
    $data = $this->container->get('apex_font.data_provider');
    $this->assertNull(
      $data->getFontDefinition(self::BODY_FONT, FontDataProviderInterface::CATEGORY_HEADING),
      'The fixture font is in the heading list, so this would not test the body-font path.',
    );
    $definition = $data->getFontDefinition(self::BODY_FONT, FontDataProviderInterface::CATEGORY_GLOBAL);
    $this->assertIsArray($definition);

    $attachments = $this->attachments([
      'font__global' => 'apex-' . self::BODY_FONT,
      'font__heading' => 'apex-' . self::BODY_FONT,
    ]);

    $fontLibraries = $this->fontLibraries($attachments);
    $this->assertSame(
      ['apex_font/gfex-global-' . self::BODY_FONT],
      $fontLibraries,
      'One font in two slots must attach exactly one file library.',
    );

    $css = $this->inlineCss($attachments);
    foreach (['global', 'heading'] as $slot) {
      $this->assertStringContainsString(
        '--apex-font-' . $slot . ":'" . $definition['family'] . "'",
        $css,
      );
      $this->assertStringContainsString(
        '--apex-font-' . $slot . '-fallback:' . $definition['fallback'],
        $css,
      );
    }
    $this->assertSame(
      1,
      substr_count($css, '.' . self::BODY_FONT . '{font-family:'),
      'One font must write one utility class.',
    );
  }

  /**
   * A body font in the heading slot alone resolves to the global list.
   */
  public function testBodyFontInTheHeadingSlotSetsTheHeadingVariables(): void {
    $definition = $this->container->get('apex_font.data_provider')
      ->getFontDefinition(self::BODY_FONT, FontDataProviderInterface::CATEGORY_GLOBAL);
    $this->assertIsArray($definition);

    $attachments = $this->attachments([
      'font__heading' => 'apex-' . self::BODY_FONT,
    ]);

    $this->assertSame(
      ['apex_font/gfex-global-' . self::BODY_FONT],
      $this->fontLibraries($attachments),
    );
    $css = $this->inlineCss($attachments);
    $this->assertStringContainsString(
      "--apex-font-heading:'" . $definition['family'] . "'",
      $css,
    );
    $this->assertStringContainsString(
      '--apex-font-heading-fallback:' . $definition['fallback'],
      $css,
    );
    // The global slot was not chosen, so it is left to variables.css.
    $this->assertStringNotContainsString('--apex-font-global:', $css);
  }

  /**
   * Stores theme settings and runs apex_font's page attachments.
   *
   * @param array<string, mixed> $settings
   *   Values keyed by theme-settings key.
   *
   * @return array<string, mixed>
   *   The attachments render array.
   */
  private function attachments(array $settings): array {
    $config = $this->config(self::THEME . '.settings');
    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $attachments = [];
    $this->container->get('module_handler')->invoke('apex_font', 'page_attachments', [&$attachments]);
    return $attachments;
  }

  /**
   * Returns the attached Google font libraries, sorted.
   *
   * @param array<string, mixed> $attachments
   *   The attachments render array.
   *
   * @return list<string>
   *   Library names starting 'apex_font/gfex-' or 'apex_font/gfin-'.
   */
  private function fontLibraries(array $attachments): array {
    $found = [];
    foreach ($attachments['#attached']['library'] ?? [] as $library) {
      if (is_string($library) && preg_match('@^apex_font/gf(ex|in)-@', $library) === 1) {
        $found[] = $library;
      }
    }
    sort($found);
    return $found;
  }

  /**
   * Returns the CSS of every inline <style> apex_font attached.
   *
   * @param array<string, mixed> $attachments
   *   The attachments render array.
   *
   * @return string
   *   The concatenated style contents.
   */
  private function inlineCss(array $attachments): string {
    $css = '';
    foreach ($attachments['#attached']['html_head'] ?? [] as $item) {
      $element = $item[0] ?? [];
      if (($element['#tag'] ?? NULL) === 'style') {
        $css .= (string) $element['#value'];
      }
    }
    $this->assertNotSame('', $css, 'No inline style was attached at all.');
    return $css;
  }

}
