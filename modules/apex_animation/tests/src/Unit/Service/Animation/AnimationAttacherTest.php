<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit\Service\Animation;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\Service\Animation\AnimationAttacher;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\AdminContext;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the animation attacher's library selection and settings math.
 *
 * Pins the gradient-name extraction + dedup, the scroll-opacity
 * drupalSettings conversion (ms -> s, percent -> ratio), the admin-route
 * gate, and the region-animation decision helpers.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AnimationAttacher::class)]
#[Group('apex_animation')]
final class AnimationAttacherTest extends UnitTestCase {

  /**
   * GetSelectedGradients strips the class prefixes for site name + title.
   */
  public function testGetSelectedGradientsExtractsNames(): void {
    $attacher = $this->attacher([
      'animation__site_name' => 'animate-site-aurora-wave',
      'animation__title' => 'animate-title-cosmic-drift',
    ]);

    $this->assertSame(
      ['aurora-wave', 'cosmic-drift'],
      $attacher->getSelectedGradients(),
    );
  }

  /**
   * The same gradient on both slots is de-duplicated to one entry.
   */
  public function testGetSelectedGradientsDeduplicates(): void {
    $attacher = $this->attacher([
      'animation__site_name' => 'animate-site-solar-flare',
      'animation__title' => 'animate-title-solar-flare',
    ]);

    $this->assertSame(['solar-flare'], $attacher->getSelectedGradients());
  }

  /**
   * Values without the expected prefix contribute no gradient.
   */
  public function testGetSelectedGradientsIgnoresWrongPrefix(): void {
    $attacher = $this->attacher([
      'animation__site_name' => 'not-a-gradient',
      'animation__title' => '',
    ]);

    $this->assertSame([], $attacher->getSelectedGradients());
  }

  /**
   * A slug outside the gradient roster names no library and no class.
   *
   * A stored value is config, not a literal: before 2026-09-27 any string
   * after the prefix became a body class and an `apex_animation/gradient-*`
   * library name (DEFECTS.md apex_animation, "no allowlist").
   */
  public function testASlugOutsideTheRosterIsDropped(): void {
    $attacher = $this->attacher([
      'animation__site_name' => 'animate-site-not-a-real-gradient',
      'animation__title' => 'animate-title-cosmic-drift',
    ]);

    $this->assertSame(['cosmic-drift'], $attacher->getSelectedGradients());
    $this->assertSame(
      ['animate-title-cosmic-drift'],
      $attacher->getAnimationClasses(),
    );
  }

  /**
   * AttachAnimations queues the gradient library for the selected animation.
   */
  public function testAttachAnimationsAttachesGradientLibrary(): void {
    $attacher = $this->attacher([
      'animation__site_name' => 'animate-site-phoenix-rise',
    ]);

    $attachments = [];
    $attacher->attachAnimations($attachments);

    $this->assertSame(
      ['apex_animation/gradient-phoenix-rise'],
      $attachments['#attached']['library'],
    );
  }

  /**
   * Scroll-opacity converts ms->s and percent->ratio into drupalSettings.
   */
  public function testAttachScrollOpacitySettings(): void {
    $attacher = $this->attacher([
      'animation__scroll_opacity_on' => TRUE,
      'animation__scroll_opacity_fade_in_value' => 2000,
      'animation__scroll_opacity_fade_out_value' => 400,
      'animation__scroll_opacity_zone_value' => 20,
    ]);

    $attachments = [];
    $attacher->attachAnimations($attachments);

    $this->assertContains(
      'apex_animation/scroll-opacity',
      $attachments['#attached']['library'],
    );
    $this->assertSame(
      [
        'animationHeightRatio' => 0.2,
        'fadeInDuration' => '2s',
        'fadeOutDuration' => '0.4s',
        'mobileBreakpoint' => 992,
        'throttleDelay' => 16,
        'debounceDelay' => 250,
        'useIntersectionObserver' => TRUE,
      ],
      $attachments['#attached']['drupalSettings']['apex_theme']['fullOpacity'],
    );
  }

  /**
   * Scroll-opacity is suppressed on admin routes.
   */
  public function testScrollOpacitySkippedOnAdminRoute(): void {
    $attacher = $this->attacher(
      ['animation__scroll_opacity_on' => TRUE],
      isAdmin: TRUE,
    );

    $attachments = [];
    $attacher->attachAnimations($attachments);

    $this->assertArrayNotHasKey('#attached', $attachments);
  }

  /**
   * HasRegionBorderAnimation is TRUE when any animated region has it on.
   */
  public function testHasRegionBorderAnimation(): void {
    $this->assertTrue(
      $this->attacher(['animation__region_footer_border_on' => TRUE])
        ->hasRegionBorderAnimation(),
    );
    $this->assertFalse($this->attacher([])->hasRegionBorderAnimation());
  }

  /**
   * HasRegionHoverAnimation is TRUE when any animated region has it on.
   */
  public function testHasRegionHoverAnimation(): void {
    $this->assertTrue(
      $this->attacher(['animation__region_top_hover_on' => TRUE])
        ->hasRegionHoverAnimation(),
    );
    $this->assertFalse($this->attacher([])->hasRegionHoverAnimation());
  }

  /**
   * The site's breakpoint reaches the JS instead of being guessed there.
   *
   * NEW-2: the JS read `Drupal.apex.getBreakpointNumber('mn')`, a namespace
   * that exists but carries only the slide helpers — the real helper is
   * `Drupal.apexMenu`'s, in a module a scroll animation must not depend on. The
   * guard was an `if`, not a throw, so the `catch` never fired, nothing was
   * logged, and a hardcoded 577 was used on every device on every site.
   * Asserted with a non-default number so a hardcoded 992 could not pass it
   * either.
   */
  public function testTheSiteBreakpointIsPassedToTheScrollAnimation(): void {
    $attachments = [];
    $this->attacher(
      ['animation__scroll_opacity_on' => TRUE],
      FALSE,
      1180,
    )->attachAnimations($attachments);

    $this->assertSame(
      1180,
      $attachments['#attached']['drupalSettings']['apex_theme']['fullOpacity']['mobileBreakpoint'],
    );
  }

  /**
   * Builds an AnimationAttacher over a settings map and admin flag.
   *
   * @param array<string, mixed> $map
   *   Theme-setting key => value pairs; missing keys resolve to NULL.
   * @param bool $isAdmin
   *   Whether the current route is an admin route.
   * @param int $breakpointPx
   *   The site's responsive breakpoint, as the owning service reports it.
   *
   * @return \Drupal\apex_animation\Service\Animation\AnimationAttacher
   *   The service under test.
   */
  private function attacher(array $map, bool $isAdmin = FALSE, int $breakpointPx = 992): AnimationAttacher {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $adminContext = $this->createMock(AdminContext::class);
    $adminContext->method('isAdminRoute')->willReturn($isAdmin);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => $map[$key] ?? NULL,
    );

    $siteBreakpoint = $this->createMock(SiteBreakpointServiceInterface::class);
    $siteBreakpoint->method('getBreakpointPx')->willReturn($breakpointPx);

    return new AnimationAttacher(
      $themeDetection,
      $adminContext,
      $settings,
      $siteBreakpoint,
    );
  }

}
