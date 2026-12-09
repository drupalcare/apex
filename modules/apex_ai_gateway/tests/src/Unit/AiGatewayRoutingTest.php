<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\apex_ai_gateway\Service\Gateway\AiGateway;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * What the gateway decides before, and instead of, calling a provider.
 *
 * The gateway routes, refuses, and converts exceptions into results before any
 * provider is reached. Refusals are asserted with `never()` on the provider,
 * since a result that looks identical may already have spent the owner's money.
 * One assertion pins a privacy property: `generate()` must not repeat the
 * absolute image path into the failure text.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AiGateway::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class AiGatewayRoutingTest extends UnitTestCase {

  /**
   * A config factory answering with one configured provider id.
   *
   * @param string|null $configured
   *   The stored `ai_provider`, or NULL for none.
   *
   * @return \Drupal\Core\Config\ConfigFactoryInterface
   *   The factory.
   */
  private function configFactory(?string $configured): ConfigFactoryInterface {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn($configured);

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return $factory;
  }

  /**
   * A key manager reporting every provider configured, or none.
   *
   * @param bool $configured
   *   Whether providers have keys.
   *
   * @return \Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface
   *   The manager.
   */
  private function keys(bool $configured): ApiKeyManagerInterface {
    $keys = $this->createMock(ApiKeyManagerInterface::class);
    $keys->method('isProviderConfigured')->willReturn($configured);
    $keys->method('getUnavailabilityReason')
      ->willReturn($configured ? NULL : 'No API key is configured.');

    return $keys;
  }

  /**
   * An unconfigured gateway refuses without touching either provider.
   */
  public function testNoKeyMeansTheProviderIsNeverCalled(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $openai = $this->createMock(AiProviderInterface::class);
    $claude->expects($this->never())->method('call');
    $openai->expects($this->never())->method('call');

    $gateway = new AiGateway(
      $this->configFactory(NULL),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(FALSE),
      $claude,
      $openai,
    );

    $result = $gateway->generate('system', 'user');

    $this->assertFalse($result->success);
    $this->assertSame('No API key is configured.', $result->error);
  }

  /**
   * A named provider is the one that is called, not the default.
   *
   * `providerFor()`'s `default` arm is Claude, so a routing bug would send
   * OpenAI traffic to Claude silently.
   */
  public function testANamedProviderIsTheOneCalled(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $openai = $this->createMock(AiProviderInterface::class);
    $claude->expects($this->never())->method('call');
    $openai->expects($this->once())->method('call')->willReturn('from openai');

    $gateway = new AiGateway(
      $this->configFactory(ApiKeyManagerInterface::PROVIDER_CLAUDE),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $claude,
      $openai,
    );

    $result = $gateway->generate(
      'system',
      'user',
      NULL,
      ApiKeyManagerInterface::PROVIDER_OPENAI,
    );

    $this->assertTrue($result->success);
    $this->assertSame('from openai', $result->text);
    $this->assertSame(ApiKeyManagerInterface::PROVIDER_OPENAI, $result->provider);
  }

  /**
   * An unknown provider id falls back to the configured default.
   *
   * Pinned so that "falls back" cannot become "errors" or "always Claude".
   */
  public function testAnUnknownProviderIdFallsBackToTheDefault(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $openai = $this->createMock(AiProviderInterface::class);
    $claude->expects($this->never())->method('call');
    $openai->expects($this->once())->method('call')->willReturn('ok');

    // The default is OpenAI, not Claude, so this cannot pass through
    // providerFor()'s `default` arm.
    $gateway = new AiGateway(
      $this->configFactory(ApiKeyManagerInterface::PROVIDER_OPENAI),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $claude,
      $openai,
    );

    $result = $gateway->generate('system', 'user', NULL, 'not-a-provider');

    $this->assertTrue($result->success);
    $this->assertSame(ApiKeyManagerInterface::PROVIDER_OPENAI, $result->provider);
  }

  /**
   * With nothing configured, the default is the module's own constant.
   */
  public function testAnEmptyConfigUsesTheDefaultsConstant(): void {
    $gateway = new AiGateway(
      $this->configFactory(''),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $this->createMock(AiProviderInterface::class),
      $this->createMock(AiProviderInterface::class),
    );

    $this->assertSame(AiDefaults::PROVIDER, $gateway->getDefaultProvider());
  }

  /**
   * A missing image fails, calls nothing, and does NOT echo the path.
   *
   * Error text reaches logs and careless callers, so the absolute path must
   * not be in it.
   */
  public function testAMissingImageFailsWithoutLeakingThePath(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $openai = $this->createMock(AiProviderInterface::class);
    $claude->expects($this->never())->method('callWithImage');
    $openai->expects($this->never())->method('callWithImage');

    $gateway = new AiGateway(
      $this->configFactory(ApiKeyManagerInterface::PROVIDER_CLAUDE),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $claude,
      $openai,
    );

    $path = '/var/secret-install-path/private/uploads/nope.png';
    $result = $gateway->generate('system', 'user', $path);

    $this->assertFalse($result->success);
    $this->assertSame('Image file not found.', $result->error);
    $this->assertStringNotContainsString(
      'secret-install-path',
      (string) $result->error,
      'The absolute image path was repeated into the error text, which is '
      . 'logged verbatim and shown by careless callers.',
    );
  }

  /**
   * A provider exception becomes a failed result, not an escaped throw.
   */
  public function testAProviderExceptionBecomesAFailedResult(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $claude->method('call')
      ->willThrowException(new \RuntimeException('upstream exploded'));

    $gateway = new AiGateway(
      $this->configFactory(ApiKeyManagerInterface::PROVIDER_CLAUDE),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $claude,
      $this->createMock(AiProviderInterface::class),
    );

    $result = $gateway->generate('system', 'user');

    $this->assertFalse($result->success);
    $this->assertSame('upstream exploded', $result->error);
  }

  /**
   * An empty provider reply is a failure, not a successful empty string.
   *
   * `success` is what callers branch on.
   */
  public function testAnEmptyReplyIsAFailure(): void {
    $claude = $this->createMock(AiProviderInterface::class);
    $claude->method('call')->willReturn('');

    $gateway = new AiGateway(
      $this->configFactory(ApiKeyManagerInterface::PROVIDER_CLAUDE),
      $this->createMock(LoggerChannelInterface::class),
      $this->keys(TRUE),
      $claude,
      $this->createMock(AiProviderInterface::class),
    );

    $result = $gateway->generate('system', 'user');

    $this->assertFalse($result->success);
    $this->assertSame('Empty response from AI provider.', $result->error);
  }

}
