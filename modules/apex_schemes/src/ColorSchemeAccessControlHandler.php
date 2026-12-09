<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access control handler for the color_scheme entity type.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(
    EntityInterface $entity,
    $operation,
    AccountInterface $account,
  ): AccessResultInterface {
    if (!$entity instanceof ColorSchemeInterface) {
      return AccessResult::neutral();
    }

    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermission(
        $account,
        'view color schemes',
      )->orIf(AccessResult::allowedIfHasPermission(
        $account,
        'administer color schemes',
      )),
      'update' => AccessResult::allowedIfHasPermission(
        $account,
        'edit color schemes',
      )->orIf(AccessResult::allowedIfHasPermission(
        $account,
        'administer color schemes',
      )),
      'delete' => AccessResult::allowedIfHasPermission(
        $account,
        'delete color schemes',
      )->orIf(AccessResult::allowedIfHasPermission(
        $account,
        'administer color schemes',
      )),
      default => AccessResult::neutral(),
    };
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   * @param array<string, mixed> $context
   *   Additional context key-value pairs.
   * @param string|null $entity_bundle
   *   The entity bundle, when the entity type supports bundles.
   */
  protected function checkCreateAccess(
    AccountInterface $account,
    array $context,
    $entity_bundle = NULL,
  ): AccessResultInterface {
    return AccessResult::allowedIfHasPermission(
      $account,
      'create color schemes',
    )->orIf(AccessResult::allowedIfHasPermission(
      $account,
      'administer color schemes',
    ));
  }

}
