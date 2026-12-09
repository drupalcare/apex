<?php

declare(strict_types=1);

namespace Drupal\apex_share\Plugin\Block;

use Drupal\apex_share\Service\Share\ShareContextResolverInterface;
use Drupal\apex_share\Service\Share\ShareRendererInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * APEX share bar as a block placeable in any region.
 *
 * Thin wrapper: ShareContextResolver resolves the route and ShareRenderer
 * builds the same apex_share:bar render array the node pseudo-field uses.
 * Theme settings drive all rendering; the block has no config form.
 *
 * @package Drupal\apex_share\Plugin\Block
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'apex_share_bar',
  admin_label: new TranslatableMarkup('APEX Share bar'),
  category: new TranslatableMarkup('APEX'),
)]
final class ApexShareBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the block.
   *
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   Plugin id.
   * @param mixed $plugin_definition
   *   Plugin definition.
   * @param \Drupal\apex_share\Service\Share\ShareContextResolverInterface $contextResolver
   *   Resolves (url, title, cacheTags) for the current route.
   * @param \Drupal\apex_share\Service\Share\ShareRendererInterface $shareRenderer
   *   Builds the share bar render array from (url, title, cacheTags).
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    private readonly ShareContextResolverInterface $contextResolver,
    private readonly ShareRendererInterface $shareRenderer,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The block plugin configuration.
   * @param string $plugin_id
   *   The block plugin ID.
   * @param mixed $plugin_definition
   *   The block plugin definition.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('apex_share.context_resolver'),
      $container->get('apex_share.renderer'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The share bar render array, or an empty array when the current
   *   route has no shareable context.
   */
  public function build(): array {
    $ctx = $this->contextResolver->resolveFromCurrentRoute();
    if ($ctx === NULL) {
      return [];
    }

    $render = $this->shareRenderer->build(
      $ctx['url'],
      $ctx['title'],
      $ctx['cacheTags'],
      ['route', 'url.path', 'theme'],
    );
    return $render ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(
      parent::getCacheContexts(),
      ['route', 'url.path', 'theme'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    // Per-route bubbling happens inside ShareRenderer (entity tags for
    // entity routes). Block-level tags cover only the theme config.
    return Cache::mergeTags(parent::getCacheTags(), []);
  }

}
