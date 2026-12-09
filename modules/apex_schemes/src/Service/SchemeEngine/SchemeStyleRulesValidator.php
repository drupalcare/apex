<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\Component\Utility\Color;

/**
 * Validates a resolved scheme against the 16 APEX style rules.
 *
 * Warnings are non-fatal; callers decide what to do with them.
 *
 * Mono/Duo painting lives in the theme CSS, so the validator only looks at
 * the single `background` value per region. Rule numbering matches
 * docs/architecture/scheme-generation-engine.md "Mono / Duo and the Style
 * Rules".
 *
 * The `is_string($regionId)` gate on every `$scheme` loop is required by the
 * `Apex.Arrays.RecursiveDomainGuard` sniff and is live: region IDs are array
 * keys and PHP int-ifies numeric-looking ones, so the `@param` types say
 * `array-key`. Per-value `is_string()` checks stay only where a color field
 * is optional; the values come from typed engine services.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeStyleRulesValidator implements SchemeStyleRulesValidatorInterface {

  /**
   * Region machine names of left/middle/right main container slots.
   *
   * Rule 3 mandates sidebar_first == sidebar_second, and content must
   * differ. These are the only region IDs the validator hard-codes.
   */
  private const MAIN_LEFT = 'sidebar_first';
  private const MAIN_MIDDLE = 'content';
  private const MAIN_RIGHT = 'sidebar_second';

  /**
   * WCAG AA minimums for the contrast-ratio rule.
   *
   * Body text needs 4.5:1; large text may use 3.0:1. Button and menu text
   * stay at 4.5 (body-sized); headings get 3.0 as apex_theme renders h1-h3
   * at >=24px.
   */
  private const AA_NORMAL = 4.5;
  private const AA_LARGE = 3.0;

  /**
   * WCAG 2.1 1.4.11 minimum for a boundary that identifies a control.
   */
  private const AA_NON_TEXT = 3.0;

  /**
   * Share of the region text in the form control border, in percent.
   *
   * Rule 16. apex_theme paints every form control's edge as
   * `--apex-form-border-color: color-mix(in srgb, var(--r-text) 78%,
   * var(--r-border))` (apex-variables-regions.css): the region border with
   * just enough text mixed in to reach 3:1 in every shipped scheme. This is
   * the one PHP copy of that number; FormBorderShareDriftTest fails when it
   * and the style sheet disagree.
   */
  public const FORM_BORDER_TEXT_SHARE = 78;

  public function __construct(
    private readonly ColorUtilityInterface $colorUtility,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate(array $scheme): array {
    $warnings = [];

    $this->checkAllBackgroundsAreDistinct($scheme, $warnings);
    $this->checkMainColumnBalance($scheme, $warnings);
    $this->checkRegionInternalRules($scheme, $warnings);
    $this->checkRegionContrastRatios($scheme, $warnings);
    $this->checkFormControlBorders($scheme, $warnings);

    return $warnings;
  }

  /**
   * Rule 1 + Rule 11: every region must have a distinct background.
   *
   * Rules 1 (shell distinctness) and 11 (slot differs from parent shell)
   * collapse into one constraint: no two regions share a background. That
   * covers shells, slots, sibling slots and apex_page.
   *
   * The only allowed duplicate is `sidebar_first` == `sidebar_second`
   * (rule 3's mandatory L==R exception).
   *
   * @param array<array-key, array<string, string>> $scheme
   *   Resolved scheme.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function checkAllBackgroundsAreDistinct(
    array $scheme,
    array &$warnings,
  ): void {
    $allowedPair = [self::MAIN_LEFT, self::MAIN_RIGHT];
    sort($allowedPair);

    $byBackground = [];
    foreach ($scheme as $regionId => $colors) {
      if (!is_string($regionId)) {
        continue;
      }
      $bg = $colors['background'] ?? NULL;
      if (
        !is_string($bg)
        || $bg === ''
        || $bg === 'transparent'
      ) {
        continue;
      }
      $byBackground[$bg][] = $regionId;
    }

    foreach ($byBackground as $bg => $regionIds) {
      if (count($regionIds) < 2) {
        continue;
      }

      // Rule 3 exception: the sidebars share a background.
      $sortedIds = $regionIds;
      sort($sortedIds);
      if ($sortedIds === $allowedPair) {
        continue;
      }

      $warnings[] = sprintf(
        'Style rules: regions [%s] share background %s; every region must have a distinct background (the only allowed exception is sidebar_first == sidebar_second per rule 3).',
        implode(', ', $regionIds),
        $bg,
      );
    }
  }

  /**
   * Rule 3: main L/R slots share a background; middle differs.
   *
   * Inside the main multi-region shell, `sidebar_first` and
   * `sidebar_second` must share one background and `content` must
   * differ from them. Applies in both Mono and Duo.
   *
   * @param array<array-key, array<string, string>> $scheme
   *   Resolved scheme.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function checkMainColumnBalance(
    array $scheme,
    array &$warnings,
  ): void {
    $left = $scheme[self::MAIN_LEFT]['background'] ?? NULL;
    $middle = $scheme[self::MAIN_MIDDLE]['background'] ?? NULL;
    $right = $scheme[self::MAIN_RIGHT]['background'] ?? NULL;

    // Warn on a missing main slot instead of silently skipping rule 3.
    $missing = [];
    if (!is_string($left)) {
      $missing[] = self::MAIN_LEFT;
    }
    if (!is_string($middle)) {
      $missing[] = self::MAIN_MIDDLE;
    }
    if (!is_string($right)) {
      $missing[] = self::MAIN_RIGHT;
    }
    if ($missing !== []) {
      $warnings[] = sprintf(
        'Style rules: main shell is missing slot(s) [%s]; rule 3 cannot be enforced until every main slot has a resolved background.',
        implode(', ', $missing),
      );
      return;
    }

    if ($left !== $right) {
      $warnings[] = sprintf(
        'Style rules: main shell left (%s) and right (%s) must share a background; got %s vs %s.',
        self::MAIN_LEFT,
        self::MAIN_RIGHT,
        $left,
        $right,
      );
    }
    if ($middle === $left) {
      $warnings[] = sprintf(
        'Style rules: main shell middle (%s) must differ from left/right (%s) background; both resolved to %s.',
        self::MAIN_MIDDLE,
        self::MAIN_LEFT,
        $middle,
      );
    }
  }

  /**
   * Rules 4, 5, 6, 7, 10, 12: per-region internal invariants.
   *
   * - Rule 7: text must differ from background.
   * - Rule 12: heading must differ from background.
   * - Rule 4: menu_link_bg must equal background or 'transparent'.
   * - Rule 5: every menu must declare menu_link_bg_hover,
   *   menu_link_text_hover.
   * - Rule 6: every region must declare link_hover, button_bg_hover,
   *   button_text_hover.
   * - Rule 10: form_background must equal background or 'transparent'.
   * - Rule 7 (hover): link and link_hover must differ from background.
   *
   * @param array<array-key, array<string, string>> $scheme
   *   Resolved scheme.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function checkRegionInternalRules(
    array $scheme,
    array &$warnings,
  ): void {
    foreach ($scheme as $regionId => $colors) {
      if (!is_string($regionId)) {
        continue;
      }

      $bg = $colors['background'] ?? NULL;
      $text = $colors['text'] ?? NULL;
      if (is_string($bg) && is_string($text) && $bg === $text) {
        $warnings[] = sprintf(
          'Style rules: region "%s" has matching text and background (%s); text must differ from background.',
          $regionId,
          $bg,
        );
      }

      // Rule 12: h1/h2/h3 heading color must differ from the region
      // background so titles remain readable.
      $heading = $colors['heading'] ?? NULL;
      if (is_string($bg) && is_string($heading) && $bg === $heading) {
        $warnings[] = sprintf(
          'Style rules: region "%s" heading color (%s) matches background; h1/h2/h3 must differ from region background.',
          $regionId,
          $bg,
        );
      }

      // Rule 4: menu_link_bg must inherit region bg or be transparent.
      $menuBg = $colors['menu_link_bg'] ?? NULL;
      if (
        is_string($bg)
        && is_string($menuBg)
        && $menuBg !== 'transparent'
        && $menuBg !== $bg
      ) {
        $warnings[] = sprintf(
          'Style rules: region "%s" menu_link_bg (%s) must inherit region background (%s) or be transparent.',
          $regionId,
          $menuBg,
          $bg,
        );
      }

      // Rule 10 (strict): form_background must equal the region
      // background or be 'transparent'. Any other value means a
      // palette color leaked into the form treatment.
      $formBg = $colors['form_background'] ?? NULL;
      if (
        is_string($bg)
        && is_string($formBg)
        && $formBg !== 'transparent'
        && $formBg !== $bg
      ) {
        $warnings[] = sprintf(
          'Style rules: region "%s" form_background (%s) must inherit region background (%s) or be transparent; forms must not carry unrelated palette colors.',
          $regionId,
          $formBg,
          $bg,
        );
      }

      // Rule 15: a hover ground is one solid color. The `@property`
      // registration in apex-region-properties.css types these as `<color>`,
      // so a gradient is invalid and fails silently; catch it here.
      foreach (['menu_link_bg_hover', 'button_bg_hover'] as $hoverGround) {
        $hoverValue = $colors[$hoverGround] ?? NULL;
        if (
          is_string($hoverValue)
          && $hoverValue !== ''
          && $hoverValue !== 'transparent'
          && preg_match('/^#[0-9a-fA-F]{3,8}$/', $hoverValue) !== 1
        ) {
          $warnings[] = sprintf(
            'Style rules: region "%s" %s (%s) must be one solid color; a hover ground cannot be a gradient.',
            $regionId,
            $hoverGround,
            $hoverValue,
          );
        }
      }

      // Rule 7: links must differ from the background (equality only; the
      // polarity guideline is hard to enforce numerically).
      foreach (['link', 'link_hover'] as $linkField) {
        $linkValue = $colors[$linkField] ?? NULL;
        if (
          is_string($bg)
          && is_string($linkValue)
          && $linkValue === $bg
        ) {
          $warnings[] = sprintf(
            'Style rules: region "%s" %s (%s) matches background; links must remain visible against the region.',
            $regionId,
            $linkField,
            $linkValue,
          );
        }
      }

      // Rules 5, 6: every region must declare hover colors.
      foreach (
        [
          'menu_link_bg_hover',
          'menu_link_text_hover',
          'link_hover',
          'button_bg_hover',
          'button_text_hover',
        ] as $hoverField
      ) {
        if (
          !isset($colors[$hoverField])
          || $colors[$hoverField] === ''
        ) {
          $warnings[] = sprintf(
            'Style rules: region "%s" is missing hover color "%s".',
            $regionId,
            $hoverField,
          );
        }
      }
    }
  }

  /**
   * WCAG contrast rule: every text/background pair must meet AA.
   *
   * Uses `ColorUtility::calculateContrastRatio`. Thresholds: heading on
   * background 3.0:1 (AA large, h1-h3 are >=24px); text, link, link_hover,
   * button_text on button_bg, button_text_hover on button_bg_hover,
   * menu_link_text on menu_link_bg and menu_link_text_hover on
   * menu_link_bg_hover 4.5:1. A 'transparent' button/menu background falls
   * back to the region `background`; a missing or transparent hover
   * background falls back to the non-hover one. The hover pairs were added
   * 2026-10-24 after a hovered header button showed navy on navy.
   *
   * @param array<array-key, array<string, string>> $scheme
   *   Resolved scheme.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function checkRegionContrastRatios(
    array $scheme,
    array &$warnings,
  ): void {
    foreach ($scheme as $regionId => $colors) {
      if (!is_string($regionId)) {
        continue;
      }

      $bg = $colors['background'] ?? NULL;
      if (!is_string($bg) || $bg === '' || $bg === 'transparent') {
        continue;
      }

      // Body + heading + link pairs all sit on the region background.
      $this->requireRatio(
        $regionId, 'text', $colors['text'] ?? NULL,
        'background', $bg, self::AA_NORMAL, $warnings,
      );
      $this->requireRatio(
        $regionId, 'heading', $colors['heading'] ?? NULL,
        'background', $bg, self::AA_LARGE, $warnings,
      );
      $this->requireRatio(
        $regionId, 'link', $colors['link'] ?? NULL,
        'background', $bg, self::AA_NORMAL, $warnings,
      );
      $this->requireRatio(
        $regionId, 'link_hover', $colors['link_hover'] ?? NULL,
        'background', $bg, self::AA_NORMAL, $warnings,
      );

      // Button text sits on button_bg (region bg if transparent).
      $buttonBg = $colors['button_bg'] ?? NULL;
      $buttonSurface = (is_string($buttonBg) && $buttonBg !== '' && $buttonBg !== 'transparent')
        ? $buttonBg
        : $bg;
      $this->requireRatio(
        $regionId, 'button_text', $colors['button_text'] ?? NULL,
        'button_bg', $buttonSurface, self::AA_NORMAL, $warnings,
      );
      $buttonBgHover = $colors['button_bg_hover'] ?? NULL;
      $buttonHoverSurface = (is_string($buttonBgHover) && $buttonBgHover !== '' && $buttonBgHover !== 'transparent')
        ? $buttonBgHover
        : $buttonSurface;
      $this->requireRatio(
        $regionId, 'button_text_hover', $colors['button_text_hover'] ?? NULL,
        'button_bg_hover', $buttonHoverSurface, self::AA_NORMAL, $warnings,
      );

      // Menu link text on its own background (or region bg if transparent).
      $menuBg = $colors['menu_link_bg'] ?? NULL;
      $menuSurface = (is_string($menuBg) && $menuBg !== '' && $menuBg !== 'transparent')
        ? $menuBg
        : $bg;
      $this->requireRatio(
        $regionId, 'menu_link_text', $colors['menu_link_text'] ?? NULL,
        'menu_link_bg', $menuSurface, self::AA_NORMAL, $warnings,
      );
      $menuBgHover = $colors['menu_link_bg_hover'] ?? NULL;
      $menuHoverSurface = (is_string($menuBgHover) && $menuBgHover !== '' && $menuBgHover !== 'transparent')
        ? $menuBgHover
        : $menuSurface;
      $this->requireRatio(
        $regionId, 'menu_link_text_hover', $colors['menu_link_text_hover'] ?? NULL,
        'menu_link_bg_hover', $menuHoverSurface, self::AA_NORMAL, $warnings,
      );
    }
  }

  /**
   * Rule 16: the form control border reaches 3:1 (WCAG 2.1 1.4.11).
   *
   * The border apex_theme draws around a text input, textarea, select,
   * checkbox and editor is the sRGB mix of FORM_BORDER_TEXT_SHARE percent
   * `text` over `border`, computed here as the browser computes
   * `color-mix(in srgb, ...)`. It must reach 3:1 against the field fill
   * (`form_background`, the region `background` when transparent, as the
   * button and menu checks resolve theirs) and against the region
   * `background` around the field.
   *
   * @param array<array-key, array<string, string>> $scheme
   *   Resolved scheme.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function checkFormControlBorders(
    array $scheme,
    array &$warnings,
  ): void {
    foreach ($scheme as $regionId => $colors) {
      if (!is_string($regionId)) {
        continue;
      }
      $bg = $colors['background'] ?? NULL;
      $text = $colors['text'] ?? NULL;
      $border = $colors['border'] ?? NULL;
      if (
        !is_string($bg) || !$this->isHex($bg)
        || !is_string($text) || !$this->isHex($text)
        || !is_string($border) || !$this->isHex($border)
      ) {
        continue;
      }
      $formBg = $colors['form_background'] ?? NULL;
      $fill = (is_string($formBg) && $this->isHex($formBg)) ? $formBg : $bg;
      $edge = $this->mixInSrgb($text, $border, self::FORM_BORDER_TEXT_SHARE);
      $field = sprintf('form control border (%d%% text over border)', self::FORM_BORDER_TEXT_SHARE);

      $this->requireRatio(
        $regionId, $field, $edge,
        'form_background', $fill, self::AA_NON_TEXT, $warnings,
      );
      $this->requireRatio(
        $regionId, $field, $edge,
        'background', $bg, self::AA_NON_TEXT, $warnings,
      );
    }
  }

  /**
   * Mixes two hex colors in sRGB, as CSS `color-mix(in srgb, ...)` does.
   *
   * Core's Color utility parses and formats; neither it nor apex_color's
   * ColorUtility mixes two colors, so the per-channel interpolation lives
   * here, rounded to the nearest channel value as a browser paints it.
   *
   * @param string $first
   *   The first hex color.
   * @param string $second
   *   The second hex color.
   * @param int $percent
   *   The first color's share, 0-100.
   *
   * @return string
   *   The mixed color as `#rrggbb`.
   */
  private function mixInSrgb(string $first, string $second, int $percent): string {
    $a = Color::hexToRgb($first);
    $b = Color::hexToRgb($second);
    $share = $percent / 100;
    $mixed = [];
    foreach (['red', 'green', 'blue'] as $channel) {
      $mixed[] = (int) round($a[$channel] * $share + $b[$channel] * (1 - $share));
    }
    return Color::rgbToHex($mixed);
  }

  /**
   * Emits a warning if a single foreground/background pair fails AA.
   *
   * @param string $regionId
   *   Region machine name.
   * @param string $fgField
   *   Foreground field name (for the warning message).
   * @param mixed $fg
   *   Foreground hex or NULL / non-string (skipped if not a hex).
   * @param string $bgField
   *   Background field name (for the warning message).
   * @param string $bg
   *   Background hex.
   * @param float $minRatio
   *   WCAG minimum — use self::AA_NORMAL or self::AA_LARGE.
   * @param array<int, string> &$warnings
   *   Accumulating warning list.
   */
  private function requireRatio(
    string $regionId,
    string $fgField,
    mixed $fg,
    string $bgField,
    string $bg,
    float $minRatio,
    array &$warnings,
  ): void {
    if (!is_string($fg) || $fg === '' || $fg === 'transparent') {
      return;
    }
    if (!$this->isHex($fg) || !$this->isHex($bg)) {
      return;
    }
    $ratio = $this->colorUtility->calculateContrastRatio($fg, $bg);
    if ($ratio >= $minRatio) {
      return;
    }
    $warnings[] = sprintf(
      'Style rules: region "%s" %s (%s) on %s (%s) has contrast %.2f:1; WCAG AA requires %.1f:1.',
      $regionId,
      $fgField,
      $fg,
      $bgField,
      $bg,
      $ratio,
      $minRatio,
    );
  }

  /**
   * Quick hex-validity check to skip non-hex values silently.
   */
  private function isHex(string $value): bool {
    return Color::validateHex(trim($value));
  }

}
