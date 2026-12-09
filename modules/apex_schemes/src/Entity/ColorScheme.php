<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Entity;

use Drupal\apex_schemes\ColorSchemeAccessControlHandler;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\ColorSchemeListBuilder;
use Drupal\apex_schemes\Form\ColorSchemeDeleteForm;
use Drupal\apex_schemes\Form\ColorSchemeEditForm;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the Color Scheme entity.
 *
 * All four surfaces (collection, add, edit, delete) are declared here.
 * config_translation builds a mapper for any config entity declaring an
 * `edit-form` link template, so the link template and its route must ship in
 * the same module. apex_ai_gateway augments the form via
 * hook_form_BASE_FORM_ID_alter() and owns no route on this entity.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[ConfigEntityType(
  id: 'color_scheme',
  label: new TranslatableMarkup('Color Scheme'),
  label_collection: new TranslatableMarkup('Color Schemes'),
  label_singular: new TranslatableMarkup('color scheme'),
  label_plural: new TranslatableMarkup('color schemes'),
  config_prefix: 'scheme',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
    'status' => 'status',
    'weight' => 'weight',
  ],
  handlers: [
    'access' => ColorSchemeAccessControlHandler::class,
    'list_builder' => ColorSchemeListBuilder::class,
    'form' => [
      'add' => ColorSchemeEditForm::class,
      'edit' => ColorSchemeEditForm::class,
      'delete' => ColorSchemeDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/apex/color-schemes',
    'add-form' => '/admin/config/apex/color-schemes/add',
    'edit-form' => '/admin/config/apex/color-schemes/{color_scheme}/edit',
    'delete-form' => '/admin/config/apex/color-schemes/{color_scheme}/delete',
  ],
  admin_permission: 'administer color schemes',
  label_count: [
    'singular' => '@count color scheme',
    'plural' => '@count color schemes',
  ],
  config_export: [
    'id',
    'uuid',
    'label',
    'description',
    'status',
    'weight',
    'created',
    'changed',
    'regions',
    'generation_method',
    'ai_provider',
    'harmony_type',
    'engine_palette',
    'scheme_mode',
    'ground_set',
  ],
)]
class ColorScheme extends ConfigEntityBase implements ColorSchemeInterface {

  /**
   * The scheme ID.
   *
   * @var string
   */
  protected $id;

  /**
   * The scheme UUID.
   *
   * @var string
   */
  protected $uuid;

  /**
   * The scheme label.
   *
   * @var string
   */
  protected $label;

  /**
   * The scheme description.
   *
   * @var string
   */
  protected $description = '';

  /**
   * The scheme status.
   *
   * @var bool
   */
  protected $status = TRUE;

  /**
   * The scheme weight.
   *
   * @var int
   */
  protected $weight = 0;

  /**
   * The created timestamp.
   *
   * @var int
   */
  protected $created;

  /**
   * The changed timestamp.
   *
   * @var int
   */
  protected $changed;

  /**
   * The region colors.
   *
   * @var array<int|string, mixed>
   */
  protected $regions = [];

  /**
   * How the five colors were arrived at: 'scheme_engine' or 'ai'.
   *
   * @var string
   */
  protected $generation_method = 'scheme_engine';

  /**
   * The AI provider if AI-generated.
   *
   * @var string|null
   */
  protected $ai_provider = NULL;

  /**
   * The color harmony type if JavaScript-generated.
   *
   * @var string|null
   */
  protected $harmony_type = NULL;

  /**
   * V3 scheme engine palette: 5 hex values keyed by role.
   *
   * Keys: primary, secondary, accent, ink_light, ink_dark.
   * Empty array when scheme_engine is not used.
   *
   * Typed `mixed` because config entity properties are hydrated straight
   * from stored YAML, which a hand-edit or import can shape freely; the
   * schema (apex_schemes.schema.yml:187) does not enforce it on read.
   * getEnginePalette() is the trust boundary and sanitizes.
   *
   * @var mixed
   */
  protected $engine_palette = [];

  /**
   * Page mode: light, dark, or mixed.
   *
   * Shared by all generation methods.
   *
   * @var string
   */
  protected $scheme_mode = 'mixed';

  /**
   * How much hue the 32 grounds carry: neutral, tinted or random.
   *
   * Defaults to neutral; see GroundSet::DEFAULT.
   *
   * @var string
   */
  protected $ground_set = 'neutral';

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $values
   *   The entity's stored values.
   * @param string $entity_type
   *   The entity type ID.
   */
  public function __construct(array $values, $entity_type) {
    parent::__construct($values, $entity_type);

    if (empty($this->created)) {
      // Config entities are built by storage, so no constructor injection.
        // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
      $this->created = \Drupal::time()->getRequestTime();
    }

    if (empty($this->changed)) {
      // Config entities are built by storage, so no constructor injection.
        // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
      $this->changed = \Drupal::time()->getRequestTime();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): ?string {
    // @phpstan-ignore nullCoalesce.property
    return $this->description ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setDescription(string $description): ColorSchemeInterface {
    $this->description = $description;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWeight(): int {
    // @phpstan-ignore nullCoalesce.property
    return (int) ($this->weight ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function setWeight(int $weight): ColorSchemeInterface {
    $this->weight = $weight;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime(): int {
    // @phpstan-ignore nullCoalesce.property
    return (int) ($this->created ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function getChangedTime(): int {
    // @phpstan-ignore nullCoalesce.property
    return (int) ($this->changed ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function setChangedTime(int $timestamp): ColorSchemeInterface {
    $this->changed = $timestamp;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, mixed>
   *   An associative array of region IDs to color arrays.
   */
  public function getRegions(): array {
    // @phpstan-ignore nullCoalesce.property
    return $this->regions ?? [];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<int|string, mixed> $regions
   *   An associative array of region IDs to color arrays.
   */
  public function setRegions(array $regions): ColorSchemeInterface {
    $this->regions = $regions;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>|null
   *   The color array for the region, or NULL if not set.
   */
  public function getRegionColors(string $regionId): ?array {
    if (!isset($this->regions[$regionId])) {
      return NULL;
    }
    return $this->regions[$regionId];
  }

  /**
   * {@inheritdoc}
   *
   * @param string $regionId
   *   The region machine name.
   * @param array<string, string> $colors
   *   The color array with 15 CSS variable values.
   */
  public function setRegionColors(
    string $regionId,
    array $colors,
  ): ColorSchemeInterface {
    $this->regions[$regionId] = $colors;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getColorValue(
    string $regionId,
    string $colorKey,
  ): ?string {
    if (!isset($this->regions[$regionId][$colorKey])) {
      return NULL;
    }
    return $this->regions[$regionId][$colorKey];
  }

  /**
   * {@inheritdoc}
   */
  public function setColorValue(
    string $regionId,
    string $colorKey,
    string $value,
  ): ColorSchemeInterface {
    if (!isset($this->regions[$regionId])) {
      $this->regions[$regionId] = [];
    }
    $this->regions[$regionId][$colorKey] = $value;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function hasColors(): bool {
    if (empty($this->regions)) {
      return FALSE;
    }

    foreach ($this->regions as $regionColors) {
      if (!is_array($regionColors)) {
        continue;
      }
      foreach ($regionColors as $value) {
        if (!empty($value)) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssFileUri(): string {
    $id = $this->id();
    if (empty($id)) {
      return '';
    }

    // Mode and ground set are in the name, as for predefined schemes. No
    // fingerprint: a custom scheme is regenerated on every save, so the name
    // is not a cache key. Finding a scheme's files therefore means matching
    // the prefix (CustomSchemeCssGenerator does).
    return sprintf(
      'public://apex/custom-%s--%s--%s.css',
      $id,
      SchemeMode::coerce($this->scheme_mode)->value,
      $this->getGroundSet()->value,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getGenerationMethod(): string {
    // @phpstan-ignore nullCoalesce.property
    return $this->generation_method ?? 'scheme_engine';
  }

  /**
   * {@inheritdoc}
   */
  public function setGenerationMethod(
    string $method,
  ): ColorSchemeInterface {
    $this->generation_method = $method;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getAiProvider(): ?string {
    return $this->ai_provider;
  }

  /**
   * {@inheritdoc}
   */
  public function setAiProvider(
    ?string $provider,
  ): ColorSchemeInterface {
    $this->ai_provider = $provider;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getHarmonyType(): ?string {
    return $this->harmony_type;
  }

  /**
   * {@inheritdoc}
   */
  public function setHarmonyType(?string $type): ColorSchemeInterface {
    $this->harmony_type = $type;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getEnginePalette(): array {
    $palette = $this->engine_palette ?? [];
    if (!is_array($palette)) {
      return [];
    }
    $clean = [];
    foreach ($palette as $key => $value) {
      if (is_string($key) && is_string($value)) {
        $clean[$key] = $value;
      }
    }
    return $clean;
  }

  /**
   * {@inheritdoc}
   */
  public function setEnginePalette(array $palette): ColorSchemeInterface {
    $this->engine_palette = $palette;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemeMode(): string {
    return SchemeMode::coerce($this->scheme_mode)->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setSchemeMode(string $mode): ColorSchemeInterface {
    $this->scheme_mode = $mode;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getGroundSet(): GroundSet {
    // @phpstan-ignore nullCoalesce.property
    return GroundSet::coerce($this->ground_set ?? NULL);
  }

  /**
   * {@inheritdoc}
   */
  public function setGroundSet(GroundSet $set): ColorSchemeInterface {
    $this->ground_set = $set->value;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave($storage): void {
    parent::preSave($storage);
    // Config entities are built by storage, so no constructor injection.
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $this->changed = \Drupal::time()->getRequestTime();
  }

}
