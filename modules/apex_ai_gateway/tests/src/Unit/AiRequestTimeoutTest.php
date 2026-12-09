<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\AiDefaults;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The provider timeout can never outlive the PHP request that made it.
 *
 * Providers are called from synchronous requests and stock PHP has
 * `max_execution_time = 30`, so an unclamped 180-second timeout would let PHP
 * die before `SchemeAiController` could log and return a clean JSON error.
 */
#[Group('apex')]
final class AiRequestTimeoutTest extends TestCase {

  /**
   * The value `max_execution_time` had before a test changed it.
   */
  private string $originalLimit;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->originalLimit = (string) ini_get('max_execution_time');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    ini_set('max_execution_time', $this->originalLimit);
    parent::tearDown();
  }

  /**
   * The timeout stays under the PHP limit, with a margin to render the error.
   */
  public function testTheTimeoutIsClampedBelowThePhpLimit(): void {
    ini_set('max_execution_time', '30');

    $timeout = AiDefaults::requestTimeout();

    $this->assertLessThan(
      30,
      $timeout,
      'A timeout at or above max_execution_time is unreachable: PHP ends the '
      . 'request before the HTTP client gives up, so the module never runs its '
      . 'own error path.',
    );
    $this->assertSame(25, $timeout);
  }

  /**
   * An unlimited PHP limit gets the full timeout, not a clamped one.
   *
   * `max_execution_time = 0` means no limit (CLI, or a host that disabled it).
   */
  public function testAnUnlimitedPhpLimitGetsTheFullTimeout(): void {
    ini_set('max_execution_time', '0');

    $this->assertSame(AiDefaults::REQUEST_TIMEOUT, AiDefaults::requestTimeout());
  }

  /**
   * A very small PHP limit still leaves a usable timeout rather than zero.
   *
   * Without the floor, a limit of 3 gives -2, which Guzzle treats as no
   * timeout.
   */
  public function testAVerySmallPhpLimitStillLeavesAUsableTimeout(): void {
    ini_set('max_execution_time', '3');

    $this->assertGreaterThan(0, AiDefaults::requestTimeout());
    $this->assertSame(5, AiDefaults::requestTimeout());
  }

  /**
   * A generous PHP limit never inflates the timeout past its own ceiling.
   */
  public function testAGenerousPhpLimitDoesNotInflateTheTimeout(): void {
    ini_set('max_execution_time', '600');

    $this->assertSame(AiDefaults::REQUEST_TIMEOUT, AiDefaults::requestTimeout());
  }

}
