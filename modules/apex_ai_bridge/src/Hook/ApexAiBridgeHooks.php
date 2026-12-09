<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Hook;

use Drupal\apex_ai_bridge\Service\Chat\ChatSurfaceInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for apex_ai_bridge.
 *
 * A thin coordinator: every decision about whether the chat appears, and what
 * it renders, belongs to ChatSurface.
 *
 * @package Drupal\apex_ai_bridge\Hook
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexAiBridgeHooks {

  /**
   * Constructs the hook class.
   *
   * @param \Drupal\apex_ai_bridge\Service\Chat\ChatSurfaceInterface $chatSurface
   *   Decides whether the chat appears, and builds it.
   */
  public function __construct(
    private readonly ChatSurfaceInterface $chatSurface,
  ) {}

  /**
   * Implements hook_page_bottom().
   *
   * Renders the APEX Designer chat on every APEX-based theme.
   *
   * `page_bottom` rather than a region: core prints it from `html.html.twig`,
   * so it reaches every theme without naming any.
   *
   * The gate varies by permission and active theme, so the cache contexts are
   * required; otherwise a cached page without the chat is served to an
   * administrator.
   *
   * @param array<string, mixed> &$pageBottom
   *   The page_bottom render array.
   *
   * @param-out array<mixed> $pageBottom
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$pageBottom): void {
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheContexts(['user.permissions', 'theme']);
    CacheableMetadata::createFromRenderArray($pageBottom)
      ->merge($cacheMetadata)
      ->applyTo($pageBottom);

    $chat = $this->chatSurface->build();

    if ($chat === []) {
      return;
    }

    $pageBottom['apex_ai_bridge_chat'] = $chat;
  }

}
