<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Widget CSS loads under an APEX theme only; the content renders under all.
 *
 * Rule 12b with its negative control: the same figure is rendered with the
 * APEX-theme answer forced to FALSE and to TRUE. Under FALSE no apex_widgets
 * library may be attached and the markup must still be there (plan D5);
 * under TRUE the library must be attached. Both renders must vary by the
 * `theme` cache context.
 *
 * The answer is stubbed: whether ThemeDetectionService recognises
 * apex_theme and its descendants is apex's own contract, tested there. What
 * this test owns is that the widget obeys the answer.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class WidgetThemeGateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
    'apex_widgets',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('user');
    FieldStorageConfig::create([
      'field_name' => 'wg_test_figure',
      'entity_type' => 'entity_test',
      'type' => 'wg_figure',
    ])->save();
    FieldConfig::create([
      'field_name' => 'wg_test_figure',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * Under a non-APEX theme: markup present, no widget library.
   */
  public function testNonApexThemeGetsMarkupWithoutAssets(): void {
    [$html, $libraries, $contexts] = $this->renderFigure(FALSE);

    $this->assertStringContainsString('apex-wg-figure__value', $html);
    $this->assertStringContainsString('21,400', $html);
    $this->assertSame([], $this->widgetLibraries($libraries));
    $this->assertContains('theme', $contexts);
  }

  /**
   * Under an APEX theme: the figure library is attached.
   */
  public function testApexThemeGetsTheLibrary(): void {
    [$html, $libraries, $contexts] = $this->renderFigure(TRUE);

    $this->assertStringContainsString('apex-wg-figure__value', $html);
    $this->assertSame(['apex_widgets/figure'], $this->widgetLibraries($libraries));
    $this->assertContains('theme', $contexts);
  }

  /**
   * Renders one figure with the APEX-theme answer forced.
   *
   * @param bool $isApex
   *   What ThemeDetectionService::isApexTheme() answers.
   *
   * @return array{string, list<string>, list<string>}
   *   The HTML, the attached libraries, and the cache contexts the widget
   *   itself declared.
   */
  private function renderFigure(bool $isApex): array {
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn($isApex);
    $this->container->set('apex.theme_detection', $detection);

    $entity = EntityTest::create([
      'wg_test_figure' => [['value' => '21,400', 'label' => 'Offices']],
    ]);
    $build = $entity->get('wg_test_figure')->view([
      'type' => 'wg_figure_default',
      'label' => 'hidden',
    ]);
    // Read before rendering: the renderer adds its required contexts
    // (renderer.config, which includes `theme`) to every root it renders,
    // so after rendering the assertion could not fail.
    $contexts = array_values($build['#cache']['contexts'] ?? []);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    return [
      $html,
      array_values($build['#attached']['library'] ?? []),
      $contexts,
    ];
  }

  /**
   * The apex_widgets libraries among attached ones.
   *
   * @param list<string> $libraries
   *   Attached library ids.
   *
   * @return list<string>
   *   Only those owned by apex_widgets.
   */
  private function widgetLibraries(array $libraries): array {
    return array_values(array_filter(
      $libraries,
      static fn (string $id): bool => str_starts_with($id, 'apex_widgets/'),
    ));
  }

}
