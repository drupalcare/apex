<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Service\Catalog\ModelCatalog;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Pins how long a model list is kept, and what it is keyed on.
 *
 * Covers three things invisible from outside because the form renders either
 * way: the fallback list is not cached for a day, entries carry the settings
 * config cache tag, and a non-Guzzle exception from the response stream falls
 * back instead of escaping '#options'.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ModelCatalog::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class ModelCatalogCacheTest extends UnitTestCase {

  /**
   * The request time every case is anchored to.
   */
  private const NOW = 1000000;

  /**
   * Builds a catalogue whose cache set() call is recorded.
   *
   * @param \GuzzleHttp\ClientInterface $client
   *   The HTTP client to answer with.
   * @param string|null $apiKey
   *   The key the manager reports, or NULL for "no key configured".
   * @param array<int, mixed> $recorded
   *   Receives the arguments of the single expected set() call.
   *
   * @return \Drupal\apex_ai_gateway\Service\Catalog\ModelCatalog
   *   The catalogue under test.
   */
  private function catalog(
    ClientInterface $client,
    ?string $apiKey,
    array &$recorded,
  ): ModelCatalog {
    $keys = $this->createMock(ApiKeyManagerInterface::class);
    $keys->method('getApiKey')->willReturn($apiKey);

    $cache = $this->createMock(CacheBackendInterface::class);
    $cache->method('get')->willReturn(FALSE);
    $cache->expects($this->once())
      ->method('set')
      ->willReturnCallback(
        function (
          string $cid,
          mixed $data,
          int $expire = CacheBackendInterface::CACHE_PERMANENT,
          array $tags = [],
        ) use (&$recorded): void {
          $recorded = [$cid, $data, $expire, $tags];
        },
      );

    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(self::NOW);

    return new ModelCatalog(
      $client,
      $keys,
      $cache,
      $time,
      $this->createMock(LoggerChannelInterface::class),
    );
  }

  /**
   * An HTTP client that returns one JSON body.
   *
   * @param string $body
   *   The raw response body.
   *
   * @return \GuzzleHttp\ClientInterface
   *   The client.
   */
  private function clientReturning(string $body): ClientInterface {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('getContents')->willReturn($body);

    $response = $this->createMock(ResponseInterface::class);
    $response->method('getBody')->willReturn($stream);

    $client = $this->createMock(ClientInterface::class);
    $client->method('request')->willReturn($response);

    return $client;
  }

  /**
   * An HTTP client whose response body throws when read.
   *
   * This is the shape GuzzleException does not cover: the request succeeded and
   * the stream failed.
   *
   * @return \GuzzleHttp\ClientInterface
   *   The client.
   */
  private function clientWithUnreadableBody(): ClientInterface {
    $stream = $this->createMock(StreamInterface::class);
    $stream->method('getContents')
      ->willThrowException(new \RuntimeException('Unable to read stream'));

    $response = $this->createMock(ResponseInterface::class);
    $response->method('getBody')->willReturn($stream);

    $client = $this->createMock(ClientInterface::class);
    $client->method('request')->willReturn($response);

    return $client;
  }

  /**
   * A vendor-supplied list is held for a day.
   */
  public function testAFetchedListIsCachedForADay(): void {
    $recorded = [];
    $options = $this->catalog(
      $this->clientReturning(
        '{"data":[{"id":"claude-sonnet-5","display_name":"Sonnet 5"}]}',
      ),
      'sk-real-key',
      $recorded,
    )->getModelOptions(ApiKeyManagerInterface::PROVIDER_CLAUDE);

    self::assertArrayHasKey('claude-sonnet-5', $options);
    self::assertSame(self::NOW + 86400, $recorded[2]);
  }

  /**
   * The offline fallback is held for minutes, not a day.
   *
   * Catches a fallback given CACHE_MAX_AGE, which would pin the shipped list
   * for a day after a keyless first visit.
   */
  public function testTheFallbackIsCachedForMinutesNotADay(): void {
    $recorded = [];
    $options = $this->catalog(
      $this->createMock(ClientInterface::class),
      // No key, so nothing is fetched at all.
      NULL,
      $recorded,
    )->getModelOptions(ApiKeyManagerInterface::PROVIDER_CLAUDE);

    self::assertNotEmpty($options, 'The form must always have options.');
    self::assertSame(self::NOW + 300, $recorded[2]);
    self::assertLessThan(
      self::NOW + 86400,
      $recorded[2],
      'A fallback held as long as a fetched list is the original defect.',
    );
  }

  /**
   * Every entry carries the settings object's own cache tag.
   *
   * Config::save() invalidates 'config:<name>', so saving a key refreshes the
   * list.
   */
  public function testTheEntryIsInvalidatedByTheSettingsItReads(): void {
    $recorded = [];
    $this->catalog(
      $this->createMock(ClientInterface::class),
      NULL,
      $recorded,
    )->getModelOptions(ApiKeyManagerInterface::PROVIDER_OPENAI);

    self::assertContains('config:apex_ai_gateway.settings', $recorded[3]);
  }

  /**
   * A body that cannot be read falls back instead of escaping.
   *
   * A \RuntimeException from the stream is not a GuzzleException.
   */
  public function testAnUnreadableResponseBodyDoesNotEscape(): void {
    $recorded = [];
    $options = $this->catalog(
      $this->clientWithUnreadableBody(),
      'sk-real-key',
      $recorded,
    )->getModelOptions(ApiKeyManagerInterface::PROVIDER_CLAUDE);

    self::assertNotEmpty($options);
    self::assertSame(self::NOW + 300, $recorded[2]);
  }

  /**
   * A transport failure still falls back.
   */
  public function testATransportFailureStillFallsBack(): void {
    $client = $this->createMock(ClientInterface::class);
    $client->method('request')
      ->willThrowException(new ConnectException('Connection refused', new Request('GET', 'https://api.anthropic.com/v1/models')));

    $recorded = [];
    $options = $this->catalog($client, 'sk-real-key', $recorded)
      ->getModelOptions(ApiKeyManagerInterface::PROVIDER_CLAUDE);

    self::assertNotEmpty($options);
    self::assertSame(self::NOW + 300, $recorded[2]);
  }

}
