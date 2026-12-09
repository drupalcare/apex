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
 * One entry of a list: a label, an optional destination, an optional note.
 *
 * Reuse check (rule 30), 2026-11-04: core's `link` field stores a title and
 * a URL but no note; paragraphs_bundles' link_section_bundle has title and
 * URL only (plan PLAN-new-parts-2026-11-04.md section 1, W1). One compound
 * value with several consumers (the link list, the steps list, any node
 * field) is a field type, as `wg_definition` is. The destination is stored
 * as entered by the widget: "entity:node/N", a site path or an http(s) URL.
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldType
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldType(
  id: 'wg_entry',
  label: new TranslatableMarkup('List entry'),
  description: new TranslatableMarkup('A label with an optional link, an optional note and an optional tone.'),
  default_widget: 'wg_entry_default',
  default_formatter: 'wg_entry_list',
  constraints: ['wg_entry_link' => []],
)]
final class ApexEntryItem extends FieldItemBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\TypedData\DataDefinitionInterface>
   *   The property definitions, keyed by property name.
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'label' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Label')),
      'uri' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Link')),
      'note' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Note')),
      'tone' => DataDefinition::create('string')
        ->setLabel(new TranslatableMarkup('Tone')),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * The label: FieldItemBase defaults to `value`, which this type does not
   * have (cf. ApexDefinitionItem::mainPropertyName()).
   */
  public static function mainPropertyName(): string {
    return 'label';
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
        'label' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::ENTRY_LABEL_MAX,
        ],
        'uri' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::SOURCE_URL_MAX,
        ],
        'note' => [
          'type' => 'text',
          'size' => 'big',
        ],
        'tone' => [
          'type' => 'varchar',
          'length' => ApexWidgetsDefaults::ENTRY_TONE_LENGTH,
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Empty when label, link and note are all empty. A tone alone is not a
   * value, and a link or note without a label is incomplete: the
   * wg_entry_link constraint says so.
   */
  public function isEmpty(): bool {
    foreach (['label', 'uri', 'note'] as $name) {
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
   * @return array{label: string, uri: string, note: string, tone: string}
   *   A sample value.
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return [
      'label' => 'Sample entry',
      'uri' => '/',
      'note' => 'Sample note.',
      'tone' => '',
    ];
  }

  /**
   * The stored values as plain strings; absent text is an empty string.
   *
   * @return array{label: string, uri: string, note: string, tone: string}
   *   The values, before any render-time URL check.
   */
  public function toProps(): array {
    return [
      'label' => (string) ($this->get('label')->getValue() ?? ''),
      'uri' => (string) ($this->get('uri')->getValue() ?? ''),
      'note' => (string) ($this->get('note')->getValue() ?? ''),
      'tone' => (string) ($this->get('tone')->getValue() ?? ''),
    ];
  }

}
