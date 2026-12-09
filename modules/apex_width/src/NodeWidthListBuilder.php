<?php

declare(strict_types=1);

namespace Drupal\apex_width;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\apex_width\Entity\NodeWidthInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a listing of the nodes that carry a custom width.
 *
 * Shows which nodes use the feature when the per-node theme-settings toggle is
 * locked. The "Clear all content widths" action above the table is the way out;
 * the per-row operation clears a single node.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class NodeWidthListBuilder extends EntityListBuilder {

  /**
   * The node storage.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface|null
   */
  private ?EntityStorageInterface $nodeStorage = NULL;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    /** @var \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager */
    $entityTypeManager = $container->get('entity_type.manager');

    $instance = new static(
      $entity_type,
      $entityTypeManager->getStorage($entity_type->id())
    );
    $instance->nodeStorage = $entityTypeManager->getStorage('node');

    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table header row.
   */
  public function buildHeader(): array {
    $header['node'] = $this->t('Node');
    $header['type'] = $this->t('Content type');
    $header['width'] = $this->t('Width');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table row for one stored node width.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof NodeWidthInterface);
    $node = $this->loadNode($entity->getNodeId());

    if ($node instanceof NodeInterface) {
      $row['node']['data'] = $node->toLink()->toRenderable();
      $row['type'] = $node->getBundleEntity()?->label() ?? $node->bundle();
    }
    else {
      // hook_node_delete() clears rows, so a miss means a direct delete.
      $row['node'] = $this->t('Missing content @nid', [
        '@nid' => $entity->getNodeId(),
      ]);
      $row['type'] = $this->t('n/a');
    }

    $row['width'] = $entity->getFormattedWidth();

    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, mixed>>
   *   The row operations.
   */
  public function getDefaultOperations(
    EntityInterface $entity,
    ?CacheableMetadata $cacheability = NULL,
  ): array {
    // Core leaves this parameter commented out in EntityListBuilder; PHP
    // allows an override to add an optional parameter, so it is declared here.
    $cacheability ??= new CacheableMetadata();
    $operations = parent::getDefaultOperations($entity, $cacheability);

    // "Delete" is accurate but alarming here: the node is untouched, only its
    // width override goes away.
    if (isset($operations['delete'])) {
      $operations['delete']['title'] = $this->t('Clear width');
    }

    return $operations;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array for the listing page.
   */
  public function render(): array {
    $build = parent::render();

    $build['clear_all'] = [
      '#type' => 'link',
      '#title' => $this->t('Clear all content widths'),
      '#url' => Url::fromRoute('apex_width.node_widths_clear_all'),
      '#attributes' => ['class' => ['button', 'button--danger']],
      '#access' => $this->getStorage()->getQuery()
        ->count()
        ->accessCheck(FALSE)
        ->execute() > 0,
      '#weight' => -10,
    ];

    $build['table']['#empty'] = $this->t('No content item currently overrides the site width.');

    return $build;
  }

  /**
   * Loads a node by ID.
   *
   * @param int $nodeId
   *   The node ID.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node, or NULL when it no longer exists.
   */
  private function loadNode(int $nodeId): ?NodeInterface {
    $node = $this->nodeStorage?->load($nodeId);

    return $node instanceof NodeInterface ? $node : NULL;
  }

}
