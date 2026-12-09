<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use Drupal\apex\Service\Security\CssClassValidator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * One bad token must not take the valid classes down with it.
 *
 * A builder who types `hero-band url(x)` must keep `hero-band`: dropping the
 * good classes buys no safety, since every dangerous pattern needs a
 * character the class-name format forbids, so the per-token check rejects it
 * on its own.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CssClassValidator::class)]
#[Group('apex')]
final class CssClassRejectionTest extends UnitTestCase {

  /**
   * A hostile token is dropped and its innocent neighbors survive.
   *
   * @param string $input
   *   The raw class string as typed.
   * @param string $expected
   *   What must reach the markup.
   */
  #[DataProvider('mixedInputProvider')]
  public function testValidClassesSurviveABadNeighbor(string $input, string $expected): void {
    self::assertSame($expected, $this->validator()->sanitize($input));
  }

  /**
   * Provides class strings mixing valid and rejected tokens.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function mixedInputProvider(): array {
    return [
      'url() beside a valid class' => ['hero-band url(x)', 'hero-band'],
      'javascript: beside two valid' => ['a-one javascript:alert(1) a-two', 'a-one a-two'],
      'script tag in the middle' => ['lead <script mid', 'lead mid'],
      'entity beside a valid class' => ['card &#x27;', 'card'],
      'expression() last' => ['band expression(x)', 'band'],
      'leading digit is still refused' => ['9lives ok-class', 'ok-class'],
      'all valid is untouched' => ['a b__c c--d', 'a b__c c--d'],
      'all invalid yields nothing' => ['url(x) javascript:y', ''],
    ];
  }

  /**
   * Every dangerous pattern is refused on its own, without a neighbor.
   *
   * The control for the test above: if a hostile token could pass the
   * per-token check, keeping its neighbors would be keeping it too.
   *
   * @param string $hostile
   *   A token that must never reach the markup.
   */
  #[DataProvider('hostileTokenProvider')]
  public function testAHostileTokenIsRefusedAlone(string $hostile): void {
    self::assertSame('', $this->validator()->sanitize($hostile));
  }

  /**
   * Provides tokens that must never survive sanitization.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function hostileTokenProvider(): array {
    return [
      'javascript' => ['javascript:alert(1)'],
      'vbscript' => ['vbscript:x'],
      'data uri' => ['data:text/html'],
      'expression' => ['expression(alert(1))'],
      'behavior' => ['behavior:url(x)'],
      'url' => ['url(//evil)'],
      'event handler' => ['onclick=alert(1)'],
      'style open' => ['<style'],
      'script open' => ['<script'],
      'entity' => ['&#x27'],
    ];
  }

  /**
   * GetRejectedClasses names what was dropped, and nothing that was kept.
   */
  public function testGetRejectedClassesNamesOnlyTheDropped(): void {
    $validator = $this->validator();

    self::assertSame(
      ['url(x)', '9lives'],
      $validator->getRejectedClasses('hero-band url(x) 9lives keep-me'),
    );
    self::assertSame(
      [],
      $validator->getRejectedClasses('all good-classes here'),
      'A string with nothing wrong must report nothing rejected, or the form '
      . 'would refuse a save it should accept.',
    );
  }

  /**
   * Builds the validator with a logger that records nothing.
   *
   * @return \Drupal\apex\Service\Security\CssClassValidator
   *   The service under test.
   */
  private function validator(): CssClassValidator {
    return new CssClassValidator($this->createMock(LoggerInterface::class));
  }

}
