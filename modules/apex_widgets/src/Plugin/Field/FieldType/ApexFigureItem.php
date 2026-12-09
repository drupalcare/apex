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
 * A figure: a value, its unit, what it counts, and where it came from.
 *
 * Reuse check (rule 30), 2026-10-07: no paragraphs_bundles bundle, VVJ
 * display or core field type stores a figure as structured data. The live
 * stat strips are icon-bundle titles and case-study metrics are `text_long`
 * (plan section 1b, #13). A field type is core's mechanism for one compound
 * value with several consumers (cf. `link`, `image`): the figure paragraph,
 * the compare paragraph, and any node field that wants one.
 *
 * The value is stored as typed ("21,400"), not as a number (plan D9).
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldType
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldType(
  id: 'wg_figure',
  label: new TranslatableMarkup('Figure'),
  description: new TranslatableMarkup('A number with its unit, a label saying what it counts, and an optional source link and date.'),
  default_widget: 'wg_figure_default',
  default_formatter: 'wg_figure_default',
  constraints: ['wg_figure_source' => []],
)]
final class ApexFigureItem extends FieldItemBase {

  /**
   * The text properties, in the order they are read aloud.
   */
  private const TEXT_PROPERTIES = [
    'prefix',
    'value',
    'unit',
    'label',
    'source_url',
    'source_date',
  ];

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\TypedData\DataDefinitionInterface>
   *   The property definitions, keyed by property name.
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'value' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Value')),
      'prefix' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Text before the value')),
      'unit' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Unit')),
      'unit_is_word' => DataDefinition::create('boolean')
        ->setLabel(new TranslatableMarkup('The unit is a word')),
      'label' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Label')),
      'source_url' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Source URL')),
      'source_date' => DataDefinition::create('datetime_iso8601')
        ->setLabel(new TranslatableMarkup('Source date')),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array{columns: array<string, array<string, mixed>>}
   *   The storage schema.
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    $varchar = static fn (int $length): array => [
      'type' => 'varchar',
      'length' => $length,
    ];
    return [
      'columns' => [
        'value' => $varchar(ApexWidgetsDefaults::FIGURE_VALUE_MAX),
        'prefix' => $varchar(ApexWidgetsDefaults::FIGURE_PREFIX_MAX),
        'unit' => $varchar(ApexWidgetsDefaults::FIGURE_UNIT_MAX),
        'unit_is_word' => [
          'type' => 'int',
          'size' => 'tiny',
        ],
        'label' => $varchar(ApexWidgetsDefaults::FIGURE_LABEL_MAX),
        'source_url' => $varchar(ApexWidgetsDefaults::SOURCE_URL_MAX),
        'source_date' => $varchar(ApexWidgetsDefaults::SOURCE_DATE_LENGTH),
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
    $max = static fn (int $length): array => ['Length' => ['max' => $length]];

    $constraints[] = $manager->create('ComplexData', [
      'value' => ['NotBlank' => []] + $max(ApexWidgetsDefaults::FIGURE_VALUE_MAX),
      'label' => ['NotBlank' => []] + $max(ApexWidgetsDefaults::FIGURE_LABEL_MAX),
      'prefix' => $max(ApexWidgetsDefaults::FIGURE_PREFIX_MAX),
      'unit' => $max(ApexWidgetsDefaults::FIGURE_UNIT_MAX),
      'source_url' => $max(ApexWidgetsDefaults::SOURCE_URL_MAX),
    ]);

    return $constraints;
  }

  /**
   * {@inheritdoc}
   *
   * Empty only when every text property is empty. A figure with a unit but
   * no value is NOT empty: it is incomplete, and validation says so instead
   * of the item being silently dropped.
   */
  public function isEmpty(): bool {
    foreach (self::TEXT_PROPERTIES as $name) {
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
   * @return array<string, mixed>
   *   A sample value.
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return [
      'value' => (string) mt_rand(1, 999),
      'prefix' => '',
      'unit' => '%',
      'unit_is_word' => FALSE,
      'label' => 'Sample figure',
      'source_url' => 'https://www.example.com/',
      'source_date' => date('Y-m-d'),
    ];
  }

  /**
   * The props the `apex_widgets:figure` component takes from this item.
   *
   * The one place an item becomes component props, so the formatter and the
   * compare paragraph cannot shape a figure differently.
   *
   * @return array{value: string, prefix: string, unit: string, unit_is_word: bool, label: string, source_url: string, source_date: string}
   *   The props; absent text is an empty string.
   */
  public function toProps(): array {
    $text = fn (string $name): string => (string) ($this->get($name)->getValue() ?? '');
    return [
      'value' => $text('value'),
      'prefix' => $text('prefix'),
      'unit' => $text('unit'),
      'unit_is_word' => (bool) $this->get('unit_is_word')->getValue(),
      'label' => $text('label'),
      'source_url' => $text('source_url'),
      'source_date' => $text('source_date'),
    ];
  }

}
