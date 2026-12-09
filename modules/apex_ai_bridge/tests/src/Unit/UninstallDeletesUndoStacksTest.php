<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshot;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\State\State;
use Drupal\Core\KeyValueStore\KeyValueMemoryFactory;
use Drupal\Core\Cache\NullBackend;
use Drupal\Core\Lock\NullLockBackend;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Uninstalling apex_ai_bridge deletes the undo stacks it kept in State.
 *
 * The module has no schema and no config, so State is the only thing it
 * leaves behind. The test drives the real hook against an in-memory State and
 * a fake theme list that includes a theme which is on disk but not installed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class UninstallDeletesUndoStacksTest extends TestCase {

  /**
   * The hook removes every per-theme stack and nothing else.
   */
  public function testUninstallDeletesEveryThemeStackOnly(): void {
    $state = new State(new KeyValueMemoryFactory(), new NullBackend('state'), new NullLockBackend());
    $state->set(ChangeSnapshot::STATE_PREFIX . 'stark', [['kind' => 'colors']]);
    $state->set(ChangeSnapshot::STATE_PREFIX . 'apex_theme', [['kind' => 'settings']]);
    $state->set('apex_ai_bridge.unrelated_sentinel', 'keep');
    $state->set('other_module.color_undo.stark', 'keep');

    $themes = $this->createMock(ThemeExtensionList::class);
    $themes->method('getList')->willReturn(['stark' => new \stdClass(), 'apex_theme' => new \stdClass()]);

    $container = new ContainerBuilder();
    $container->set(ChangeSnapshotInterface::class, new ChangeSnapshot($state, $this->createMock(ConfigFactoryInterface::class)));
    $container->set('extension.list.theme', $themes);
    \Drupal::setContainer($container);

    require_once dirname(__DIR__, 3) . '/apex_ai_bridge.install';
    apex_ai_bridge_uninstall();

    self::assertNull($state->get(ChangeSnapshot::STATE_PREFIX . 'stark'));
    self::assertNull($state->get(ChangeSnapshot::STATE_PREFIX . 'apex_theme'));
    self::assertSame('keep', $state->get('apex_ai_bridge.unrelated_sentinel'), 'Control: only the stack prefix goes.');
    self::assertSame('keep', $state->get('other_module.color_undo.stark'), 'Control: another module key survives.');
  }

}
