<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\Component\Utility\Html;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No two vertical-tab panes in the suite render the same HTML id.
 *
 * Accordions are built without '#tree', so core derives each pane's id from
 * its own key alone (FormBuilder.php:1117, :1043). Pane keys repeat across
 * sub-modules, so core suffixes duplicates ('edit-behavior--2') in an order
 * that depends on the enabled modules and subscriber priorities.
 *
 * A wrong '#default_tab' is silently ignored: core/misc/vertical-tabs.js:104
 * focuses only on an exact id match and lines 111-119 fall back to the first
 * pane, so the accordion looks deliberate.
 *
 * Asserts the property (ids are unique), not the mechanism (every pane sets
 * '#id'): apex_performance reaches uniqueness through distinctive tab keys.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class TabPaneIdCollisionDriftTest extends TestCase {
  use SourceTreeWalkerTrait;

  /**
   * The apex module root.
   *
   * @return string
   *   Absolute path.
   */
  private static function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Every file that may build a vertical-tab pane.
   *
   * @return list<string>
   *   Absolute file paths.
   */
  private static function formFiles(): array {
    // The population is defined by content, not file name: every PHP file
    // under a module's src/ that mentions '#group'.
    // testTheScannedFileListMatchesTheContentPredicate pins it.
    $files = [];
    $dir = self::sourceTreeWalker(self::moduleRoot() . '/modules');
    foreach ($dir as $file) {
      if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
      }
      $path = $file->getPathname();
      if (!str_contains($path, '/src/') || str_contains($path, '/tests/')) {
        continue;
      }
      if (str_contains((string) file_get_contents($path), "'#group'")) {
        $files[] = $path;
      }
    }
    sort($files);

    return $files;
  }

  /**
   * The module a form file belongs to.
   *
   * @param string $file
   *   Absolute path.
   *
   * @return string
   *   The module machine name.
   */
  private static function moduleOf(string $file): string {
    // File depth varies, so a fixed dirname() depth mis-attributes files.
    if (preg_match('#/modules/(apex_[a-z_]+)/#', $file, $m) === 1) {
      return $m[1];
    }

    return basename(dirname($file, 3));
  }

  /**
   * Resolves an explicit '#id' expression to the id it produces.
   *
   * @param string $block
   *   The source of the pane's render array.
   *
   * @return string|null
   *   The id, or NULL when the pane sets none.
   */
  private static function explicitId(string $block): ?string {
    // A hand-written literal is still an explicit id (apex_search).
    if (preg_match("/'#id'\s*=>\s*'([a-z0-9-]+)'/", $block, $lit) === 1) {
      return $lit[1];
    }

    // paneId() with a LITERAL parent resolves exactly.
    if (preg_match(
      "/'#id'\s*=>\s*ApexFormLocation::paneId\(\s*'([a-z_]+)'\s*,\s*'([a-z_]+)'/",
      $block,
      $lit2,
    ) === 1) {
      return ApexFormLocation::paneId($lit2[1], $lit2[2]);
    }

    // paneId() with a dynamic parent is unique by construction (one accordion
    // per region, parent key prefixes the id), so it gets a per-call-site
    // sentinel instead of a resolved string.
    if (preg_match(
      // '\\$' not '\$': in a double-quoted string "\$" becomes a bare '$',
      // which PCRE reads as an end-of-line anchor.
      "/'#id'\s*=>\s*ApexFormLocation::paneId\(\s*(\\$[A-Za-z_]+)\s*,\s*(.+?)\)/",
      $block,
      $dyn,
    ) === 1) {
      // Keyed by call site, not variable name (two builders both use
      // $regionId). Sound because ThemeSettingsBuilder::buildForm()'s dispatch
      // loop (:155-185) routes each orderedSections() key to exactly one
      // builder, so parent keys are unique across the form. The scan cannot
      // prove that statically; duplicate parents would collide louder first.
      return 'dynamic:' . self::DYNAMIC_MARKER;
    }

    $patterns = [
      "/'#id'\s*=>\s*ApexFormLocation::([A-Z_]+)->tabId\(\)/",
      "/'#id'\s*=>\s*self::tabElementId\(\s*ApexFormLocation::([A-Z_]+)/",
    ];
    foreach ($patterns as $pattern) {
      if (preg_match($pattern, $block, $m) === 1) {
        $case = ApexFormLocation::tryFrom(
          self::caseValue($m[1]),
        );

        return $case?->tabId();
      }
    }

    return NULL;
  }

  /**
   * Maps an enum case NAME to its backing value.
   *
   * @param string $name
   *   The case name, e.g. 'SHARE_BEHAVIOR'.
   *
   * @return string
   *   The backing value, or an empty string when no such case exists.
   */
  private static function caseValue(string $name): string {
    foreach (ApexFormLocation::cases() as $case) {
      if ($case->name === $name) {
        return $case->value;
      }
    }

    return '';
  }

  /**
   * Collects every pane in the suite with the id it will render.
   *
   * @return array<string, list<string>>
   *   Rendered id => list of "module::paneKey" that produce it.
   */
  private static function panes(): array {
    $byId = [];
    self::$unresolved = [];
    foreach (self::formFiles() as $file) {
      $module = self::moduleOf($file);
      $lines = explode("\n", (string) file_get_contents($file));
      foreach ($lines as $i => $line) {
        // Is this an array assignment at all? Cheapest filter first.
        if (preg_match("/\]\s*=\s*\[\s*$/", rtrim($line)) !== 1) {
          continue;
        }
        // Decide it is a pane before judging the key, or ordinary array
        // assignments get reported as unresolvable panes. Read to the
        // element's own closing bracket: a fixed window can reach the next
        // pane.
        $block = self::elementBody($lines, $i);
        if (!str_contains($block, "'#type' => 'details'")
          || !str_contains($block, "'#group'")) {
          continue;
        }
        // It is a pane. An explicit '#id' settles the id outright, so the
        // KEY only has to resolve when core would be deriving the id from it.
        $explicit = self::explicitId($block);
        if ($explicit !== NULL) {
          $explicit = str_replace(
            self::DYNAMIC_MARKER,
            basename($file) . ':' . ($i + 1),
            $explicit,
          );
          $byId[self::formFamily($file) . '|' . $explicit][] =
            $module . '::' . trim(
              (string) (preg_match("/\[([^\]]+)\]\s*=\s*\[\s*$/",
                rtrim($line), $km) === 1 ? $km[1] : '?'),
              "'",
            );
          continue;
        }
        $key = self::paneKey(rtrim($line));
        if ($key === NULL) {
          // "Cannot resolve" must not look like "not a pane": a concatenated
          // or variable key would otherwise vanish from the scan.
          self::$unresolved[] = self::moduleOf($file) . ':' . ($i + 1);
          continue;
        }
        $m = [1 => $key];
        // No explicit id: core derives one from the pane key alone.
        $id = 'edit-' . str_replace('_', '-', $m[1]);
        $byId[self::formFamily($file) . '|' . $id][] = $module . '::' . $m[1];
      }
    }

    return $byId;
  }

  /**
   * Pane assignments whose key the scanner cannot resolve.
   *
   * @var list<string>
   */
  private static array $unresolved = [];

  /**
   * Placeholder explicitId() returns for a dynamically-prefixed pane id.
   */
  private const DYNAMIC_MARKER = '@CALLSITE@';

  /**
   * Unresolvable keys that are known and explained.
   *
   * `ColorSchemeRuleForm.php:301` and `:318` are in a '#tree'd form, where
   * this model does not apply (see tabId()'s warning).
   *
   * @var list<string>
   */
  private const KNOWN_UNRESOLVED = [
    'apex_schemes:234',
    'apex_schemes:251',
  ];

  /**
   * Known pane-id collisions in apex_theme_settings.
   *
   * The list may only shrink: the assertion fails if it grows or if an entry
   * is fixed without being struck.
   *
   * @var list<string>
   */
  private const KNOWN_COLLISIONS = [];

  /**
   * Known dangling '#default_tab' pointers; same rule as KNOWN_COLLISIONS.
   *
   * @var list<string>
   */
  private const KNOWN_DANGLING = [];

  /**
   * A form element's own body: its opening line to its closing bracket.
   *
   * @param list<string> $lines
   *   The file's lines.
   * @param int $i
   *   Index of the element's assignment line.
   *
   * @return string
   *   The body, exclusive of the assignment and the closing bracket.
   */
  private static function elementBody(array $lines, int $i): string {
    $body = '';
    for ($j = $i + 1; $j < count($lines); $j++) {
      if (preg_match('/^\s*\];\s*$/', $lines[$j]) === 1) {
        break;
      }
      $body .= $lines[$j] . "\n";
    }

    return $body;
  }

  /**
   * Which rendered FORM a file's panes belong to.
   *
   * Two panes only collide when core renders them into the same form:
   * Html::getUniqueId() de-duplicates per request. Block configuration forms
   * and the theme-settings form never meet.
   *
   * @param string $file
   *   Absolute path to the file building the pane.
   *
   * @return string
   *   A form-family key.
   */
  private static function formFamily(string $file): string {
    return str_contains($file, '/Plugin/Block/')
      ? 'block:' . basename($file, '.php')
      : 'theme-settings';
  }

  /**
   * The array key a pane assignment uses, literal or expression.
   *
   * Handles expression keys too (apex_performance keys panes by
   * `self::tabKey(ApexFormLocation::X)`).
   *
   * @param string $line
   *   A single source line, right-trimmed.
   *
   * @return string|null
   *   The pane key, or NULL when the line is not a pane assignment.
   */
  private static function paneKey(string $line): ?string {
    if (preg_match("/\['([a-z_]+)'\]\s*=\s*\[\s*$/", $line, $m) === 1) {
      return $m[1];
    }
    // An expression key naming a form location: take that location's tab.
    if (preg_match("/ApexFormLocation::([A-Z_]+)\)?\]\s*=\s*\[\s*$/",
      $line, $m) === 1) {
      foreach (ApexFormLocation::cases() as $case) {
        if ($case->name === $m[1]) {
          return $case->getTab();
        }
      }
    }

    return NULL;
  }

  /**
   * The scan opens every file in the suite that builds a pane.
   *
   * Asserts the population, not a magnitude: every file under a module's src/
   * that mentions '#group' must be in the scanned list.
   */
  public function testTheScannedFileListMatchesTheContentPredicate(): void {
    $scanned = self::formFiles();
    $expected = [];

    $dir = self::sourceTreeWalker(self::moduleRoot() . '/modules');
    foreach ($dir as $file) {
      if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
      }
      $path = $file->getPathname();
      if (!str_contains($path, '/src/') || str_contains($path, '/tests/')) {
        continue;
      }
      if (str_contains((string) file_get_contents($path), "'#group'")) {
        $expected[] = $path;
      }
    }
    sort($expected);

    $this->assertSame($expected, $scanned, sprintf(
      'The scanned file list is not the set of files that build panes '
      . '(%d scanned, %d expected).',
      count($scanned),
      count($expected),
    ));
    $this->assertGreaterThanOrEqual(20, count($scanned), sprintf(
      'Only %d files build panes, which is far below the suite\'s known '
      . 'shape. The walk is probably broken rather than the suite shrunk.',
      count($scanned),
    ));
  }

  /**
   * A pane's paneId() key is its own array key.
   *
   * The pane key and its '#id' are one fact written twice on adjacent lines;
   * a wrong-but-unique id passes every uniqueness check. Reads to the block's
   * own closing bracket, not a fixed window.
   */
  public function testEveryPaneIdNamesItsOwnKey(): void {
    $wrong = [];
    $examined = 0;
    foreach (self::formFiles() as $file) {
      $lines = explode("\n", (string) file_get_contents($file));
      foreach ($lines as $i => $line) {
        if (preg_match(
          // Any assignment, not just $form['apex_settings'][x][y].
          "/\\[([^\\]]+)\\]\\s*=\\s*\\[\\s*$/",
          rtrim($line),
          $m,
        ) !== 1) {
          continue;
        }
        $body = '';
        for ($j = $i + 1; $j < count($lines); $j++) {
          if (preg_match('/^\s*\];\s*$/', $lines[$j]) === 1) {
            break;
          }
          $body .= $lines[$j] . "\n";
        }
        if (!str_contains($body, "'#type' => 'details'")
          || !str_contains($body, "'#group'")) {
          continue;
        }
        // A pane declares its id as paneId('parent', 'key'), CASE->tabId(),
        // or a module-local wrapper around tabId(); all three are graded.
        $named = self::declaredPaneKey($body);
        if ($named === NULL) {
          continue;
        }
        $examined++;
        if ($named !== trim($m[1], " '")) {
          $wrong[] = sprintf(
            '%s:%d pane key %s but #id names %s',
            self::moduleOf($file),
            $i + 1,
            trim($m[1]),
            $named,
          );
        }
      }
    }

    // Ratchet: this number goes up, or a pane was deliberately deleted. It is
    // never lowered to make a red run green.
    $this->assertGreaterThanOrEqual(44, $examined, sprintf(
      'Only %d pane ids were examined; the suite had 44 when this control was '
      . 'last measured. A regex that quietly stops matching would otherwise '
      . 'report a clean run over nothing.',
      $examined,
    ));

    $this->assertSame([], $wrong, sprintf(
      "%d pane(s) carry an #id built from someone else's key:\n  %s\n"
      . 'The id is then unique but wrong, so every uniqueness check still '
      . 'passes while the #default_tab that names the RIGHT id matches '
      . 'nothing -- silently, because core just opens the first pane.',
      count($wrong),
      implode("\n  ", $wrong),
    ));
  }

  /**
   * No setting field's derived id equals a pane id.
   *
   * Core derives a field's id from its key ('font__awesome' gives
   * 'edit-font-awesome') and cannot see an explicit pane id, so both would
   * print the same id and the field's label would point at the tab. Such a
   * field sets an '#id' of its own. Reads fields declared with a literal key
   * (180 when written); fields a builder method returns are not seen.
   */
  public function testNoFieldIdEqualsPaneId(): void {
    $panes = self::panes();
    $collisions = [];
    $examined = 0;
    // Every source file, not only those with panes: builders hold fields too.
    foreach (self::sourceTreeWalker(self::moduleRoot() . '/modules') as $item) {
      $file = $item->getPathname();
      if (!$item->isFile() || $item->getExtension() !== 'php' || !str_contains($file, '/src/') || str_contains($file, '/tests/') || self::formFamily($file) !== 'theme-settings') {
        continue;
      }
      $lines = explode("\n", (string) file_get_contents($file));
      foreach ($lines as $i => $line) {
        // An assigned key, a nested key, or ::addField().
        if (preg_match("/^(\s*).*'([a-z0-9]+__[a-z0-9_]+)'(?:\]\s*=|\s*=>|,)\s*\[\s*$/", $line, $m) !== 1) {
          continue;
        }
        $body = '';
        for ($j = $i + 1; $j < count($lines) && !str_starts_with($lines[$j], $m[1] . ']'); $j++) {
          $body .= $lines[$j] . "\n";
        }
        if (!str_contains($body, "'#type'")) {
          continue;
        }
        $examined++;
        $id = 'edit-' . Html::getId($m[2]);
        if (!str_contains($body, "'#id'") && isset($panes['theme-settings|' . $id])) {
          $collisions[] = sprintf('%s: %s renders id "%s", which a tab already has', self::moduleOf($file), $m[2], $id);
        }
      }
    }

    $this->assertGreaterThanOrEqual(170, $examined, 'The scan stopped seeing setting fields.');
    $this->assertSame([], $collisions, implode("\n", $collisions));
  }

  /**
   * No pane id equals a vertical-tabs container's derived id.
   *
   * PaneId('global', 'tabs') is 'edit-global-tabs', identical to what core
   * derives for the container keyed 'global_tabs' (Html::getId() maps '_' to
   * '-', FormBuilder.php:1043). Html::getUniqueId() cannot separate them (an
   * explicit '#id' never enters $seenIds), and a selector for the shared id
   * matches the container first, so assertions through it cannot fail.
   */
  public function testNoPaneIdEqualsContainerId(): void {
    $containers = [];
    $panes = [];
    foreach (self::formFiles() as $file) {
      $lines = explode("\n", (string) file_get_contents($file));
      foreach ($lines as $i => $line) {
        if (preg_match("/\\[([^\\]]+)\\]\\s*=\\s*\\[\\s*$/", rtrim($line), $m)
          !== 1) {
          continue;
        }
        $body = self::elementBody($lines, $i);
        $key = trim($m[1], "'");
        if (str_contains($body, "'#type' => 'vertical_tabs'")) {
          // Core derives this one from the key alone.
          $containers['edit-' . str_replace('_', '-', $key)] =
            self::moduleOf($file) . '::' . $key;
          continue;
        }
        if (!str_contains($body, "'#type' => 'details'")) {
          continue;
        }
        if (preg_match(
          "/'#id' => ApexFormLocation::paneId\('([a-z_]+)', '([a-z_]+)'\)/",
          $body,
          $id,
        ) === 1) {
          $panes[ApexFormLocation::paneId($id[1], $id[2])] =
            self::moduleOf($file) . '::' . $key;
        }
      }
    }

    $this->assertNotSame([], $containers,
      'Control: no vertical_tabs container was found, so this test would '
      . 'pass while comparing against nothing.',
    );

    $clashes = [];
    foreach ($panes as $id => $owner) {
      if (isset($containers[$id])) {
        $clashes[] = sprintf(
          '%s renders "%s", which is also the container %s',
          $owner,
          $id,
          $containers[$id],
        );
      }
    }
    sort($clashes);

    $this->assertSame([], $clashes, sprintf(
      "%d pane(s) take a vertical-tabs container's id:\n  %s\n"
      . 'Rename the pane key. A selector for that id matches the container, '
      . 'which is the pane\'s own ancestor, so nothing asserted through it '
      . 'can fail.',
      count($clashes),
      implode("\n  ", $clashes),
    ));
  }

  /**
   * Every pane assignment the scanner meets is either resolved or explained.
   */
  public function testNoPaneKeyIsSilentlyUnresolvable(): void {
    self::panes();
    $unknown = array_values(
      array_diff(array_unique(self::$unresolved), self::KNOWN_UNRESOLVED),
    );
    sort($unknown);

    $this->assertSame([], $unknown, sprintf(
      "%d pane assignment(s) have a key this scan cannot resolve:\n  %s\n"
      . 'They are invisible to every assertion in this file while their files '
      . 'still count as covered. Either teach paneKey() the shape, or add '
      . 'them to KNOWN_UNRESOLVED with the reason.',
      count($unknown),
      implode("\n  ", $unknown),
    ));

    $stale = array_diff(self::KNOWN_UNRESOLVED, self::$unresolved);
    $this->assertSame([], array_values($stale), sprintf(
      'Recorded unresolvable key(s) now resolve: %s. Strike them.',
      implode(', ', $stale),
    ));
  }

  /**
   * The scan finds panes at all.
   *
   * Control: an empty map would make every assertion below pass vacuously.
   */
  public function testTheScanFindsPanes(): void {
    $panes = self::panes();

    $this->assertGreaterThanOrEqual(30, count($panes), sprintf(
      'Expected at least 30 distinct pane ids across the suite, found %d. '
      . 'The scan is probably matching nothing, which would make the '
      . 'collision assertion below pass on an empty set.',
      count($panes),
    ));
  }

  /**
   * The three modules that collided now render three different ids.
   *
   * A named positive: without this, a scan that silently stopped resolving
   * '#id' expressions would report every pane as unique-by-accident.
   */
  public function testTheThreeBehaviorPanesResolveThroughTheScan(): void {
    // Reads the scan, so it fails when resolution breaks, not only the enum.
    $panes = self::panes();

    foreach ([
      'edit-back-to-top-behavior' => 'apex_back_to_top::behavior',
      'edit-preloader-behavior' => 'apex_preloader::behavior',
      'edit-share-behavior' => 'apex_share::behavior',
    ] as $id => $owner) {
      $id = 'theme-settings|' . $id;
      $this->assertArrayHasKey($id, $panes, sprintf(
        'No pane resolves to "%s". Either the explicit #id was removed, or '
        . 'the scan stopped resolving ApexFormLocation expressions -- both '
        . 'put %s back on the shared "edit-behavior".',
        $id,
        $owner,
      ));
      $this->assertContains($owner, $panes[$id]);
    }

    $this->assertArrayNotHasKey('theme-settings|edit-behavior', $panes,
      'A pane is rendering the bare "edit-behavior" again, which is the id '
      . 'three modules used to fight over.',
    );
  }

  /**
   * No rendered pane id is claimed by two panes.
   */
  public function testNoUnrecordedPaneIdIsShared(): void {
    $clashes = [];
    $clashesRaw = [];
    foreach (self::panes() as $id => $owners) {
      if (count($owners) > 1) {
        $clashes[] = $id;
        $clashesRaw[] = $id;
      }
    }
    sort($clashes);
    sort($clashesRaw);

    $stale = array_diff(self::KNOWN_COLLISIONS, $clashesRaw);
    $this->assertSame([], array_values($stale), sprintf(
      "%d recorded collision(s) no longer occur:\n  %s\n"
      . 'Good news -- now strike them from KNOWN_COLLISIONS so the list keeps '
      . 'shrinking. A record that outlives its defect is how a baseline turns '
      . 'into permanent cover.',
      count($stale),
      implode("\n  ", $stale),
    ));

    $clashes = array_values(array_diff($clashes, self::KNOWN_COLLISIONS));
    $this->assertSame([], $clashes, sprintf(
      "%d pane id(s) are claimed by more than one pane:\n  %s\n"
      . 'Core resolves the duplicate with Html::getUniqueId(), appending '
      . '"--2" and "--3" in an order that depends on which sub-modules are '
      . 'enabled and on subscriber priority. Any "#default_tab" naming the '
      . 'bare id then points at whichever module happened to render first, '
      . 'and does so SILENTLY. Give the pane an explicit '
      . "'#id' => ApexFormLocation::CASE->tabId().",
      count($clashes),
      $clashes === [] ? '' : implode("\n  ", $clashes),
    ));
  }

  /**
   * Every '#default_tab' names an id that some pane actually renders.
   */
  public function testNoUnrecordedDefaultTabDangles(): void {
    $known = array_map(
      static fn(string $k): string => substr($k, (int) strpos($k, '|') + 1),
      array_keys(self::panes()),
    );
    $dangling = [];

    foreach (self::formFiles() as $file) {
      $module = self::moduleOf($file);
      $source = (string) file_get_contents($file);

      // Two shapes: a complete literal, and a concatenated pointer whose
      // file declares no '#id' at all (so nothing it names is ever rendered).
      preg_match_all(
        "/'#default_tab'\s*=>\s*'([a-z0-9-]+)',/",
        $source,
        $matches,
      );
      // Each recorded entry carries its line: array_diff() removes every
      // equal value, so identical strings would excuse both call sites.
      //
      // Third spelling: a pointer naming a case must find, in the same file,
      // a pane built from that same case.
      preg_match_all(
        "/'#default_tab' => (?:self::\\w+\\()?ApexFormLocation::([A-Z0-9_]+)/",
        $source,
        $cases,
      );
      foreach ($cases[1] as $caseName) {
        if (self::caseValue($caseName) === '') {
          $dangling[] = sprintf(
            '%s -> #default_tab names ApexFormLocation::%s, which is not a case',
            $module,
            $caseName,
          );
          continue;
        }
        // The rule is "the case is used to build a pane here", not "a pane
        // declares an #id from it": apex_performance's tabElementId()
        // reproduces core's derived id, so its panes carry no '#id'. A
        // pointer that builds a pane names its case at least twice.
        if (substr_count($source, 'ApexFormLocation::' . $caseName) < 2) {
          $dangling[] = sprintf(
            '%s -> #default_tab names ApexFormLocation::%s, and nothing else '
            . 'in this file uses that case to build a pane, so the pointer '
            . 'names an id no pane here renders',
            $module,
            $caseName,
          );
        }
      }

      // Expression pointers are resolved, not trusted: the helper can be
      // called with the wrong key.
      preg_match_all(
        "/'#default_tab' => ApexFormLocation::paneId\(([^,]+), (.+?)\),/",
        $source,
        $exprs,
      );
      foreach ($exprs[1] as $k => $parent) {
        $paneKey = trim($exprs[2][$k]);
        // A pane in the same file must declare an #id with the SAME parent
        // expression and the SAME key.
        $needle = sprintf(
          "'#id' => ApexFormLocation::paneId(%s, %s),",
          trim($parent),
          $paneKey,
        );
        if (!str_contains($source, $needle)) {
          $dangling[] = sprintf(
            '%s -> paneId(%s, %s) names no pane in this file',
            $module,
            trim($parent),
            $paneKey,
          );
        }
      }

      if (preg_match_all(
        "/'#default_tab'\s*=>\s*'([a-z0-9-]+)'\s*\./",
        $source,
        $dynamic,
        PREG_OFFSET_CAPTURE,
      ) > 0 && !str_contains($source, "'#id'")) {
        foreach ($dynamic[1] as $hit) {
          $line = substr_count(substr($source, 0, (int) $hit[1]), "\n") + 1;
          $dangling[] = sprintf(
            '%s:%d -> %s<concatenated> (file declares no #id)',
            $module,
            $line,
            $hit[0],
          );
        }
      }
      foreach ($matches[1] as $id) {
        if (!in_array($id, $known, TRUE)) {
          $dangling[] = $module . ' -> ' . $id;
        }
      }
    }

    $staleDangling = array_diff(self::KNOWN_DANGLING, $dangling);
    $this->assertSame([], array_values($staleDangling), sprintf(
      'Recorded dangling pointer(s) no longer dangle: %s. Strike them from '
      . 'KNOWN_DANGLING.',
      implode(', ', $staleDangling),
    ));

    $dangling = array_values(array_diff($dangling, self::KNOWN_DANGLING));
    $this->assertSame([], $dangling, sprintf(
      "%d '#default_tab' pointer(s) name an id no pane renders:\n  %s\n"
      . 'Core ignores an unmatched id and opens the first pane instead '
      . '(core/misc/vertical-tabs.js:104, 111-119), so this is invisible '
      . 'until the pane order changes.',
      count($dangling),
      $dangling === [] ? '' : implode("\n  ", $dangling),
    ));
  }

  /**
   * Returns the pane key an element's '#id' expression names, or NULL.
   *
   * Understands all three spellings the suite uses; they are interchangeable
   * at runtime, so a guard reading only one leaves new panes ungraded.
   *
   * @param string $body
   *   The element's own body, from elementBody().
   *
   * @return string|null
   *   The pane key, unquoted, or NULL when the element declares no '#id'
   *   through any recognized form.
   */
  private static function declaredPaneKey(string $body): ?string {
    // 1. ApexFormLocation::paneId('parent', 'key')
    if (preg_match(
      "/'#id' => ApexFormLocation::paneId\\([^,]+, (.+?)\\),/",
      $body,
      $m,
    ) === 1) {
      return trim($m[1], " '");
    }

    // 2. ApexFormLocation::CASE->tabId()
    // 3. self::someWrapper(ApexFormLocation::CASE)  -- e.g. tabElementId()
    if (preg_match(
      "/'#id' => (?:self::\\w+\\()?ApexFormLocation::([A-Z0-9_]+)/",
      $body,
      $m,
    ) !== 1) {
      return NULL;
    }

    $value = self::caseValue($m[1]);
    if ($value === '') {
      return NULL;
    }

    $segments = explode('.', $value);

    return (string) end($segments);
  }

}
