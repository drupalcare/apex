<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_ai_bridge\Plugin\AiProvider\ApexGatewayProvider;
use Drupal\apex_ai_bridge\Service\Gateway\DrupalAiGateway;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The APEX gateway offered to drupal/ai as a provider must not loop.
 *
 * With "APEX AI Gateway" chosen as the drupal/ai chat default, the decorated
 * gateway must treat it as no drupal/ai provider (else APEX -> drupal/ai ->
 * APEX without end), and isUsable() must not recurse (measured 2026-10-25).
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexGatewayProviderLoopTest extends KernelTestBase {

  /**
   * {@inheritdoc}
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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['ai']);
    // A usable APEX key (a test placeholder, never sent anywhere), so the
    // gateway provider is usable and drupal/ai really has a chat default:
    // without one the decorator returns before the loop guard is reached.
    Key::create([
      'id' => 'apex_loop_test',
      'label' => 'Loop test placeholder',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => 'placeholder-for-tests'],
    ])->save();
    $this->config('apex_ai_gateway.settings')
      ->set('ai_provider', 'openai')
      ->set('openai_api_key', 'apex_loop_test')
      ->save();
    $this->config('ai.settings')
      ->set('default_providers', [
        'chat' => [
          'provider_id' => ApexGatewayProvider::PLUGIN_ID,
          'model_id' => ApexGatewayProvider::MODEL_ID,
        ],
      ])
      ->save();
  }

  /**
   * Precondition: the provider exists and is the drupal/ai chat default.
   */
  public function testTheProviderIsTheDrupalAiDefault(): void {
    $manager = $this->container->get('ai.provider');
    self::assertArrayHasKey(ApexGatewayProvider::PLUGIN_ID, $manager->getDefinitions());
    $default = $manager->getDefaultProviderForOperationType('chat');
    self::assertSame(ApexGatewayProvider::PLUGIN_ID, $default['provider_id'] ?? NULL);
  }

  /**
   * The decorated gateway does not hand back the provider that points at it.
   */
  public function testTheDefaultProviderIsNeverTheApexGatewayProvider(): void {
    $gateway = $this->container->get('apex_ai_gateway.gateway');
    self::assertInstanceOf(DrupalAiGateway::class, $gateway);

    $default = $gateway->getDefaultProvider();
    self::assertNotSame(ApexGatewayProvider::PLUGIN_ID, $default);
    $inner = (new \ReflectionProperty($gateway, 'inner'))->getValue($gateway);
    self::assertSame($inner->getDefaultProvider(), $default, 'Falls back to apex_ai_gateway\'s own default.');
  }

  /**
   * The list of providers never offers the APEX gateway provider.
   */
  public function testAvailableProvidersDoNotListTheApexGatewayProvider(): void {
    $gateway = $this->container->get('apex_ai_gateway.gateway');
    self::assertArrayNotHasKey(ApexGatewayProvider::PLUGIN_ID, $gateway->getAvailableProviders());
  }

  /**
   * Asking whether the provider is usable ends, and says no (no key here).
   */
  public function testIsUsableReturnsWithoutRecursion(): void {
    $provider = $this->container->get('ai.provider')
      ->createInstance(ApexGatewayProvider::PLUGIN_ID);

    self::assertTrue($provider->isUsable('chat'), 'The placeholder key makes it usable, and it returned.');
    self::assertFalse($provider->isUsable('embeddings'), 'Only chat is offered.');
  }

  /**
   * A reply wrapped in a code fence is unwrapped; plain text is left alone.
   */
  #[DataProvider('unfenceProvider')]
  public function testUnfence(string $input, string $expected): void {
    self::assertSame($expected, ApexGatewayProvider::unfence($input));
  }

  /**
   * Cases for testUnfence().
   *
   * @return array<string, array{0: string, 1: string}>
   *   Input and expected output.
   */
  public static function unfenceProvider(): array {
    return [
      'json fence' => ["```json\n{\"a\":1}\n```", '{"a":1}'],
      'bare fence' => ["```\nhello\n```", 'hello'],
      'plain text' => ['  just words  ', 'just words'],
      'fence not wrapping the whole reply' => ["intro\n```json\n{}\n```", "intro\n```json\n{}\n```"],
    ];
  }

}
