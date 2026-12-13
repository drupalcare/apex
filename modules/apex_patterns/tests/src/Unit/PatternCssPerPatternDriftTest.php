<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Hook\PatternLibraryHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every pattern's own rules live in its own file, and nothing else does.
 *
 * WHY THIS TEST EXISTS. Plan "one style file per APEX pattern" (2026-12-12):
 * a variant class's rules live in css/patterns/<global>/<variant>.css, shared
 * rules in css/pb-sl-<family>.css and its later tiers. The libraries are
 * generated from data/patterns.json plus the files present
 * (PatternLibraryHooks), so a file in the wrong place, or a rule in the wrong
 * file, loads on the wrong pages or on none, silently. No bootstrap: this
 * reads data/patterns.json and css/ only.
 *
 * The families are moved in batches. NOT_YET_MOVED starts with every pattern
 * family; each batch removes the families it moves, and it is empty before
 * the first release.
 */
#[Group('apex_patterns')]
final class PatternCssPerPatternDriftTest extends UnitTestCase {

  /**
   * Pattern families whose CSS is still one file (shrinks per batch).
   *
   * @var list<string>
   */
  private const NOT_YET_MOVED = [];

  /**
   * Family files no pattern owns (none now: the six legacy families are gone).
   *
   * D2 (owner, 2026-12-12) removed band, flip, icon-grid, quote, split and
   * stat-strip: used on 0 demo sites. Shape is added in the test that reads
   * this list, because its classes are options of shapes[], not variants.
   *
   * @var list<string>
   */
  private const AWAITING_D2 = [];

  /**
   * The module folder.
   */
  private function moduleDirectory(): string {
    // tests/src/Unit -> tests/src -> tests -> apex_patterns.
    return dirname(__DIR__, 3);
  }

  /**
   * The registry file, decoded.
   *
   * @return array<string, mixed>
   *   The registry.
   */
  private function registry(): array {
    $path = $this->moduleDirectory() . '/data/patterns.json';
    $this->assertFileExists($path);
    $decoded = json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($decoded);
    return $decoded;
  }

  /**
   * Variant classes per global class, from the registry.
   *
   * @return array<string, list<string>>
   *   Sorted variant classes keyed by global class.
   */
  private function variantsByFamily(): array {
    $out = [];
    foreach ($this->registry()['patterns'] as $pattern) {
      foreach ($pattern['classes']['variant'] as $variant) {
        $out[$pattern['classes']['global']][$variant] = TRUE;
      }
    }
    $sorted = [];
    foreach ($out as $global => $variants) {
      $names = array_keys($variants);
      sort($names);
      $sorted[(string) $global] = $names;
    }
    ksort($sorted);
    return $sorted;
  }

  /**
   * The style rules of one file: per rule, its variants.
   *
   * A rule's `top` holds, per selector part, the registry variant classes it
   * names outside :is()/:not()/:where()/:has() parentheses; `inner` holds any
   * `pb-sl-*--*` class named inside parentheses; `foreign` holds any other
   * `pb-sl-*--*` class named outside parentheses (another family's, or one
   * not in the registry). Nested rules in the body are not read: they move
   * with their parent (plan 5.2). At-rule blocks
   * (@media, @supports, @container, @layer) are entered; keyframes,
   * font-face and property at-rule bodies are not style rules.
   *
   * @param string $css
   *   The style sheet.
   * @param list<string> $known
   *   The registry variant classes to look for.
   *
   * @return list<array{selector: string, top: list<list<string>>, inner: list<string>, foreign: list<string>}>
   *   The rules in source order.
   */
  private function styleRules(string $css, array $known): array {
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    $rules = [];
    $this->walk($css, $known, $rules);
    return $rules;
  }

  /**
   * Walks one block level, appending style rules.
   *
   * @param string $css
   *   The block's content.
   * @param list<string> $known
   *   The registry variant classes.
   * @param list<array{selector: string, top: list<list<string>>, inner: list<string>, foreign: list<string>}> $rules
   *   The rules found so far, by reference.
   */
  private function walk(string $css, array $known, array &$rules): void {
    $length = strlen($css);
    $start = 0;
    $i = 0;
    while ($i < $length) {
      $char = $css[$i];
      if ($char === '"' || $char === "'") {
        $end = strpos($css, $char, $i + 1);
        $i = $end === FALSE ? $length : $end + 1;
        continue;
      }
      if ($char === ';') {
        $start = $i + 1;
      }
      if ($char !== '{') {
        $i++;
        continue;
      }
      $prelude = trim(substr($css, $start, $i - $start));
      $depth = 1;
      $j = $i + 1;
      while ($j < $length && $depth > 0) {
        if ($css[$j] === '{') {
          $depth++;
        }
        elseif ($css[$j] === '}') {
          $depth--;
        }
        $j++;
      }
      $body = substr($css, $i + 1, $j - $i - 2);
      if (str_starts_with($prelude, '@')) {
        if (preg_match('/^@(media|supports|container|layer)\b/', $prelude)) {
          $this->walk($body, $known, $rules);
        }
      }
      else {
        $rules[] = $this->classify($prelude, $known);
      }
      $i = $j;
      $start = $j;
    }
  }

  /**
   * Reads which registry variants one rule names, and where.
   *
   * @param string $selector
   *   The rule's selector list.
   * @param list<string> $known
   *   The registry variant classes.
   *
   * @return array{selector: string, top: list<list<string>>, inner: list<string>, foreign: list<string>}
   *   The rule.
   */
  private function classify(string $selector, array $known): array {
    $top = [];
    $inner = [];
    $foreign = [];
    foreach ($this->splitTop($selector) as $part) {
      $outside = $this->stripParentheses($part);
      $top[] = $this->named($outside, $known);
      $inner = array_merge($inner, $this->named($this->insideParentheses($part), NULL));
      $foreign = array_merge($foreign, array_diff($this->named($outside, NULL), $known));
    }
    return [
      'selector' => $selector,
      'top' => $top,
      'inner' => array_values(array_unique($inner)),
      'foreign' => array_values(array_unique($foreign)),
    ];
  }

  /**
   * Splits a selector list on its top-level commas.
   *
   * @return list<string>
   *   The parts.
   */
  private function splitTop(string $selector): array {
    $parts = [];
    $depth = 0;
    $current = '';
    foreach (str_split($selector) as $char) {
      if ($char === '(' || $char === '[') {
        $depth++;
      }
      elseif ($char === ')' || $char === ']') {
        $depth--;
      }
      if ($char === ',' && $depth === 0) {
        $parts[] = $current;
        $current = '';
        continue;
      }
      $current .= $char;
    }
    $parts[] = $current;
    return $parts;
  }

  /**
   * Removes every parenthesised argument from a selector.
   */
  private function stripParentheses(string $selector): string {
    $out = '';
    $depth = 0;
    foreach (str_split($selector) as $char) {
      if ($char === '(') {
        $depth++;
      }
      elseif ($char === ')') {
        $depth--;
        continue;
      }
      if ($depth === 0) {
        $out .= $char;
      }
    }
    return $out;
  }

  /**
   * Keeps only the text inside parentheses, at any depth.
   */
  private function insideParentheses(string $selector): string {
    $out = '';
    $depth = 0;
    foreach (str_split($selector) as $char) {
      if ($char === '(') {
        $depth++;
      }
      if ($depth > 0) {
        $out .= $char;
      }
      if ($char === ')') {
        $depth--;
      }
    }
    return $out;
  }

  /**
   * The registry variant classes a text names, as whole classes.
   *
   * @param string $text
   *   The selector or body text.
   * @param list<string>|null $known
   *   The registry variant classes; NULL for every `pb-sl-*--*` class.
   *
   * @return list<string>
   *   Sorted, unique.
   */
  private function named(string $text, ?array $known): array {
    preg_match_all('/\.(pb-sl-[a-z0-9-]+--[a-z0-9-]+)(?![a-z0-9-])/', $text, $matches);
    $found = array_values(array_unique($known === NULL ? $matches[1] : array_intersect($matches[1], $known)));
    sort($found);
    return $found;
  }

  /**
   * The file a rule belongs in: a variant class, or '' for a family tier.
   *
   * @param array{selector: string, top: list<list<string>>, inner: list<string>, foreign: list<string>} $rule
   *   The rule.
   */
  private function home(array $rule): string {
    $homes = [];
    foreach ($rule['top'] as $variants) {
      // A two-class compound goes to the class that sorts last (plan 5.2 b).
      $homes[] = $variants === [] ? '' : end($variants);
    }
    $homes = array_unique($homes);
    // A rule that also names another family's class (or one not in the
    // registry) outside parentheses, or any pb-sl-*--* class inside them,
    // stays family-wide (plan 5.2; the split script's cssmodel.home()).
    if (count($homes) !== 1 || reset($homes) === '' || $rule['inner'] !== [] || $rule['foreign'] !== []) {
      return '';
    }
    $home = (string) reset($homes);
    return $home;
  }

  /**
   * The not-yet-moved list names real families and only unmoved ones.
   */
  public function testNotYetMovedListShrinksAsFamiliesMove(): void {
    $families = array_keys($this->variantsByFamily());
    $css = $this->moduleDirectory() . '/css';
    foreach (self::NOT_YET_MOVED as $global) {
      $this->assertContains($global, $families, "$global is not a pattern family in data/patterns.json.");
      $this->assertDirectoryDoesNotExist($css . '/patterns/' . $global,
        "$global has variant files: remove it from NOT_YET_MOVED.");
      $this->assertSame([], glob($css . '/' . $global . '.t*.css') ?: [],
        "$global has tier files: remove it from NOT_YET_MOVED.");
    }
  }

  /**
   * Every file under css/patterns/ is a registry variant in its own family.
   */
  public function testEveryVariantFileHasItsClass(): void {
    $byFamily = $this->variantsByFamily();
    $root = $this->moduleDirectory() . '/' . PatternLibraryHooks::VARIANT_DIRECTORY;
    if (!is_dir($root)) {
      $this->assertSame(array_keys($byFamily), self::NOT_YET_MOVED, 'css/patterns/ is missing while families are marked moved.');
      return;
    }
    foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
      $global = basename($folder);
      $this->assertArrayHasKey($global, $byFamily, "css/patterns/$global is not a family in data/patterns.json.");
      foreach (glob($folder . '/*') ?: [] as $file) {
        $this->assertMatchesRegularExpression('/^(pb-sl-[a-z0-9-]+--[a-z0-9-]+)(\.t(\d+))?\.css$/', basename($file),
          "$file is not named <variant>.css or <variant>.t<even>.css.");
        preg_match('/^(pb-sl-[a-z0-9-]+--[a-z0-9-]+)(\.t(\d+))?\.css$/', basename($file), $match);
        $this->assertContains($match[1], $byFamily[$global], "$file names no variant class of $global in data/patterns.json.");
        $tier = isset($match[3]) && $match[3] !== '' ? (int) $match[3] : 2;
        $this->assertSame(0, $tier % 2, "$file: a variant tier is even.");
        $this->assertLessThanOrEqual(PatternLibraryHooks::MAX_TIER, $tier, "$file: above the highest tier the builder reads.");
      }
    }
  }

  /**
   * Every family file has an owner and a tier the builder reads.
   *
   * A missing tier below a higher one is legal (plan 3.2): the builder and
   * the attach hook skip the gap.
   */
  public function testEveryFamilyFileHasAnOwner(): void {
    $owned = array_merge(array_keys($this->variantsByFamily()), self::AWAITING_D2);
    // Shape's classes are grid-shape options owned by shapes[], not variants.
    $this->assertNotEmpty($this->registry()['shapes']);
    $owned[] = 'pb-sl-shape';
    foreach (glob($this->moduleDirectory() . '/css/pb-sl-*.css') ?: [] as $file) {
      $this->assertMatchesRegularExpression('/^(pb-sl-[a-z0-9-]+?)(\.t(\d+))?\.css$/', basename($file));
      preg_match('/^(pb-sl-[a-z0-9-]+?)(\.t(\d+))?\.css$/', basename($file), $match);
      if ($match[1] === 'pb-sl-base') {
        continue;
      }
      $this->assertContains($match[1], $owned, "$file: no pattern, shapes[] or D2 entry owns this family.");
      $tier = isset($match[3]) && $match[3] !== '' ? (int) $match[3] : 1;
      $this->assertSame(1, $tier % 2, "$file: a family tier is odd.");
      $this->assertLessThanOrEqual(PatternLibraryHooks::MAX_TIER, $tier, "$file: above the highest tier the builder reads.");
    }
  }

  /**
   * In a moved family each rule sits in the file its selector names.
   *
   * A family tier must hold no rule naming exactly one variant outside
   * parentheses; a variant file must hold no rule naming another variant
   * (a two-class compound lives with the class that sorts last); every
   * variant a family rule names alone has its file.
   */
  public function testRulesSitInTheFileTheirSelectorNames(): void {
    $dir = $this->moduleDirectory();
    $checked = 0;
    foreach ($this->variantsByFamily() as $global => $variants) {
      if (in_array($global, self::NOT_YET_MOVED, TRUE)) {
        continue;
      }
      for ($tier = 1; $tier <= PatternLibraryHooks::MAX_TIER; $tier += 2) {
        if (!is_file($dir . '/' . PatternLibraryHooks::familyFile($global, $tier))) {
          continue;
        }
        foreach ($this->styleRules((string) file_get_contents($dir . '/' . PatternLibraryHooks::familyFile($global, $tier)), $variants) as $rule) {
          $home = $this->home($rule);
          $this->assertSame('', $home, "$global tier $tier holds a rule of $home: {$rule['selector']}");
          $checked++;
        }
      }
      foreach ($variants as $variant) {
        for ($tier = 2; $tier <= PatternLibraryHooks::MAX_TIER; $tier += 2) {
          if (!is_file($dir . '/' . PatternLibraryHooks::variantFile($global, $variant, $tier))) {
            continue;
          }
          foreach ($this->styleRules((string) file_get_contents($dir . '/' . PatternLibraryHooks::variantFile($global, $variant, $tier)), $variants) as $rule) {
            $this->assertSame($variant, $this->home($rule), "$variant.css holds a rule that is not its own: {$rule['selector']}");
            $checked++;
          }
        }
      }
    }
    if (count(self::NOT_YET_MOVED) < count($this->variantsByFamily())) {
      $this->assertGreaterThan(0, $checked, 'Moved families exist, so the scan must reach rules.');
    }
    else {
      $this->addToAssertionCount(1);
    }
  }

}
