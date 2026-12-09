<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Component\Utility\Color;

/**
 * Publishes a scheme's five palette colors and its polarity on `:root`.
 *
 * Region colors are written per region selector, so markup outside every
 * region (a third-party popup appended to `<body>`) cannot read them. These
 * six variables are global and let such a style sheet derive its own colors:
 * `--apex-scheme-dark` is `1` for a dark scheme and `0` for light or mixed,
 * a number so CSS can blend on it without a style query.
 *
 * A value object, not a service: both scheme generators are at their pinned
 * dependency limit (ServiceDependencyLimitDriftTest), and the signature
 * schemes carry this block verbatim, checked against their YAML by
 * SignatureSchemePaletteRootDriftTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class SchemePaletteRootCss {

  /**
   * The output format, hashed into generated file names.
   *
   * Change it whenever render()'s shape changes, so existing generated
   * style sheets are rebuilt rather than reused by name.
   */
  public const FORMAT = 'apex-scheme-root-v3';

  /**
   * Constructs a SchemePaletteRootCss.
   *
   * @param array<mixed> $palette
   *   The palette keyed by PaletteRole value. Untrusted: a custom scheme's
   *   palette is entity data.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The scheme's polarity.
   */
  public function __construct(
    private array $palette,
    private SchemeMode $mode,
  ) {}

  /**
   * Renders the `:root` block.
   *
   * A missing or invalid color falls back to that role's neutral color, so
   * every variable always exists.
   *
   * @return string
   *   The CSS, in the `apex.schemes` layer.
   */
  public function render(): string {
    $lines = [];
    foreach (PaletteRole::cases() as $role) {
      $value = $this->palette[$role->value] ?? NULL;
      // validateHex() also accepts a bare `fff`, which is not CSS.
      $hex = is_string($value) && str_starts_with($value, '#') && Color::validateHex($value)
        ? strtolower($value)
        : PaletteRole::NEUTRAL_FALLBACK[$role->value];
      // Always six digits (owner ruling 2026-09-23, backlog 5.8).
      $hex = Color::normalizeHexLength($hex);
      $lines[] = '  --apex-scheme-' . str_replace('_', '-', $role->value) . ': ' . $hex . ';';
    }
    $lines[] = '  --apex-scheme-dark: ' . ($this->mode === SchemeMode::Dark ? '1' : '0') . ';';

    // Six-digit hex is the project rule; stylelint's standard config asks for
    // the short form, so it is told, for this block only.
    return "/* stylelint-disable color-hex-length -- six-digit hex, owner ruling 2026-09-23 */\n"
      . "@layer apex.schemes {\n:root {\n" . implode("\n", $lines) . "\n}\n}\n"
      . "/* stylelint-enable color-hex-length */\n";
  }

}
