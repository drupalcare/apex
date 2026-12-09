<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The single source `data/style_rules.yml` claims, enforced here.
 *
 * The scheme style rules once lived in about five places that disagreed;
 * the YAML is the single source, and a source nobody reads is believed but
 * wrong. This drift test keeps its bookkeeping honest.
 *
 * It cannot check that a rule's statement is true of the code (that needs a
 * per-rule harness). It checks that the rule count agrees everywhere it is
 * stated, every rule names an enforcer or admits it has none, and every
 * cited enforcer exists.
 *
 * It does not judge the four `contested:` rules (1, 2, 8, 13): they carry
 * measured contradictions awaiting the maintainer's ruling.
 */
#[Group('apex')]
final class StyleRulesSingleSourceDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Floor for the rule count, so an empty parse cannot read as clean.
   */
  private const MINIMUM_RULES = 12;

  /**
   * Files that restate the rule count, and must therefore agree with it.
   */
  private const COUNT_CLAIMANTS = [
    'docs/architecture/scheme-rules-reference.md',
    'docs/architecture/scheme-generation-engine.md',
    'modules/apex/modules/apex_schemes/README.md',
    'docs/APEX-INDEX.md',
    'modules/apex/modules/apex_schemes/apex_schemes.services.yml',
    'modules/apex/modules/apex_schemes/src/Service/SchemeEngine/SchemeStyleRulesValidator.php',
  ];

  /**
   * Rules with no enforcer must say so.
   *
   * This distinguishes "unenforced on purpose" from an oversight.
   */
  private const UNENFORCED_MUST_DECLARE = TRUE;

  /**
   * The YAML parses, and holds a plausible number of rules.
   */
  public function testTheSingleSourceParsesAndIsNotEmpty(): void {
    $rules = $this->rules();

    self::assertGreaterThanOrEqual(
      self::MINIMUM_RULES,
      count($rules),
      sprintf(
        "Only %d rules parsed from style_rules.yml.\n"
        . "Fix the READER before trusting any PASS in this file: with zero\n"
        . 'or few rules every assertion below passes having proved nothing.',
        count($rules),
      ),
    );

    foreach ($rules as $number => $rule) {
      self::assertIsArray(
        $rule,
        "Rule {$number} is not a mapping.",
      );
      self::assertArrayHasKey(
        'id',
        $rule,
        "Rule {$number} has no `id:`, so nothing can cite it.",
      );
      self::assertArrayHasKey(
        'statement',
        $rule,
        "Rule {$number} has no `statement:`, so it says nothing.",
      );
    }
  }

  /**
   * Every file that states the rule count agrees with the source.
   *
   * The count can be wrong in several files at once, including the validator
   * and the prose mirrors that tell the reader to trust the YAML.
   */
  public function testEveryStatedRuleCountMatchesTheSource(): void {
    $expected = count($this->rules());
    $wrong = [];

    foreach (self::COUNT_CLAIMANTS as $relative) {
      $path = $this->root() . '/' . $relative;
      if (!file_exists($path)) {
        $wrong[] = $relative . ' — FILE MISSING (was it moved? the citation '
          . 'is stale either way)';
        continue;
      }
      $text = (string) file_get_contents($path);

      // Any "<n> ... style rules" or "<n> APEX style rules" claim.
      preg_match_all(
        '/\b(\d{1,3})\b[^.\n]{0,30}?style rules/i',
        $text,
        $matches,
      );
      foreach ($matches[1] as $claimed) {
        if ((int) $claimed !== $expected) {
          $wrong[] = sprintf(
            '%s claims %s style rules; the source has %d',
            $relative,
            $claimed,
            $expected,
          );
        }
      }
    }

    self::assertSame([], $wrong, sprintf(
      "%d stated rule count(s) disagree with data/style_rules.yml.\n"
      . "The YAML is the single source; every other mention DERIVES from it\n"
      . "and must be corrected, never the other way round:\n  %s",
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * Every rule either names an enforcer, or declares it has none.
   */
  public function testEveryRuleDeclaresWhetherItIsEnforced(): void {
    $silent = [];

    foreach ($this->rules() as $number => $rule) {
      $enforced = trim((string) ($rule['enforced_by'] ?? ''));
      if ($enforced !== '') {
        continue;
      }
      // No enforcer: the rule must say so somewhere a reader will look.
      $declares = FALSE;
      foreach (['status', 'note', 'scope', 'severity'] as $field) {
        $value = strtolower((string) ($rule[$field] ?? ''));
        if (
          str_contains($value, 'convention')
          || str_contains($value, 'not enforced')
          || str_contains($value, 'unenforced')
          || str_contains($value, 'documented')
          || str_contains($value, 'cannot enforce')
          || str_contains($value, 'validator')
        ) {
          $declares = TRUE;
          break;
        }
      }
      if (!$declares && self::UNENFORCED_MUST_DECLARE) {
        $silent[] = sprintf(
          'rule %s (%s) has no `enforced_by:` and never says it is '
          . 'unenforced',
          $number,
          (string) ($rule['id'] ?? '?'),
        );
      }
    }

    self::assertSame([], $silent, sprintf(
      "%d rule(s) are silent about their own enforcement.\n"
      . "An unenforced rule is fine; one that LOOKS enforced is not — that\n"
      . "is how rule 14 sat wrong for a day. Either cite the enforcer or\n"
      . "say plainly that there is none:\n  %s",
      count($silent),
      implode("\n  ", $silent),
    ));
  }

  /**
   * Every cited enforcer actually exists.
   *
   * An `enforced_by:` naming a missing path or class claims enforcement with
   * nothing behind it.
   */
  public function testEveryCitedEnforcerResolves(): void {
    $missing = [];

    foreach ($this->rules() as $number => $rule) {
      $cite = (string) ($rule['enforced_by'] ?? '');
      if (trim($cite) === '') {
        continue;
      }

      // Paths, with an optional :line or :line-line or :line,line suffix.
      preg_match_all(
        '#\b((?:modules|themes|docs|scripts)/[A-Za-z0-9_./-]+\.[a-z]{2,4})#',
        $cite,
        $paths,
      );
      foreach (array_unique($paths[1]) as $relative) {
        if (!file_exists($this->root() . '/' . $relative)) {
          $missing[] = sprintf(
            'rule %s cites %s, which does not exist',
            $number,
            $relative,
          );
        }
      }

      // Class names: a bare CamelCase token ending in Test or Service.
      preg_match_all('/\b([A-Z][A-Za-z0-9]*(?:Test|Service))\b/', $cite, $cls);
      foreach (array_unique($cls[1]) as $class) {
        if (!$this->classFileExists($class)) {
          $missing[] = sprintf(
            'rule %s cites %s, and no %s.php exists under the suite',
            $number,
            $class,
            $class,
          );
        }
      }
    }

    self::assertSame([], $missing, sprintf(
      "%d enforcement citation(s) name something absent:\n  %s",
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * The checker catches a planted violation.
   *
   * The control proving the count check can go red.
   */
  public function testTheCheckerCatchesAPlantedViolation(): void {
    $expected = count($this->rules());
    $planted = 'This page documents the ' . ($expected + 7)
      . ' APEX style rules in full.';

    preg_match_all(
      '/\b(\d{1,3})\b[^.\n]{0,30}?style rules/i',
      $planted,
      $matches,
    );

    self::assertNotEmpty(
      $matches[1],
      'The count matcher did not fire on a planted claim, so a real '
      . 'mismatch would also pass unnoticed. Fix the pattern.',
    );
    self::assertNotSame(
      (string) $expected,
      $matches[1][0],
      'The planted count should differ from the source count.',
    );
  }

  /**
   * The rules, keyed by rule number.
   *
   * @return array<int|string, array<string, mixed>>
   *   Rule number => rule mapping.
   */
  private function rules(): array {
    $path = $this->root()
      . '/modules/apex/modules/apex_schemes/data/style_rules.yml';
    self::assertFileExists(
      $path,
      'The single source is missing. Nothing below can mean anything.',
    );
    $data = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($data, 'style_rules.yml did not decode to an array.');

    $rules = $data['rules'] ?? NULL;
    self::assertIsArray($rules, 'style_rules.yml has no `rules:` mapping.');

    return $rules;
  }

  /**
   * Whether a PHP class file of this name ships anywhere in the suite.
   *
   * @param string $class
   *   The bare class name.
   *
   * @return bool
   *   TRUE when a matching file exists.
   */
  private function classFileExists(string $class): bool {
    foreach (['modules/apex', 'themes'] as $tree) {
      $dir = $this->root() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if (
          $file instanceof \SplFileInfo
          && $file->isFile()
          && $file->getFilename() === $class . '.php'
        ) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
