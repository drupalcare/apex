<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the apex-full recipe against the discovered APEX module set.
 *
 * `drush apex:install` discovers modules dynamically by each info.yml's
 * `package: APEX`, so it never drifts when a sub-module is added or removed.
 * A Drupal recipe cannot glob — `install:` must be an explicit list — so the
 * apex-full recipe is the one place that would silently omit a new module or
 * fail to apply after a module is deleted. This test binds that list to the
 * same package-discovered set: add or remove an APEX module without updating
 * recipes/apex-full and this fails with the exact difference.
 *
 * apex_builder is excluded automatically (its package is not `APEX`).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class ApexFullRecipeDriftTest extends UnitTestCase {

  /**
   * The theme the recipe installs and makes the default.
   */
  private const THEME = 'apex_theme';

  /**
   * The apex-full recipe installs exactly the package: APEX modules.
   */
  public function testRecipeInstallsEveryApexModule(): void {
    $discovered = $this->discoverApexModules();
    $recipe = $this->recipeInstallList();

    sort($discovered);
    sort($recipe);
    $this->assertSame(
      $discovered,
      $recipe,
      'recipes/apex-full install list drifted from the package: APEX '
      . 'module set. Missing from recipe: ['
      . implode(', ', array_diff($discovered, $recipe))
      . ']. Extra in recipe: ['
      . implode(', ', array_diff($recipe, $discovered)) . '].',
    );
  }

  /**
   * The recipe installs the theme it makes the default.
   *
   * The config action sets system.theme:default to apex_theme. Without the
   * theme in the install list that names a theme that is not installed.
   */
  public function testRecipeInstallsTheThemeItDefaults(): void {
    $recipe = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/recipes/apex-full/recipe.yml',
    ));
    $actions = $recipe['config']['actions']['system.theme'] ?? [];
    $default = $actions['simpleConfigUpdate']['default'] ?? NULL;

    $this->assertSame(self::THEME, $default);
    $this->assertContains(
      self::THEME,
      $recipe['install'] ?? [],
      'apex-full makes apex_theme the default theme but does not install it.',
    );
  }

  /**
   * Discovers every `package: APEX`, `type: module` extension on disk.
   *
   * @return array<int, string>
   *   The module machine names (parent apex + sub-modules).
   */
  private function discoverApexModules(): array {
    $root = dirname(__DIR__, 3);
    $files = array_merge(
      [$root . '/apex.info.yml'],
      glob($root . '/modules/*/*.info.yml') ?: [],
    );

    $modules = [];
    foreach ($files as $file) {
      $info = Yaml::decode((string) file_get_contents($file));
      if (
        ($info['package'] ?? '') === 'APEX'
        && ($info['type'] ?? '') === 'module'
        && !$this->dependsOnContrib($info)
        && !$this->declaresNarrowerCoreRange($info)
      ) {
        $modules[] = basename($file, '.info.yml');
      }
    }

    return $modules;
  }

  /**
   * Whether a module supports a narrower core range than the suite does.
   *
   * Drupal validates the entire recipe install list before installing
   * anything, so one module that cannot run on the running core aborts the
   * whole recipe. apex-full therefore holds every APEX module that installs
   * anywhere in the range the suite advertises; a module supporting less is
   * opt-in, like a contrib-dependent one.
   *
   * Derived from the parent's `apex.info.yml` range, so no sub-module name is
   * hardcoded and widening the suite re-includes matching modules.
   *
   * The comparison is an exact string match, a deliberate limitation: a
   * semver solver is not worth building when nearly every unit carries the
   * byte-identical string. A module expressing the same range in different
   * words should have its declaration normalized, not this test loosened.
   *
   * @param array<string, mixed> $info
   *   The parsed info.yml.
   *
   * @return bool
   *   TRUE when the module declares a different core range from the parent.
   */
  private function declaresNarrowerCoreRange(array $info): bool {
    $parent = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/apex.info.yml',
    ));
    $suite = trim((string) ($parent['core_version_requirement'] ?? ''));
    $mine = trim((string) ($info['core_version_requirement'] ?? ''));

    return $suite !== '' && $mine !== '' && $mine !== $suite;
  }

  /**
   * The core-range exclusion is real, and excludes only what it should.
   *
   * Both directions: a rule that excluded nothing would make the recipe
   * unappliable on D12, and one that excluded everything would empty it.
   */
  public function testTheCoreRangeExclusionIsNarrowAndReal(): void {
    $root = dirname(__DIR__, 3);
    $menu = Yaml::decode((string) file_get_contents(
      $root . '/modules/apex_menu/apex_menu.info.yml',
    ));

    // The positive is synthetic: no module declares a narrower range, and a
    // literal declaration cannot silently stop being that case.
    $this->assertTrue(
      $this->declaresNarrowerCoreRange(['core_version_requirement' => '^11.3']),
      'A module declaring a narrower core range than the suite MUST be '
      . 'excluded from apex-full -- otherwise the recipe aborts on Drupal 12 '
      . 'before installing anything, because Drupal validates the whole '
      . 'install list first. If this fails the predicate has stopped '
      . 'recognizing the case it exists for.',
    );
    $this->assertFalse(
      $this->declaresNarrowerCoreRange($menu),
      'apex_menu declares the suite range, so it must NOT be excluded. If '
      . 'this fails the rule is over-broad and apex-full has been emptied.',
    );
  }

  /**
   * Whether a module needs a provider the suite does not itself require.
   *
   * `apex_ai_bridge` depends on contrib `drupal/ai`, which apex's
   * composer.json carries only in `require-dev` and `suggest` because the
   * bridge is optional. A recipe's `install:` list is not conditional, so
   * `drush recipe apex-full` without contrib AI would fail on the missing
   * dependency; the recipe rightly omits it.
   *
   * Derived, not listed (the parent must not hardcode sub-module names).
   * Drupal namespaces every dependency by provider: core modules are
   * `drupal:<module>`, this suite's are `apex:<module>`, anything else names
   * a project that has to be downloaded. Core deps read `drupal:block`, so a
   * `core/modules/<provider>` directory check would call them all contrib.
   *
   * @param array<string, mixed> $info
   *   The parsed info.yml.
   *
   * @return bool
   *   TRUE when a dependency's provider is outside both apex and core.
   */
  private function dependsOnContrib(array $info): bool {
    foreach ((array) ($info['dependencies'] ?? []) as $dependency) {
      if (!is_string($dependency) || !str_contains($dependency, ':')) {
        continue;
      }
      if (!in_array(strstr($dependency, ':', TRUE), ['apex', 'drupal'], TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * The exclusion is real, and it excludes only what it should.
   *
   * A rule that excluded nothing would let the recipe drift back; one that
   * excluded everything would make the drift test vacuous.
   */
  public function testTheContribExclusionIsNarrowAndReal(): void {
    $root = dirname(__DIR__, 3);
    $bridge = Yaml::decode(
      (string) file_get_contents($root . '/modules/apex_ai_bridge/apex_ai_bridge.info.yml')
    );
    $menu = Yaml::decode(
      (string) file_get_contents($root . '/modules/apex_menu/apex_menu.info.yml')
    );

    $this->assertTrue(
      $this->dependsOnContrib($bridge),
      'apex_ai_bridge declares `ai:ai`, a contrib provider, so it must be '
      . 'excluded from the recipe. If this fails the dependency changed and '
      . 'the module may now belong in apex-full after all.',
    );
    $this->assertFalse(
      $this->dependsOnContrib($menu),
      'apex_menu depends only on apex and core, so it must NOT be excluded. '
      . 'If this fails the rule is over-broad and the drift test has stopped '
      . 'grading most of the suite.',
    );
  }

  /**
   * Reads the apex-full recipe's module install list.
   *
   * The path is module-relative: `tests/` is not export-ignored, so this test
   * ships in the tarball, and a repository-root path would fail on a plain
   * Drupal site (`web/modules/contrib/apex/`). The recipes live inside the
   * module.
   *
   * @return array<int, string>
   *   The machine names listed under `install:`.
   */
  private function recipeInstallList(): array {
    $path = dirname(__DIR__, 3) . '/recipes/apex-full/recipe.yml';

    // A missing file would otherwise present as module drift.
    self::assertFileExists($path, sprintf(
      'The apex-full recipe was not found at %s. The recipes ship inside the '
      . 'module so this path holds in a release tarball as well as in the '
      . 'development harness; if the recipe moved, move it back or fix this '
      . 'path -- do not let the assertion below report it as module drift.',
      $path,
    ));

    $recipe = Yaml::decode((string) file_get_contents($path));

    return array_values(array_diff($recipe['install'] ?? [], [self::THEME]));
  }

}
