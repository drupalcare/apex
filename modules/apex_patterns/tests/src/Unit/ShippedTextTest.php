<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Nothing about the project that built the registry ships inside it.
 *
 * The registry is read by every site that installs the module and rendered on
 * its sections page. Release-gate records, quotes from the maintainer, the
 * project's site names, its test sites and its authoring tool belong to the
 * project, not to the product.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class ShippedTextTest extends TestCase {

  /**
   * Words and shapes that mark project-internal text.
   */
  private const INTERNAL = '/RELEASE GATE|NOT MEASURED LIVE|NOT READY|FIXED AND PASSED|maintainer|apexpkg|apex_author|apex_sites|apex\.local|\.local\b|pattern-lab|lab page|rebuild-and-compare|\bfleet\b|\bof [0-9a-f]{7}\b|\bdecision D\d+|\bD\d+:|thirteen|13 sites|SectionBuilder|PbSl|READ OFF THE LIVE|catalog layer|\b20\d\d-\d\d-\d\d\b|\b(associations|nonprofit|saas|healthcare)\b|alaa-|site-files|apex-author|UNTIL \d/i';

  /**
   * No string in the shipped registry carries project-internal text.
   */
  public function testTheRegistryCarriesNoProjectInternalText(): void {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    // The registry's own release date is metadata, not prose.
    unset($registry['registry']);

    $strings = $this->strings($registry);
    // Control: the walk reached the prose (hundreds of strings).
    self::assertGreaterThan(1000, count($strings));
    $bad = [];
    foreach ($strings as $path => $text) {
      if (!$this->isSiteTypeWord($path, $text) && preg_match(self::INTERNAL, $text) === 1) {
        $bad[] = $path . ': ' . substr($text, 0, 80);
      }
    }
    self::assertSame([], $bad, "Project-internal text in the shipped registry:\n" . implode("\n", $bad));
    self::assertArrayNotHasKey('home_page_rules', $registry['conventions']);
    foreach ($registry['patterns'] as $pattern) {
      self::assertArrayNotHasKey('stylesheet', $pattern['authoring'] ?? [], $pattern['id']);
      self::assertArrayNotHasKey('dropped', $pattern, $pattern['id']);
    }
  }

  /**
   * The sample content carries no project-internal text either.
   *
   * It ships to every site and shows on the library page.
   */
  public function testTheSamplesCarryNoProjectInternalText(): void {
    $samples = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/samples.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    unset($samples['$schema']);

    $strings = $this->strings($samples);
    // Control: the walk reached the words and the image entries.
    self::assertGreaterThan(40, count($strings));
    $bad = [];
    foreach ($strings as $path => $text) {
      if (preg_match(self::INTERNAL, $text) === 1) {
        $bad[] = $path . ': ' . substr($text, 0, 80);
      }
    }
    self::assertSame([], $bad, "Project-internal text in the shipped samples:\n" . implode("\n", $bad));
  }

  /**
   * The check can fail: planted text of each kind is caught.
   */
  public function testThePatternCatchesEachKindOfInternalText(): void {
    $plants = [
      'RELEASE GATE PASSED 2026-09-26, all six',
      'The maintainer chose this.',
      'rebuild-and-compare 181 of 181',
      'placed on a lab page',
      'apex_author/css/pb-sl-hero.css',
      'checked on apex.local',
      'built on apexpkg core',
      'the government site',
      'for the nonprofit recipe',
      'measured 2026-09-24',
    ];
    foreach ($plants as $text) {
      if ($text === 'the government site') {
        // Not every site name is a marker, because some are plain words.
        self::assertSame(0, preg_match(self::INTERNAL, $text));
        continue;
      }
      self::assertSame(1, preg_match(self::INTERNAL, $text), "Not caught: $text");
    }
    self::assertSame(0, preg_match(self::INTERNAL, 'A plain sentence about a hero.'));
  }

  /**
   * The README does not suggest granting the page to anonymous visitors.
   *
   * The page lists which Paragraphs Bundles modules are enabled, which is a
   * fingerprint of the site.
   */
  public function testTheDocsDoNotSuggestAnonymousAccess(): void {
    $module = dirname(__DIR__, 3);
    foreach (['/README.md', '/apex_patterns.routing.yml', '/apex_patterns.permissions.yml'] as $file) {
      $text = (string) file_get_contents($module . $file);
      self::assertDoesNotMatchRegularExpression('/(for example|e\.g\.|such as)[^.\n]{0,20}anonymous/i', $text, $file);
    }
  }

  /**
   * Whether a string is a site type the product itself names.
   *
   * A pattern's `serves` list and the label map name the site types a pattern
   * suits (owner rule 12): they are product vocabulary, not project text. Only
   * a bare site type word in those two places is let through; the same word in
   * prose still goes red.
   *
   * @param string $path
   *   The string's path in the registry.
   * @param string $text
   *   The string.
   */
  private function isSiteTypeWord(string $path, string $text): bool {
    $where = preg_match('#^/patterns/\d+/serves/\d+$#', $path) === 1
      || preg_match('#^/labels/[a-z-]+$#', $path) === 1;
    return $where && preg_match('/^(associations|nonprofit|saas|healthcare)$/i', $text) === 1;
  }

  /**
   * Every string in a nested array, keyed by its path.
   *
   * @param array<mixed> $data
   *   The data.
   * @param string $path
   *   The path so far.
   *
   * @return array<string, string>
   *   The strings.
   */
  private function strings(array $data, string $path = ''): array {
    $found = [];
    foreach ($data as $key => $value) {
      $here = $path . '/' . $key;
      if (is_array($value)) {
        $found += $this->strings($value, $here);
      }
      elseif (is_string($value)) {
        $found[$here] = $value;
      }
    }
    return $found;
  }

}
