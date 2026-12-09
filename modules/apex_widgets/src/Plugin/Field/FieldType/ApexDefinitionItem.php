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
 * One term and its description: a row of a definition list.
 *
 * Reuse check (rule 30), 2026-10-07: no `<dl>` in paragraphs_bundles or the
 * VVJ formats; the only APEX `<dl>` outside admin and the test kit is a
 * vertical-only credits block (SuiteCapabilityDriftTest.php:61). Core can
 * carry a `<dl>` only as hand-typed Source Editing HTML, with no structure,
 * which was rejected (plan section 1a, #22). The description is plain text
 * (plan assumption A3).
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldType
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldType(
  id: 'wg_definition',
  label: new TranslatableMarkup('Definition'),
  description: new TranslatableMarkup('A term and its plain-text description, shown as a definition list.'),
  default_widget: 'wg_definition_default',
  default_formatter: 'wg_definition_list',
)]
final class ApexDefinitionItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\TypedData\DataDefinitionInterface>
   *   The property definitions, keyed by property name.
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'term' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Term')),
      'description' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Description')),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * The term: FieldItemBase defaults to `value`, which this type does not
   * have, and core uses the main property for Views click-sorting and for
   * entity queries that name no column (cf. LinkItem returning `uri`).
   */
  public static function mainPropertyName(): string {
    return 'term';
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
        'term' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::DEFINITION_TERM_MAX,
        ],
        'description' => [
          'type' => 'text',
          'size' => 'big',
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
      'term' => [
        'NotBlank' => [],
        'Length' => ['max' => ApexWidgetsDefaults::DEFINITION_TERM_MAX],
      ],
      'description' => ['NotBlank' => []],
    ]);
    return $constraints;
  }

  /**
   * {@inheritdoc}
   *
   * Empty only when both halves are empty; a term without a description is
   * incomplete, and validation says so.
   */
  public function isEmpty(): bool {
    foreach (['term', 'description'] as $name) {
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
   * @return array{term: string, description: string}
   *   A sample value.
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return [
      'term' => 'Sample term',
      'description' => 'Sample description.',
    ];
  }

  /**
   * The row the `apex_widgets:definition-list` component takes.
   *
   * @return array{term: string, description: string}
   *   The props; absent text is an empty string.
   */
  public function toProps(): array {
    return [
      'term' => (string) ($this->get('term')->getValue() ?? ''),
      'description' => (string) ($this->get('description')->getValue() ?? ''),
    ];
  }

}
