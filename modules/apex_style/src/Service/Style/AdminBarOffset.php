<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Attaches the admin bar offset script only when an admin bar can be there.
 *
 * Core Toolbar and core Navigation draw a fixed bar at the top of the window
 * for users who may use them; Gin's toolbar is a skin of these two. The
 * sticky primary navigation and the sticky header must stick below that bar.
 * The script that measures it is attached only when one of those modules is
 * enabled and the current user has its permission, so visitors never
 * download it. The gate is decided here, on the server, because a permission
 * and a module list are known before the page is sent.
 *
 * One home for the gate: the library name lives in AdminBarOffsetInterface,
 * the token's default (0px) in apex_theme's apex-variables.css.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AdminBarOffset implements AdminBarOffsetInterface {

  /**
   * The modules that draw a top admin bar, with the permission that shows it.
   */
  private const BARS = [
    ['toolbar', 'access toolbar'],
    ['navigation', 'access navigation'],
  ];

  /**
   * Constructs an AdminBarOffset service.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attach(array &$attachments): void {
    // The module list is fixed for a built container, so only the
    // permissions vary the answer.
    $cache = CacheableMetadata::createFromRenderArray($attachments)
      ->addCacheContexts(['user.permissions']);
    if ($this->hasAdminBar()) {
      $attachments['#attached']['library'][] = self::LIBRARY;
    }
    $cache->applyTo($attachments);
  }

  /**
   * {@inheritdoc}
   */
  public function hasAdminBar(): bool {
    foreach (self::BARS as [$module, $permission]) {
      if ($this->moduleHandler->moduleExists($module) && $this->currentUser->hasPermission($permission)) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
