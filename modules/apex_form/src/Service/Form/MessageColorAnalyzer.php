<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;

/**
 * Provides message color CSS variable injection.
 *
 * Takes a base hex color per message type from theme settings and outputs one
 * custom property per type; the CSS derives the variants with color-mix().
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MessageColorAnalyzer implements MessageColorAnalyzerInterface {

  use ThemeSettingsAccessTrait;

  /**
   * Setting key prefix for message colors.
   */
  private const SETTING_PREFIX = 'form__msg_';

  /**
   * Message types in processing order.
   *
   * @var array<string, string>
   */
  private const TYPES = [
    self::TYPE_ERROR => self::DEFAULT_ERROR,
    self::TYPE_WARNING => self::DEFAULT_WARNING,
    self::TYPE_STATUS => self::DEFAULT_STATUS,
    self::TYPE_INFO => self::DEFAULT_INFO,
  ];

  /**
   * Constructs a MessageColorAnalyzer.
   *
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   The one owner of the APEX stored hex color form.
   */
  public function __construct(
    private readonly HexColorInterface $hexColor,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function buildCss(string $themeName): string {
    $declarations = [];

    foreach (self::TYPES as $type => $default) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($type)) {
        continue;
      }
      $color = $this->getStringSetting(self::SETTING_PREFIX . $type, $themeName);

      // Unset and invalid values are omitted so the theme's
      // `@layer apex.tokens` default in apex-variables.css applies; the module
      // writes only what the owner changed. The constants remain for the
      // settings form, pinned by MessageColorThemeDefaultsDriftTest.
      if ($color === NULL || !$this->hexColor->isStoredHex($color)) {
        continue;
      }

      $declarations[] = '--apex-msg-' . $type . ':' . $color;
    }

    // No declarations means no rule, and no rule means no <style> tag at all:
    // the caller skips injection on an empty string.
    if ($declarations === []) {
      return '';
    }

    return '.apex-page.apex-page{' . implode(';', $declarations) . '}';
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaults(): array {
    return self::TYPES;
  }

}
