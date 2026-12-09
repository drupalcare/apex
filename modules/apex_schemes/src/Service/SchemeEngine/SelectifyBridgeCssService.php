<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Hands Selectify's color variables to the scheme, when Selectify is here.
 *
 * A generated accent file. Selectify ships fourteen hand-written ones
 * (`css/accent/{light,dark}/selectify-color-*.css`), each only variable
 * values on two selector groups. With accent "None" none is attached while
 * the rules that read those variables stay loaded; this fills the gap from
 * the scheme.
 *
 * The contract is Selectify's and is copied exactly: the same 29 variable
 * names (18 on the checkbox/radio group, 11 on the select group, per
 * `selectify-color-coral-light.css`). A name we invent is read by nothing.
 *
 * Only the source of the colors changes: every stop is derived with
 * `color-mix()` from the region variables `--r-text`, `--r-background` and
 * `--r-border`, which are per region, so a widget in a dark footer reads that
 * footer's ground. The selectors therefore stay on the widgets (hoisting to
 * `.apex-page` would resolve `--r-background` once), prefixed with
 * `body .apex-page` to paint only APEX pages and outrank (0,1,0) accent
 * selectors.
 *
 * Surface gradients travel about three percentage points, since a gradient
 * across a 50-70px control reads as a smear. The `*-circle` values are the
 * knob and must travel further to be visible.
 * `SelectifyBridgeGradientSubtletyTest` pins a ceiling on surfaces and a
 * floor on indicators.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SelectifyBridgeCssService implements SelectifyBridgeCssServiceInterface {

  /**
   * The module whose variables this feeds.
   */
  private const MODULE = 'selectify';

  /**
   * Selectify's settings object.
   */
  private const SETTINGS = 'selectify.settings';

  /**
   * The value meaning "paint no accent", on either accent key.
   */
  private const NONE = 'none';

  /**
   * What Selectify treats an unset color mode as, and so must this.
   */
  private const DEFAULT_MODE = 'light';

  /**
   * Constructs a SelectifyBridgeCssService.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Asks whether Selectify is installed. Not the APEX feature registry,
   *   which is for APEX features; Selectify is contrib.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Reads Selectify's settings (read-only) to see whether an accent
   *   palette is chosen.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function render(): string {
    if (!$this->moduleHandler->moduleExists(self::MODULE)) {
      return '';
    }

    if ($this->selectifyPaintsItsOwnAccents()) {
      return '';
    }

    return <<<CSS

/* ==========================================================================
   Selectify — a generated accent file.

   Same 29 variables, same two selector groups, as the hand-written accent
   files Selectify ships. Emitted only when the owner chose "None", where no
   accent file is attached and the rules that read these are still loaded.

   Un-layered deliberately: Selectify ships no @layer, and a layered block
   would lose to its un-layered defaults at any specificity.

   Surface gradients travel about three points — these controls are 50-70px
   tall and a gradient there is a trick on the eye, not a color transition.
   The circles travel further on purpose: they are the knob, and a knob that
   matches its box cannot be seen.
   ========================================================================== */

body .apex-page .selectify-radio,
body .apex-page .selectify-checkbox,
body .apex-page .selectify-radio *,
body .apex-page .selectify-checkbox * {
  /* Base. */
  --selectify-checkbox-border-color: var(--r-border);
  --selectify-checkbox-bg: linear-gradient(
    180deg,
    var(--r-background) 0%,
    color-mix(in srgb, var(--r-background) 98%, var(--r-text)) 50%,
    color-mix(in srgb, var(--r-background) 96%, var(--r-text)) 100%
  );
  --selectify-checkbox-check-circle: radial-gradient(
    circle at 45% 45%,
    color-mix(in srgb, var(--r-background) 96%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 48%, var(--r-text)) 90%,
    color-mix(in srgb, var(--r-background) 40%, var(--r-text)) 100%
  );

  /* Checked. */
  --selectify-checkbox-checked-border-color: color-mix(
    in srgb,
    var(--r-border) 45%,
    var(--r-text)
  );
  --selectify-checkbox-checked-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 58%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 56%, var(--r-text)) 55%,
    color-mix(in srgb, var(--r-background) 54%, var(--r-text)) 100%
  );
  --selectify-checkbox-checked-circle: radial-gradient(
    circle at 45% 45%,
    var(--r-background) 0%,
    color-mix(in srgb, var(--r-background) 42%, var(--r-text)) 85%,
    color-mix(in srgb, var(--r-background) 34%, var(--r-text)) 100%
  );

  /* Disabled. Flatter on purpose — a disabled control should not invite a
     click, so its knob keeps less separation than the live one. */
  --selectify-checkbox-disabled-border-color: color-mix(
    in srgb,
    var(--r-border) 60%,
    var(--r-background)
  );
  --selectify-checkbox-disabled-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 92%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 90%, var(--r-text)) 50%,
    color-mix(in srgb, var(--r-background) 88%, var(--r-text)) 100%
  );
  --selectify-checkbox-disabled-circle: radial-gradient(
    circle at 45% 45%,
    color-mix(in srgb, var(--r-background) 94%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 80%, var(--r-text)) 50%,
    color-mix(in srgb, var(--r-background) 72%, var(--r-text)) 100%
  );

  /* Hover, active, and the two states a form puts a box into. */
  --selectify-checkbox-hover-border-color: color-mix(
    in srgb,
    var(--r-border) 75%,
    var(--r-text)
  );
  --selectify-checkbox-hover-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 99%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 97%, var(--r-text)) 60%,
    color-mix(in srgb, var(--r-background) 96%, var(--r-text)) 100%
  );
  --selectify-checkbox-active-border-color: color-mix(
    in srgb,
    var(--r-border) 55%,
    var(--r-text)
  );
  --selectify-checkbox-active-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 60%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 57%, var(--r-text)) 100%
  );
  --selectify-checkbox-indeterminate-border-color: color-mix(
    in srgb,
    var(--r-border) 45%,
    var(--r-text)
  );
  --selectify-checkbox-indeterminate-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 60%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 57%, var(--r-text)) 100%
  );
  /* The bar sits ON the indeterminate fill, so it takes the ground rather
     than the ink — the fill is already most of the way to the text color. */
  --selectify-checkbox-indeterminate-bar: var(--r-background);
  --selectify-checkbox-invalid-border-color: var(--apex-form-error-color);
  --selectify-checkbox-invalid-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--apex-form-error-color) 10%, var(--r-background))
      0%,
    color-mix(in srgb, var(--apex-form-error-color) 14%, var(--r-background))
      100%
  );
}

body .apex-page .selectify-select,
body .apex-page .selectify-select * {
  --selectify-select-bg: linear-gradient(
    180deg,
    var(--r-background) 0%,
    color-mix(in srgb, var(--r-background) 97%, var(--r-text)) 100%
  );
  --selectify-select-hover-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 99%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 96%, var(--r-text)) 100%
  );
  --selectify-select-border-color: var(--r-border);
  --selectify-select-focus-border: color-mix(
    in srgb,
    var(--r-border) 60%,
    var(--r-text)
  );
  --selectify-select-color: var(--r-text);
  --selectify-select-focus-border-color: color-mix(
    in srgb,
    var(--r-border) 50%,
    var(--r-text)
  );
  --selectify-select-disabled-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 93%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 90%, var(--r-text)) 100%
  );
  --selectify-select-arrow-color: color-mix(
    in srgb,
    var(--r-text) 70%,
    var(--r-background)
  );
  /* Derived, so it stays a shadow of the region's own ink rather than a fixed
     black that reads wrong on a dark ground. */
  --selectify-dropdown-shadow: 0 4px 14px
    color-mix(in srgb, var(--r-text) 10%, transparent);
  --selectify-option-hover-bg: linear-gradient(
    180deg,
    var(--r-background) 0%,
    color-mix(in srgb, var(--r-background) 97%, var(--r-text)) 100%
  );
  --selectify-option-active-bg: linear-gradient(
    180deg,
    color-mix(in srgb, var(--r-background) 94%, var(--r-text)) 0%,
    color-mix(in srgb, var(--r-background) 91%, var(--r-text)) 100%
  );
}

CSS;
  }

  /**
   * Whether the site owner has asked Selectify to paint its own accents.
   *
   * Mirrors Selectify's own gate, read from its source:
   * `selectify/src/Hook/SelectifyHooks.php:221` and
   * `src/Plugin/Field/FieldWidget/SelectifyWidgetBase.php:262` attach the
   * accent style sheet under exactly this condition:
   *
   * @code
   *   !empty($accent) && $accent !== 'none' && $accent_color_mode !== 'none'
   * @endcode
   *
   * Both keys matter: they are independently settable to `none`, and with
   * accent `none` but a mode set Selectify paints nothing, so APEX must not
   * defer. The front-end keys are used (this block is scoped to
   * `.apex-page`), not the `admin_*` pair. An unset mode reads as `light`,
   * matching Selectify's own `?: 'light'` fallback.
   *
   * @return bool
   *   TRUE when Selectify supplies the accent and APEX must stand down.
   */
  private function selectifyPaintsItsOwnAccents(): bool {
    $settings = $this->configFactory->get(self::SETTINGS);

    $mode = $settings->get('accent_color_mode');
    $mode = is_string($mode) && $mode !== '' ? $mode : self::DEFAULT_MODE;

    $accent = $settings->get('accent_color');
    $accent = is_string($accent) ? $accent : '';

    return $accent !== ''
      && $accent !== self::NONE
      && $mode !== self::NONE;
  }

}
