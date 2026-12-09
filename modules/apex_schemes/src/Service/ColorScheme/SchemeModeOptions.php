<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * The page-mode select, shared by every form that offers one.
 *
 * A service rather than a method per form: the scheme create/edit form and
 * the theme-settings picker ask the identical mode question, so the control
 * is shared.
 *
 * The vocabulary belongs to {@see SchemeMode}; this class owns only its
 * presentation, which is translatable UI copy.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeModeOptions implements SchemeModeOptionsInterface {

  use StringTranslationTrait;

  /**
   * Constructs a SchemeModeOptions service.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(TranslationInterface $stringTranslation) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function options(): array {
    // Mixed first because it is the most common choice, so the list reads
    // as a recommendation rather than as an alphabet.
    return [
      SchemeMode::Mixed->value => $this->t('Mixed / Split (most common) - light header and content, dark navigation and footer'),
      SchemeMode::Light->value => $this->t('Light - every region light (corporate, medical, educational)'),
      SchemeMode::Dark->value => $this->t('Dark - every region dark (gaming, entertainment, luxury)'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function element(
    string $default,
    TranslatableMarkup|string|NULL $title = NULL,
  ): array {
    return [
      '#type' => 'select',
      '#title' => $title ?? $this->t('Page mode'),
      '#options' => $this->options(),
      '#default_value' => SchemeMode::coerce($default, SchemeMode::Light)->value,
      '#description' => $this->t('How the scheme is rendered. The same five colors produce all three, so this can be changed at any time without picking a different scheme.'),
    ];
  }

}
