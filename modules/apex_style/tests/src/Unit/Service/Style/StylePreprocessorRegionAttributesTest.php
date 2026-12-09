<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit\Service\Style;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_style\Service\Style\BodyClassBuilderInterface;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\apex_style\Service\Style\StylePreprocessor;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Template\Attribute;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * A region's custom classes arrive on an Attribute object, not a string.
 *
 * Region wrapper classes use an `attributes_*` Attribute object with
 * `addClass()`, never a `classes_*` string a template concatenates by hand.
 *
 * `apex_page` stays on the string bridge: apex_studio's `page.html.twig` reads
 * `classes_apex_page` and appends its own identity class
 * (`themes/apex_studio/templates/layout/page.html.twig:102-104`). Converting
 * it would change its position relative to `style__duo_mode`'s class.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StylePreprocessor::class)]
#[Group('apex_style')]
final class StylePreprocessorRegionAttributesTest extends UnitTestCase {

  /**
   * The theme every case renders under.
   */
  private const THEME = 'apex_theme';

  /**
   * A non-apex_page region's custom classes land on its Attribute object.
   *
   * `classes_hero` must be entirely absent, not merely empty.
   */
  public function testCustomRegionClassesArriveOnTheAttributeObject(): void {
    $variables = [];
    $this->preprocessor(['hero' => 'apex-probe-class second-probe'])
      ->processPageVariables($variables);

    self::assertArrayNotHasKey('classes_hero', $variables);
    self::assertArrayHasKey('attributes_hero', $variables);
    self::assertInstanceOf(Attribute::class, $variables['attributes_hero']);
    self::assertTrue($variables['attributes_hero']->hasClass('apex-probe-class'));
    self::assertTrue($variables['attributes_hero']->hasClass('second-probe'));
  }

  /**
   * A region with no custom classes gets no attribute object at all.
   *
   * Unset means omit: an empty Attribute per region on every page is a silent
   * cost and hides whether a class was ever configured.
   */
  public function testARegionWithNoCustomClassesGetsNoAttributeObject(): void {
    $variables = [];
    $this->preprocessor(['hero' => ''])->processPageVariables($variables);

    self::assertArrayNotHasKey('classes_hero', $variables);
    self::assertArrayNotHasKey('attributes_hero', $variables);
  }

  /**
   * An existing Attribute object (from apex_a11y) keeps its other keys.
   *
   * `apex_a11y::addRegionLandmarks()` may already have set `role` and
   * `aria-label`; the writer must add `class` beside them, so a real Attribute
   * is seeded first.
   */
  public function testAnExistingAttributeObjectKeepsItsOtherAttributes(): void {
    $seeded = new Attribute();
    $seeded->setAttribute('role', 'region');
    $seeded->setAttribute('aria-label', 'Hero Section');
    $variables = ['attributes_hero' => $seeded];

    $this->preprocessor(['hero' => 'apex-probe-class'])
      ->processPageVariables($variables);

    self::assertSame($seeded, $variables['attributes_hero']);
    self::assertTrue($variables['attributes_hero']->hasClass('apex-probe-class'));
    self::assertSame('region', (string) $variables['attributes_hero']['role']);
    self::assertSame('Hero Section', (string) $variables['attributes_hero']['aria-label']);
  }

  /**
   * The apex_page region keeps the string bridge.
   *
   * `classes_apex_page` must stay a plain, sanitized string, and the region
   * loop must not create `attributes_apex_page`, which apex_studio and
   * `style__duo_mode` share.
   */
  public function testApexPageRegionKeepsTheStringBridge(): void {
    $variables = [];
    $this->preprocessor(['apex_page' => 'apex-page-probe'])
      ->processPageVariables($variables);

    self::assertSame('apex-page-probe', $variables['classes_apex_page']);
    self::assertArrayNotHasKey('attributes_apex_page', $variables);
  }

  /**
   * Builds the service with everything but the settings/region data inert.
   *
   * @param array<string, string> $regionClasses
   *   Raw (pre-sanitize) CSS classes keyed by region machine name. Any
   *   region not listed resolves to '', matching an unconfigured region.
   *
   * @return \Drupal\apex_style\Service\Style\StylePreprocessor
   *   The service under test.
   */
  private function preprocessor(array $regionClasses): StylePreprocessor {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn(self::THEME);

    $regionStyle = $this->createMock(RegionStyleInterface::class);
    $regionStyle->method('getSiteRegions')
      ->willReturn(array_keys($regionClasses) ?: ['hero']);
    $regionStyle->method('getRegionCssClasses')
      ->willReturnCallback(
        static fn (string $region): string => $regionClasses[$region] ?? '',
      );
    $regionStyle->method('getRegionAlignment')->willReturn('');
    $regionStyle->method('getRegionVerticalAlignment')->willReturn('');

    // Stand-in for CssClassValidator's contract (trim, collapse); the class
    // lists under test contain nothing the real validator would reject.
    $validator = $this->createMock(CssClassValidatorInterface::class);
    $validator->method('sanitize')
      ->willReturnCallback(static fn (string $classes): string => trim($classes));

    // Every setting resolves to NULL so the other branches take defaults.
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturn(NULL);

    // An unset centered-login key now reads as its TRUE default, so the
    // preprocessor asks for the path; a mock would answer NULL.
    $currentPath = $this->createMock(CurrentPathStack::class);
    $currentPath->method('getPath')->willReturn('/node/1');

    return new StylePreprocessor(
      $regionStyle,
      $themeDetection,
      $currentPath,
      $validator,
      $this->createMock(BodyClassBuilderInterface::class),
      $provider,
    );
  }

}
