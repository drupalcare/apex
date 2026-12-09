<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every shipped block plugin must declare `block.settings.<plugin id>`.
 *
 * A block whose module does not declare this type falls back to the wildcard
 * `block.settings.*`, under which core's own four keys (`id`, `label`,
 * `label_display`, `provider`) are reported as unknown, so every placement of
 * that block is invalid config (4 violations each). The site still renders,
 * so nothing else catches it.
 *
 * This test reads files, not the plugin manager, so it needs no bootstrap and
 * runs in the Unit suite. The plugin id comes from the `#[Block(id: '...')]`
 * attribute, the same string the config system resolves against.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class BlockPluginHasConfigSchemaTest extends TestCase {

  /**
   * Plugin ids whose schema is declared with a wildcard derivative suffix.
   *
   * `apex_menu` ships `block.settings.apex_menu_block:*` because the plugin is
   * a deriver: the placed ids are `apex_menu_block:main`, `:footer` and so on.
   * The wildcard form is correct there and must not be reported as missing.
   *
   * @var array<string, string>
   */
  private const DERIVER_FORMS = [
    'apex_menu_block' => 'block.settings.apex_menu_block:*',
  ];

  /**
   * Asserts the scan can see a block plugin at all before trusting a pass.
   *
   * A file scan that finds nothing and a codebase with no defects produce the
   * same green result. This fails if the roster ever stops finding the six
   * modules that are known to ship one.
   */
  public function testTheScanFindsTheBlocksItIsMeantToGrade(): void {
    $found = $this->blockPlugins();

    self::assertGreaterThanOrEqual(
      6,
      count($found),
      'The scan found fewer block plugins than the six known to ship. '
      . 'The pattern is wrong, not the codebase clean.',
    );
    $ids = array_column($found, 'id');
    foreach (['apex_search_form', 'apex_share_bar', 'apex_social_icons'] as $known) {
      self::assertContains(
        $known,
        $ids,
        sprintf('Known positive %s was not found; the scan is broken.', $known),
      );
    }
  }

  /**
   * Every block plugin's module declares a schema type for it.
   */
  public function testEveryBlockPluginDeclaresItsConfigSchema(): void {
    $missing = [];
    foreach ($this->blockPlugins() as $plugin) {
      $declared = $this->declaredTypes($plugin['module']);
      $wanted = self::DERIVER_FORMS[$plugin['id']]
        ?? 'block.settings.' . $plugin['id'];
      if (!in_array($wanted, $declared, TRUE)) {
        $missing[] = sprintf(
          '%s ships %s but %s.schema.yml does not declare %s',
          $plugin['module'],
          $plugin['id'],
          $plugin['module'],
          $wanted,
        );
      }
    }

    self::assertSame(
      [],
      $missing,
      "A block plugin has no config schema, so every placement of it is "
      . "invalid config -- core's own id/label/label_display/provider keys "
      . "are reported as unknown under the `block.settings.*` fallback:\n  "
      . implode("\n  ", $missing),
    );
  }

  /**
   * Returns every shipped block plugin as ['module' => ..., 'id' => ...].
   *
   * @return list<array{module: string, id: string}>
   *   One entry per block plugin class found under modules/apex/modules.
   */
  private function blockPlugins(): array {
    $root = dirname(__DIR__, 3) . '/modules';
    $found = [];
    foreach ((array) glob($root . '/*/src/Plugin/Block/*.php') as $file) {
      $module = basename(dirname((string) $file, 4));
      $source = (string) file_get_contents((string) $file);
      // The attribute is the authority: it is the string the config system
      // resolves `block.settings.<id>` against.
      if (preg_match("/#\[Block\(\s*id:\s*'([a-z0-9_]+)'/", $source, $m) !== 1) {
        continue;
      }
      $found[] = ['module' => $module, 'id' => $m[1]];
    }

    return $found;
  }

  /**
   * Returns the top-level type names a module's schema files declare.
   *
   * @param string $module
   *   The module machine name.
   *
   * @return list<string>
   *   Every top-level key across that module's config/schema/*.yml files.
   */
  private function declaredTypes(string $module): array {
    $dir = dirname(__DIR__, 3) . '/modules/' . $module . '/config/schema';
    $types = [];
    foreach ((array) glob($dir . '/*.yml') as $file) {
      $doc = Yaml::parseFile((string) $file);
      if (is_array($doc)) {
        $types = array_merge($types, array_keys($doc));
      }
    }

    return array_map('strval', $types);
  }

}
