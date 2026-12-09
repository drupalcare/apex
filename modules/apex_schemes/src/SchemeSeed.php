<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

/**
 * A complete scheme seed: five colors and a page mode.
 *
 * The one handoff every creation method makes (typed, color-harmony derived,
 * or AI proposed): there is one way of building a scheme. As a type rather
 * than a loose `array $palette, string $mode` pair, a seed cannot be built
 * invalid, so a producer that gets it wrong fails where the mistake is.
 *
 * It decides nothing about the resulting scheme; ramps, region resolution,
 * WCAG correction and style rules belong to the engine
 * (SchemeColorGeneratorInterface).
 *
 * @package Drupal\apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class SchemeSeed {

  /**
   * Constructs a SchemeSeed.
   *
   * Private: every seed comes through a validating named constructor.
   *
   * @param array<string, string> $palette
   *   Role => hex, exactly the five roles.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode to render in.
   */
  private function __construct(
    public array $palette,
    public SchemeMode $mode,
  ) {}

  /**
   * Creates a seed, rejecting anything the engine could not build.
   *
   * @param array<string, string> $palette
   *   Role => hex. Must carry exactly the five roles.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode.
   *
   * @return self
   *   The validated seed.
   *
   * @throws \InvalidArgumentException
   *   When the palette is not exactly the five roles, or any value is not a
   *   6-digit hex. These are producer bugs, not input to forgive; a silent
   *   default would ship a scheme nobody chose.
   */
  public static function create(array $palette, SchemeMode $mode): self {
    if (!PaletteRole::isCompletePalette($palette)) {
      throw new \InvalidArgumentException(sprintf(
        'A scheme seed needs exactly the %d roles (%s); got: %s.',
        PaletteRole::COUNT,
        implode(', ', PaletteRole::keys()),
        $palette === [] ? 'nothing' : implode(', ', array_keys($palette)),
      ));
    }

    foreach ($palette as $role => $hex) {
      if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex) !== 1) {
        throw new \InvalidArgumentException(sprintf(
          'Seed color "%s" must be a 6-digit hex with a leading "#"; got "%s".',
          $role,
          $hex,
        ));
      }
    }

    // Canonical order, so two seeds with the same colors are the same seed
    // however the producer happened to assemble them.
    $ordered = [];
    foreach (PaletteRole::keys() as $role) {
      $ordered[$role] = strtolower($palette[$role]);
    }

    return new self($ordered, $mode);
  }

  /**
   * Creates a seed from loosely-typed input, or NULL when it cannot.
   *
   * For untrusted input (an AI response, stored config, a form). Returns
   * NULL rather than throwing, since unusable input is an expected outcome.
   *
   * @param mixed $palette
   *   A candidate palette.
   * @param mixed $mode
   *   A candidate mode.
   *
   * @return self|null
   *   The seed, or NULL when the input cannot make one.
   */
  public static function tryCreate(mixed $palette, mixed $mode): ?self {
    // tryNormalize, not isValid: typed or generated input tolerates casing
    // and whitespace.
    $normalizedMode = SchemeMode::tryNormalize($mode);

    if (!is_array($palette) || $normalizedMode === NULL) {
      return NULL;
    }

    foreach ($palette as $hex) {
      if (!is_string($hex)) {
        return NULL;
      }
    }

    try {
      /** @var array<string, string> $palette */
      return self::create($palette, $normalizedMode);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

  /**
   * The seed as the v3 template shape the engine parses.
   *
   * The engine takes a decoded template, so this is the one place that
   * translation happens.
   *
   * @param array<string, mixed> $metadata
   *   Template metadata (`id`, `name`, `category`, `description`), supplied
   *   by the caller because it identifies the scheme, not the colors.
   *
   * @return array<string, mixed>
   *   A v3 template.
   */
  public function toTemplate(array $metadata = []): array {
    return $metadata + [
      'schema_version' => 3,
      'curator' => ['palette' => $this->palette],
    ];
  }

}
