<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\apex_width\Entity\NodeWidthInterface;
use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\node\NodeInterface;

/**
 * Calculates the final width based on priority hierarchy.
 *
 * This service determines which width setting to apply based on the
 * priority order: node > bundle > site.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class WidthCalculator implements WidthCalculatorInterface {

  /**
   * How many node-width entities to load and delete per chunk.
   */
  private const DELETE_CHUNK_SIZE = 50;

  /**
   * Constructs a WidthCalculator object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Core's theme settings reader, the owner of runtime setting values.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function calculateWidth(string $themeName, ?NodeInterface $node = NULL): array {
    // Start with site width as default.
    $result = $this->getSiteWidth($themeName);
    $result['source'] = 'site';

    // Check bundle width if we have a node.
    if ($node instanceof NodeInterface) {
      $bundleWidth = $this->getBundleWidth($node->bundle(), $themeName);
      if ($bundleWidth !== NULL) {
        $result = $bundleWidth;
        $result['source'] = 'bundle';
      }

      // Check node-specific width (highest priority).
      $nodeWidth = $this->getNodeWidth((int) $node->id(), $themeName);
      if ($nodeWidth !== NULL) {
        $result = $nodeWidth;
        $result['source'] = 'node';
      }
    }

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteWidth(string $themeName): array {
    $value = (float) ($this->setting('width__global_value', $themeName) ?? self::DEFAULT_WIDTH_VALUE);
    $unit = (string) ($this->setting('width__global_unit', $themeName) ?? self::DEFAULT_WIDTH_UNIT);

    return $this->validateAndReturn($value, $unit);
  }

  /**
   * {@inheritdoc}
   */
  public function getBundleWidth(string $bundle, string $themeName): ?array {
    // Check if bundle widths are enabled.
    if (!$this->setting('width__per_type_on', $themeName)) {
      return NULL;
    }

    // Stored only in apex_type_width; no entity or a 0 means "inherit global".
    $entity = $this->loadTypeWidth($bundle);
    if (!$entity instanceof TypeWidthInterface) {
      return NULL;
    }

    $value = $entity->getWidthValue();
    if (abs($value) < 1.0E-9) {
      return NULL;
    }

    return $this->validateAndReturn($value, $entity->getWidthUnit());
  }

  /**
   * Loads the per-bundle width config entity for a bundle, if any.
   *
   * @param string $bundle
   *   The content-type machine name (the entity ID).
   *
   * @return \Drupal\apex_width\Entity\TypeWidthInterface|null
   *   The config entity, or NULL when none is stored for this bundle.
   */
  private function loadTypeWidth(string $bundle): ?TypeWidthInterface {
    try {
      $entity = $this->entityTypeManager
        ->getStorage('apex_type_width')
        ->load($bundle);
    }
    catch (\Exception) {
      return NULL;
    }

    return $entity instanceof TypeWidthInterface ? $entity : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function saveBundleWidth(string $bundle, float $value, string $unit): void {
    $storage = $this->entityTypeManager->getStorage('apex_type_width');

    // Clamp to non-negative and validate the unit (mirrors the entity setter,
    // which the create() path below bypasses).
    $value = max(0.0, $value);
    if (!in_array($unit, self::VALID_UNITS, TRUE)) {
      $unit = self::DEFAULT_WIDTH_UNIT;
    }

    /** @var \Drupal\apex_width\Entity\TypeWidthInterface|null $entity */
    $entity = $storage->load($bundle);
    if ($entity instanceof TypeWidthInterface) {
      $entity->setWidthValue($value);
      $entity->setWidthUnit($unit);
    }
    else {
      /** @var \Drupal\apex_width\Entity\TypeWidthInterface $entity */
      $entity = $storage->create([
        'id' => $bundle,
        'value' => $value,
        'unit' => $unit,
      ]);
    }

    $entity->save();
  }

  /**
   * {@inheritdoc}
   */
  public function deleteBundleWidth(string $bundle): void {
    $entity = $this->loadTypeWidth($bundle);
    if ($entity instanceof TypeWidthInterface) {
      $entity->delete();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAllBundleWidths(): int {
    try {
      $storage = $this->entityTypeManager->getStorage('apex_type_width');
      $entities = $storage->loadMultiple();
    }
    catch (\Exception) {
      return 0;
    }

    if ($entities === []) {
      return 0;
    }

    $storage->delete($entities);

    return count($entities);
  }

  /**
   * {@inheritdoc}
   */
  public function getNodeWidth(int $nodeId, string $themeName): ?array {
    // Check if node widths are enabled.
    if (!$this->setting('width__per_node_on', $themeName)) {
      return NULL;
    }

    try {
      $storage = $this->entityTypeManager->getStorage('apex_node_width');
      $entities = $storage->loadByProperties(['node_id' => $nodeId]);

      if (empty($entities)) {
        return NULL;
      }

      $entity = reset($entities);
      if (!$entity instanceof NodeWidthInterface) {
        return NULL;
      }

      return [
        'value' => $entity->getWidthValue(),
        'unit' => $entity->getWidthUnit(),
      ];
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function saveNodeWidth(int $nodeId, float $value, string $unit): void {
    $storage = $this->entityTypeManager->getStorage('apex_node_width');
    $entities = $storage->loadByProperties(['node_id' => $nodeId]);

    // Validate inputs (non-negative; bounds enforced in UI per unit).
    $value = max(0.0, $value);
    if (!in_array($unit, self::VALID_UNITS, TRUE)) {
      $unit = self::DEFAULT_WIDTH_UNIT;
    }

    if (!empty($entities)) {
      // Update existing.
      /** @var \Drupal\apex_width\Entity\NodeWidthInterface $entity */
      $entity = reset($entities);
      $entity->setWidthValue($value);
      $entity->setWidthUnit($unit);
    }
    else {
      // Create new.
      $entity = $storage->create([
        'node_id' => $nodeId,
        'width_value' => $value,
        'width_unit' => $unit,
      ]);
    }

    $entity->save();
  }

  /**
   * {@inheritdoc}
   */
  public function deleteNodeWidth(int $nodeId): void {
    $storage = $this->entityTypeManager->getStorage('apex_node_width');
    $entities = $storage->loadByProperties(['node_id' => $nodeId]);

    if (!empty($entities)) {
      $storage->delete($entities);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function countNodeWidths(): int {
    try {
      $count = $this->entityTypeManager
        ->getStorage('apex_node_width')
        ->getQuery()
        ->count()
        ->accessCheck(FALSE)
        ->execute();
    }
    catch (\Exception) {
      return 0;
    }

    return (int) $count;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAllNodeWidths(): int {
    try {
      $storage = $this->entityTypeManager->getStorage('apex_node_width');
      // Sorted so the chunked deletion below walks the rows deterministically.
      $ids = $storage->getQuery()->sort('id')->accessCheck(FALSE)->execute();
    }
    catch (\Exception) {
      return 0;
    }

    if ($ids === []) {
      return 0;
    }

    // Chunked: one row per node is unbounded.
    foreach (array_chunk($ids, self::DELETE_CHUNK_SIZE) as $chunk) {
      $storage->delete($storage->loadMultiple($chunk));
    }

    return count($ids);
  }

  /**
   * Reads one theme setting through core's provider.
   *
   * @param string $key
   *   The setting name.
   * @param string $themeName
   *   The theme the caller names (see the interface).
   *
   * @return mixed
   *   The stored value, or NULL when the theme never saved it.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

  /**
   * Validates and returns width data.
   *
   * @param float $value
   *   The width value (supports decimals like 1.5rem).
   * @param string $unit
   *   The width unit.
   *
   * @return array{value: float, unit: string}
   *   Validated width data with 'value' and 'unit' keys.
   */
  private function validateAndReturn(float $value, string $unit): array {
    if (!in_array($unit, self::VALID_UNITS, TRUE)) {
      $unit = self::DEFAULT_WIDTH_UNIT;
    }

    // 0 = no max-width for site width; negative values are not meaningful.
    if ($value < 0) {
      $value = 0.0;
    }

    return [
      'value' => $value,
      'unit' => $unit,
    ];
  }

}
