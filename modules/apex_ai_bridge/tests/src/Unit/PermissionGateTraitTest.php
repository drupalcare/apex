<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The trait's entity gates follow the access answer, and only an allow opens.
 *
 * Kernel tests exercise the gates through real tools and real handlers; this
 * pins the trait's own contract: neutral and forbidden both refuse (a hook's
 * forbid included), core's reason reaches the message, and the entity's label
 * never does.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class PermissionGateTraitTest extends UnitTestCase {

  /**
   * Allowed opens the entity gate and sets no output.
   */
  public function testAnAllowedEntityOperationIsNotRefused(): void {
    $gate = $this->gate();

    self::assertFalse($gate->entity($this->entity(AccessResult::allowed()), 'update'));
    self::assertNull($gate->output);
  }

  /**
   * Neutral and forbidden both refuse, carrying core's reason.
   */
  public function testNeutralAndForbiddenEntityAnswersRefuse(): void {
    $answers = [
      'neutral' => AccessResult::neutral("The 'edit color scheme rules' permission is required."),
      'forbidden by a hook' => AccessResult::forbidden('Locked by site policy.'),
    ];

    foreach ($answers as $label => $answer) {
      $gate = $this->gate();

      self::assertTrue($gate->entity($this->entity($answer), 'update'), $label);
      self::assertIsString($gate->output, $label);
      self::assertStringContainsString('update this color scheme rule', $gate->output, $label);
      self::assertStringContainsString('cannot be done', $gate->output, $label);
      self::assertStringContainsString((string) $answer->getReason(), $gate->output, $label);
      self::assertStringNotContainsString('Secret label', $gate->output, $label);
    }
  }

  /**
   * The silent check opens only for an explicit allow and sets no output.
   *
   * Neutral, forbidden and a malformed answer (NULL, or a bool FALSE) all
   * read as "no", so a list built on it fails closed.
   */
  public function testMayAccessAllowsOnlyAnExplicitAllowAndSetsNoOutput(): void {
    $answers = [
      'allowed' => [AccessResult::allowed(), TRUE],
      'neutral' => [AccessResult::neutral(), FALSE],
      'forbidden by a hook' => [AccessResult::forbidden('Locked by site policy.'), FALSE],
      'a malformed NULL' => [NULL, FALSE],
      'a bare FALSE' => [FALSE, FALSE],
      // P18: the interface permits a bool, so only a strict TRUE may open.
      'a truthy int 1' => [1, FALSE],
      'a truthy string' => ['allowed', FALSE],
      'a bare TRUE' => [TRUE, TRUE],
    ];

    foreach ($answers as $label => [$answer, $expected]) {
      $gate = $this->gate();
      $entity = $this->createMock(EntityInterface::class);
      $entity->method('access')->willReturn($answer);

      self::assertSame($expected, $gate->may($entity, 'view'), $label);
      self::assertNull($gate->output, $label . ' must not write a refusal.');
    }
  }

  /**
   * The create gate asks the type's handler and names the type when refusing.
   */
  public function testTheCreateGateFollowsTheHandler(): void {
    $allowed = $this->gate();
    self::assertFalse($allowed->create($this->entityTypeManager(AccessResult::allowed()), 'color_scheme_rule'));
    self::assertNull($allowed->output);

    $refused = $this->gate();
    self::assertTrue($refused->create(
      $this->entityTypeManager(AccessResult::neutral("The 'create color scheme rules' permission is required.")),
      'color_scheme_rule',
    ));
    self::assertIsString($refused->output);
    self::assertStringContainsString('create a color scheme rule', $refused->output);
    self::assertStringContainsString("'create color scheme rules'", $refused->output);
  }

  /**
   * A gate object using the trait, recording what it would tell a model.
   *
   * @return object
   *   Exposes entity(), may(), create() and the last output.
   */
  private function gate(): object {
    $account = $this->createMock(AccountInterface::class);

    return new class($account) {

      use PermissionGateTrait;

      /**
       * The output the trait set, or NULL when it set none.
       */
      public ?string $output = NULL;

      public function __construct(AccountInterface $account) {
        $this->currentUser = $account;
      }

      /**
       * Stands in for FunctionCallBase::setOutput().
       */
      public function setOutput(string $output): void {
        $this->output = $output;
      }

      /**
       * Exposes refusedEntityAccess().
       */
      public function entity(EntityInterface $entity, string $operation): bool {
        return $this->refusedEntityAccess($entity, $operation);
      }

      /**
       * Exposes mayAccess().
       */
      public function may(EntityInterface $entity, string $operation): bool {
        return $this->mayAccess($entity, $operation);
      }

      /**
       * Exposes refusedCreateAccess().
       */
      public function create(EntityTypeManagerInterface $manager, string $typeId): bool {
        return $this->refusedCreateAccess($manager, $typeId);
      }

    };
  }

  /**
   * An entity whose access() returns the given answer.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $answer
   *   The access answer.
   *
   * @return \Drupal\Core\Entity\EntityInterface
   *   The entity double.
   */
  private function entity(AccessResultInterface $answer): EntityInterface {
    $entity = $this->createMock(EntityInterface::class);
    $entity->method('access')->willReturn($answer);
    $entity->method('label')->willReturn('Secret label');
    $entity->method('getEntityType')->willReturn($this->entityType());

    return $entity;
  }

  /**
   * An entity type manager whose handler answers createAccess() as given.
   *
   * @param \Drupal\Core\Access\AccessResultInterface $answer
   *   The access answer.
   *
   * @return \Drupal\Core\Entity\EntityTypeManagerInterface
   *   The manager double.
   */
  private function entityTypeManager(AccessResultInterface $answer): EntityTypeManagerInterface {
    $handler = $this->createMock(EntityAccessControlHandlerInterface::class);
    $handler->method('createAccess')->willReturn($answer);

    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getAccessControlHandler')->willReturn($handler);
    $manager->method('getDefinition')->willReturn($this->entityType());

    return $manager;
  }

  /**
   * The rule entity type's labels.
   *
   * @return \Drupal\Core\Entity\EntityTypeInterface
   *   The entity type double.
   */
  private function entityType(): EntityTypeInterface {
    $type = $this->createMock(EntityTypeInterface::class);
    $type->method('getSingularLabel')->willReturn('color scheme rule');

    return $type;
  }

}
