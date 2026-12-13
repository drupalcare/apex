<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Security\CssUrlEscaper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shared CSS `url()` escaper.
 *
 * The suite's single owner of that rule. Two defects are pinned so a weaker
 * copy cannot come back: a missing newline strip, and an ambiguous hex escape
 * for the quote.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CssUrlEscaper::class)]
#[Group('apex')]
final class CssUrlEscaperTest extends TestCase {

  /**
   * The escaper under test.
   */
  private CssUrlEscaper $escaper;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->escaper = new CssUrlEscaper();
  }

  /**
   * An ordinary URL is returned untouched.
   */
  public function testAnOrdinaryUrlIsUnchanged(): void {
    $url = 'https://example.com/files/bg-image_1.jpg?v=abc123';

    self::assertSame($url, $this->escaper->escape($url));
  }

  /**
   * All three CSS newlines are removed, not escaped.
   *
   * This is the defect that made the rule a security boundary rather than a
   * cosmetic one. Per CSS Syntax L3 § 4.3.4 a newline inside a string token
   * produces a `<bad-string-token>`: the declaration is dropped and parsing
   * resumes on the next line *still inside the rule*, so the `}` in the
   * payload below would close the block and everything after it would be
   * parsed as an attacker-authored rule.
   *
   * @param string $newline
   *   One of the three characters CSS treats as a newline.
   */
  #[DataProvider('providerCssNewlines')]
  public function testACssNewlineCannotSurviveIntoAStringToken(
    string $newline,
  ): void {
    $payload = 'https://example.com/a.jpg' . $newline
      . '}html{background:red}' . $newline . '.x{';

    $escaped = $this->escaper->escape($payload);

    self::assertStringNotContainsString($newline, $escaped);
    self::assertSame(
      'https://example.com/a.jpg}html{background:red}.x{',
      $escaped,
    );
  }

  /**
   * The three characters CSS defines as newlines.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by character name.
   */
  public static function providerCssNewlines(): array {
    return [
      'line feed' => ["\n"],
      'carriage return' => ["\r"],
      'form feed' => ["\f"],
    ];
  }

  /**
   * Both quote styles are escaped, so either wrapper is safe.
   */
  public function testBothQuoteStylesAreEscaped(): void {
    self::assertSame(
      "a\\'b\\\"c",
      $this->escaper->escape('a\'b"c'),
    );
  }

  /**
   * A quote is escaped with a backslash, never with a hex escape.
   *
   * `\22` with no terminating space makes the CSS unescaper consume following
   * characters as hex digits: `a"bc` becomes `a\22bc`, which resolves to
   * U+22BC rather than a quote followed by `bc`. A backslash escape has no
   * such ambiguity.
   */
  public function testAQuoteIsNotEmittedAsAnAmbiguousHexEscape(): void {
    $escaped = $this->escaper->escape('a"bc');

    self::assertSame('a\\"bc', $escaped);
    self::assertStringNotContainsString('\\22', $escaped);
  }

  /**
   * A backslash is doubled once, not twice.
   *
   * The doubling pass runs before the quote passes, so the backslashes those
   * passes introduce are not themselves doubled. Getting this order wrong
   * would turn `\"` into `\\"` and re-expose the quote.
   */
  public function testABackslashIsDoubledExactlyOnce(): void {
    self::assertSame('a\\\\b', $this->escaper->escape('a\\b'));
    self::assertSame('\\\\\\"', $this->escaper->escape('\\"'));
  }

  /**
   * An empty string round-trips.
   */
  public function testAnEmptyStringIsUnchanged(): void {
    self::assertSame('', $this->escaper->escape(''));
  }

}
