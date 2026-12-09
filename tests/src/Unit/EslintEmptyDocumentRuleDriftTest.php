<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A project shipping a comment-only YAML file also ships the eslint rule that allows it.
 *
 * Drupal.org's eslint job runs `--ext=.js,.yml`, and core's `.eslintrc.json`
 * enables `plugin:yml/recommended`, whose `no-empty-document` rule fails any
 * YAML file carrying no keys. Three projects ship such a file on purpose:
 *
 * - `modules/apex`: two `*.schema.yml` placeholders, four `*.libraries.yml`
 *   that declare their libraries dynamically, and one `*.permissions.yml`.
 * - `modules/apex_builder`: `apex_builder_ai_bridge.schema.yml`.
 * - `themes/apex_theme`: `apex_theme.schema.yml`.
 *
 * Each states in its own header why it exists (the schema ones, because the
 * README generator distinguishes "declares no settings" from "the schema could
 * not be parsed"), so the rule is switched off in each project's
 * `.eslintrc.json`. The copies cannot be merged, since each is a separate
 * drupal.org project whose pipeline checks out that project alone.
 *
 * Driven from the tree, not a roster: the assertion re-derives the list by
 * walking, so a new placeholder in another project is caught at the moment
 * it is added rather than as a red job on an unwatched pipeline.
 */
#[Group('apex')]
final class EslintEmptyDocumentRuleDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees walked. Both module trees plus every theme; `apex_author` is not ours.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * The rule that must be off wherever a comment-only YAML ships.
   */
  private const RULE = 'yml/no-empty-document';

  /**
   * Every project owning a comment-only YAML file disables the rule.
   */
  public function testProjectsWithEmptyYamlDisableTheRule(): void {
    $owners = [];
    $scanned = 0;

    foreach (self::TREES as $tree) {
      foreach ($this->yamlFiles($this->root() . '/' . $tree) as $file) {
        $scanned++;
        if (!$this->isCommentOnly((string) file_get_contents($file))) {
          continue;
        }
        $relative = substr($file, strlen($this->root()) + 1);
        $owners[$this->projectOf($relative)][] = $relative;
      }
    }

    // An empty walk and a tree with no placeholders look identical.
    self::assertGreaterThan(
      500,
      $scanned,
      'The walk read ' . $scanned . ' YAML files, too few to be a real sweep '
      . 'of three trees. Fix the traversal before trusting a PASS.'
    );
    self::assertNotSame(
      [],
      $owners,
      'No comment-only YAML was found anywhere, which contradicts the measured '
      . 'state of this repository. The detector, not the tree, is what changed.'
    );

    $unprotected = [];
    foreach ($owners as $project => $files) {
      $config = $this->root() . '/' . $project . '/.eslintrc.json';
      if (!is_file($config)) {
        $unprotected[] = $project . ': ships ' . count($files)
          . ' comment-only YAML file(s) and NO .eslintrc.json — first one: '
          . $files[0];
        continue;
      }
      $rules = $this->readJsonWithComments($config)['rules'] ?? [];
      if (($rules[self::RULE] ?? NULL) !== 'off') {
        $unprotected[] = $project . ': .eslintrc.json does not set "'
          . self::RULE . '": "off" — needed by ' . $files[0];
      }
    }

    self::assertSame(
      [],
      $unprotected,
      "A project ships a deliberately key-less YAML file and does not tell\n"
      . "eslint so. drupal.org's eslint job reads *.yml and will fail it.\n"
      . "Add {\"rules\": {\"" . self::RULE . "\": \"off\"}} to that project's\n"
      . "own .eslintrc.json — it cannot borrow a sibling project's.\n\n"
      . implode("\n", $unprotected)
    );
  }

  /**
   * The detector sees a comment-only file and does not flag a real one.
   *
   * A detector that found nothing would make the walk above pass vacuously;
   * one that flagged everything would demand an eslint config everywhere.
   */
  public function testTheDetectorSeparatesPlaceholdersFromRealYaml(): void {
    self::assertTrue(
      $this->isCommentOnly("# Only a comment.\n#\n# And another.\n"),
      'A comment-only file was not detected, so the walk proves nothing.'
    );
    self::assertTrue(
      $this->isCommentOnly("\n\n"),
      'A blank file was not detected.'
    );
    self::assertFalse(
      $this->isCommentOnly("# A comment.\nkey: value\n"),
      'A file with a real key was reported as empty, which would demand an '
      . 'eslint override in every project in the repository.'
    );
    self::assertFalse(
      $this->isCommentOnly("key:\n  - one\n"),
      'A keyed file with no comment was reported as empty.'
    );
  }

  /**
   * The project directory owning a repo-relative path.
   *
   * @param string $relative
   *   Repository-relative file path.
   *
   * @return string
   *   The owning project's repository-relative directory.
   */
  private function projectOf(string $relative): string {
    // `themes/<theme>/…` and `modules/<project>/…` are both two segments; a
    // sub-module under modules/apex/modules/… still belongs to modules/apex.
    $parts = explode('/', $relative);

    return $parts[0] . '/' . $parts[1];
  }

  /**
   * Whether a YAML body carries no keys at all.
   *
   * @param string $body
   *   File contents.
   *
   * @return bool
   *   TRUE when every line is blank or a comment.
   */
  private function isCommentOnly(string $body): bool {
    foreach (explode("\n", $body) as $line) {
      $trimmed = trim($line);
      if ($trimmed !== '' && !str_starts_with($trimmed, '#')) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Decode an .eslintrc.json, which ESLint permits to carry comments.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return array<string, mixed>
   *   The decoded config.
   */
  private function readJsonWithComments(string $path): array {
    $raw = (string) file_get_contents($path);
    // Only whole-line comments are stripped, which is the only form used here;
    // an inline `//` inside a string would otherwise be mangled.
    $stripped = (string) preg_replace('#^\s*//.*$#m', '', $raw);
    $decoded = json_decode($stripped, TRUE);
    self::assertIsArray(
      $decoded,
      $path . ' is not valid JSON once whole-line comments are removed: '
      . json_last_error_msg()
    );

    return $decoded;
  }

  /**
   * Every YAML file under a directory.
   *
   * @param string $dir
   *   Directory to walk.
   *
   * @return list<string>
   *   Absolute file paths.
   */
  private function yamlFiles(string $dir): array {
    if (!is_dir($dir)) {
      return [];
    }

    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $path = $file->getPathname();
      if (str_contains($path, '/node_modules/') || str_contains($path, '/vendor/')) {
        continue;
      }
      if (in_array($file->getExtension(), ['yml', 'yaml'], TRUE)) {
        $found[] = $path;
      }
    }

    sort($found);

    return $found;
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
