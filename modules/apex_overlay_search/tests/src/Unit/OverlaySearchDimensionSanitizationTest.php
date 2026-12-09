<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_overlay_search\Hook\ApexOverlaySearchHooks;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Locks the render-path clamp for the overlay's three dimension settings.
 *
 * The overlay JS assigns these lengths straight onto element styles, so the
 * stored value+unit is untrusted: config can be imported or hand-edited past
 * the settings form. The emitted length must therefore stay inside the same
 * bounds the admin field enforced, measured in the unit that is actually
 * stored.
 *
 * @group apex_overlay_search
 */
#[Group('apex_overlay_search')]
final class OverlaySearchDimensionSanitizationTest extends UnitTestCase {

  /**
   * The theme used throughout.
   */
  private const THEME = 'apex_theme';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The hook applies cache metadata, which validates contexts against the
    // container.
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);
  }

  /**
   * A stored length inside the bounds is emitted unchanged.
   */
  public function testInRangeValueIsPreserved(): void {
    $settings = $this->resolveSettings([
      'overlay_search__content_max_width_value' => 1500.0,
      'overlay_search__content_max_width_unit' => 'px',
    ]);

    self::assertSame('1500px', $settings['contentMaxWidth']);
  }

  /**
   * A stored px length above the px cap is clamped to it.
   */
  public function testOverMaxPxValueIsClamped(): void {
    $settings = $this->resolveSettings([
      'overlay_search__content_max_width_value' => 3000.0,
      'overlay_search__content_max_width_unit' => 'px',
    ]);

    self::assertSame('2000px', $settings['contentMaxWidth']);
  }

  /**
   * A rem length is clamped against the rem cap, not the px one.
   *
   * 200rem is 3200px; the bound must be the one for the stored unit.
   */
  public function testRemValueIsClampedAgainstTheRemBound(): void {
    $settings = $this->resolveSettings([
      'overlay_search__content_max_width_value' => 200.0,
      'overlay_search__content_max_width_unit' => 'rem',
    ]);

    self::assertSame('125rem', $settings['contentMaxWidth']);
  }

  /**
   * A fractional rem value survives the render path intact.
   */
  public function testFractionalRemValueIsNotTruncated(): void {
    $settings = $this->resolveSettings([
      'overlay_search__content_margin_top_value' => 4.625,
      'overlay_search__content_margin_top_unit' => 'rem',
    ]);

    self::assertSame('4.625rem', $settings['contentMarginTop']);
  }

  /**
   * A unit the form cannot set falls back to the default length.
   */
  public function testDisallowedUnitFallsBackToTheDefault(): void {
    $settings = $this->resolveSettings([
      'overlay_search__content_max_height_value' => 80.0,
      'overlay_search__content_max_height_unit' => 'vh',
    ]);

    self::assertSame('500px', $settings['contentMaxHeight']);
  }

  /**
   * Unset settings fall back to the declared defaults.
   */
  public function testUnsetSettingsUseTheDeclaredDefaults(): void {
    $settings = $this->resolveSettings([]);

    self::assertSame('1100px', $settings['contentMaxWidth']);
    self::assertSame('500px', $settings['contentMaxHeight']);
    self::assertSame('74px', $settings['contentMarginTop']);
  }

  /**
   * Runs hook_preprocess_page and returns the overlay drupalSettings.
   *
   * The payload is attached from `preprocessPage()`, so the fixture supplies
   * a non-empty `overlay_search` region, the gate it runs behind.
   *
   * @param array<string, mixed> $stored
   *   Stored theme settings keyed by setting name; anything absent reads NULL,
   *   which is what an unconfigured site looks like.
   *
   * @return array<string, mixed>
   *   The apexOverlaySearch drupalSettings the hook produced.
   */
  private function resolveSettings(array $stored): array {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn(self::THEME);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $stored[$key] ?? NULL,
      );

    $hooks = new ApexOverlaySearchHooks(
      $themeDetection,
      $this->createMock(SvgSanitizerInterface::class),
      $provider,
      new CssDimensionSanitizer($this->createMock(LoggerInterface::class)),
    );
    // The typed read helpers come from a trait with its own provider slot.
    $hooks->setThemeSettingsProvider($provider);

    $variables = [
      'page' => [
        'overlay_search' => ['some_block' => ['#markup' => 'search form']],
      ],
    ];
    $hooks->preprocessPage($variables);

    return $variables['#attached']['drupalSettings']['apexOverlaySearch'];
  }

}
