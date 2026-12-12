<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The definition field validates both halves and emits one list.
 *
 * The field type is reusable outside the spec paragraph (plan D3), so its
 * own formatter is exercised on a plain entity, under both APEX-theme
 * answers.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class ApexDefinitionFieldTest extends KernelTestBase {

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
      'field_name' => 'wg_test_rows',
      'entity_type' => 'entity_test',
      'type' => 'wg_definition',
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => 'wg_test_rows',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * The main property is the term, so a query naming no column works.
   */
  public function testMainPropertyIsTheTerm(): void {
    EntityTest::create([
      'wg_test_rows' => [
        ['term' => 'Founded', 'description' => '1998'],
      ],
    ])->save();
    EntityTest::create([
      'wg_test_rows' => [
        ['term' => 'Offices', 'description' => '14'],
      ],
    ])->save();

    $ids = $this->container->get('entity_type.manager')
      ->getStorage('entity_test')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('wg_test_rows', 'Founded')
      ->execute();
    $this->assertCount(1, $ids);
  }

  /**
   * A term without a description, and the reverse, are refused.
   */
  public function testBothHalvesAreRequired(): void {
    $entity = EntityTest::create([
      'wg_test_rows' => [
        ['term' => 'Founded'],
        ['description' => 'Orphan'],
        ['term' => 'Offices', 'description' => '14'],
      ],
    ]);
    $paths = [];
    foreach ($entity->validate()->getByField('wg_test_rows') as $violation) {
      $paths[] = $violation->getPropertyPath();
    }
    sort($paths);
    $this->assertSame(
      ['wg_test_rows.0.description', 'wg_test_rows.1.term'],
      $paths,
    );
  }

  /**
   * Under a non-APEX theme: one list, no widget CSS.
   */
  public function testFormatterWithoutApexTheme(): void {
    [$html, $libraries] = $this->renderRows(FALSE);
    $this->assertSame(1, substr_count($html, '<dl'));
    $this->assertSame(2, substr_count($html, '<dt'));
    $this->assertNotContains('apex_widgets/definition-list', $libraries);
  }

  /**
   * Under an APEX theme: one list, and the widget CSS.
   */
  public function testFormatterWithApexTheme(): void {
    [$html, $libraries] = $this->renderRows(TRUE);
    $this->assertSame(1, substr_count($html, '<dl'));
    $this->assertContains('apex_widgets/definition-list', $libraries);
  }

  /**
   * Renders two rows through the formatter with the theme answer forced.
   *
   * @param bool $isApex
   *   What ThemeDetectionService::isApexTheme() answers.
   *
   * @return array{string, list<string>}
   *   The HTML and the attached libraries.
   */
  private function renderRows(bool $isApex): array {
    $detection = $this->createMock(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn($isApex);
    $this->container->set('apex.theme_detection', $detection);

    $entity = EntityTest::create([
      'wg_test_rows' => [
        ['term' => 'Founded', 'description' => '1998'],
        ['term' => 'Offices', 'description' => '14'],
      ],
    ]);
    $build = $entity->get('wg_test_rows')->view([
      'type' => 'wg_definition_list',
      'label' => 'hidden',
    ]);
    $this->assertContains('theme', $build['#cache']['contexts'] ?? []);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    return [$html, array_values($build['#attached']['library'] ?? [])];
  }

}
