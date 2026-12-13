<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_ai_gateway\Service\Gateway\AiGateway;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * STATE 1 — apex_ai_gateway alone. The bridge must be entirely absent.
 *
 * Installs the bridge's dependencies and not the bridge, pinning that
 * installing nothing changes nothing. It lives here, not in apex_ai_gateway,
 * which must not know about this module.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexAiUntouchedTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * Deliberately no `ai`, no `key`, no `apex_ai_bridge`.
   *
   * @var list<string>
   */
  protected static $modules = ['apex', 'apex_ai_gateway'];

  /**
   * The gateway service is apex_ai_gateway's own class, untouched.
   */
  public function testTheGatewayIsApexAisOwnImplementation(): void {
    $gateway = $this->container->get('apex_ai_gateway.gateway');

    self::assertInstanceOf(AiGateway::class, $gateway);
  }

  /**
   * No bridge service exists in a container that never installed the bridge.
   *
   * The control: the same container has `apex_ai_gateway.gateway`, so a FALSE
   * here is a real absence rather than a mistyped id.
   */
  public function testNoBridgeServiceIsRegistered(): void {
    self::assertTrue(
      $this->container->has('apex_ai_gateway.gateway'),
      'Control: the container resolves service ids at all.',
    );

    self::assertFalse($this->container->has('apex_ai_bridge.gateway'));
    self::assertFalse($this->container->has('apex_ai_bridge.gateway.inner'));
  }

  /**
   * The interface alias points at apex_ai_gateway's own gateway.
   */
  public function testTheInterfaceAliasResolvesToTheSameObject(): void {
    self::assertSame(
      $this->container->get('apex_ai_gateway.gateway'),
      $this->container->get(AiGatewayInterface::class),
    );
  }

}
