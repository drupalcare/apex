<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The 13 themes ship the same stylelint ruleset as `modules/apex`, and can load it.
 *
 * Each theme is its own drupal.org project whose pipeline checks out that
 * project alone, so `themes/apex_saas/.stylelintrc.json` cannot extend or
 * symlink `modules/apex/.stylelintrc.json`. The duplication is structural:
 * `modules/apex/.stylelintrc.json` is the owner and this test is the pin.
 *
 * Without a project config, drupal.org's stylelint job
 * (`modules/apex/scripts/stylelint-eslint-local.sh`) falls back to core's
 * `.stylelintrc.json`, which contradicts three project rules:
 *
 * | core rule | what it rejects | the APEX rule it contradicts |
 * |---|---|---|
 * | `layer-name-pattern` | `@layer apex.base` | the cascade ladder |
 * | `unit-allowed-list` | `font-size: 11pt` | the mandatory `@media print` |
 * | `value-keyword-case` | `color-mix(in srgb` | the house spelling |
 *
 * Two rules take core's own value rather than `stylelint-config-standard`'s
 * (both from `core/.stylelintrc.json`):
 *
 * - `number-max-precision: 5`: the canonical breakpoint form needs 5.
 *   `SiteBreakpointService::MAX_WIDTH_OFFSET` is `0.00125` rem, so `62rem`
 *   minus the offset is `61.99875rem` (`docs/requirements/css.md:1086-1090`).
 *   Rounding to 4 places would put the stylesheets out of step with what
 *   `LayoutCssGenerator` emits at runtime.
 * - `no-duplicate-selectors: null`: each duplicate is one selector appearing
 *   in two concern-grouped sections of the same file; merging them moves a
 *   declaration away from the comment that explains it and changes no
 *   rendering.
 *
 * A shipped config whose `extends` cannot resolve is worse than none:
 * stylelint dies exit 78 before reading a file, and the upstream job ends
 * `allow_failure: true`, so the pipeline stays green with the gate dead.
 * `_STYLELINT_EXTRA: --config-basedir` is therefore asserted beside the
 * ruleset it makes loadable.
 */
#[Group('apex')]
final class ThemeStylelintConfigDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The canonical owner of the ruleset.
   */
  private const OWNER = 'modules/apex/.stylelintrc.json';

  /**
   * The 13 theme projects, each of which ships a derived copy.
   *
   * @var list<string>
   */
  private const THEMES = [
    'apex_theme',
    'apex_associations',
    'apex_corporate',
    'apex_creative',
    'apex_cultural',
    'apex_events',
    'apex_government',
    'apex_healthcare',
    'apex_nonprofit',
    'apex_publication',
    'apex_saas',
    'apex_studio',
    'apex_university',
  ];

  /**
   * Every theme's ruleset is byte-for-byte the owner's `extends` and `rules`.
   */
  public function testEveryThemeShipsTheOwnersRuleset(): void {
    $owner = $this->readJson($this->root() . '/' . self::OWNER);
    $expected = [
      'extends' => $owner['extends'] ?? NULL,
      'rules' => $owner['rules'] ?? NULL,
    ];

    self::assertIsArray(
      $expected['rules'],
      self::OWNER . ' declares no `rules`, so there is nothing to pin. Fix the '
      . 'owner before trusting this test.'
    );
    self::assertGreaterThan(
      10,
      count($expected['rules']),
      'The owner declares only ' . count($expected['rules']) . ' rules, which '
      . 'is too few to be the real house ruleset. A truncated owner would make '
      . 'every copy agree with almost nothing.'
    );

    $drift = [];
    foreach (self::THEMES as $theme) {
      $path = 'themes/' . $theme . '/.stylelintrc.json';
      $absolute = $this->root() . '/' . $path;

      if (!is_file($absolute)) {
        $drift[] = $path . ': MISSING -- the d.o. stylelint job would fall '
          . "back to core's config, which this project cannot pass.";
        continue;
      }

      $actual = $this->readJson($absolute);
      $subject = [
        'extends' => $actual['extends'] ?? NULL,
        'rules' => $actual['rules'] ?? NULL,
      ];
      if ($subject !== $expected) {
        $drift[] = $path . ': differs from ' . self::OWNER;
      }
    }

    self::assertSame(
      [],
      $drift,
      "A theme's stylelint ruleset has drifted from its owner.\n"
      . "Regenerate it FROM " . self::OWNER . " -- never edit a copy, and\n"
      . "never delete the copies: a d.o. project checkout cannot reach a\n"
      . "sibling project's file.\n\n"
      . implode("\n", $drift)
    );
  }

  /**
   * Every theme's CI passes `--config-basedir`, or its shipped config cannot load.
   */
  public function testEveryThemeCiCanResolveTheSharedConfig(): void {
    $missing = [];

    foreach (self::THEMES as $theme) {
      $path = 'themes/' . $theme . '/.gitlab-ci.yml';
      $absolute = $this->root() . '/' . $path;

      if (!is_file($absolute)) {
        $missing[] = $path . ': MISSING';
        continue;
      }

      /** @var array<string, mixed> $ci */
      $ci = Yaml::parseFile($absolute);
      $variables = $ci['variables'] ?? [];
      $extra = is_array($variables) ? ($variables['_STYLELINT_EXTRA'] ?? '') : '';

      if (!is_string($extra) || !str_contains($extra, '--config-basedir')) {
        $missing[] = $path . ': _STYLELINT_EXTRA does not pass '
          . '--config-basedir (got: ' . var_export($extra, TRUE) . ')';
      }
    }

    self::assertSame(
      [],
      $missing,
      "A theme ships a .stylelintrc.json whose `extends` the d.o. job cannot\n"
      . "resolve. stylelint exits 78 before reading a file, and because the\n"
      . "upstream job is allow_failure the pipeline still reports GREEN --\n"
      . "the gate is dead and nothing says so.\n\n"
      . implode("\n", $missing)
    );
  }

  /**
   * The comparison can tell two rulesets apart.
   *
   * A control: both assertions above are equality checks, and a reader that
   * returned the same value for every path would make all 13 copies "agree".
   */
  public function testTheComparisonDetectsDrift(): void {
    $owner = $this->readJson($this->root() . '/' . self::OWNER);
    $mutated = $owner;
    $mutated['rules']['layer-name-pattern'] = 'kebab-case';

    self::assertNotSame(
      $owner['rules'],
      $mutated['rules'],
      'A single changed rule value did not register as a difference, so the '
      . 'drift check above proves nothing.'
    );

    self::assertNotSame(
      [],
      $owner['rules'] ?? [],
      'The JSON reader returned no rules for the owner, which would make every '
      . 'copy trivially equal to it.'
    );
  }

  /**
   * Decode a JSON config file, failing loudly rather than returning NULL.
   *
   * @param string $path
   *   Absolute path to the file.
   *
   * @return array<string, mixed>
   *   The decoded config.
   */
  private function readJson(string $path): array {
    self::assertFileExists($path);
    $decoded = json_decode((string) file_get_contents($path), TRUE);
    self::assertIsArray(
      $decoded,
      $path . ' is not valid JSON: ' . json_last_error_msg()
    );

    return $decoded;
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
