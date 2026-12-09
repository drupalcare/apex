<?php

declare(strict_types=1);

namespace Drupal\apex_back_to_top\Service\BackToTop;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Decides back-to-top visibility and builds config for template/CSS.
 *
 * Config keys and CSS variable names are aligned per project naming:
 * back_to_top__* settings map to --apex-back-to-top-* in injected CSS.
 *
 * @package Drupal\apex_back_to_top\Service\BackToTop
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class BackToTopDecisionService implements BackToTopDecisionServiceInterface {

  /**
   * Constructs the service.
   *
   * Bounds live on `BackToTopDefaults::BOUNDS`, not in this class.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Theme detection service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   Current user.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The canonical CSS color value sanitizer.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDecision(): array {
    if (!$this->themeDetection->isApexTheme()) {
      return ['show' => FALSE, 'config' => []];
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $settings = $this->configFactory->get($themeName . '.settings');

    // Module enabled = feature on; apex_theme is front-only, so no admin-route
    // check.
    $disableAuthenticated = (bool) $settings->get('back_to_top__disable_authenticated_on');
    if ($disableAuthenticated && $this->currentUser->isAuthenticated()) {
      return ['show' => FALSE, 'config' => []];
    }

    // A stored 0 means "use the default", not "the floor" — pinned by test.
    $scrollThresholdRaw = (int) $settings->get('back_to_top__scroll_threshold_value');
    $scrollThreshold = BackToTopDefaults::clamp(
      'back_to_top__scroll_threshold_value',
      $scrollThresholdRaw > 0 ? $scrollThresholdRaw : BackToTopDefaults::SCROLL_THRESHOLD,
    );
    $scrollDurationRaw = (int) $settings->get('back_to_top__scroll_duration_value');
    $scrollDuration = BackToTopDefaults::clamp(
      'back_to_top__scroll_duration_value',
      $scrollDurationRaw > 0 ? $scrollDurationRaw : BackToTopDefaults::SCROLL_DURATION,
    );

    $config = [
      'progress_on' => $this->storedBool($settings->get('back_to_top__progress_on'), BackToTopDefaults::PROGRESS_ON),
      'scroll_threshold_value' => $scrollThreshold,
      'scroll_duration_value' => $scrollDuration,
      'position' => $this->sanitizeKeyword('back_to_top__position', $settings->get('back_to_top__position'), BackToTopDefaults::POSITION),
      'shape' => $this->sanitizeKeyword('back_to_top__shape', $settings->get('back_to_top__shape'), BackToTopDefaults::SHAPE),
      'style' => $this->sanitizeKeyword('back_to_top__style', $settings->get('back_to_top__style'), BackToTopDefaults::STYLE),
      'icon' => $this->sanitizeKeyword('back_to_top__icon', $settings->get('back_to_top__icon'), BackToTopDefaults::ICON),
      'hide_below_width_value' => max(0, (int) $settings->get('back_to_top__hide_below_width_value')),
      // The eleven custom-property values resolve to NULL when unset, and
      // the caller then omits the declaration so apex_theme's default applies
      // (see ::bounded() and ::sanitizeHex()). Numbers clamp via BOUNDS.
      'margin_vertical_value' => $this->bounded('back_to_top__margin_vertical_value', $settings->get('back_to_top__margin_vertical_value')),
      'margin_horizontal_value' => $this->bounded('back_to_top__margin_horizontal_value', $settings->get('back_to_top__margin_horizontal_value')),
      'button_size_value' => $this->bounded('back_to_top__button_size_value', $settings->get('back_to_top__button_size_value')),
      'border_size_value' => $this->bounded('back_to_top__border_size_value', $settings->get('back_to_top__border_size_value')),
      'icon_size_value' => $this->bounded('back_to_top__icon_size_value', $settings->get('back_to_top__icon_size_value')),
      'progress_size_value' => $this->bounded('back_to_top__progress_size_value', $settings->get('back_to_top__progress_size_value')),
      'background_color' => $this->sanitizeHex($settings->get('back_to_top__background_color')),
      'border_color' => $this->sanitizeHex($settings->get('back_to_top__border_color')),
      'icon_color' => $this->sanitizeHex($settings->get('back_to_top__icon_color')),
      'progress_color' => $this->sanitizeHex($settings->get('back_to_top__progress_color')),
      'hover_color' => $this->sanitizeHex($settings->get('back_to_top__hover_color')),
    ];

    return ['show' => TRUE, 'config' => $config];
  }

  /**
   * Reads a stored boolean, falling back to the owner's default when unset.
   *
   * An absent key is NULL, as in a sub-theme whose settings do not carry it.
   * A plain `(bool) NULL` would read that as OFF whatever the default says.
   *
   * @param mixed $value
   *   The raw stored value.
   * @param bool $default
   *   The canonical default from BackToTopDefaults.
   *
   * @return bool
   *   The stored value, or the default when the key is not stored.
   */
  private function storedBool(mixed $value, bool $default): bool {
    return $value === NULL ? $default : (bool) $value;
  }

  /**
   * Clamps a stored value to its bounds, or returns NULL when it is unset.
   *
   * NULL means "omit the declaration", so apex_theme's own default in
   * `@layer apex.tokens` applies rather than a second copy here.
   *
   * Unset is NULL (key absent, as in a sub-theme with no preset) or `''`
   * (a cleared form field). A stored `0` is a choice and is emitted.
   *
   * @param string $key
   *   The config key, used to look up its bounds on BackToTopDefaults.
   * @param mixed $value
   *   The raw stored value.
   *
   * @return int|null
   *   The clamped value, or NULL when nothing is stored.
   */
  private function bounded(string $key, mixed $value): ?int {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    return BackToTopDefaults::clamp($key, (int) $value);
  }

  /**
   * Normalizes a keyword setting to a member of its vocabulary.
   *
   * The vocabulary lives on `BackToTopDefaults::VOCABULARIES`, which the
   * schema, SDC `enum` and form `#options` are pinned to.
   *
   * Trust boundary: config reaches `<theme>.settings` without the form (an
   * import, drush, a recipe) and the value becomes a CSS class in
   * `button.twig`, so an unrecognized keyword becomes the default and never
   * reaches the markup.
   *
   * @param string $key
   *   A config key present in BackToTopDefaults::VOCABULARIES.
   * @param mixed $value
   *   The raw stored value.
   * @param string $default
   *   The canonical default for this key.
   *
   * @return string
   *   A member of the key's vocabulary.
   */
  private function sanitizeKeyword(string $key, mixed $value, string $default): string {
    $allowed = BackToTopDefaults::VOCABULARIES[$key];
    return in_array($value, $allowed, TRUE) ? $value : $default;
  }

  /**
   * Validates a color setting, or returns NULL when there is nothing to write.
   *
   * Delegates to the canonical CssColorSanitizer; a bare hex missing its '#'
   * is normalized first.
   *
   * Both "unset" and "rejected" return NULL and the caller omits the
   * declaration, so a CSS-injection payload produces no declaration at all.
   * The theme's declaration is the fallback, pinned to these constants by
   * `BackToTopThemeDefaultsDriftTest`.
   *
   * `''` counts as unset because the shared color validator and the config
   * schema both allow an empty color field.
   *
   * @param string|null $v
   *   The raw color value from theme settings.
   *
   * @return string|null
   *   A safe color value, or NULL when nothing should be written.
   */
  private function sanitizeHex(?string $v): ?string {
    if ($v === NULL || $v === '') {
      return NULL;
    }
    $candidate = str_starts_with($v, '#') ? $v : '#' . $v;
    return $this->cssColorSanitizer->sanitize($candidate);
  }

}
