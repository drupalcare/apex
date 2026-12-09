<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge_access_test\Hook;

use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;

/**
 * A site access hook that forbids, behind a state flag.
 *
 * Proves the AI tools ask entity access, not a bare permission: an account
 * holding the administer permission is still refused when a site's
 * hook_ENTITY_TYPE_access() forbids the operation.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexAiBridgeAccessTestHooks {

  /**
   * The state key holding the operations to forbid, e.g. ['update'].
   *
   * 'create' forbids the create-access hooks.
   */
  public const FORBID_KEY = 'apex_ai_bridge_access_test.forbid';

  /**
   * The state key holding entity ids to forbid every operation on.
   *
   * Lets a test hide one rule from a list while its siblings stay visible.
   */
  public const FORBID_IDS_KEY = 'apex_ai_bridge_access_test.forbid_ids';

  /**
   * The state key that makes saving a rule throw a PluginNotFoundException.
   */
  public const THROW_ON_SAVE_KEY = 'apex_ai_bridge_access_test.throw_on_save';

  /**
   * The exception text no tool output may contain.
   */
  public const SECRET = 'SECRET-internal-path /var/www/private/plugin.php';

  /**
   * Constructs ApexAiBridgeAccessTestHooks.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    private readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_access() for color_scheme_rule.
   */
  #[Hook('color_scheme_rule_access')]
  public function ruleAccess(EntityInterface $entity, string $operation, AccountInterface $account): AccessResultInterface {
    return $this->decide($operation, (string) $entity->id());
  }

  /**
   * Implements hook_ENTITY_TYPE_access() for color_scheme.
   */
  #[Hook('color_scheme_access')]
  public function schemeAccess(EntityInterface $entity, string $operation, AccountInterface $account): AccessResultInterface {
    return $this->decide($operation, (string) $entity->id());
  }

  /**
   * Implements hook_ENTITY_TYPE_create_access() for color_scheme_rule.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account asking.
   * @param array<string, mixed> $context
   *   The create context.
   * @param string|null $entity_bundle
   *   The bundle, if any.
   */
  #[Hook('color_scheme_rule_create_access')]
  public function ruleCreateAccess(AccountInterface $account, array $context, ?string $entity_bundle): AccessResultInterface {
    return $this->decide('create');
  }

  /**
   * Implements hook_ENTITY_TYPE_create_access() for color_scheme.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account asking.
   * @param array<string, mixed> $context
   *   The create context.
   * @param string|null $entity_bundle
   *   The bundle, if any.
   */
  #[Hook('color_scheme_create_access')]
  public function schemeCreateAccess(AccountInterface $account, array $context, ?string $entity_bundle): AccessResultInterface {
    return $this->decide('create');
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for color_scheme_rule.
   *
   * Throws a PluginNotFoundException carrying a recognizable secret when the
   * state flag is set, to prove a tool never repeats an exception's text.
   */
  #[Hook('color_scheme_rule_presave')]
  public function rulePresave(EntityInterface $entity): void {
    if ($this->state->get(self::THROW_ON_SAVE_KEY, FALSE)) {
      throw new PluginNotFoundException('x', self::SECRET);
    }
  }

  /**
   * Forbids the flagged operations or entities, and is neutral otherwise.
   *
   * @param string $operation
   *   The entity operation.
   * @param string|null $id
   *   The entity id, or NULL for a create check.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Forbidden when flagged, neutral otherwise.
   */
  private function decide(string $operation, ?string $id = NULL): AccessResultInterface {
    $forbid = $this->state->get(self::FORBID_KEY, []);
    $forbidIds = $this->state->get(self::FORBID_IDS_KEY, []);

    $forbidden = in_array($operation, (array) $forbid, TRUE)
      || ($id !== NULL && in_array($id, (array) $forbidIds, TRUE));

    return $forbidden
      ? AccessResult::forbidden('Locked by site policy.')->setCacheMaxAge(0)
      : AccessResult::neutral()->setCacheMaxAge(0);
  }

}
