<?php

declare(strict_types=1);

namespace Drupal\apex_width\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the Type Width config entity.
 *
 * Stores a custom width for a single content-type bundle, keyed by the
 * bundle machine name (the entity ID). Per-bundle widths take precedence
 * over the site-wide width and are overridden by per-node widths.
 *
 * A headless config entity: no admin UI or routes; the theme-settings form
 * manages it. It provides the config schema that dynamic theme-setting keys
 * cannot.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[ConfigEntityType(
  id: 'apex_type_width',
  label: new TranslatableMarkup('Type Width'),
  label_collection: new TranslatableMarkup('Type Widths'),
  label_singular: new TranslatableMarkup('type width'),
  label_plural: new TranslatableMarkup('type widths'),
  config_prefix: 'type_width',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  label_count: [
    'singular' => '@count type width',
    'plural' => '@count type widths',
  ],
  config_export: [
    'id',
    'uuid',
    'value',
    'unit',
  ],
)]
final class TypeWidth extends ConfigEntityBase implements TypeWidthInterface {

  /**
   * Default width unit.
   */
  private const DEFAULT_UNIT = 'rem';

  /**
   * Default width value.
   */
  private const DEFAULT_VALUE = 100.0;

  /**
   * The bundle machine name (entity ID).
   *
   * @var string
   */
  protected $id;

  /**
   * The numeric width value.
   *
   * @var float
   */
  protected $value = self::DEFAULT_VALUE;

  /**
   * The width unit ('px' or 'rem').
   *
   * @var string
   */
  protected $unit = self::DEFAULT_UNIT;

  /**
   * {@inheritdoc}
   */
  public function getWidthValue(): float {
    // @phpstan-ignore nullCoalesce.property
    return (float) ($this->value ?? self::DEFAULT_VALUE);
  }

  /**
   * {@inheritdoc}
   */
  public function setWidthValue(float $value): self {
    $this->value = $value;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWidthUnit(): string {
    // @phpstan-ignore nullCoalesce.property
    return $this->unit ?? self::DEFAULT_UNIT;
  }

  /**
   * {@inheritdoc}
   *
   * The id is a node bundle, so the width depends on that node type: deleting
   * the type deletes its width instead of leaving an orphan (core cascade in
   * ConfigEntityBase::preDelete()).
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();
    $nodeType = $this->entityTypeManager()->getStorage('node_type')->load((string) $this->id());
    if ($nodeType !== NULL) {
      $this->addDependency($nodeType->getConfigDependencyKey(), $nodeType->getConfigDependencyName());
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setWidthUnit(string $unit): self {
    $validUnits = ['px', 'rem'];
    if (!in_array($unit, $validUnits, TRUE)) {
      $unit = self::DEFAULT_UNIT;
    }
    $this->unit = $unit;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormattedWidth(): string {
    return $this->getWidthValue() . $this->getWidthUnit();
  }

}
