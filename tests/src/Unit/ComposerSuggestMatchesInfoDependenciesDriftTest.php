<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The composer.json `suggest` list names every contrib project info.yml needs.
 *
 * A sub-module's `.info.yml` `dependencies:` is what Drupal enforces at
 * enable time; `suggest` is what a Composer user sees. A contrib dependency
 * missing from `suggest` leaves a stranger enabling a sub-module with no hint
 * that another project must be required first (apex_widgets needs
 * drupal/paragraphs). The other direction is pinned too: a suggestion that
 * is not an info.yml dependency must be named here with its reason.
 */
#[Group('apex')]
final class ComposerSuggestMatchesInfoDependenciesDriftTest extends TestCase {

  /**
   * Suggestions that are not info.yml dependencies, with the reason.
   *
   * @var array<string, string>
   */
  private const NOT_A_DEPENDENCY = [
    'drupal/key' => 'apex_ai_gateway needs it to configure a provider, but a dependencies: entry would force the download on every APEX site',
    'drupal/styleguide' => 'optional extra for apex_theme_test_kit, which works without it',
    'drupal/better_exposed_filters' => 'optional extra for apex_theme_test_kit, which skips one view without it',
  ];

  /**
   * Every contrib dependency in the suite is suggested, and the reverse.
   */
  public function testSuggestMatchesContribDependencies(): void {
    $root = dirname(__DIR__, 3);
    $suggest = array_keys($this->suggestions($root . '/composer.json'));
    $deps = array_keys($this->contribDependencies($root));

    // Control: an empty scan would make the comparison below vacuous.
    $this->assertGreaterThanOrEqual(3, count($deps), 'The scan found fewer contrib dependencies than the three known today (ai, paragraphs, paragraphs_bundles).');
    $this->assertContains('drupal/paragraphs', $deps);

    $this->assertSame([], array_values(array_diff($deps, $suggest)), 'Contrib projects an info.yml depends on but composer.json `suggest` does not list.');

    $unexplained = array_values(array_diff($suggest, $deps, array_keys(self::NOT_A_DEPENDENCY)));
    $this->assertSame([], $unexplained, '`suggest` entries that no info.yml depends on and NOT_A_DEPENDENCY does not explain.');
  }

  /**
   * Every NOT_A_DEPENDENCY entry is still suggested and still not a dependency.
   */
  public function testExplainedExclusionsStillApply(): void {
    $root = dirname(__DIR__, 3);
    $suggest = array_keys($this->suggestions($root . '/composer.json'));
    $deps = array_keys($this->contribDependencies($root));

    foreach (array_keys(self::NOT_A_DEPENDENCY) as $project) {
      $this->assertContains($project, $suggest, $project . ' is explained here but no longer suggested.');
      $this->assertNotContains($project, $deps, $project . ' is now an info.yml dependency; remove it from NOT_A_DEPENDENCY.');
    }
  }

  /**
   * Positive control: the parser reads contrib entries and skips the rest.
   */
  public function testParserSeparatesContribFromCoreAndApex(): void {
    $yaml = "name: X\ndependencies:\n  - drupal:node\n  - apex:apex\n  - apex_menu:apex_menu\n  - 'ai:ai (>=1.0)'\n  - paragraphs:paragraphs\nconfigure: x\n";
    $this->assertSame(
      ['drupal/ai', 'drupal/paragraphs'],
      $this->parseContribProjects($yaml),
    );
    $this->assertSame([], $this->parseContribProjects("name: X\ndependencies:\n  - drupal:node\n"));
  }

  /**
   * The contrib projects named in one info.yml's dependencies, as drupal/x.
   *
   * @return list<string>
   *   Sorted composer package names.
   */
  private function parseContribProjects(string $yaml): array {
    $found = [];
    $in = FALSE;
    foreach (preg_split('/\R/', $yaml) ?: [] as $line) {
      if (preg_match('/^dependencies:\s*$/', $line)) {
        $in = TRUE;
        continue;
      }
      if (!$in) {
        continue;
      }
      if (!preg_match('/^\s+-\s*[\'"]?([a-z0-9_]+):/', $line, $m)) {
        if (!preg_match('/^\s*(#.*)?$/', $line)) {
          $in = FALSE;
        }
        continue;
      }
      $project = $m[1];
      if ($project === 'drupal' || $project === 'apex' || str_starts_with($project, 'apex_')) {
        continue;
      }
      $found['drupal/' . $project] = TRUE;
    }
    $names = array_keys($found);
    sort($names);
    return $names;
  }

  /**
   * Contrib packages the suite's info.yml files depend on.
   *
   * @return array<string, true>
   *   Keyed by package name.
   */
  private function contribDependencies(string $root): array {
    $out = [];
    $files = array_merge(glob($root . '/*.info.yml') ?: [], glob($root . '/modules/*/*.info.yml') ?: []);
    foreach ($files as $file) {
      foreach ($this->parseContribProjects((string) file_get_contents($file)) as $package) {
        $out[$package] = TRUE;
      }
    }
    return $out;
  }

  /**
   * The `suggest` map of a composer.json.
   *
   * @return array<string, string>
   *   Package => reason.
   */
  private function suggestions(string $path): array {
    $data = json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    return is_array($data['suggest'] ?? NULL) ? $data['suggest'] : [];
  }

}
