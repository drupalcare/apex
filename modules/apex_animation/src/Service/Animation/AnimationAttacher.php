<?php

declare(strict_types=1);

namespace Drupal\apex_animation\Service\Animation;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\AdminContext;

/**
 * Attaches animation libraries with smart deduplication.
 *
 * Handles attaching animation libraries based on theme settings, preventing
 * duplicate library attachments when the same gradient is used for multiple
 * purposes (e.g., site name and page title using the same gradient animation).
 *
 * @package Drupal\apex_animation\Service\Animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AnimationAttacher implements AnimationAttacherInterface {

  /**
   * Constructs an AnimationAttacher service.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Routing\AdminContext $adminContext
   *   The admin context service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface $siteBreakpoint
   *   The canonical owner of the site's responsive breakpoint.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly AdminContext $adminContext,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SiteBreakpointServiceInterface $siteBreakpoint,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attachAnimations(array &$attachments): void {
    $this->attachGradients($attachments);

    // Region-border and region-hover libraries are attached by
    // ApexAnimationHooks::pageAttachments(), which also injects their CSS.
    if ($this->hasPageLoadAnimation()) {
      $attachments['#attached']['library'][] = 'apex_animation/page-load';
    }

    // Attach view transitions if enabled.
    if ($this->hasViewTransitions()) {
      $attachments['#attached']['library'][] = 'apex_animation/view-transitions';
    }

    // Attach scroll opacity animation if enabled (non-admin only).
    if ($this->hasScrollOpacityAnimation() && !$this->isAdminRoute()) {
      $attachments['#attached']['library'][] = 'apex_animation/scroll-opacity';

      $fadeInMs = (int) (
        $this->getThemeSetting('animation__scroll_opacity_fade_in_value')
        ?? ApexAnimationDefaults::SCROLL_OPACITY_FADE_IN
      );
      $fadeOutMs = (int) (
        $this->getThemeSetting('animation__scroll_opacity_fade_out_value')
        ?? ApexAnimationDefaults::SCROLL_OPACITY_FADE_OUT
      );
      $zonePercent = (int) (
        $this->getThemeSetting('animation__scroll_opacity_zone_value')
        ?? ApexAnimationDefaults::SCROLL_OPACITY_ZONE
      );

      // mobileBreakpoint is passed to the JS from the service that owns it,
      // not looked up in the browser.
      $settings =& $attachments['#attached']['drupalSettings']['apex_theme']['fullOpacity'];
      if (!isset($settings)) {
        $settings = [
          'animationHeightRatio' => $zonePercent / 100,
          'fadeInDuration' => ($fadeInMs / 1000) . 's',
          'fadeOutDuration' => ($fadeOutMs / 1000) . 's',
          'mobileBreakpoint' => $this->siteBreakpoint->getBreakpointPx(),
          'throttleDelay' => 16,
          'debounceDelay' => 250,
          'useIntersectionObserver' => TRUE,
        ];
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getSelectedGradients(): array {
    $gradients = [];

    // Check site name animation.
    $siteNameAnimation = $this->getThemeSetting(self::SETTING_SITE_NAME_ANIMATION);
    if (!empty($siteNameAnimation)) {
      $gradient = $this->extractGradientName($siteNameAnimation, 'animate-site-');
      if ($gradient !== NULL) {
        $gradients[$gradient] = TRUE;
      }
    }

    // Check page title animation.
    $pageTitleAnimation = $this->getThemeSetting(self::SETTING_PAGE_TITLE_ANIMATION);
    if (!empty($pageTitleAnimation)) {
      $gradient = $this->extractGradientName($pageTitleAnimation, 'animate-title-');
      if ($gradient !== NULL) {
        $gradients[$gradient] = TRUE;
      }
    }

    return array_keys($gradients);
  }

  /**
   * {@inheritdoc}
   */
  public function hasRegionBorderAnimation(): bool {
    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $key = self::SETTING_REGION_PREFIX . $region . self::SETTING_REGION_BORDER_SUFFIX;
      if ($this->getThemeSetting($key)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function hasRegionHoverAnimation(): bool {
    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $key = self::SETTING_REGION_PREFIX . $region . self::SETTING_REGION_HOVER_SUFFIX;
      if ($this->getThemeSetting($key)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Attaches gradient libraries.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array.
   */
  private function attachGradients(array &$attachments): void {
    $gradients = $this->getSelectedGradients();

    foreach ($gradients as $gradient) {
      $attachments['#attached']['library'][] = 'apex_animation/gradient-' . $gradient;
    }
  }

  /**
   * Extracts the gradient name from an animation class.
   *
   * @param string $animationClass
   *   The animation class (e.g., "animate-site-aurora-wave").
   * @param string $prefix
   *   The prefix to remove (e.g., "animate-site-" or "animate-title-").
   *
   * @return string|null
   *   The gradient name (e.g., "aurora-wave") or NULL if not found.
   */
  private function extractGradientName(string $animationClass, string $prefix): ?string {
    if (!str_starts_with($animationClass, $prefix)) {
      return NULL;
    }
    $slug = substr($animationClass, strlen($prefix));

    // The slug names a library and a body class, so only the roster's own
    // slugs pass: a stored value is config, not a trusted literal.
    return in_array($slug, AnimationOptionsProviderInterface::ANIMATION_TYPES, TRUE)
      ? $slug
      : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getAnimationClasses(): array {
    $classes = [];
    $settings = [
      [self::SETTING_SITE_NAME_ANIMATION, 'animate-site-'],
      [self::SETTING_PAGE_TITLE_ANIMATION, 'animate-title-'],
    ];
    foreach ($settings as [$setting, $prefix]) {
      $value = $this->getThemeSetting($setting);
      if (is_string($value) && $this->extractGradientName($value, $prefix) !== NULL) {
        $classes[] = $value;
      }
    }

    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  public function hasPageLoadAnimation(): bool {
    return (bool) $this->getThemeSetting(self::SETTING_PAGE_LOAD);
  }

  /**
   * {@inheritdoc}
   */
  public function hasScrollOpacityAnimation(): bool {
    return (bool) $this->getThemeSetting(self::SETTING_SCROLL_OPACITY);
  }

  /**
   * {@inheritdoc}
   */
  public function hasViewTransitions(): bool {
    return (bool) $this->getThemeSetting(self::SETTING_VIEW_TRANSITIONS);
  }

  /**
   * Checks if current route is an admin route.
   *
   * @return bool
   *   TRUE if on admin route.
   */
  private function isAdminRoute(): bool {
    return $this->adminContext->isAdminRoute();
  }

  /**
   * Gets a theme setting value.
   *
   * @param string $key
   *   The setting key.
   *
   * @return mixed
   *   The setting value.
   */
  private function getThemeSetting(string $key): mixed {
    $themeName = $this->themeDetection->getActiveThemeName();
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
