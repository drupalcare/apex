<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex_schemes\GroundSet;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * The Region backgrounds select, shared by every form that offers one.
 *
 * A service rather than a method per form, like {@see SchemeModeOptions}:
 * the create form and the theme-settings page ask the same question, so the
 * labels, descriptions and fallback live in one place.
 *
 * The vocabulary belongs to {@see GroundSet}; this class owns only its
 * presentation, which is translatable UI text.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class GroundSetOptions implements GroundSetOptionsInterface {

  use StringTranslationTrait;

  /**
   * Constructs a GroundSetOptions service.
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
    // Each option carries its own sentence, since the words alone do not say
    // what the builder will get. Enum order: locked answers first, the tint
    // steps adjacent in the order they climb.
    return [
      GroundSet::Neutral->value => $this->t('Neutral - paper and near-black, identical on every scheme'),
      GroundSet::Tinted->value => $this->t("Tinted - the least color that registers, at the hue of this scheme's primary"),
      GroundSet::Saturated->value => $this->t('Saturated - the same tint, stepped up until the hue reads as a color'),
      GroundSet::Random->value => $this->t('Random - neither; this scheme decides how much color reaches the ground'),
      GroundSet::Gradient->value => $this->t('Gradient - the tinted grounds, painted as a soft fade instead of a flat fill'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function element(
    ?string $default = NULL,
    TranslatableMarkup|string|NULL $title = NULL,
  ): array {
    return [
      '#type' => 'select',
      '#title' => $title ?? $this->t('Region backgrounds'),
      '#options' => $this->options(),
      '#default_value' => GroundSet::coerce($default)->value,
      '#description' => $this->t("What all 32 region backgrounds are made of. Page mode decides which of them are light and which are dark; this decides how much of the scheme's color is mixed in. Tinted and Saturated are two steps of one ladder — Tinted is the least color that registers, Saturated is where it reads as a color. Gradient takes the Tinted grounds and paints each one as a soft fade instead of a flat fill, deep enough to feel and not to notice; the fade is that region's own color stepped in lightness, so no color enters that this scheme does not already contain. In every option the page canvas and the reading column stay paper, and the palette drives every foreground. A background you set yourself on a region, in theme settings or the live editor, still overrides whichever option you pick here."),
    ];
  }

}
