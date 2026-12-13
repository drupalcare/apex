<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The existing AI color-scheme generator runs on drupal/ai, with no new code.
 *
 * `AiColorService` injects `@?apex_ai_gateway.gateway`
 * (apex_schemes.services.yml:126) and asks whether it is available, which
 * providers, why not, and to generate. The bridge decorates that id, so
 * installing it should light the feature up with no APEX API key. A decorator
 * overriding only `generate()` would leave `isAvailable()` FALSE and the form
 * would hide its AI option. Both directions are asserted: unavailable with no
 * provider, available and generating once one is.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class SchemeGenerationThroughBridgeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'apex',
    'apex_theme_settings',
    'apex_color',
    'apex_schemes',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['ai', 'apex_color']);
  }

  /**
   * With no drupal/ai provider set, the scheme service reports unavailable.
   *
   * The control for the test below.
   */
  public function testWithoutAProviderTheSchemeServiceIsHonestlyUnavailable(): void {
    $service = $this->container->get('apex_schemes.ai_color_service');

    self::assertFalse(
      $service->isAvailable(),
      'No APEX key and no drupal/ai provider — nothing can answer.',
    );
    self::assertNotNull(
      $service->getUnavailabilityReason(),
      'And it says why, because the scheme form renders that sentence.',
    );
  }

  /**
   * With a drupal/ai provider set, the scheme service becomes available.
   *
   * Fails if the decorator overrode only generate().
   */
  public function testAConfiguredDrupalAiProviderMakesSchemeGenerationAvailable(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $service = $this->container->get('apex_schemes.ai_color_service');

    self::assertTrue(
      $service->isAvailable(),
      'The scheme form\'s AI option is reachable on a site with no APEX key.',
    );
    self::assertNull($service->getUnavailabilityReason());
    self::assertNotSame(
      [],
      $service->getAvailableProviders(),
      'And the provider select has something in it.',
    );
  }

  /**
   * A generation request reaches the drupal/ai provider.
   *
   * Asserts the reply traveled, not that it is a good scheme: EchoProvider
   * returns the prompt, which the parser refuses. The transport is the only
   * part this module owns.
   */
  public function testAGenerationRequestReachesTheProvider(): void {
    $this->enableAiTest();
    $this->configureEchoProvider();

    $result = $this->container->get('apex_schemes.ai_color_service')
      ->generateFromPrompt('A calm navy and warm sand palette', 'light');

    self::assertFalse(
      $result->success,
      'EchoProvider echoes the prompt, which is not a palette.',
    );
    self::assertStringNotContainsString(
      'No API key is configured for',
      (string) $result->error,
      'The failure is the parser refusing an echo, NOT apex_ai_gateway reporting a '
      . 'missing key. If this string appeared, the request never crossed the '
      . 'bridge and every assertion above would be measuring the wrong thing.',
    );
  }

  /**
   * Enables ai_test and installs the storage its EchoProvider reads.
   *
   * See ApexAiBridgeStatesTest::enableAiTest() for the entity schema.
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
