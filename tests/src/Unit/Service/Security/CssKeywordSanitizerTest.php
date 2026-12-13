<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shared CSS keyword allowlist.
 *
 * The suite's single owner of that rule. The behaviors pinned are strict
 * comparison, and a fallback that is returned rather than the input being
 * repaired.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CssKeywordSanitizer::class)]
#[Group('apex')]
final class CssKeywordSanitizerTest extends TestCase {

  /**
   * The sanitizer under test.
   */
  private CssKeywordSanitizer $sanitizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sanitizer = new CssKeywordSanitizer();
  }

  /**
   * An allowed keyword is returned unchanged.
   */
  public function testAnAllowedKeywordPassesThrough(): void {
    self::assertSame(
      'dashed',
      $this->sanitizer->sanitize('dashed', ['solid', 'dashed'], 'solid'),
    );
  }

  /**
   * Anything outside the set yields the fallback, never a repaired value.
   *
   * @param mixed $value
   *   The stored value.
   */
  #[DataProvider('rejectedProvider')]
  public function testAnythingElseYieldsTheFallback(mixed $value): void {
    self::assertSame(
      'solid',
      $this->sanitizer->sanitize($value, ['solid', 'dashed', '0'], 'solid'),
      'A rejected value must return the fallback verbatim.',
    );
  }

  /**
   * Provides values that must never be accepted.
   *
   * The numeric cases are the reason the comparison is strict: with loose
   * comparison PHP matches 0 against the string '0', and before PHP 8 would
   * have matched it against any non-numeric keyword too.
   *
   * @return array<string, array{mixed}>
   *   Test cases.
   */
  public static function rejectedProvider(): array {
    return [
      'rule breakout' => ['solid}html{display:none'],
      'declaration injection' => ['solid;position:fixed'],
      'unoffered keyword' => ['groove'],
      'case variant' => ['Solid'],
      'padded' => [' solid'],
      'empty string' => [''],
      'null' => [NULL],
      'array' => [['solid']],
      'integer zero' => [0],
      'boolean true' => [TRUE],
    ];
  }

  /**
   * The fallback is returned as given, without being re-checked.
   *
   * The fallback is the calling module's own default, not untrusted input;
   * re-checking it would mean a module whose default sits outside the offered
   * set silently renders an empty string instead of its default.
   */
  public function testTheFallbackIsNotReCheckedAgainstTheSet(): void {
    self::assertSame(
      'inherit',
      $this->sanitizer->sanitize('hostile', ['solid'], 'inherit'),
    );
  }

  /**
   * An empty allowed set rejects everything.
   */
  public function testAnEmptySetRejectsEverything(): void {
    self::assertSame('solid', $this->sanitizer->sanitize('solid', [], 'solid'));
  }

}
