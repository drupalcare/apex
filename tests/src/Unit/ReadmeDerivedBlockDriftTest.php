<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every README's derived blocks equal what their own source produces now.
 *
 * A README's Requirements list restating `info.yml` by hand is the claim a
 * site owner acts on first; one that disagrees with the file Drupal reads
 * sends them to install something they do not need or omit one they do.
 *
 * Derived, not pinned: a README is a static file that ships, so "derived"
 * means generated from source by `ApexReadmeDerive`, with this test
 * re-rendering and comparing. The writer (`tools/apex-readme-derive.php`) and
 * this check call the same class, so they cannot disagree about what
 * derivation means.
 *
 * The settings block is a count, not a table: a per-key table (93 rows in
 * `apex_style` alone) dominates the README and duplicates the schema file
 * shipping beside it. The generator refuses rather than guesses: a schema
 * shape the parser misses (`apex_menu` keys its object
 * `block.settings.apex_menu_block:*:`) and a comments-only schema
 * (`apex_blueprint`) would both print "0 settings", one true and one a parse
 * failure, so an undeterminable count throws.
 *
 * @see \ApexReadmeDerive
 * @see docs/requirements/readme.md
 */
#[Group('apex')]
final class ReadmeDerivedBlockDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The derived block ids every README carries.
   */
  private const BLOCKS = ['requirements', 'settings'];

  /**
   * Loads the renderer the writer script also uses.
   */
  protected function setUp(): void {
    parent::setUp();
    require_once self::requireMonorepoRoot() . '/tools/ApexReadmeDerive.php';
  }

  /**
   * Each derived block equals a fresh render from the module's own source.
   */
  public function testEveryDerivedBlockMatchesItsSource(): void {
    $stale = [];
    $rendered = 0;

    foreach ($this->modules() as $name => $dir) {
      $readme = (string) file_get_contents($dir . '/README.md');
      $derive = new \ApexReadmeDerive($dir);

      foreach (self::BLOCKS as $id) {
        $inFile = \ApexReadmeDerive::extract($readme, $id);
        if ($inFile === NULL) {
          $stale[] = $name . '/' . $id . ': block missing';
          continue;
        }
        $rendered++;

        $fresh = trim($id === 'requirements'
          ? $derive->requirements()
          : $derive->settings());

        if ($inFile !== $fresh) {
          $stale[] = sprintf(
            "%s/%s:\n      in README: %s\n      from source: %s",
            $name,
            $id,
            str_replace("\n", ' / ', $inFile),
            str_replace("\n", ' / ', $fresh),
          );
        }
      }
    }

    // Control: an empty $stale from a scan that found no blocks looks the
    // same as one from matching blocks.
    $this->assertGreaterThanOrEqual(
      70,
      $rendered,
      'Expected at least 70 derived blocks (two per module across 38). Found '
      . $rendered . ' — the markers have moved or the reader has stopped '
      . 'finding them, so the assertion below would be vacuous.',
    );

    $this->assertSame([], $stale, sprintf(
      "%d derived block(s) no longer match their source:\n  %s\n\n"
      . "Run `php tools/apex-readme-derive.php --write` to regenerate. These "
      . "blocks are DERIVED — edit the source, never the README.",
      count($stale),
      implode("\n  ", $stale),
    ));
  }

  /**
   * The generator refuses to state a count it cannot derive.
   *
   * The failure mode is silent: an unrecognized schema shape yields no keys,
   * and "0 settings" would be a confidently wrong derived fact.
   */
  public function testTheGeneratorRefusesAnUndeterminableCount(): void {
    $dir = sys_get_temp_dir() . '/apex_derive_probe_' . getmypid();
    @mkdir($dir . '/config/schema', 0777, TRUE);

    // A schema declaring an object but no keys: a parse failure's signature,
    // NOT the comments-only placeholder shape, which is legitimately zero.
    file_put_contents(
      $dir . '/config/schema/probe.schema.yml',
      "probe.settings:\n  type: config_object\n  label: 'Probe'\n",
    );
    file_put_contents(
      $dir . '/' . basename($dir) . '.info.yml',
      "name: Probe\ntype: module\ncore_version_requirement: ^11.3\n",
    );

    try {
      $thrown = NULL;
      try {
        (new \ApexReadmeDerive($dir))->settings();
      }
      catch (\RuntimeException $e) {
        $thrown = $e;
      }

      $this->assertNotNull(
        $thrown,
        'The generator returned a settings sentence for a schema it could not '
        . 'parse. It must throw: a printed "0 settings" is indistinguishable '
        . 'from a true zero, and only one of them is honest.',
      );
      $this->assertStringContainsString('Refusing to print 0', $thrown->getMessage());
    }
    finally {
      array_map('unlink', (array) glob($dir . '/config/schema/*'));
      array_map('unlink', (array) glob($dir . '/*.info.yml'));
      @rmdir($dir . '/config/schema');
      @rmdir($dir . '/config');
      @rmdir($dir);
    }
  }

  /**
   * A third-party record on another module's config is not a setting.
   *
   * `*.third_party.<module>` schema describes data the module stores on
   * someone else's config entity (apex_form's record on a text editor,
   * apex_performance's on an image style), not a setting of its own. The
   * probe puts that schema in a file that sorts FIRST, which is how
   * apex_form's README once claimed 19 settings under the editor object: the
   * object name came from whichever file the glob read first, and the count
   * added both objects together.
   */
  public function testThirdPartySchemaIsNotCountedAsSettings(): void {
    $dir = sys_get_temp_dir() . '/apex_derive_tp_' . getmypid();
    @mkdir($dir . '/config/schema', 0777, TRUE);
    file_put_contents(
      $dir . '/config/schema/probe.editor.schema.yml',
      "editor.editor.*.third_party.probe:\n  type: mapping\n  mapping:\n"
      . "    one:\n      type: string\n    two:\n      type: string\n"
      . "    three:\n      type: string\n",
    );
    file_put_contents(
      $dir . '/config/schema/probe.schema.yml',
      "probe.settings:\n  type: config_object\n  mapping:\n"
      . "    alpha:\n      type: string\n    beta:\n      type: boolean\n",
    );
    file_put_contents(
      $dir . '/' . basename($dir) . '.info.yml',
      "name: Probe\ntype: module\ncore_version_requirement: ^11.3\n",
    );

    try {
      $sentence = (new \ApexReadmeDerive($dir))->settings();
      $this->assertStringContainsString('**2 settings** under `probe.settings`', $sentence);
      $this->assertStringContainsString('`config/schema/probe.schema.yml`', $sentence);
      $this->assertStringNotContainsString('probe.editor.schema.yml', $sentence);
      $this->assertStringNotContainsString('third_party', $sentence);
    }
    finally {
      array_map('unlink', (array) glob($dir . '/config/schema/*'));
      array_map('unlink', (array) glob($dir . '/*.info.yml'));
      @rmdir($dir . '/config/schema');
      @rmdir($dir . '/config');
      @rmdir($dir);
    }
  }

  /**
   * Only the theme-settings object is counted when the module has one.
   *
   * A module may also ship schema for its own config entities or block
   * settings (apex_width's `type_width.*`, apex_schemes' scheme entities).
   * Those are not keys under the theme-settings object, so adding them to
   * "N settings under `<module>.theme_settings`" made the number false
   * (apex_width said 61 for 58 keys). The probe puts the other object FIRST
   * in the same file, so neither its name nor its keys may leak through.
   */
  public function testOnlyTheThemeSettingsObjectIsCounted(): void {
    $dir = sys_get_temp_dir() . '/apex_derive_ts_' . getmypid();
    @mkdir($dir . '/config/schema', 0777, TRUE);
    file_put_contents(
      $dir . '/config/schema/probe.schema.yml',
      "probe.thing.*:\n  type: config_entity\n  mapping:\n"
      . "    id:\n      type: string\n    label:\n      type: label\n"
      . "    weight:\n      type: integer\n"
      . "apex_probe.theme_settings:\n  type: mapping\n  mapping:\n"
      . "    probe__on:\n      type: boolean\n    probe__size:\n      type: integer\n",
    );
    file_put_contents(
      $dir . '/' . basename($dir) . '.info.yml',
      "name: Probe\ntype: module\ncore_version_requirement: ^11.3\n",
    );

    try {
      $sentence = (new \ApexReadmeDerive($dir))->settings();
      $this->assertStringContainsString('**2 settings** under `apex_probe.theme_settings`', $sentence);
      $this->assertStringNotContainsString('probe.thing', $sentence);
    }
    finally {
      array_map('unlink', (array) glob($dir . '/config/schema/*'));
      array_map('unlink', (array) glob($dir . '/*.info.yml'));
      @rmdir($dir . '/config/schema');
      @rmdir($dir . '/config');
      @rmdir($dir);
    }
  }

  /**
   * Every APEX sub-module directory that has a README, keyed by machine name.
   *
   * @return array<string, string>
   *   Machine name => absolute directory path.
   */
  private function modules(): array {
    $found = glob(dirname(__DIR__, 3) . '/modules/apex_*', GLOB_ONLYDIR);
    $modules = [];

    foreach (is_array($found) ? $found : [] as $dir) {
      if (is_file($dir . '/README.md')) {
        $modules[basename($dir)] = $dir;
      }
    }

    return $modules;
  }

}
