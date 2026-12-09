<?php

declare(strict_types=1);

namespace Drupal\apex_schemes;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Defines the access control handler for the color_scheme_rule entity type.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ColorSchemeRuleAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    // Defensive check for entity.
    if (!$entity instanceof ColorSchemeRuleInterface) {
      return AccessResult::neutral();
    }

    // Admin permission grants full access.
    if ($account->hasPermission('administer color scheme rules')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermission($account, 'view color scheme rules'),
      'update' => AccessResult::allowedIfHasPermission($account, 'edit color scheme rules'),
      'delete' => AccessResult::allowedIfHasPermission($account, 'delete color scheme rules'),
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
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    // One call with both permissions, not an orIf() of two single ones: orIf()
    // of two neutrals keeps one reason only (AccessResult.php:333-338), so the
    // refusal would name just the first permission.
    return AccessResult::allowedIfHasPermissions(
      $account,
      ['create color scheme rules', 'administer color scheme rules'],
      'OR',
    );
  }

}
