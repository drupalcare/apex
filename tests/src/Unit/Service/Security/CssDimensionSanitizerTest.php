<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * Tests the shared CSS dimension sanitizer.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CssDimensionSanitizer::class)]
#[Group('apex')]
final class CssDimensionSanitizerTest extends UnitTestCase {

  /**
   * The sanitizer under test.
   */
  private CssDimensionSanitizerInterface $sanitizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sanitizer = new CssDimensionSanitizer(new NullLogger());
  }

  /**
   * Tests length sanitization, unit allowlisting, clamping, and rejection.
   *
   * @param mixed $value
   *   The raw value.
   * @param list<string> $units
   *   The allowed units.
   * @param float $min
   *   Minimum value.
   * @param float $max
   *   Maximum value.
   * @param string $fallback
   *   The fallback value.
   * @param string $expected
   *   The expected result.
   */
  #[DataProvider('provideLength')]
  public function testSanitizeLength(
    mixed $value,
    array $units,
    float $min,
    float $max,
    string $fallback,
    string $expected,
  ): void {
    $this->assertSame(
      $expected,
      $this->sanitizer->sanitizeLength($value, $units, $min, $max, $fallback),
    );
  }

  /**
   * Data provider for testSanitizeLength().
   *
   * @return array<string, array{mixed, list<string>, float, float, string, string}>
   *   Test cases.
   */
  public static function provideLength(): array {
    return [
      'valid px' => ['1400px', ['px', 'rem'], 0.0, 5000.0, '0px', '1400px'],
      'valid rem' => ['100rem', ['px', 'rem'], 0.0, 200.0, '0rem', '100rem'],
      'space before unit' => ['1400 px', ['px'], 0.0, 5000.0, '0px', '1400px'],
      'uppercase unit' => ['20PX', ['px'], 0.0, 100.0, '1px', '20px'],
      'percent' => ['50%', ['%'], 0.0, 100.0, '0%', '50%'],
      'clamp above max' => ['9999px', ['px'], 0.0, 1000.0, '0px', '1000px'],
      'clamp below min' => ['-50px', ['px'], 0.0, 1000.0, '0px', '0px'],
      'decimal trimmed' => ['1.50rem', ['rem'], 0.0, 10.0, '1rem', '1.5rem'],
      'disallowed unit' => ['10vh', ['px', 'rem'], 0.0, 100.0, '1rem', '1rem'],
      'bare number rejected' => ['16', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'int rejected' => [16, ['px'], 0.0, 100.0, '1rem', '1rem'],
      'injection semicolon' => ['10px;x:1', ['px'], 0.0, 9.0, '1rem', '1rem'],
      'injection url' => ['url(x.png)', ['px'], 0.0, 9.0, '1rem', '1rem'],
      'empty string' => ['', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'null' => [NULL, ['px'], 0.0, 100.0, '1rem', '1rem'],
      'leading garbage' => ['x10px', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'trailing garbage' => ['10px!', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'second value after space' => ['10px 20px', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'mixed-case unit' => ['20Px', ['px'], 0.0, 100.0, '1rem', '20px'],
      'uppercase allowed unit' => ['20px', ['PX'], 0.0, 100.0, '1rem', '20px'],
      'surrounding space trimmed' => ["  20px\n", ['px'], 0.0, 100.0, '1rem', '20px'],
      'whitespace only' => ['   ', ['px'], 0.0, 100.0, '1rem', '1rem'],
      'four decimals kept' => ['1.23456rem', ['rem'], 0.0, 10.0, '1rem', '1.2346rem'],
      'trailing dot rejected' => ['1.px', ['px'], 0.0, 100.0, '1rem', '1rem'],
      // (float) of 309+ digits is INF; with no max the clamp keeps it.
      'over-long number with no max' => [str_repeat('9', 400) . 'px', ['px'], 0.0, INF, '1px', '1px'],
      // Past PHP_INT_MAX an (int) cast is undefined; print a plain decimal.
      'finite number past int range' => ['10000000000000000000px', ['px'], 0.0, INF, '1px', '10000000000000000000px'],
    ];
  }

  /**
   * Tests unitless numeric clamping and rejection.
   *
   * @param mixed $value
   *   The raw value.
   * @param float $min
   *   Minimum value.
   * @param float $max
   *   Maximum value.
   * @param float $fallback
   *   The fallback value.
   * @param float $expected
   *   The expected result.
   */
  #[DataProvider('provideNumber')]
  public function testSanitizeNumber(
    mixed $value,
    float $min,
    float $max,
    float $fallback,
    float $expected,
  ): void {
    $this->assertSame(
      $expected,
      $this->sanitizer->sanitizeNumber($value, $min, $max, $fallback),
    );
  }

  /**
   * Data provider for testSanitizeNumber().
   *
   * @return array<string, array{mixed, float, float, float, float}>
   *   Test cases.
   */
  public static function provideNumber(): array {
    return [
      'numeric string' => ['0.5', 0.0, 1.0, 1.0, 0.5],
      'int input' => [3, 0.0, 10.0, 1.0, 3.0],
      'float input' => [2.5, 0.0, 10.0, 1.0, 2.5],
      'clamp high' => ['999', 1.0, 100.0, 50.0, 100.0],
      'clamp low' => ['-5', 0.0, 100.0, 50.0, 0.0],
      'non-numeric' => ['abc', 0.0, 100.0, 42.0, 42.0],
      'injection' => ['1;evil', 0.0, 100.0, 42.0, 42.0],
      'empty' => ['', 0.0, 100.0, 42.0, 42.0],
      'null' => [NULL, 0.0, 100.0, 42.0, 42.0],
      // is_numeric() accepts '1e309' and the cast gives INF.
      'overflow to INF with no max' => ['1e309', 0.0, INF, 1.0, 1.0],
    ];
  }

  /**
   * Tests that rejections log once, trimmed to 50 bytes, and blanks never log.
   */
  public function testRejectionLogging(): void {
    $records = [];
    $logger = new class($records) extends AbstractLogger {

      /**
       * Constructs the recording logger.
       *
       * @param list<array{string, array<string, mixed>}> $records
       *   Receives each logged record.
       */
      public function __construct(private array &$records) {}

      /**
       * {@inheritdoc}
       */
      public function log(mixed $level, string|\Stringable $message, array $context = []): void {
        $this->records[] = [(string) $message, $context];
      }

    };
    $sanitizer = new CssDimensionSanitizer($logger);

    $sanitizer->sanitizeLength('10px;x', ['px'], 0.0, 100.0, '1px');
    $this->assertCount(1, $records);
    $this->assertSame('length', $records[0][1]['@kind']);

    $sanitizer->sanitizeLength('  ', ['px'], 0.0, 100.0, '1px');
    $this->assertCount(1, $records, 'A blank value is not a rejection.');

    $sanitizer->sanitizeLength(str_repeat('a', 80), ['px'], 0.0, 100.0, '1px');
    $this->assertCount(2, $records);
    $this->assertSame(50, strlen($records[1][1]['@value']));
  }

  /**
   * Tests time normalization to milliseconds, clamping, and rejection.
   *
   * @param mixed $value
   *   The raw value.
   * @param float $min
   *   Minimum milliseconds.
   * @param float $max
   *   Maximum milliseconds.
   * @param string $fallback
   *   The fallback value.
   * @param string $expected
   *   The expected result.
   */
  #[DataProvider('provideTime')]
  public function testSanitizeTime(
    mixed $value,
    float $min,
    float $max,
    string $fallback,
    string $expected,
  ): void {
    $this->assertSame(
      $expected,
      $this->sanitizer->sanitizeTime($value, $min, $max, $fallback),
    );
  }

  /**
   * Data provider for testSanitizeTime().
   *
   * @return array<string, array{mixed, float, float, string, string}>
   *   Test cases.
   */
  public static function provideTime(): array {
    return [
      'milliseconds' => ['300ms', 0.0, 10000.0, '0ms', '300ms'],
      'seconds' => ['0.5s', 0.0, 10000.0, '0ms', '500ms'],
      'bare number is ms' => ['250', 0.0, 10000.0, '0ms', '250ms'],
      'clamp high' => ['99999ms', 0.0, 8000.0, '0ms', '8000ms'],
      'clamp low' => ['-100ms', 0.0, 8000.0, '0ms', '0ms'],
      'seconds clamped' => ['20s', 0.0, 8000.0, '0ms', '8000ms'],
      'injection' => ['1s;x', 0.0, 8000.0, '300ms', '300ms'],
      'null' => [NULL, 0.0, 8000.0, '300ms', '300ms'],
      'leading garbage' => ['x300ms', 0.0, 8000.0, '1ms', '1ms'],
      'trailing garbage' => ['300msx', 0.0, 8000.0, '1ms', '1ms'],
      'uppercase seconds' => ['0.5S', 0.0, 10000.0, '0ms', '500ms'],
      'uppercase milliseconds' => ['300MS', 0.0, 10000.0, '0ms', '300ms'],
      'surrounding space trimmed' => ['  300ms  ', 0.0, 10000.0, '0ms', '300ms'],
      'whitespace only' => ['   ', 0.0, 8000.0, '1ms', '1ms'],
      'over-long number with no max' => [str_repeat('9', 400) . 'ms', 0.0, INF, '300ms', '300ms'],
      // 1e306 is finite; the seconds-to-ms multiply makes it INF.
      'seconds that overflow with no max' => ['1' . str_repeat('0', 306) . 's', 0.0, INF, '300ms', '300ms'],
    ];
  }

}
