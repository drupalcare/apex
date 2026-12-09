<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldType;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 * One dated milestone of a timeline: a date, what happens, and its state.
 *
 * Reuse check (rule 30), 2026-10-07 (WIDGET-CATALOGUE.md W03): the term of
 * wg_definition is a plain string, so a dated row cannot carry a machine
 * date for `<time datetime>`; there is no dated list in paragraphs_bundles,
 * the VVJ formats or core. The date is a calendar day (YYYY-MM-DD, no time,
 * no zone), the same kind as the figure's source date.
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldType
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldType(
  id: 'wg_milestone',
  label: new TranslatableMarkup('Milestone'),
  description: new TranslatableMarkup('A date, what happens on it, and an optional state (open, closed, done), shown as a timeline.'),
  default_widget: 'wg_milestone_default',
  default_formatter: 'wg_timeline',
)]
final class ApexMilestoneItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\TypedData\DataDefinitionInterface>
   *   The property definitions, keyed by property name.
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'date' => DataDefinition::create('datetime_iso8601')
        ->setLabel(new TranslatableMarkup('Date')),
      'text' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('What happens')),
      'state' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('State')),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * The date: it is what a timeline is ordered and queried by.
   */
  public static function mainPropertyName(): string {
    return 'date';
  }

  /**
   * {@inheritdoc}
   *
   * @return array{columns: array<string, array<string, mixed>>}
   *   The storage schema.
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'columns' => [
        'date' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::SOURCE_DATE_LENGTH,
        ],
        'text' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::MILESTONE_TEXT_MAX,
        ],
        'state' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::MILESTONE_STATE_LENGTH,
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return list<\Symfony\Component\Validator\Constraint>
   *   The item constraints.
   */
  public function getConstraints(): array {
    $constraints = parent::getConstraints();
    $manager = $this->getTypedDataManager()->getValidationConstraintManager();
    $constraints[] = $manager->create('ComplexData', [
      'date' => ['NotBlank' => [], 'wg_calendar_date' => []],
      'text' => [
        'NotBlank' => [],
        'Length' => ['max' => ApexWidgetsDefaults::MILESTONE_TEXT_MAX],
      ],
      'state' => [
        'Choice' => ['choices' => ApexWidgetsDefaults::MILESTONE_STATES],
      ],
    ]);
    return $constraints;
  }

  /**
   * {@inheritdoc}
   *
   * Empty only when date, text and state are all empty; anything else is
   * incomplete, and validation says so.
   */
  public function isEmpty(): bool {
    foreach (['date', 'text', 'state'] as $name) {
      $value = $this->get($name)->getValue();
      if ($value !== NULL && $value !== '') {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{date: string, text: string, state: string}
   *   A sample value.
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return [
      'date' => date('Y-m-d'),
      'text' => 'Sample milestone',
      'state' => 'open',
    ];
  }

  /**
   * The stored milestone as plain strings.
   *
   * @return array{date: string, text: string, state: string}
   *   Absent values are ''.
   */
  public function toValues(): array {
    $text = fn (string $name): string => (string) ($this->get($name)->getValue() ?? '');
    return [
      'date' => $text('date'),
      'text' => $text('text'),
      'state' => $text('state'),
    ];
  }

}
