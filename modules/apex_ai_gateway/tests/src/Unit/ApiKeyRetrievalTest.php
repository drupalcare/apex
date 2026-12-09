<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Service\Key\ApiKeyManager;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * How the key manager behaves when the key is missing, broken, or hostile.
 *
 * Mostly failure branches. The `key` module is optional, so the repository is
 * typed `?object` and every access is guarded (NULL repository,
 * `method_exists()`, a `catch`). A throwing key backend must log and return
 * NULL rather than fatal the page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApiKeyManager::class)]
#[Group('apex_ai_gateway')]
#[Group('apex')]
final class ApiKeyRetrievalTest extends UnitTestCase {

  /**
   * A config factory answering with one stored key id for every lookup.
   *
   * @param string|null $keyId
   *   The configured key id, or NULL.
   *
   * @return \Drupal\Core\Config\ConfigFactoryInterface
   *   The factory.
   */
  private function configFactory(?string $keyId): ConfigFactoryInterface {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn($keyId);

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('get')->willReturn($config);

    return $factory;
  }

  /**
   * With no key module installed there is no key, and no error.
   *
   * The module must behave on a site without the `key` module.
   */
  public function testWithoutTheKeyModuleThereIsNoKey(): void {
    $manager = new ApiKeyManager(
      $this->configFactory('some_key_id'),
      $this->createMock(LoggerChannelInterface::class),
      NULL,
    );

    $this->assertFalse($manager->isKeyModuleAvailable());
    $this->assertNull($manager->getApiKey(ApiKeyManagerInterface::PROVIDER_CLAUDE));
    $this->assertFalse(
      $manager->isProviderConfigured(ApiKeyManagerInterface::PROVIDER_CLAUDE),
    );
  }

  /**
   * An unknown provider id yields no key.
   *
   * Covers the `default => NULL` arm of `getApiKey()`'s `match`.
   */
  public function testAnUnknownProviderHasNoKey(): void {
    $repository = new class {

      /**
       * Never reached: an unknown provider short-circuits before lookup.
       */
      public function getKey(string $id): ?object {
        throw new \LogicException('The repository must not be consulted.');
      }

    };

    $manager = new ApiKeyManager(
      $this->configFactory('some_key_id'),
      $this->createMock(LoggerChannelInterface::class),
      $repository,
    );

    $this->assertNull($manager->getApiKey('not-a-provider'));
  }

  /**
   * A configured key is returned, and it is trimmed.
   *
   * Control for the NULL cases above. Trimmed because a pasted key often
   * carries a trailing newline.
   */
  public function testAConfiguredKeyComesBackTrimmed(): void {
    $key = new class {

      /**
       * The stored value, as a careless paste leaves it.
       */
      public function getKeyValue(): string {
        return "  sk-the-real-key\n";
      }

    };
    $repository = new class($key) {

      public function __construct(private readonly object $key) {}

      /**
       * Returns the stored key object.
       */
      public function getKey(string $id): object {
        return $this->key;
      }

    };

    $manager = new ApiKeyManager(
      $this->configFactory('claude_key'),
      $this->createMock(LoggerChannelInterface::class),
      $repository,
    );

    $this->assertSame(
      'sk-the-real-key',
      $manager->getApiKey(ApiKeyManagerInterface::PROVIDER_CLAUDE),
    );
    $this->assertTrue($manager->isKeyModuleAvailable());
  }

  /**
   * A stored-but-empty key value is NULL, not an empty string.
   *
   * An empty string would reach a request header as a vendor auth failure.
   */
  public function testAnEmptyStoredValueIsNull(): void {
    $key = new class {

      /**
       * A key row that exists with nothing in it.
       */
      public function getKeyValue(): string {
        return '';
      }

    };
    $repository = new class($key) {

      public function __construct(private readonly object $key) {}

      /**
       * Returns the stored key object.
       */
      public function getKey(string $id): object {
        return $this->key;
      }

    };

    $manager = new ApiKeyManager(
      $this->configFactory('claude_key'),
      $this->createMock(LoggerChannelInterface::class),
      $repository,
    );

    $this->assertNull(
      $manager->getApiKey(ApiKeyManagerInterface::PROVIDER_CLAUDE),
    );
  }

  /**
   * A throwing key repository logs and returns NULL rather than escaping.
   *
   * A failing key backend must not fatal the page.
   */
  public function testAThrowingRepositoryIsLoggedAndYieldsNoKey(): void {
    $repository = new class {

      /**
       * A backend that is present but broken.
       */
      public function getKey(string $id): object {
        throw new \RuntimeException('key backend unavailable');
      }

    };

    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())->method('error');

    $manager = new ApiKeyManager(
      $this->configFactory('claude_key'),
      $logger,
      $repository,
    );

    $this->assertNull(
      $manager->getApiKey(ApiKeyManagerInterface::PROVIDER_CLAUDE),
    );
  }

  /**
   * A repository object with no getKey() is refused, not called blindly.
   *
   * The repository is typed `?object`, so `method_exists()` guards its shape.
   */
  public function testARepositoryWithoutGetKeyIsRefused(): void {
    $manager = new ApiKeyManager(
      $this->configFactory('claude_key'),
      $this->createMock(LoggerChannelInterface::class),
      new \stdClass(),
    );

    $this->assertNull(
      $manager->getApiKey(ApiKeyManagerInterface::PROVIDER_CLAUDE),
    );
  }

}
