<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A wg_figure value round-trips, and validation refuses what it must.
 *
 * Validation is the trust boundary (REST, JSON:API and migrations never see
 * the widget), so it is exercised through entity validation, not the form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class ApexFigureFieldTest extends KernelTestBase {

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
      'cardinality' => FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED,
    ])->save();
    FieldConfig::create([
      'field_name' => 'wg_test_figure',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * A complete figure saves, reloads and produces the component props.
   */
  public function testRoundTrip(): void {
    $value = [
      'value' => '21,400',
      'prefix' => '$',
      'unit' => 'countries',
      'unit_is_word' => TRUE,
      'label' => 'Offices worldwide',
      'source_url' => 'https://www.example.com/report',
      'source_date' => '2026-03-31',
    ];
    $entity = EntityTest::create(['wg_test_figure' => [$value]]);
    $this->assertSame([], $this->violations($entity));
    $entity->save();

    $loaded = EntityTest::load($entity->id());
    $this->assertNotNull($loaded);
    $item = $loaded->get('wg_test_figure')->first();
    $this->assertNotNull($item);
    $this->assertSame($value, $item->toProps());
  }

  /**
   * The wg_test_figure violations as "path: message" strings.
   *
   * @param \Drupal\entity_test\Entity\EntityTest $entity
   *   The entity to validate.
   *
   * @return list<string>
   *   One line per violation.
   */
  private function violations(EntityTest $entity): array {
    $lines = [];
    // Only the field under test: entity_test's own user_id reference is
    // invalid in a kernel with no user 1, and says nothing about wg_figure.
    foreach ($entity->validate()->getByField('wg_test_figure') as $violation) {
      $lines[] = $violation->getPropertyPath() . ': '
        . strip_tags((string) $violation->getMessage());
    }
    return $lines;
  }

  /**
   * An item with every text property empty is empty and is dropped.
   */
  public function testBlankItemIsEmpty(): void {
    $entity = EntityTest::create(['wg_test_figure' => [['unit_is_word' => TRUE]]]);
    $entity->get('wg_test_figure')->filterEmptyItems();
    $this->assertCount(0, $entity->get('wg_test_figure'));
  }

  /**
   * Each refused value produces a violation on the right property.
   *
   * @param array<string, string> $value
   *   The item value.
   * @param string $property
   *   The property the violation must name.
   */
  #[DataProvider('refusedValues')]
  public function testRefused(array $value, string $property): void {
    $entity = EntityTest::create(['wg_test_figure' => [$value]]);
    $paths = [];
    foreach ($entity->validate() as $violation) {
      $paths[] = $violation->getPropertyPath();
    }
    $this->assertContains('wg_test_figure.0.' . $property, $paths);
  }

  /**
   * Values validation must refuse, with the property each names.
   *
   * @return array<string, array{array<string, string>, string}>
   *   Item value and property.
   */
  public static function refusedValues(): array {
    $ok = ['value' => '12', 'label' => 'Things'];
    return [
      'javascript source' => [$ok + ['source_url' => 'javascript:alert(1)'], 'source_url'],
      'data source' => [$ok + ['source_url' => 'data:text/html,<b>x</b>'], 'source_url'],
      'ftp source' => [$ok + ['source_url' => 'ftp://example.com/x'], 'source_url'],
      'relative source' => [$ok + ['source_url' => '/node/1'], 'source_url'],
      'impossible date' => [$ok + ['source_date' => '2026-02-30'], 'source_date'],
      'missing value' => [['label' => 'Things', 'unit' => '%'], 'value'],
      'missing label' => [['value' => '12'], 'label'],
      'long value' => [['value' => str_repeat('9', 33), 'label' => 'x'], 'value'],
      'long unit' => [$ok + ['unit' => str_repeat('u', 17)], 'unit'],
    ];
  }

}
