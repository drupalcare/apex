<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A dangerous source URL saved WITHOUT validation never reaches an href.
 *
 * Drupal does not validate on save(): a config sync, a migration without
 * `validate: true`, `drush php` or the apex_author YAML sync all store what
 * they are given. The save-time constraint is therefore not the last line;
 * FigurePropsBuilder re-checks at render, for the figure formatter and for
 * the compare paragraph alike (review M1, 2026-10-07).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class UnvalidatedSourceUrlTest extends KernelTestBase {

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
   * The stored, never-validated source.
   */
  private const EVIL = 'javascript:alert(1)';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'field', 'paragraphs', 'apex_widgets']);
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();
  }

  /**
   * The figure formatter renders the figure with no link.
   */
  public function testFigureFormatterDropsTheLink(): void {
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
    $entity = EntityTest::create([
      'wg_test_figure' => [[
        'value' => '12',
        'label' => 'Offices',
        'source_url' => self::EVIL,
      ],
      ],
    ]);
    // Deliberately NOT validated.
    $entity->save();

    $build = EntityTest::load($entity->id())->get('wg_test_figure')->view([
      'type' => 'wg_figure_default',
      'label' => 'hidden',
    ]);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('Offices', $html);
    $this->assertStringNotContainsString('javascript:', $html);
    $this->assertStringNotContainsString('href=', $html);
  }

  /**
   * A real date is shown formatted; an impossible one is not shown at all.
   */
  public function testSourceDateIsFormattedOrDropped(): void {
    $html = $this->renderFigures([
      ['value' => '1', 'label' => 'Real', 'source_date' => '2026-03-31'],
      ['value' => '2', 'label' => 'Impossible', 'source_date' => '2026-02-30'],
    ]);

    // wg_date is 'j F Y'; the ISO value stays in the attribute.
    $this->assertStringContainsString('<time class="apex-wg-figure__date" datetime="2026-03-31">31 March 2026</time>', $html);
    $this->assertStringNotContainsString('2026-02-30', $html);
  }

  /**
   * Renders unvalidated figures through the figure formatter.
   *
   * @param list<array<string, string>> $figures
   *   Item values, saved without validation.
   *
   * @return string
   *   The HTML.
   */
  private function renderFigures(array $figures): string {
    FieldStorageConfig::create([
      'field_name' => 'wg_test_dates',
      'entity_type' => 'entity_test',
      'type' => 'wg_figure',
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'wg_test_dates',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
    $entity = EntityTest::create(['wg_test_dates' => $figures]);
    $entity->save();
    $build = EntityTest::load($entity->id())->get('wg_test_dates')->view([
      'type' => 'wg_figure_default',
      'label' => 'hidden',
    ]);
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

  /**
   * The compare paragraph renders both values with no link.
   */
  public function testCompareParagraphDropsTheLink(): void {
    $paragraph = Paragraph::create([
      'type' => 'wg_compare_bundle',
      'wg_content_compare_label' => 'Speed',
      'wg_content_compare_before' => [['value' => '4', 'label' => 'Before', 'source_url' => self::EVIL]],
      'wg_content_compare_after' => [['value' => '1', 'label' => 'After', 'source_url' => self::EVIL]],
    ]);
    // Deliberately NOT validated.
    $paragraph->save();

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('Before', $html);
    $this->assertStringNotContainsString('javascript:', $html);
    $this->assertStringNotContainsString('href=', $html);
  }

}
