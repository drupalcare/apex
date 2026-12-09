<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Translation\TranslatableFields;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every translatable registry word is a literal t() call, and nothing else is.
 *
 * Translation extraction reads PHP, not JSON. The generated PatternStrings
 * states each registry word as a literal; this test compares that list with the
 * registry, in both directions, so a new or edited word that was not
 * regenerated is red, and so is a stale string left behind.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class PatternStringsDriftTest extends TestCase {

  /**
   * The registry words and the literals in the generated file agree.
   */
  public function testTheGeneratedStringsMatchTheRegistry(): void {
    $registry = $this->registry();
    $expected = TranslatableFields::collect($registry);
    $actual = $this->literals((string) file_get_contents($this->stringsFile()));

    // Controls: the registry has words, and the scan found some. Both zero
    // would read as a match.
    self::assertGreaterThanOrEqual(251, count($expected));
    self::assertGreaterThanOrEqual(251, count($actual));

    self::assertSame(
      [],
      array_values(array_diff($expected, $actual)),
      'These registry words are not in PatternStrings. Run php scripts/generate-pattern-strings.php.'
    );
    self::assertSame(
      [],
      array_values(array_diff($actual, $expected)),
      'These strings in PatternStrings are no longer in the registry. Run php scripts/generate-pattern-strings.php.'
    );
  }

  /**
   * The comparison can fail: a registry word with no literal is reported.
   */
  public function testAMissingLiteralIsReported(): void {
    $registry = $this->registry();
    $registry['patterns'][0]['summary'] = 'A sentence nobody generated a literal for.';
    $expected = TranslatableFields::collect($registry);
    $actual = $this->literals((string) file_get_contents($this->stringsFile()));

    self::assertSame(
      ['A sentence nobody generated a literal for.'],
      array_values(array_diff($expected, $actual))
    );
  }

  /**
   * No t() literal escapes a quote (a backslash would enter the catalog).
   */
  public function testNoLiteralEscapesAQuote(): void {
    $source = (string) file_get_contents($this->stringsFile());
    foreach ($this->rawLiterals($source) as $raw) {
      self::assertStringNotContainsString('\\', $raw, "A t() literal contains a backslash: $raw");
    }
  }

  /**
   * The scan reads what it should: an apostrophe string uses double quotes.
   */
  public function testTheScanReadsBothQuoteStyles(): void {
    $code = '<?php $this->t(\'plain\'); $this->t("it\'s"); $other->t(\'ignored\'); t(\'also ignored\');';
    self::assertSame(['plain', "it's"], $this->literals($code));
  }

  /**
   * The generated file.
   */
  private function stringsFile(): string {
    return dirname(__DIR__, 3) . '/src/Service/Translation/PatternStrings.php';
  }

  /**
   * The registry.
   *
   * @return array<string, mixed>
   *   The decoded registry.
   */
  private function registry(): array {
    return json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * The string literals passed to `$this->t(` in a PHP source, unquoted.
   *
   * @param string $source
   *   PHP source.
   *
   * @return list<string>
   *   The unquoted strings, in order.
   */
  private function literals(string $source): array {
    return array_map(
      static fn (string $raw): string => substr($raw, 1, -1),
      $this->rawLiterals($source),
    );
  }

  /**
   * The quoted literals passed to `$this->t(` in a PHP source.
   *
   * @param string $source
   *   PHP source.
   *
   * @return list<string>
   *   The literals including their quotes.
   */
  private function rawLiterals(string $source): array {
    $tokens = array_values(array_filter(
      token_get_all($source),
      static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE),
    ));
    $found = [];
    foreach ($tokens as $i => $token) {
      if (!is_array($token) || $token[0] !== T_VARIABLE || $token[1] !== '$this') {
        continue;
      }
      $call = array_slice($tokens, $i + 1, 4);
      if (count($call) === 4
        && is_array($call[0]) && $call[0][1] === '->'
        && is_array($call[1]) && $call[1][1] === 't'
        && $call[2] === '('
        && is_array($call[3]) && $call[3][0] === T_CONSTANT_ENCAPSED_STRING) {
        $found[] = $call[3][1];
      }
    }
    return $found;
  }

}
