<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\apex_style\Service\Style\AdminBarOffset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The admin bar offset script is attached only when an admin bar can exist.
 *
 * The sticky navigation and header must stick below a top admin bar. The
 * script that measures the bar is sent only when Toolbar or Navigation is
 * enabled and the user has its permission; visitors never get it.
 *
 * @group apex_style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_style')]
class AdminBarOffsetTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // attach() merges a cache context, which resolves the context manager
    // from the container.
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Enabled modules, granted permissions, and whether the script is attached.
   *
   * @return array<string, array{list<string>, list<string>, bool}>
   *   The cases.
   */
  public static function cases(): array {
    return [
      'visitor, both modules on' => [['toolbar', 'navigation'], [], FALSE],
      'toolbar on, user may use it' => [['toolbar'], ['access toolbar'], TRUE],
      'navigation on, user may use it' => [['navigation'], ['access navigation'], TRUE],
      'permission without the module' => [[], ['access toolbar', 'access navigation'], FALSE],
      'toolbar permission, only navigation on' => [['navigation'], ['access toolbar'], FALSE],
    ];
  }

  /**
   * Attaches the library only for a user who can have a top admin bar.
   *
   * @param list<string> $modules
   *   Enabled modules.
   * @param list<string> $permissions
   *   Permissions the user has.
   * @param bool $attached
   *   Whether the library must be attached.
   */
  #[DataProvider('cases')]
  public function testAttachesOnlyWithAnAdminBar(array $modules, array $permissions, bool $attached): void {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')->willReturnCallback(fn (string $module): bool => in_array($module, $modules, TRUE));
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')->willReturnCallback(fn (string $permission): bool => in_array($permission, $permissions, TRUE));

    $variables = [];
    (new AdminBarOffset($moduleHandler, $account))->attach($variables);

    $this->assertSame($attached, in_array(AdminBarOffset::LIBRARY, $variables['#attached']['library'] ?? [], TRUE));
    $this->assertContains('user.permissions', $variables['#cache']['contexts'] ?? [], 'The answer varies by permissions, for every user.');
  }

}
