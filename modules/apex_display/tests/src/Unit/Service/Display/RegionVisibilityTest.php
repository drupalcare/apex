<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Unit\Service\Display;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_display\Service\Display\RegionVisibility;
use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that region-visibility settings resolve to the regions to hide.
 */
#[CoversClass(RegionVisibility::class)]
#[Group('apex_display')]
final class RegionVisibilityTest extends UnitTestCase {

  /**
   * Stubbed theme settings keyed by setting name.
   *
   * @var array<string, mixed>
   */
  private array $settings = [];

  /**
   * The service under test.
   */
  private RegionVisibilityInterface $service;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $regions = $this->createMock(RegionsProviderInterface::class);
    $regions->method('getRegionsByGroup')->willReturnMap([
      ['top', ['top_first', 'top_second', 'top_third']],
      ['bottom', ['bottom_first', 'bottom_second', 'bottom_third']],
      ['footer', ['footer_first', 'footer_second', 'footer_third']],
    ]);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      fn(string $name): mixed => $this->settings[$name] ?? NULL,
    );

    $this->service = new RegionVisibility(
      $this->createMock(TranslationInterface::class),
      $themeDetection,
      $regions,
      $settings,
    );
  }

  /**
   * With every setting at its default, no region is hidden.
   */
  public function testNothingHiddenByDefault(): void {
    $this->assertSame([], $this->service->getHiddenRegions(FALSE));
    $this->assertSame([], $this->service->getHiddenRegions(TRUE));
  }

  /**
   * A "home only" group is hidden on inner pages, shown on the front page.
   */
  public function testGroupHiddenExceptHome(): void {
    $this->settings['display__top_visibility']
      = RegionVisibilityInterface::VISIBLE_HOME_ONLY;

    $this->assertSame(
      ['top_first', 'top_second', 'top_third'],
      $this->service->getHiddenRegions(FALSE),
    );
    $this->assertSame([], $this->service->getHiddenRegions(TRUE));
  }

  /**
   * The hero setting maps to the hero region.
   */
  public function testWelcomeSettingHidesHero(): void {
    $this->settings['display__hero_visibility']
      = RegionVisibilityInterface::VISIBLE_EXCEPT_HOME;

    // Except-home hides it on the front page.
    $this->assertSame(['hero'], $this->service->getHiddenRegions(TRUE));
    $this->assertSame([], $this->service->getHiddenRegions(FALSE));
  }

  /**
   * Several settings combine into one flat, ordered hidden-region list.
   */
  public function testMultipleGroupsHidden(): void {
    $this->settings = [
      'display__top_visibility'
        => RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      'display__footer_visibility'
        => RegionVisibilityInterface::VISIBLE_HOME_ONLY,
      'display__highlight_visibility'
        => RegionVisibilityInterface::VISIBLE_HOME_ONLY,
    ];

    $this->assertSame(
      [
        'top_first',
        'top_second',
        'top_third',
        'footer_first',
        'footer_second',
        'footer_third',
        'highlight',
      ],
      $this->service->getHiddenRegions(FALSE),
    );
  }

}
