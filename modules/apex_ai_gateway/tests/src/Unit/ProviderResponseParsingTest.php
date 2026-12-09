<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface;
use Drupal\apex_ai_gateway\Service\Provider\ClaudeProvider;
use Drupal\apex_ai_gateway\Service\Provider\OpenAiProvider;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * What each provider does with a response body it did not expect.
 *
 * The response body arrives over the network from a third party and `call()`
 * is declared `: string`. A `content` that is present but the wrong type (an
 * array or object) passes a bare `??` and would raise a TypeError past the
 * GuzzleException catch. Both providers run through every case, since they
 * once diverged. The HTTP client is mocked, as in `AiCallCapTest`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ClaudeProvider::class)]
#[CoversClass(OpenAiProvider::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class ProviderResponseParsingTest extends UnitTestCase {

  /**
   * Builds a provider whose HTTP client returns one canned body.
   *
   * @param class-string $providerClass
   *   The provider to construct.
   * @param string $rawBody
   *   The exact bytes the "API" answers with.
   *
   * @return \Drupal\apex_ai_gateway\Service\Provider\AiProviderInterface
   *   The provider under test.
   */
  private function providerReturning(string $providerClass, string $rawBody): object {
    $client = $this->createMock(ClientInterface::class);
    $client->method('request')->willReturn(new Response(200, [], $rawBody));

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn('a-model');
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    $keys = $this->createMock(ApiKeyManagerInterface::class);
    $keys->method('getApiKey')->willReturn('sk-a-key');

    return new $providerClass(
      $client,
      $keys,
      $factory,
      $this->createMock(LoggerChannelInterface::class),
      $this->createMock(AiCallLimiterInterface::class),
    );
  }

  /**
   * Response bodies no provider should choke on.
   *
   * @return array<string, array{string}>
   *   Raw response bodies, keyed by what is wrong with them.
   */
  public static function malformedBodies(): array {
    return [
      'not JSON at all'        => ['definitely not json'],
      'JSON null'              => ['null'],
      'a bare string'          => ['"hello"'],
      'a bare int'             => ['42'],
      'a bare boolean'         => ['true'],
      'a list'                 => ['[1,2,3]'],
      'an empty object'        => ['{}'],
      'content is an array'    => ['{"choices":[{"message":{"content":[1,2]}}],"content":[{"type":"text","text":[1,2]}]}'],
      'content is an object'   => ['{"choices":[{"message":{"content":{"a":1}}}],"content":[{"type":"text","text":{"a":1}}]}'],
      'content is an int'      => ['{"choices":[{"message":{"content":7}}],"content":[{"type":"text","text":7}]}'],
    ];
  }

  /**
   * The two providers, named for the test output.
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
   * Every malformed body yields a string, from both providers.
   *
   * The value's type is the defect, not its content, hence `assertIsString()`.
   *
   * @param class-string $providerClass
   *   The provider under test.
   * @param string $rawBody
   *   The canned response body.
   */
  #[DataProvider('malformedBodiesAcrossProviders')]
  public function testAMalformedBodyStillYieldsAString(string $providerClass, string $rawBody): void {
    $provider = $this->providerReturning($providerClass, $rawBody);

    $result = $provider->call('system', 'user');

    $this->assertIsString(
      $result,
      'A malformed response body did not produce a string, so call() breaks '
      . 'its own : string contract and raises a TypeError past the '
      . 'GuzzleException catch.',
    );

    // Must not be the word "Array": a (string) cast of a non-string would turn
    // a malformed response into content, and assertIsString() accepts it.
    $this->assertNotSame(
      'Array',
      $result,
      'A non-string value was cast to string instead of rejected, so a '
      . 'malformed response became the literal content "Array".',
    );
  }

  /**
   * The cross product of both providers and every malformed body.
   *
   * @return array<string, array{class-string, string}>
   *   Provider class and raw body.
   */
  public static function malformedBodiesAcrossProviders(): array {
    $cases = [];
    foreach (self::providerClasses() as $providerName => [$class]) {
      foreach (self::malformedBodies() as $bodyName => [$raw]) {
        $cases[$providerName . ': ' . $bodyName] = [$class, $raw];
      }
    }

    return $cases;
  }

  /**
   * Control: a well-formed body still returns its text.
   *
   * Without it, a provider returning `''` unconditionally would pass above.
   *
   * @param class-string $providerClass
   *   The provider under test.
   */
  #[DataProvider('providerClasses')]
  public function testAWellFormedBodyStillReturnsItsText(string $providerClass): void {
    $body = $providerClass === OpenAiProvider::class
      ? '{"choices":[{"message":{"content":"the real answer"}}]}'
      : '{"content":[{"type":"text","text":"the real answer"}]}';

    $provider = $this->providerReturning($providerClass, $body);

    $this->assertSame(
      'the real answer',
      $provider->call('system', 'user'),
      'The guard swallowed a valid response, so the malformed-body '
      . 'assertions prove nothing.',
    );
  }

}
