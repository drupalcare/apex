<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Tool;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * The one access check every APEX tool refuses through.
 *
 * A trait, not the scheme base class, so tools that are not scheme tools
 * (`DescribeTheme`, `DescribeFeatures`, `DescribePageStructure`,
 * `ListRegions`, `SetRegionColors`, `UndoLastChange`) can use it; the base
 * class consumes it too, so the check has one home. A tool using it must
 * assign `$currentUser` in its own `create()`. `ToolRosterDriftTest` fails
 * when a tool checks access anywhere else.
 *
 * Two kinds of gate:
 * - **Entity gates** — `refusedEntityAccess()` and `refusedCreateAccess()` —
 *   for a tool that reads or writes a config entity. They ask the entity
 *   type's own access handler, so the owning module's permission list (an
 *   `administer …` permission granting every operation, for one) and any
 *   site's `hook_entity_access()` apply unchanged. The permissions are not
 *   re-encoded here. `mayAccess()` is the same question for a list that
 *   skips what the account may not see, without a refusal sentence.
 * - **Permission gates** — `refusedFor()` and `refusedUnlessAnyOf()` — for a
 *   tool with no entity to ask, such as theme settings. `refusedFor()`
 *   requires one named permission (`GenerateScheme.php:101` composes two with
 *   `||` to mean "needs both"). `refusedUnlessAnyOf()` is for read gates:
 *   Drupal permissions are not hierarchical, and the chat surface is gated on
 *   `administer themes` alone, so a view permission by itself would refuse
 *   every read tool for the site administrator.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait PermissionGateTrait {

  /**
   * The account the agent is acting as.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait, which
   * reassigns service properties on __wakeup().
   */
  protected AccountInterface $currentUser;

  /**
   * Refuses the call when the account lacks the permission.
   *
   * The permissions are the owning module's own; an agent runs as whoever is
   * chatting with it.
   *
   * @param string $permission
   *   The permission to require.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedFor(string $permission): bool {
    if ($this->currentUser->hasPermission($permission)) {
      return FALSE;
    }

    $this->setOutput(sprintf(
      'You do not have the "%s" permission, so this cannot be done.',
      $permission,
    ));

    return TRUE;
  }

  /**
   * Refuses the call unless the account holds at least one of the permissions.
   *
   * For a read gate, where a narrow view permission and a broader administer
   * permission must both open the same door. The refusal names every accepted
   * permission.
   *
   * @param list<string> $permissions
   *   The permissions, any one of which is sufficient. Order matters only for
   *   the message: name the one a site should normally grant first.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedUnlessAnyOf(array $permissions): bool {
    foreach ($permissions as $permission) {
      if ($this->currentUser->hasPermission($permission)) {
        return FALSE;
      }
    }

    $this->setOutput(sprintf(
      'This needs one of these permissions and you have none of them: %s. '
      . 'So this cannot be done.',
      implode(', ', array_map(
        static fn (string $permission): string => '"' . $permission . '"',
        $permissions,
      )),
    ));

    return TRUE;
  }

  /**
   * Refuses the call unless entity access allows the operation.
   *
   * Call it after the entity loads, because entity access needs the entity.
   * The accepted trade-off: an unauthorized caller learns whether an id
   * exists (an unknown id is answered differently from a refused one), never
   * the entity's label or contents. That disclosure is new only for an
   * account that cannot call the list tools, which name the ids anyway.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The loaded entity.
   * @param string $operation
   *   The entity operation: `view`, `update` or `delete`.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedEntityAccess(EntityInterface $entity, string $operation): bool {
    $result = $entity->access($operation, $this->currentUser, TRUE);

    if ($this->accessAllowed($result)) {
      return FALSE;
    }

    $this->setOutput($this->accessRefusal(
      sprintf(
        '%s this %s',
        $operation,
        (string) $entity->getEntityType()->getSingularLabel(),
      ),
      $result,
    ));

    return TRUE;
  }

  /**
   * Whether entity access allows the operation, setting no output.
   *
   * For a tool that filters a list rather than refusing a call: it can skip
   * an entity the account may not see without writing the refusal sentence,
   * and then say how many it skipped. Same handler, same hooks and same
   * fail-closed reading of the answer as `refusedEntityAccess()`.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The loaded entity.
   * @param string $operation
   *   The entity operation: `view`, `update` or `delete`.
   *
   * @return bool
   *   TRUE only for an explicit allow.
   */
  protected function mayAccess(EntityInterface $entity, string $operation): bool {
    return $this->accessAllowed($entity->access($operation, $this->currentUser, TRUE));
  }

  /**
   * Refuses the call unless the account may create an entity of the type.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager, for the type's access handler.
   * @param string $entityTypeId
   *   The entity type to be created.
   *
   * @return bool
   *   TRUE when the call was refused and output already set.
   */
  protected function refusedCreateAccess(EntityTypeManagerInterface $entityTypeManager, string $entityTypeId): bool {
    $result = $entityTypeManager
      ->getAccessControlHandler($entityTypeId)
      ->createAccess(NULL, $this->currentUser, [], TRUE);

    if ($this->accessAllowed($result)) {
      return FALSE;
    }

    $this->setOutput($this->accessRefusal(
      sprintf(
        'create a %s',
        (string) $entityTypeManager->getDefinition($entityTypeId)->getSingularLabel(),
      ),
      $result,
    ));

    return TRUE;
  }

  /**
   * Whether an access answer allows, failing closed on anything unexpected.
   *
   * @param mixed $result
   *   What `access(…, TRUE)` returned: an object, though the interface
   *   permits a bool.
   *
   * @return bool
   *   TRUE only for an explicit allow.
   */
  private function accessAllowed(mixed $result): bool {
    return $result instanceof AccessResultInterface
      ? $result->isAllowed()
      : $result === TRUE;
  }

  /**
   * The refusal sentence, carrying core's reason when the handler gave one.
   *
   * The reason is appended verbatim and so reaches the model provider with
   * the rest of the tool output. Accepted: core's handlers and
   * AccessResult::allowedIfHasPermission() give the missing permission
   * names, which the permission gates above already send. A site's
   * hook_entity_access() may set its own reason; whatever it writes there is
   * sent too, so such a hook should not put private data in a reason.
   *
   * @param string $action
   *   What was refused, e.g. "update this color scheme rule".
   * @param mixed $result
   *   The access answer.
   *
   * @return string
   *   The sentence a model reads.
   */
  private function accessRefusal(string $action, mixed $result): string {
    $reason = $result instanceof AccessResultReasonInterface
      ? trim((string) $result->getReason())
      : '';

    return sprintf(
      'You are not allowed to %s, so this cannot be done.%s',
      $action,
      $reason === '' ? '' : ' ' . $reason,
    );
  }

}
