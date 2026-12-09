<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The recipe guide may not contradict the recipes it describes.
 *
 * `ApexFullRecipeDriftTest` binds the `apex-full` install list to the
 * discovered `package: APEX` set, so a guide table saying a module is "not in
 * any recipe (opt-in only)" would send a reader to `drush en` a module the
 * recipe already installed. A doc that contradicts a tested list reads as the
 * authority.
 *
 * It does not grade the doc's prose. It asks one question: does this file
 * claim a module is absent from a recipe that installs it?
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class RecipeDocDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The apex module root.
   */
  private static function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The architecture guide's source.
   */
  private static function doc(): string {
    return (string) @file_get_contents(
      self::requireMonorepoRoot() . '/docs/guides/RECIPE-ARCHITECTURE.md',
    );
  }

  /**
   * The module machine names a recipe installs.
   *
   * @param string $name
   *   The recipe directory name.
   *
   * @return list<string>
   *   Machine names under `install:`.
   */
  private static function installList(string $name): array {
    $path = self::moduleRoot() . "/recipes/$name/recipe.yml";
    $data = Yaml::decode((string) @file_get_contents($path)) ?: [];
    return array_values($data['install'] ?? []);
  }

  /**
   * The control: both recipes were really read and are non-trivial.
   *
   * An empty list contradicts nothing, so a failed read would pass the class.
   */
  public function testTheRecipesAreActuallyRead(): void {
    $full = self::installList('apex-full');
    $starter = self::installList('apex-theme-starter');

    self::assertGreaterThan(30, count($full), 'apex-full was not read, or no '
      . 'longer installs the suite. Every assertion below is checking an '
      . 'empty list and would pass whatever the doc says.');
    self::assertContains('apex_theme', $starter,
      'apex-theme-starter was not read, or no longer installs the theme.');
  }

  /**
   * The control: the doc was really read, and is the doc this test means.
   *
   * The doc is outside the shipped module (`docs/` is repository-level), so in
   * a release checkout it is legitimately absent: that must be a skip with a
   * reason, never a silent pass, and must not skip where the file exists.
   */
  public function testTheDocIsActuallyRead(): void {
    $doc = self::doc();
    self::assertNotSame('', $doc, 'RECIPE-ARCHITECTURE.md was not found. In '
      . 'this repository it exists, so an empty read means the path is wrong '
      . 'and the exclusion check below is scanning nothing.');
    self::assertStringContainsString('apex-full', $doc,
      'The file read is not the recipe architecture guide.');
  }

  /**
   * No recipe uses a config action plugin id core has removed.
   *
   * `simple_config_update` was deprecated in drupal:10.3.1 and removed in
   * drupal:12.0.0 in favor of `simpleConfigUpdate`
   * (`ConfigActionManager.php:67-69`). A recipe is data only a running Drupal
   * resolves, so nothing static finds the dead id. The camelCase id exists in
   * both 11.4 and 12.0, so it is safe across `^11.3 || ^12`.
   */
  public function testNoRecipeUsesARemovedConfigActionId(): void {
    // Plugin ids core has removed, mapped to their replacement.
    $removed = [
      'simple_config_update' => 'simpleConfigUpdate',
    ];

    $found = [];
    foreach (['apex-full', 'apex-theme-starter'] as $recipe) {
      $path = self::moduleRoot() . "/recipes/$recipe/recipe.yml";
      $raw = (string) @file_get_contents($path);
      self::assertNotSame('', $raw, "Could not read the $recipe recipe.");
      foreach ($removed as $old => $new) {
        if (str_contains($raw, $old . ':')) {
          $found[] = "$recipe uses '$old' (use '$new')";
        }
      }
    }

    self::assertSame([], $found, sprintf(
      "A recipe uses a config action plugin id that Drupal 12 removed:\n  %s\n\n"
      . 'This fails at APPLY time on D12 with "the plugin does not exist" and '
      . 'is invisible to every static gate, because a recipe is data. The '
      . 'replacement id works on 11.3+ as well, so changing it is safe across '
      . 'the declared core range.',
      implode("\n  ", $found),
    ));
  }

  /**
   * The doc never claims an installed module is absent from a recipe.
   *
   * The scan is blunt: any paragraph that reads as an exclusion claim and
   * names an `apex_*` module is checked against what the recipes install.
   */
  public function testTheDocDoesNotClaimAnInstalledModuleIsExcluded(): void {
    $doc = self::doc();
    if ($doc === '') {
      self::markTestSkipped('RECIPE-ARCHITECTURE.md is not in this checkout.');
    }

    $full = self::installList('apex-full');
    $offenders = [];

    // Paragraphs, not lines: markdown wraps at 80 columns, so an exemption
    // marker and the text it exempts can sit on different lines.
    $paragraphs = preg_split('/\n\s*\n/', $doc) ?: [];

    foreach ($paragraphs as $paragraph) {
      // An exclusion claim, in the shapes this document has actually used.
      $claims = (bool) preg_match(
        '/not in any recipe|opt-in only|excluded from the recipe|'
        . 'no recipe installs/i',
        $paragraph,
      );
      // A paragraph that records a past error is not making the claim.
      $corrects = (bool) preg_match(
        '/CORRECTED|was FALSE|used to carry|previously read/i',
        $paragraph,
      );
      if (!$claims || $corrects) {
        continue;
      }
      preg_match_all('/\bapex_[a-z0-9_]+\b/', $paragraph, $found);
      foreach (array_unique($found[0]) as $module) {
        if (in_array($module, $full, TRUE)) {
          $offenders[] = $module . ' (in: '
            . substr(trim(preg_replace('/\s+/', ' ', $paragraph) ?? ''), 0, 90)
            . '...)';
        }
      }
    }

    self::assertSame([], $offenders, sprintf(
      "RECIPE-ARCHITECTURE.md says these modules are in no recipe, and "
      . "apex-full installs every one of them:\n  %s\n\n"
      . "apex-full's install list is bound to the discovered `package: APEX` "
      . "set by ApexFullRecipeDriftTest, so the RECIPE is the authority here "
      . "and the sentence is what needs fixing. Installing a module is not "
      . "configuring it -- apex_ai_gateway still needs a key, and the menu modules "
      . "create no field instances until a menu opts in.",
      implode("\n  ", $offenders),
    ));
  }

}
