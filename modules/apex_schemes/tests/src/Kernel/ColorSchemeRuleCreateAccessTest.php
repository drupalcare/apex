<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\Core\Access\AccessResultReasonInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Who may create a color scheme rule.
 *
 * Core's default is that the entity type's `admin_permission` grants every
 * operation (EntityAccessControlHandler::checkAccess()), and
 * ColorSchemeRuleAccessControlHandler::checkAccess() does so for the other
 * operations. Create access is a separate method and must say the same, or an
 * administrator is refused where the same handler lets them edit and delete.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeRuleCreateAccessTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex']);
    // Take uid 1 so no account below is the super user.
    $this->setUpCurrentUser();
  }

  /**
   * The rule administrator may create, the creator may, anyone else may not.
   */
  public function testCreateAccessFollowsTheAdministerAndCreatePermissions(): void {
    $handler = $this->container->get('entity_type.manager')
      ->getAccessControlHandler('color_scheme_rule');

    $cases = [
      'administer color scheme rules' => TRUE,
      'create color scheme rules' => TRUE,
      'view color scheme rules' => FALSE,
      'edit color scheme rules' => FALSE,
      'administer color schemes' => FALSE,
    ];

    foreach ($cases as $permission => $allowed) {
      $account = $this->createUser([$permission]);
      self::assertNotSame(1, (int) $account->id(), 'uid 1 bypasses every check.');

      self::assertSame(
        $allowed,
        $handler->createAccess(NULL, $account),
        sprintf('"%s" should %s create a rule.', $permission, $allowed ? 'allow' : 'not allow'),
      );
    }

    // Control: an account with nothing at all is refused.
    self::assertFalse($handler->createAccess(NULL, $this->createUser([])));
  }

  /**
   * The refusal names both permissions that would have allowed it.
   *
   * AccessResult::orIf() of two neutrals keeps one reason only
   * (AccessResult.php:333-338), so the handler states both itself.
   */
  public function testTheRefusalReasonNamesBothPermissions(): void {
    $handler = $this->container->get('entity_type.manager')
      ->getAccessControlHandler('color_scheme_rule');
    $account = $this->createUser(['view color scheme rules']);
    self::assertNotSame(1, (int) $account->id(), 'uid 1 bypasses every check.');

    $result = $handler->createAccess(NULL, $account, [], TRUE);

    self::assertFalse($result->isAllowed());
    self::assertInstanceOf(AccessResultReasonInterface::class, $result);
    self::assertStringContainsString("'create color scheme rules'", $result->getReason());
    self::assertStringContainsString("'administer color scheme rules'", $result->getReason());
  }

}
