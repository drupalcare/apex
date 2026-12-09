<?php

declare(strict_types=1);

namespace Drupal\apex_width\Entity;

use Drupal\apex_width\NodeWidthListBuilder;
use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the Node Width entity.
 *
 * Stores custom width settings for individual nodes, allowing per-node
 * width overrides that take precedence over bundle and site-wide settings.
 *
 * Unlike the apex_type_width config entity, this is editor-entered content
 * (one row per node, absent from a config export). The per-node
 * theme-settings toggle therefore locks while rows exist, and clearing them
 * is an explicit, confirmed action on this entity's collection route.
 *
 * @package Drupal\apex_width\Entity
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
#[ContentEntityType(
  id: 'apex_node_width',
  label: new TranslatableMarkup('Node Width'),
  label_collection: new TranslatableMarkup('Node Widths'),
  label_singular: new TranslatableMarkup('content width'),
  label_plural: new TranslatableMarkup('content widths'),
  handlers: [
    'storage' => SqlContentEntityStorage::class,
    'list_builder' => NodeWidthListBuilder::class,
    'form' => [
      'delete' => ContentEntityDeleteForm::class,
    ],
  ],
  base_table: 'apex_node_width',
  admin_permission: 'administer themes',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  links: [
    'collection' => '/admin/appearance/apex/node-widths',
    'delete-form' => '/admin/appearance/apex/node-widths/{apex_node_width}/delete',
  ],
)]
final class NodeWidth extends ContentEntityBase implements NodeWidthInterface {

  /**
   * Default width unit.
   */
  private const DEFAULT_UNIT = 'rem';

  /**
   * Default width value.
   */
  private const DEFAULT_VALUE = 100;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['node_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Node ID'))
      ->setDescription(t('The ID of the content this width applies to.'))
      ->setRequired(TRUE)
      ->setSetting('unsigned', TRUE);

    $fields['width_value'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('Width Value'))
      ->setDescription(t('The numeric width value (supports decimals like 1.5rem).'))
      ->setRequired(TRUE)
      ->setSetting('precision', 10)
      ->setSetting('scale', 2)
      ->setDefaultValue(self::DEFAULT_VALUE);

    $fields['width_unit'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Width Unit'))
      ->setDescription(t('The width unit (px or rem).'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 3)
      ->setDefaultValue(self::DEFAULT_UNIT);

    return $fields;
  }

  /**
   * {@inheritdoc}
   *
   * The entity type has no label key, so without this the delete-confirm
   * question would read "Are you sure you want to delete the node width ?".
   */
  public function label(): string {
    return (string) new TranslatableMarkup('width @width for content @nid', [
      '@width' => $this->getFormattedWidth(),
      '@nid' => $this->getNodeId(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getNodeId(): int {
    return (int) $this->get('node_id')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setNodeId(int $node_id): self {
    $this->set('node_id', $node_id);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthValue(): float {
    return (float) ($this->get('width_value')->value
      ?? self::DEFAULT_VALUE);
  }

  /**
   * {@inheritdoc}
   */
  public function setWidthValue(float $value): self {
    $this->set('width_value', $value);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthUnit(): string {
    return $this->get('width_unit')->value
      ?? self::DEFAULT_UNIT;
  }

  /**
   * {@inheritdoc}
   */
  public function setWidthUnit(string $unit): self {
    $validUnits = ['px', 'rem'];
    if (!in_array($unit, $validUnits, TRUE)) {
      $unit = self::DEFAULT_UNIT;
    }
    $this->set('width_unit', $unit);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormattedWidth(): string {
    return $this->getWidthValue() . $this->getWidthUnit();
  }

}
