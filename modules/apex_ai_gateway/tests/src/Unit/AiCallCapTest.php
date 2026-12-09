<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Service\Limit\AiCallLimiter;
use Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\apex_ai_gateway\Service\Provider\ClaudeProvider;
use Drupal\apex_ai_gateway\Service\Provider\OpenAiProvider;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins where the AI call cap is enforced, and that nothing edits a prompt.
 *
 * The cap is tested on the providers, called directly, because
 * `apex_builder_ai` injects a provider and never touches the gateway.
 * `testTheProviderSendsTheWholePrompt()` asserts the bytes that reach the
 * request body, since the site owner pays for the call.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(AiCallLimiter::class)]
#[CoversClass(ClaudeProvider::class)]
#[CoversClass(OpenAiProvider::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class AiCallCapTest extends UnitTestCase {

  /**
   * A config factory answering with one model id.
   *
   * @return \Drupal\Core\Config\ConfigFactoryInterface
   *   The factory.
   */
  private function configFactory(): ConfigFactoryInterface {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn('a-model');

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return $factory;
  }

  /**
   * A key manager that always has a key.
   *
   * @return \Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface
   *   The manager.
   */
  private function keys(): ApiKeyManagerInterface {
    $keys = $this->createMock(ApiKeyManagerInterface::class);
    $keys->method('getApiKey')->willReturn('sk-a-key');

    return $keys;
  }

  /**
   * A limiter that refuses every call.
   *
   * @return \Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface
   *   The limiter.
   */
  private function refusingLimiter(): AiCallLimiterInterface {
    $limiter = $this->createMock(AiCallLimiterInterface::class);
    $limiter->method('enforce')
      ->willThrowException(new \RuntimeException('AI call limit reached'));

    return $limiter;
  }

  /**
   * The two provider classes, each named for the test output.
   *
   * @return array<string, array{class-string}>
   *   Provider class names.
   */
  public static function providerClasses(): array {
    return [
      'claude' => [ClaudeProvider::class],
      'openai' => [OpenAiProvider::class],
    ];
  }

  /**
   * A provider called directly refuses past the cap, and sends nothing.
   *
   * The `never()` on the HTTP client is the assertion that matters: a cap that
   * refuses *after* the request has gone out has already spent the money.
   *
   * @param class-string $providerClass
   *   The provider under test.
   */
  #[DataProvider('providerClasses')]
  public function testTheCapStopsADirectProviderCall(string $providerClass): void {
    $client = $this->createMock(ClientInterface::class);
    $client->expects($this->never())->method('request');

    $provider = new $providerClass(
      $client,
      $this->keys(),
      $this->configFactory(),
      $this->createMock(LoggerChannelInterface::class),
      $this->refusingLimiter(),
    );

    $this->expectException(\RuntimeException::class);
    $provider->call('system', 'user');
  }

  /**
   * The image entry point is capped too.
   *
   * Two public methods reach a vendor; capping one is capping neither.
   *
   * @param class-string $providerClass
   *   The provider under test.
   */
  #[DataProvider('providerClasses')]
  public function testTheCapStopsADirectImageCall(string $providerClass): void {
    $client = $this->createMock(ClientInterface::class);
    $client->expects($this->never())->method('request');

    $provider = new $providerClass(
      $client,
      $this->keys(),
      $this->configFactory(),
      $this->createMock(LoggerChannelInterface::class),
      $this->refusingLimiter(),
    );

    $this->expectException(\RuntimeException::class);
    // Refused before the file is looked at, so the path need not exist.
    $provider->callWithImage('system', 'user', '/no/such/image.png');
  }

  /**
   * The whole prompt reaches the request body, however long it is.
   */
  public function testTheProviderSendsTheWholePrompt(): void {
    $prompt = str_repeat('a', 2000);
    $sent = [];

    $client = $this->createMock(ClientInterface::class);
    $client->method('request')
      ->willReturnCallback(
        function (string $method, $uri, array $options = []) use (&$sent) {
          $sent = $options['json'] ?? [];
          throw new \RuntimeException('stop here; the body is what is asserted');
        },
      );

    $provider = new ClaudeProvider(
      $client,
      $this->keys(),
      $this->configFactory(),
      $this->createMock(LoggerChannelInterface::class),
      $this->createMock(AiCallLimiterInterface::class),
    );

    try {
      $provider->call('system', $prompt);
    }
    catch (\RuntimeException) {
      // Expected: the callback throws once it has captured the body.
    }

    self::assertSame(
      $prompt,
      $sent['messages'][0]['content'] ?? NULL,
      'The prompt must reach the vendor byte for byte — it is the owner\'s money.',
    );
  }

  /**
   * The limiter registers the call before it is made, and refuses over limit.
   */
  public function testTheLimiterRegistersBeforeTheCallAndRefusesOverLimit(): void {
    $account = $this->createMock(AccountInterface::class);
    $account->method('id')->willReturn(7);

    $allowing = $this->createMock(FloodInterface::class);
    $allowing->method('isAllowed')->willReturn(TRUE);
    $allowing->expects($this->once())
      ->method('register')
      ->with('apex_ai_gateway.provider_call', 3600, 'user:7');

    (new AiCallLimiter(
      $allowing,
      $account,
      $this->createMock(LoggerChannelInterface::class),
    ))->enforce();

    $refusing = $this->createMock(FloodInterface::class);
    $refusing->method('isAllowed')->willReturn(FALSE);
    $refusing->expects($this->never())->method('register');

    $this->expectException(\RuntimeException::class);
    (new AiCallLimiter(
      $refusing,
      $account,
      $this->createMock(LoggerChannelInterface::class),
    ))->enforce();
  }

}
