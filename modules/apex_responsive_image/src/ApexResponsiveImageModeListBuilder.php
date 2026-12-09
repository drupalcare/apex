<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Provides a listing of APEX Responsive Image Modes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexResponsiveImageModeListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table header row.
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Label');
    $header['id'] = $this->t('Machine name');
    $header['mappings'] = $this->t('Mappings');
    $header['fallback'] = $this->t('Fallback');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table row for this entity.
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $entity */
    $row['label'] = $entity->label() ?? '';
    $row['id'] = $entity->id();
    $row['mappings'] = count($entity->getMappings());
    $row['fallback'] = $entity->getFallbackImageStyle() ?: $this->t('None');
    return $row + parent::buildRow($entity);
  }

}
