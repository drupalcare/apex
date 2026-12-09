<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Service\Width;

use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\apex_width\Service\Width\WidthFormBuilder;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The node-form "Default: @default" text names the width that applies.
 *
 * DEFECTS.md B6-C, W3-A19. `WidthFormBuilder::buildWidthFields()` used to
 * show the SITE width in the "Override width for this node" checkbox
 * description unconditionally, even on a content type with its own
 * configured bundle width — so the description told the editor the wrong
 * fallback. The fix reads the bundle width for the node's own bundle
 * (node > bundle > site, `WidthCalculatorInterface::calculateWidth()`) and
 * shows that when one is configured, falling back to the site width only
 * when it is not.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(WidthFormBuilder::class)]
#[Group('apex_width')]
final class WidthFormBuilderTest extends UnitTestCase {

  /**
   * With no bundle width configured, the description shows the site width.
   */
  public function testDescriptionShowsSiteWidthWithNoBundleOverride(): void {
    $description = $this->buildAndGetDescription(
      siteWidth: ['value' => 1400.0, 'unit' => 'px'],
      bundleWidth: NULL,
    );

    $this->assertStringContainsString('1400px', $description);
  }

  /**
   * A configured bundle width beats the site width in the description.
   *
   * This is the red-proof case: reverting the fix (reading $siteWidth
   * unconditionally) makes this assertion fail, because the description
   * would show "1400px" instead of "720rem".
   */
  public function testDescriptionShowsBundleWidthWhenConfigured(): void {
    $description = $this->buildAndGetDescription(
      siteWidth: ['value' => 1400.0, 'unit' => 'px'],
      bundleWidth: ['value' => 720.0, 'unit' => 'rem'],
    );

    $this->assertStringContainsString('720rem', $description);
    $this->assertStringNotContainsString('1400px', $description);
  }

  /**
   * With no default theme configured, no field is built and nothing is read.
   *
   * The front-end theme names whose width the form shows; without one there
   * is no width to show, so the form is left alone rather than reading the
   * settings of an empty theme name.
   */
  public function testNoDefaultThemeBuildsNothing(): void {
    $systemTheme = $this->createMock(ImmutableConfig::class);
    $systemTheme->method('get')->with('default')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('system.theme')->willReturn($systemTheme);

    $widthCalculator = $this->createMock(WidthCalculatorInterface::class);
    $widthCalculator->expects($this->never())->method('getSiteWidth');
    $widthCalculator->expects($this->never())->method('getBundleWidth');
    $themeSettingsProvider = $this->createMock(ThemeSettingsProvider::class);
    $themeSettingsProvider->expects($this->never())->method('getSetting');

    $builder = new WidthFormBuilder(
      $this->createMock(ThemeDetectionServiceInterface::class),
      $widthCalculator,
      $configFactory,
      $this->getStringTranslationStub(),
      $themeSettingsProvider,
      $this->createMock(DimensionFieldBuilderInterface::class),
    );

    $form = ['advanced' => []];
    $builder->buildWidthFields($form, $this->createMock(FormStateInterface::class));

    $this->assertSame(['advanced' => []], $form);
    $this->assertFalse($builder->isPerNodeWidthEnabled());
  }

  /**
   * Builds the service and returns the built checkbox description.
   *
   * @param array{value: float, unit: string} $siteWidth
   *   What WidthCalculatorInterface::getSiteWidth() returns.
   * @param array{value: float, unit: string}|null $bundleWidth
   *   What WidthCalculatorInterface::getBundleWidth() returns for the
   *   node's bundle.
   *
   * @return string
   *   The 'apex_node_width_enabled' checkbox's '#description'.
   */
  private function buildAndGetDescription(array $siteWidth, ?array $bundleWidth): string {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexBasedTheme')->willReturn(TRUE);

    $widthCalculator = $this->createMock(WidthCalculatorInterface::class);
    $widthCalculator->method('getSiteWidth')->with('apex_theme')->willReturn($siteWidth);
    $widthCalculator->method('getBundleWidth')->with('article', 'apex_theme')->willReturn($bundleWidth);
    $widthCalculator->method('getNodeWidth')->willReturn(NULL);

    $systemTheme = $this->createMock(ImmutableConfig::class);
    $systemTheme->method('get')->with('default')->willReturn('apex_theme');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->with('system.theme')->willReturn($systemTheme);

    $themeSettingsProvider = $this->createMock(ThemeSettingsProvider::class);
    $themeSettingsProvider->method('getSetting')
      ->with('width__per_node_on', 'apex_theme')
      ->willReturn(TRUE);

    $dimensionFieldBuilder = $this->createMock(DimensionFieldBuilderInterface::class);
    $dimensionFieldBuilder->method('build')->willReturn([]);

    $builder = new WidthFormBuilder(
      $themeDetection,
      $widthCalculator,
      $configFactory,
      $this->getStringTranslationStub(),
      $themeSettingsProvider,
      $dimensionFieldBuilder,
    );

    $node = $this->createMock(NodeInterface::class);
    $node->method('bundle')->willReturn('article');
    $node->method('id')->willReturn(5);

    $formObject = $this->createMock(EntityFormInterface::class);
    $formObject->method('getEntity')->willReturn($node);

    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getFormObject')->willReturn($formObject);

    $form = ['advanced' => []];
    $builder->buildWidthFields($form, $formState);

    $description = $form['apex_node_width']['apex_node_width_enabled']['#description'] ?? NULL;
    $this->assertIsString($description, 'The override checkbox was not built.');

    return $description;
  }

}
