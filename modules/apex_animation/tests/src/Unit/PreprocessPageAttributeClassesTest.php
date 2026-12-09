<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\CssKeywordSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\Hook\ApexAnimationHooks;
use Drupal\apex_animation\Service\Animation\AnimationAttacherInterface;
use Drupal\apex_animation\Service\Animation\AnimationLibraryBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Template\Attribute;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * B7-A: animation classes go on the region's Attribute object, not a string.
 *
 * `ApexAnimationHooks::preprocessPage()` used to write a space-joined string
 * to `$variables["animation_classes_{$region}_container"]`, which the three
 * theme partials (`_top-container`, `_bottom-container`,
 * `_footer-container`) then mixed into a Twig-built class array. CLAUDE.md
 * rule 18 requires programmatic classes to land on an Attribute object via
 * `addClass()` instead — the pattern `ApexA11yHooks::addRegionLandmarks()`
 * already uses on the same `attributes_{region}_container` variables.
 *
 * This test proves two things a green PHPCS/PHPStan run cannot: (1) the hook
 * now writes onto `attributes_{region}_container` as a real `Attribute`
 * instance carrying exactly the enabled classes, per region, independently;
 * and (2) the legacy string variable is gone entirely, so nothing can regress
 * back to the old channel by accident.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
final class PreprocessPageAttributeClassesTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Builds the hook with every non-exercised dependency as a bare mock.
   *
   * @param array<string, bool> $settings
   *   Theme-settings keys to answer TRUE for; every other key answers NULL.
   *
   * @return \Drupal\apex_animation\Hook\ApexAnimationHooks
   *   The hook, ready to call preprocessPage() on.
   */
  private function hook(array $settings): ApexAnimationHooks {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn (string $key, string $theme) => $settings[$key] ?? NULL,
    );

    return new ApexAnimationHooks(
      $this->createMock(AnimationAttacherInterface::class),
      $this->createMock(AnimationLibraryBuilderInterface::class),
      $themeDetection,
      $this->createMock(ApexInlineCssInjectorInterface::class),
      $provider,
      $this->createMock(CssColorSanitizerInterface::class),
      $this->createMock(CssKeywordSanitizerInterface::class),
    );
  }

  /**
   * Each region's classes land on its OWN Attribute object, independently.
   */
  public function testEachRegionGetsItsOwnClassesOnItsOwnAttributeObject(): void {
    $variables = [];
    $this->hook([
      'animation__region_top_border_on' => TRUE,
      'animation__region_top_hover_on' => TRUE,
      'animation__region_bottom_hover_on' => TRUE,
    ])->preprocessPage($variables);

    $this->assertInstanceOf(Attribute::class, $variables['attributes_top_container']);
    $topClasses = (string) $variables['attributes_top_container'];
    $this->assertStringContainsString('apex-animation-border--active', $topClasses);
    $this->assertStringContainsString('apex-animation-hover--active', $topClasses);

    $this->assertInstanceOf(Attribute::class, $variables['attributes_bottom_container']);
    $bottomClasses = (string) $variables['attributes_bottom_container'];
    $this->assertStringContainsString('apex-animation-hover--active', $bottomClasses);
    $this->assertStringNotContainsString('apex-animation-border--active', $bottomClasses);

    // Footer had no toggles enabled: no Attribute object was created for it.
    $this->assertArrayNotHasKey('attributes_footer_container', $variables);

    // The legacy string channel must not exist at all any more.
    $this->assertArrayNotHasKey('animation_classes_top_container', $variables);
    $this->assertArrayNotHasKey('animation_classes_bottom_container', $variables);
    $this->assertArrayNotHasKey('animation_classes_footer_container', $variables);
  }

  /**
   * Merging onto an existing Attribute object (apex_a11y ran first) is safe.
   */
  public function testMergesOntoAnExistingAttributeObjectFromAnotherModule(): void {
    $variables = [
      'attributes_top_container' => (new Attribute())->setAttribute('role', 'region'),
    ];
    $this->hook([
      'animation__region_top_border_on' => TRUE,
    ])->preprocessPage($variables);

    $attribute = $variables['attributes_top_container'];
    $this->assertInstanceOf(Attribute::class, $attribute);
    $this->assertSame('region', $attribute['role']->value());
    $this->assertStringContainsString('apex-animation-border--active', (string) $attribute);
  }

  /**
   * The three container partials consume the Attribute object.
   *
   * Not the retired class-string variable. A Unit test cannot render
   * Twig, so this reads the partial source
   * directly — the same technique `SidebarOffCanvasContainerDriftTest` and
   * `MessageColorThemeDefaultsDriftTest` use to pin a theme file's contract
   * from a module's test tree. It fails if either half regresses: the
   * legacy variable name reappears, or the attributes_{region}_container
   * merge that carries the hook's classes into the rendered tag disappears.
   *
   * @param string $partial
   *   Partial filename below `themes/apex_theme/partials/`.
   * @param string $region
   *   The region key the partial renders.
   */
  #[DataProvider('regionPartials')]
  public function testPartialConsumesAttributeObjectNotClassString(string $partial, string $region): void {
    $path = self::requireMonorepoRoot() . '/themes/apex_theme/partials/' . $partial;
    $this->assertFileExists($path);
    $twig = (string) file_get_contents($path);

    $this->assertStringNotContainsString(
      "animation_classes_{$region}_container",
      $twig,
      "{$partial} still references the retired animation_classes_{$region}_container string variable.",
    );

    $this->assertStringContainsString(
      "attributes_{$region}_container.addClass({$region}_outer_classes)",
      $twig,
      "{$partial} no longer merges attributes_{$region}_container onto the container tag, so the hook's classes would never render.",
    );
  }

  /**
   * Provides the three region partials and their region key.
   *
   * @return array<string, array{string, string}>
   *   Each row is [partial filename, region key].
   */
  public static function regionPartials(): array {
    return [
      'top' => ['_top-container.html.twig', 'top'],
      'bottom' => ['_bottom-container.html.twig', 'bottom'],
      'footer' => ['_footer-container.html.twig', 'footer'],
    ];
  }

}
