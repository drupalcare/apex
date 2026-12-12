<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\image\ImageStyleInterface;
use Drupal\media\MediaInterface;

/**
 * Reads each picture's size from the display that draws it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PictureSizes implements PictureSizesInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function forParagraph(ContentEntityInterface $paragraph): array {
    $rows = [];
    $this->collect($paragraph, $rows);
    return array_values($rows);
  }

  /**
   * Walks a paragraph and its children, adding a row per picture.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The paragraph.
   * @param array<string, array{label: string, width: int, height: int|null, count: int}> $rows
   *   The rows so far, keyed by type and size.
   */
  private function collect(ContentEntityInterface $entity, array &$rows): void {
    foreach ($entity->getFields() as $name => $items) {
      $definition = $items->getFieldDefinition();
      if ($definition->getFieldStorageDefinition()->isBaseField()) {
        continue;
      }
      $type = $definition->getType();
      if ($type === 'entity_reference_revisions') {
        foreach ($items->referencedEntities() as $child) {
          if ($child instanceof ContentEntityInterface) {
            $this->collect($child, $rows);
          }
        }
        continue;
      }
      if ($type !== 'entity_reference' || $definition->getSetting('target_type') !== 'media') {
        continue;
      }
      foreach ($items->referencedEntities() as $media) {
        if (!$media instanceof MediaInterface) {
          continue;
        }
        $size = $this->size($entity, $name, $media);
        if ($size === NULL) {
          continue;
        }
        $label = (string) ($entity->get('type')->entity?->label() ?? $entity->bundle());
        $key = $label . ':' . $size[0] . 'x' . ($size[1] ?? '');
        $rows[$key] ??= ['label' => $label, 'width' => $size[0], 'height' => $size[1], 'count' => 0];
        $rows[$key]['count']++;
      }
    }
  }

  /**
   * The largest size a picture field draws its media at.
   *
   * @return array{0: int, 1: int|null}|null
   *   Width and height, or NULL when the display gives no image style.
   */
  private function size(ContentEntityInterface $entity, string $field, MediaInterface $media): ?array {
    $displays = $this->entityTypeManager->getStorage('entity_view_display');
    $host = $displays->load($entity->getEntityTypeId() . '.' . $entity->bundle() . '.default');
    $component = $host?->getComponent($field);
    $viewMode = $component['settings']['view_mode'] ?? 'default';
    $source = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
    if (!is_string($source) || !$media->hasField($source)) {
      return NULL;
    }
    $display = $displays->load('media.' . $media->bundle() . '.' . $viewMode)
      ?? $displays->load('media.' . $media->bundle() . '.default');
    $formatter = $display?->getComponent($source);
    if ($formatter === NULL) {
      return NULL;
    }
    $image = $media->get($source)->first();
    $dimensions = [
      'width' => (int) ($image?->get('width')->getValue() ?? 0) ?: NULL,
      'height' => (int) ($image?->get('height')->getValue() ?? 0) ?: NULL,
    ];
    $best = NULL;
    foreach ($this->styles($formatter) as $style) {
      $result = $dimensions;
      $style->transformDimensions($result, '');
      if (!empty($result['width']) && ($best === NULL || $result['width'] > $best[0])) {
        $best = [(int) $result['width'], empty($result['height']) ? NULL : (int) $result['height']];
      }
    }
    return $best;
  }

  /**
   * The image styles a formatter can choose between.
   *
   * @param array<string, mixed> $formatter
   *   The display component.
   *
   * @return list<\Drupal\image\ImageStyleInterface>
   *   The styles, loaded.
   */
  private function styles(array $formatter): array {
    $settings = $formatter['settings'] ?? [];
    $ids = match ($formatter['type'] ?? '') {
      'image' => [$settings['image_style'] ?? ''],
      'responsive_image' => $this->responsiveStyleIds($settings),
      'apex_responsive_image' => $this->apexModeStyleIds($settings),
      default => [],
    };
    $ids = array_filter(array_unique($ids));
    if ($ids === []) {
      return [];
    }
    $styles = $this->entityTypeManager->getStorage('image_style')->loadMultiple($ids);
    return array_values(array_filter($styles, static fn ($style) => $style instanceof ImageStyleInterface));
  }

  /**
   * The image style ids a core responsive image style draws with.
   *
   * @param array<string, mixed> $settings
   *   The formatter settings.
   *
   * @return list<string>
   *   The ids, empty when the module or the style is absent.
   */
  private function responsiveStyleIds(array $settings): array {
    if (!$this->entityTypeManager->hasDefinition('responsive_image_style')) {
      return [];
    }
    $responsive = $this->entityTypeManager->getStorage('responsive_image_style')
      ->load($settings['responsive_image_style'] ?? '');
    return $responsive?->getImageStyleIds() ?? [];
  }

  /**
   * The image style ids an APEX responsive image mode draws with.
   *
   * @param array<string, mixed> $settings
   *   The formatter settings.
   *
   * @return list<string>
   *   The ids, empty when the module or the mode is absent.
   */
  private function apexModeStyleIds(array $settings): array {
    if (!$this->entityTypeManager->hasDefinition('apex_responsive_image_mode')) {
      return [];
    }
    $mode = $this->entityTypeManager->getStorage('apex_responsive_image_mode')
      ->load($settings['apex_responsive_image_mode'] ?? '');
    if ($mode === NULL) {
      return [];
    }
    $ids = array_column($mode->getMappings(), 'image_style');
    $ids[] = $mode->getFallbackImageStyle();
    return $ids;
  }

}
