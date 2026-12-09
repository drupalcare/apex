<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\apex\Service\Width\ResolvedWidth;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Adds the per-content-type and per-node levels to the resolved site width.
 *
 * Decorates the parent's global-only provider (Symfony `decorates:`). The
 * parent owns the contract so siblings never depend on this sub-module; this
 * class owns the node > type > global cascade.
 *
 * With no override it returns the inner provider's answer unchanged, so the
 * global level has one owner (CascadingResolvedWidthProviderTest asserts it).
 * WidthCalculator owns what a stored 0 means per level and whether each level
 * is enabled; this class only decides who wins and attaches cacheability.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CascadingResolvedWidthProvider implements ResolvedWidthProviderInterface {

  /**
   * Tags every width from the cascade carries, beyond the theme settings.
   *
   * List tags, so creating, changing or deleting any override invalidates
   * the answer. Public because ApexWidthHooks builds the page cap from the
   * same cascade and must invalidate on the same events.
   */
  public const CACHE_TAGS = [
    'apex_node_width_list',
    'config:apex_type_width_list',
  ];

  /**
   * Contexts every width from the cascade varies by.
   *
   * Unconditional: the width varies per route whenever this module is on.
   */
  public const CACHE_CONTEXTS = ['route'];

  /**
   * Constructs a CascadingResolvedWidthProvider.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidthProviderInterface $inner
   *   The decorated provider, answering with the global theme setting.
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $calculator
   *   The cascade's existing owner, consulted for the two override levels.
   * @param \Drupal\apex_width\Service\Width\CurrentNodeResolverInterface $currentNode
   *   The page's node; the contract takes only the theme, so the provider
   *   resolves it itself, through the same owner as the page cap.
   */
  public function __construct(
    private readonly ResolvedWidthProviderInterface $inner,
    private readonly WidthCalculatorInterface $calculator,
    private readonly CurrentNodeResolverInterface $currentNode,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getResolvedWidth(string $themeName): ResolvedWidth {
    $global = $this->inner->getResolvedWidth($themeName);
    $cacheability = $this->cacheability($global);

    $node = $this->currentNode->getCurrentNode();
    if ($node === NULL) {
      return $this->withCacheability($global, $cacheability);
    }

    $nodeId = $node->id();
    if ($nodeId !== NULL) {
      $override = $this->calculator->getNodeWidth((int) $nodeId, $themeName);
      if ($override !== NULL) {
        return ResolvedWidth::fromSetting(
          $override['value'],
          $override['unit'],
          ResolvedWidth::SOURCE_NODE,
          $cacheability,
        );
      }
    }

    $override = $this->calculator->getBundleWidth($node->bundle(), $themeName);
    if ($override !== NULL) {
      return ResolvedWidth::fromSetting(
        $override['value'],
        $override['unit'],
        ResolvedWidth::SOURCE_TYPE,
        $cacheability,
      );
    }

    return $this->withCacheability($global, $cacheability);
  }

  /**
   * Builds the cacheability every answer from this provider carries.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidth $global
   *   The inner provider's answer, whose config tag and theme context apply
   *   to every level: the two override levels are gated by settings of the
   *   same theme, which it already tags.
   *
   * @return \Drupal\Core\Cache\CacheableMetadata
   *   The metadata to hang on whichever width wins.
   */
  private function cacheability(ResolvedWidth $global): CacheableMetadata {
    $cacheability = CacheableMetadata::createFromObject($global);

    $cacheability->addCacheTags(self::CACHE_TAGS);
    $cacheability->addCacheContexts(self::CACHE_CONTEXTS);

    return $cacheability;
  }

  /**
   * Re-stamps the inner provider's width with this provider's cacheability.
   *
   * ResolvedWidth is immutable, so a new one is built with the width copied
   * verbatim.
   *
   * @param \Drupal\apex\Service\Width\ResolvedWidth $width
   *   The width to copy.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   The cacheability to attach.
   *
   * @return \Drupal\apex\Service\Width\ResolvedWidth
   *   An equal width carrying the wider cacheability.
   */
  private function withCacheability(
    ResolvedWidth $width,
    CacheableMetadata $cacheability,
  ): ResolvedWidth {
    return new ResolvedWidth(
      $width->value,
      $width->unit,
      $width->source,
      $cacheability,
    );
  }

}
