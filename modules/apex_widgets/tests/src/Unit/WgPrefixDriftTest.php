<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every name apex_widgets creates carries its owner prefix.
 *
 * Owner rule, 2026-10-07: "anything inside this module should start by
 * something like wg ... so if it is installed we know these belong to
 * whom". Plan: docs/mockups/APEX-WIDGETS-PLAN.md section 2.0 (apex_sites).
 *
 * Graded, with the prefix each must carry:
 * - shipped config (config/install, config/optional): the created entity
 *   names read from the file name -- paragraph types, field storages, field
 *   instances' bundle and field, display bundles and non-default modes,
 *   view modes and any other config entity id: `wg_`;
 * - every plugin Attribute `id:` under src/Plugin: `wg_`;
 * - every Drupal.behaviors key in js/: `apexWg`;
 * - every once() id in js/ and every class selector in css/: `apex-wg-`.
 *
 * Files, PHP classes, services and the module's own schema keep the module
 * name, as Drupal requires; they are not graded. Neither is the module's own
 * simple config object (`apex_widgets.<name>`, named after the module as
 * Drupal requires) or a field this module only attaches that
 * paragraphs_bundles owns (CONSUMED_FIELDS).
 *
 * The detector is a pure function, exercised against known-positive and
 * known-negative inputs, so a scan of the real tree that finds nothing to
 * grade cannot pass by having stopped detecting.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[Group('apex')]
final class WgPrefixDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * Config entity types whose id is a dotted pair and what each part is.
   *
   * Keyed by the file-name prefix; the value names the dotted parts after
   * it, in order. `mode` may also be core's own `default`.
   */
  private const DOTTED = [
    'field.field.paragraph' => ['bundle', 'field'],
    'core.entity_form_display.paragraph' => ['bundle', 'mode'],
    'core.entity_view_display.paragraph' => ['bundle', 'mode'],
  ];

  /**
   * Class selectors the module may consume without owning them.
   *
   * Each is a suite-wide class another tree declares; styling it here would
   * restate that tree's rule, so it may appear only as a descendant hook.
   */
  private const CONSUMED_CLASSES = ['apex-icon', 'visually-hidden'];

  /**
   * Fields the module attaches to its bundles without owning their storage.
   *
   * The paragraphs_bundles module owns the storage of
   * `pb_display_css_classes`; each widget bundle only ships the instance, so
   * the field name keeps its owner's `pb_` prefix. Any other unprefixed field
   * is still flagged.
   */
  private const CONSUMED_FIELDS = ['pb_display_css_classes'];

  /**
   * The module root.
   *
   * @return string
   *   Absolute path to modules/apex/modules/apex_widgets.
   */
  private static function root(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * The real tree carries no unprefixed name.
   */
  public function testEveryCreatedNameIsPrefixed(): void {
    $names = $this->collect(self::root());
    $wrong = array_values(array_filter(
      $names,
      static fn (array $n): bool => !self::isPrefixed($n['name'], $n['kind']),
    ));

    $this->assertSame([], array_map(
      static fn (array $n): string => sprintf(
        '%s: %s "%s"',
        $n['file'],
        $n['kind'],
        $n['name'],
      ),
      $wrong,
    ), 'Names apex_widgets creates must carry their owner prefix.');
  }

  /**
   * The detector flags a planted unprefixed name of every kind.
   *
   * @param string $file
   *   A relative path the planted content lives at.
   * @param string $content
   *   The planted file content.
   */
  #[DataProvider('plantedViolations')]
  public function testDetectorFlagsPlantedViolation(string $file, string $content): void {
    $names = $this->namesIn($file, $content);
    $this->assertNotSame([], $names, 'The detector found no name at all.');
    $flagged = array_filter(
      $names,
      static fn (array $n): bool => !self::isPrefixed($n['name'], $n['kind']),
    );
    $this->assertNotSame([], $flagged, 'A planted violation was not flagged.');
  }

  /**
   * The detector accepts correctly prefixed names of every kind.
   *
   * @param string $file
   *   A relative path the content lives at.
   * @param string $content
   *   The file content.
   */
  #[DataProvider('correctNames')]
  public function testDetectorAcceptsCorrectNames(string $file, string $content): void {
    $names = $this->namesIn($file, $content);
    $this->assertNotSame([], $names, 'The detector found no name at all.');
    foreach ($names as $n) {
      $this->assertTrue(
        self::isPrefixed($n['name'], $n['kind']),
        sprintf('"%s" (%s) was wrongly flagged.', $n['name'], $n['kind']),
      );
    }
  }

  /**
   * Planted violations, one per graded kind.
   *
   * @return array<string, array{string, string}>
   *   Relative path and content.
   */
  public static function plantedViolations(): array {
    return [
      'paragraph type' => [
        'config/optional/paragraphs.paragraphs_type.figure_bundle.yml',
        "id: figure_bundle\n",
      ],
      'field storage' => [
        'config/optional/field.storage.paragraph.content_figure.yml',
        "id: paragraph.content_figure\n",
      ],
      'field instance field' => [
        'config/optional/field.field.paragraph.wg_figure_bundle.pb_x.yml',
        "id: x\n",
      ],
      'view mode' => [
        'config/optional/core.entity_view_mode.node.ledger.yml',
        "id: node.ledger\n",
      ],
      'display mode' => [
        'config/optional/core.entity_view_display.paragraph.wg_a.teaser.yml',
        "id: x\n",
      ],
      'plugin id' => [
        'src/Plugin/Field/FieldType/X.php',
        "#[FieldType(\n  id: 'figure',\n)]\n",
      ],
      'behavior' => [
        'js/x.js',
        "Drupal.behaviors.apexWidgetsX = {};\n",
      ],
      'once id' => [
        'js/x.js',
        "once('widgets-x', '.a', context);\n",
      ],
      'css class' => [
        'css/x.css',
        ".widget-figure { color: inherit; }\n",
      ],
    ];
  }

  /**
   * The module's own simple config and the shared field are not graded.
   *
   * Control: the same file shapes with an unowned name are still graded, so
   * these exemptions cannot swallow a real violation.
   */
  public function testOwnSimpleConfigAndSharedFieldAreNotGraded(): void {
    $this->assertSame([], $this->namesIn(
      'config/install/apex_widgets.opening_hours.yml',
      "closes_soon: 30\n",
    ));
    // Only the bundle is graded for the shared field's instance; the field is
    // not.
    $shared = $this->namesIn(
      'config/optional/field.field.paragraph.wg_bars_bundle.pb_display_css_classes.yml',
      "id: x\n",
    );
    $this->assertSame(['wg_bars_bundle'], array_column($shared, 'name'));
    // The bundle part of the shared-field instance is still graded.
    $bundle = $this->namesIn(
      'config/optional/field.field.paragraph.bars_bundle.pb_display_css_classes.yml',
      "id: x\n",
    );
    $this->assertSame(['bars_bundle'], array_column($bundle, 'name'));
    // A config entity of another owner's shape is still graded.
    $this->assertNotSame([], $this->namesIn(
      'config/optional/core.entity_view_mode.node.ledger.yml',
      "id: node.ledger\n",
    ));
  }

  /**
   * Correct names, one per graded kind.
   *
   * @return array<string, array{string, string}>
   *   Relative path and content.
   */
  public static function correctNames(): array {
    return [
      'paragraph type' => [
        'config/optional/paragraphs.paragraphs_type.wg_figure_bundle.yml',
        "id: wg_figure_bundle\n",
      ],
      'field instance' => [
        'config/optional/field.field.paragraph.wg_figure_bundle.wg_content_figure.yml',
        "id: x\n",
      ],
      'default display' => [
        'config/optional/core.entity_view_display.paragraph.wg_figure_bundle.default.yml',
        "id: x\n",
      ],
      'plugin id' => [
        'src/Plugin/Block/X.php',
        "#[Block(\n  id: 'wg_on_this_page',\n)]\n",
      ],
      'behavior and once' => [
        'js/x.js',
        "Drupal.behaviors.apexWgX = {};\nonce('apex-wg-x', '.a', context);\n",
      ],
      'css with a consumed class and a decimal' => [
        'css/x.css',
        "@layer apex.components {\n/* .not-a-selector */\n"
          . ".apex-wg-x .apex-icon { opacity: 0.5; }\n}\n",
      ],
    ];
  }

  /**
   * Whether a name carries the prefix its kind requires.
   *
   * @param string $name
   *   The name.
   * @param string $kind
   *   One of drupal, mode, behavior, front-end, consumed.
   *
   * @return bool
   *   TRUE when correctly prefixed.
   */
  private static function isPrefixed(string $name, string $kind): bool {
    return match ($kind) {
      'mode' => $name === 'default'
        || str_starts_with($name, ApexWidgetsDefaults::DRUPAL_PREFIX),
      'behavior' => str_starts_with($name, ApexWidgetsDefaults::BEHAVIOR_PREFIX),
      'front-end' => str_starts_with($name, ApexWidgetsDefaults::FRONT_END_PREFIX)
        || in_array($name, self::CONSUMED_CLASSES, TRUE),
      default => str_starts_with($name, ApexWidgetsDefaults::DRUPAL_PREFIX),
    };
  }

  /**
   * Every graded name in the module tree.
   *
   * @param string $root
   *   The module root.
   *
   * @return list<array{file: string, kind: string, name: string}>
   *   The names found.
   */
  private function collect(string $root): array {
    $names = [];
    $iterator = self::sourceTreeWalker($root);
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || !$file->isFile()) {
        continue;
      }
      $relative = substr($file->getPathname(), strlen($root) + 1);
      if (str_starts_with($relative, 'tests/')) {
        continue;
      }
      $content = (string) file_get_contents($file->getPathname());
      $names = array_merge($names, $this->namesIn($relative, $content));
    }
    return $names;
  }

  /**
   * The graded names one file declares.
   *
   * @param string $file
   *   Path relative to the module root.
   * @param string $content
   *   The file content.
   *
   * @return list<array{file: string, kind: string, name: string}>
   *   The names found.
   */
  private function namesIn(string $file, string $content): array {
    $found = [];
    $add = static function (string $kind, string $name) use (&$found, $file): void {
      $found[] = ['file' => $file, 'kind' => $kind, 'name' => $name];
    };

    if (preg_match('#^config/(install|optional)/(.+)\.yml$#', $file, $m) === 1) {
      $configName = $m[2];
      foreach (self::DOTTED as $prefix => $parts) {
        if (str_starts_with($configName, $prefix . '.')) {
          $values = explode('.', substr($configName, strlen($prefix) + 1));
          foreach ($parts as $i => $part) {
            $value = $values[$i] ?? '';
            if ($part === 'field' && in_array($value, self::CONSUMED_FIELDS, TRUE)) {
              continue;
            }
            $add($part === 'mode' ? 'mode' : 'drupal', $value);
          }
          return $found;
        }
      }
      // Any other config entity: its own id is the last dotted segment.
      $segments = explode('.', $configName);
      // The module's own simple config (`apex_widgets.<name>`) is named after
      // the module, as Drupal requires; it creates no entity id to grade.
      if (count($segments) === 2 && $segments[0] === 'apex_widgets') {
        return $found;
      }
      $add('drupal', (string) end($segments));
      return $found;
    }

    if (str_starts_with($file, 'src/Plugin/') && str_ends_with($file, '.php')) {
      preg_match_all(
        '/#\[[A-Za-z]+\(\s*id:\s*[\'"]([^\'"]+)[\'"]/',
        $content,
        $m,
      );
      foreach ($m[1] as $id) {
        $add('drupal', $id);
      }
    }

    if (str_starts_with($file, 'js/') && str_ends_with($file, '.js')) {
      preg_match_all('/Drupal\.behaviors\.([A-Za-z0-9_]+)/', $content, $m);
      foreach ($m[1] as $behavior) {
        $add('behavior', $behavior);
      }
      preg_match_all('/\bonce\(\s*[\'"]([^\'"]+)[\'"]/', $content, $m);
      foreach ($m[1] as $id) {
        $add('front-end', $id);
      }
    }

    if (str_starts_with($file, 'css/') && str_ends_with($file, '.css')) {
      $css = (string) preg_replace('#/\*.*?\*/#s', '', $content);
      // At-rule preludes (`@layer apex.components`, `@media (...)`) are not
      // selectors; `.components` there is a layer name, not a class.
      $css = (string) preg_replace('/@[^{;]*/', '', $css);
      // Selectors only: drop declaration blocks so `0.5` or `.5rem` inside
      // a value is never read as a class.
      $selectors = (string) preg_replace('/\{[^{}]*\}/', '{}', $css);
      preg_match_all('/\.(-?[A-Za-z_][A-Za-z0-9_-]*)/', $selectors, $m);
      foreach (array_unique($m[1]) as $class) {
        $add('front-end', $class);
      }
    }

    return $found;
  }

}
