<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Entity;

use Drupal\apex_responsive_image\ApexResponsiveImageModeListBuilder;
use Drupal\apex_responsive_image\Form\ApexResponsiveImageModeDeleteForm;
use Drupal\apex_responsive_image\Form\ApexResponsiveImageModeForm;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the APEX Responsive Image Mode config entity.
 *
 * Stores a reusable responsive image profile that maps image styles
 * to minimum slot widths. The field formatter uses this to generate
 * srcset and sizes attributes based on region layout context.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[ConfigEntityType(
  id: 'apex_responsive_image_mode',
  label: new TranslatableMarkup('APEX Responsive Image Mode'),
  label_collection: new TranslatableMarkup('APEX Responsive Image Modes'),
  label_singular: new TranslatableMarkup('APEX responsive image mode'),
  label_plural: new TranslatableMarkup('APEX responsive image modes'),
  config_prefix: 'responsive_image_mode',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => ApexResponsiveImageModeListBuilder::class,
    'form' => [
      'add' => ApexResponsiveImageModeForm::class,
      'edit' => ApexResponsiveImageModeForm::class,
      'delete' => ApexResponsiveImageModeDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/media/apex-responsive-image-mode',
    'add-form' => '/admin/config/media/apex-responsive-image-mode/add',
    'edit-form' => '/admin/config/media/apex-responsive-image-mode/{apex_responsive_image_mode}/edit',
    'delete-form' => '/admin/config/media/apex-responsive-image-mode/{apex_responsive_image_mode}/delete',
  ],
  admin_permission: 'administer apex responsive image modes',
  label_count: [
    'singular' => '@count APEX responsive image mode',
    'plural' => '@count APEX responsive image modes',
  ],
  config_export: [
    'id',
    'uuid',
    'label',
    'mappings',
    'fallback_image_style',
  ],
)]
class ApexResponsiveImageMode extends ConfigEntityBase implements ApexResponsiveImageModeInterface {

  /**
   * The mode ID.
   *
   * @var string
   */
  protected $id;

  /**
   * The mode label.
   *
   * @var string
   */
  protected $label;

  /**
   * The image style mappings.
   *
   * @var array<array{image_style: string}>
   */
  protected $mappings = [];

  /**
   * The fallback image style machine name.
   *
   * @var string
   */
  protected $fallback_image_style = '';

  /**
   * {@inheritdoc}
   */
  public function getMappings(): array {
    // Order carries no meaning: each mapping becomes a srcset candidate with
    // its own `w` descriptor, and the HTML spec selects on the descriptor,
    // never on position.
    // @phpstan-ignore nullCoalesce.property
    return $this->mappings ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function setMappings(array $mappings): self {
    $this->mappings = $mappings;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFallbackImageStyle(): string {
    // @phpstan-ignore nullCoalesce.property
    return $this->fallback_image_style ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function setFallbackImageStyle(string $imageStyle): self {
    $this->fallback_image_style = $imageStyle;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * Depends on every image style the mode maps or falls back to, the way core
   * ResponsiveImageStyle::calculateDependencies() does. Without it the first
   * save drops the hand-written dependencies.config of the shipped modes
   * (ConfigEntityBase::calculateDependencies() keeps only `enforced`).
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();
    $styleIds = $this->getReferencedImageStyleIds();
    if ($styleIds !== []) {
      $styles = $this->entityTypeManager()->getStorage('image_style')->loadMultiple($styleIds);
      foreach ($styles as $style) {
        $this->addDependency($style->getConfigDependencyKey(), $style->getConfigDependencyName());
      }
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * Prunes instead of deleting: removing one image style drops its mapping
   * rows and clears the fallback if it was that style. Core's default would
   * delete the whole mode and then hide the image field on every display
   * that uses it.
   *
   * @param array<string, array<string, mixed>> $dependencies
   *   The dependencies being removed, keyed by dependency type (config,
   *   content, module, theme). Core passes the affected config as entity
   *   objects keyed by config name.
   */
  public function onDependencyRemoval(array $dependencies): bool {
    $changed = parent::onDependencyRemoval($dependencies);
    // ConfigManager::callOnDependencyRemoval() passes the affected config
    // dependencies as entity objects, keyed by name; read the names off them.
    $removed = [];
    foreach ($dependencies['config'] ?? [] as $dependency) {
      $removed[] = $dependency instanceof ConfigEntityInterface ? $dependency->getConfigDependencyName() : (string) $dependency;
    }
    if ($removed === []) {
      return $changed;
    }
    $kept = [];
    foreach ($this->getMappings() as $mapping) {
      $name = 'image.style.' . $mapping['image_style'];
      if (in_array($name, $removed, TRUE)) {
        $changed = TRUE;
        continue;
      }
      $kept[] = $mapping;
    }
    $this->mappings = $kept;
    if ($this->getFallbackImageStyle() !== '' && in_array('image.style.' . $this->getFallbackImageStyle(), $removed, TRUE)) {
      $this->fallback_image_style = '';
      $changed = TRUE;
    }
    return $changed;
  }

  /**
   * Lists the image style ids this mode references.
   *
   * @return list<string>
   *   Unique image style machine names.
   */
  private function getReferencedImageStyleIds(): array {
    $ids = [];
    foreach ($this->getMappings() as $mapping) {
      if (!empty($mapping['image_style'])) {
        $ids[] = (string) $mapping['image_style'];
      }
    }
    if ($this->getFallbackImageStyle() !== '') {
      $ids[] = $this->getFallbackImageStyle();
    }
    return array_values(array_unique($ids));
  }

}
