<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Entity;

use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Builds the library samples that are an entity or a field rendered here.
 *
 * Every word and picture comes from the sample content service; no Paragraphs
 * Bundles style field is ever written.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class EntitySampleBuilder implements EntitySampleBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface $treeBuilder
   *   Registry pattern to unsaved sample paragraph tree.
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   The sample pictures.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Gives the paragraph view builder and the image styles.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Lists the fields of a paragraph type.
   */
  public function __construct(
    private readonly SampleTreeBuilderInterface $treeBuilder,
    private readonly SampleContentInterface $sampleContent,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function bundleSample(array $component, array $classes): array {
    $bundle = (string) ($component['bundle'] ?? '');
    $content = [];
    foreach ($this->entityFieldManager->getFieldDefinitions('paragraph', $bundle) as $name => $definition) {
      if ($definition->getFieldStorageDefinition()->isBaseField()
        || in_array($name, SampleTreeBuilderInterface::STYLE_FIELDS, TRUE)
        || $definition->getType() === 'entity_reference_revisions') {
        continue;
      }
      $content[$name] = '';
    }
    $pattern = [
      'id' => (string) $component['id'],
      'classes' => ['global' => $classes[0] ?? '', 'variant' => array_slice($classes, 1)],
      'tree' => ['bundle' => $bundle, 'content' => $content],
    ];
    $root = $this->treeBuilder->build($pattern);
    return $this->entityTypeManager->getViewBuilder('paragraph')->view($root, 'default');
  }

  /**
   * {@inheritdoc}
   */
  public function fieldSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    if (($component['field'] ?? '') !== 'image' || $variant !== NULL) {
      // An oembed sample needs a remote video URL.
      return NULL;
    }
    // sample-person-1.jpg is a 1:1 picture; image() rotates among 1:1 ones.
    $picked = NULL;
    $tries = count(array_filter($this->sampleContent->declaredImages(), static fn (array $image): bool => $image['aspect'] === '1:1'));
    for ($i = 0; $i < max(1, $tries); $i++) {
      $image = $this->sampleContent->image('1:1');
      if ($image === NULL) {
        return NULL;
      }
      $picked ??= $image;
      if (basename((string) $image['file']->getFileUri()) === 'sample-person-1.jpg') {
        $picked = $image;
        break;
      }
    }
    $styles = $this->entityTypeManager->getStorage('image_style');
    $style = $styles->load('apex_ri_card_sm') ?? $styles->load('thumbnail');
    if ($style === NULL || $picked === NULL) {
      return NULL;
    }
    $cache->addCacheableDependency($style);
    $cache->addCacheableDependency($picked['file']);
    return [
      '#theme' => 'image_style',
      '#style_name' => $style->id(),
      '#uri' => $picked['file']->getFileUri(),
      '#alt' => $picked['alt'],
      '#attributes' => ['class' => $classes],
    ];
  }

}
