<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_ai_gateway\Service\Gateway\AiGateway;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\apex_ai_bridge\Service\Gateway\DrupalAiGateway;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * STATES 2 and 3 — the bridge installed, drupal/ai unable then able to answer.
 *
 * State 2 (drupal/ai installed but unable to answer) must keep the site's
 * APEX key working through the decorator. It is tested in both forms:
 *
 * - 2a: no provider plugins at all; `hasProvidersForOperationType()` is FALSE.
 * - 2b: a provider exists but no default is configured;
 *   `getDefaultProviderForOperationType()` returns NULL, which makes
 *   `AiProviderPluginManager::getSetProvider()` index NULL
 *   (AiProviderPluginManager.php:441), so DrupalAiGateway resolves the
 *   default itself.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexAiBridgeStatesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * `ai_test` is enabled per test so 2a sees no provider plugin.
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex',
    'apex_ai_gateway',
    'key',
    'ai',
    'apex_ai_bridge',
  ];

  /**
   * Text apex_ai_gateway's own gateway produces when it has no key.
   *
   * From ApiKeyManager::getUnavailabilityReason() (ApiKeyManager.php:135-145)
   * via AiGateway::generate() (AiGateway.php:115-121); it proves `.inner` ran.
   */
  private const INNER_NO_KEY = 'No API key is configured for';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['ai']);
  }

  /**
   * The decorator is in front; the gateway is still behind it.
   */
  public function testTheDecoratorWrapsRatherThanReplaces(): void {
    $gateway = $this->container->get('apex_ai_gateway.gateway');

    self::assertInstanceOf(
      DrupalAiGateway::class,
      $gateway,
      'The public id now resolves to the decorator.',
    );

    self::assertInstanceOf(
      AiGateway::class,
      $this->innerOf($gateway),
      'apex_ai_gateway\'s own gateway is still constructed and injected.',
    );
  }

  /**
   * The interface alias follows the decorator with no edit to apex_ai_gateway.
   *
   * Lets apex_schemes.services.yml:126 keep injecting
   * `'@?apex_ai_gateway.gateway'` and receive the bridge.
   */
  public function testTheInterfaceAliasFollowsTheDecorator(): void {
    self::assertInstanceOf(
      DrupalAiGateway::class,
      $this->container->get(AiGatewayInterface::class),
    );
  }

  /**
   * STATE 2a — no drupal/ai provider plugin installed: the call reaches inner.
   */
  public function testStateTwoWithNoProvidersDelegatesToApexAi(): void {
    self::assertFalse(
      $this->container->get('ai.provider')
        ->hasProvidersForOperationType('chat', TRUE),
      'Precondition: drupal/ai has no usable chat provider.',
    );

    $result = $this->container->get('apex_ai_gateway.gateway')
      ->generate('system', 'user');

    self::assertFalse($result->success);
    self::assertStringContainsString(
      self::INNER_NO_KEY,
      (string) $result->error,
      'The failure text is apex_ai_gateway\'s, so apex_ai_gateway answered.',
    );
  }

  /**
   * STATE 2b — a provider exists but no default is set: still reaches inner.
   */
  public function testStateTwoWithProviderButNoDefaultDelegatesToApexAi(): void {
    $this->enableAiTest();

    $manager = $this->container->get('ai.provider');

    self::assertTrue(
      $manager->hasProvidersForOperationType('chat', TRUE),
      'Precondition: a usable chat provider now exists.',
    );
    self::assertNull(
      $manager->getDefaultProviderForOperationType('chat'),
      'Precondition: but no default is configured — the NULL that '
      . 'getSetProvider() would have indexed.',
    );

    $result = $this->container->get('apex_ai_gateway.gateway')
      ->generate('system', 'user');

    self::assertFalse($result->success);
    self::assertStringContainsString(
      self::INNER_NO_KEY,
      (string) $result->error,
      'Still apex_ai_gateway\'s message: an unconfigured provider is not an answer.',
    );
  }

  /**
   * STATE 3 — a configured drupal/ai provider answers, and inner does not.
   */
  public function testStateThreeRoutesThroughDrupalAi(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $result = $this->container->get('apex_ai_gateway.gateway')
      ->generate('system', 'Ping from APEX');

    self::assertTrue(
      $result->success,
      'Reached a real provider: apex_ai_gateway alone has no key and would fail. '
      . 'Gateway said: ' . ($result->error ?? '(no error text)'),
    );
    self::assertSame('echoai', $result->provider);
    self::assertStringContainsString('Ping from APEX', $result->text);
  }

  /**
   * STATE 3 — a provider the caller chose is the provider that runs.
   *
   * The scheme form offers both providers' lists in one; an
   * apex_ai_gateway-only choice must reach apex_ai_gateway (keyless here, it
   * says so), and choosing the drupal/ai provider runs it.
   */
  public function testTheChosenProviderIsTheOneThatRuns(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();
    $gateway = $this->container->get('apex_ai_gateway.gateway');

    $apexChoice = $gateway->generate('system', 'user', NULL, 'anthropic');
    self::assertFalse($apexChoice->success);
    self::assertStringContainsString(
      self::INNER_NO_KEY,
      (string) $apexChoice->error,
      'An apex_ai_gateway-only choice must reach apex_ai_gateway, not the drupal/ai default.',
    );

    $drupalChoice = $gateway->generate('system', 'Ping', NULL, 'echoai');
    self::assertTrue($drupalChoice->success, (string) $drupalChoice->error);
    self::assertSame('echoai', $drupalChoice->provider);
  }

  /**
   * STATE 3 — the apex_ai_gateway gateway is alive while drupal/ai answers.
   *
   * The fallback is not a one-way door: unsetting the drupal/ai default must
   * put the site straight back on its own key with no reinstall.
   */
  public function testApexAiStaysUsableWhileDrupalAiIsActive(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    self::assertInstanceOf(
      AiGateway::class,
      $this->innerOf($this->container->get('apex_ai_gateway.gateway')),
    );

    $this->config('ai.settings')->set('default_providers', [])->save();

    $result = $this->container->get('apex_ai_gateway.gateway')
      ->generate('system', 'user');

    self::assertFalse($result->success);
    self::assertStringContainsString(
      self::INNER_NO_KEY,
      (string) $result->error,
      'Clearing the drupal/ai default hands the site back to apex_ai_gateway.',
    );
  }

  /**
   * The decorated gateway held inside a decorator.
   *
   * Read by reflection: Symfony inlines a decorated service whose only
   * consumer is the decorator, so `apex_ai_bridge.gateway.inner` raises
   * ServiceNotFoundException. Making it `public: true` would change
   * production wiring for a test.
   *
   * @param object $decorator
   *   The decorating service.
   *
   * @return object|null
   *   The decorated service, or NULL when the property is absent.
   */
  private function innerOf(object $decorator): ?object {
    $property = new \ReflectionProperty($decorator, 'inner');
    $value = $property->getValue($decorator);

    return is_object($value) ? $value : NULL;
  }

  /**
   * Enables ai_test and installs the storage its EchoProvider reads.
   *
   * `enableModules()` does not install entity schema, and EchoProvider::chat()
   * queries `ai_mock_provider_result` first (EchoProvider.php:176). Without the
   * table DrupalAiGateway reports the database exception as a failed result,
   * which masquerades as a routing defect.
   */
  private function enableAiTest(): void {
    $this->enableModules(['ai_test']);
    $this->installEntitySchema('ai_mock_provider_result');
  }

  /**
   * Points drupal/ai's chat operation at the ai_test EchoProvider.
   */
  private function configureEchoProvider(): void {
    $this->config('ai.settings')
      ->set('default_providers', [
        'chat' => [
          'provider_id' => 'echoai',
          'model_id' => 'gpt-test',
        ],
      ])
      ->save();
  }

}
