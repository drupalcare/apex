<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A read tool's gate lists the permissions its entity's `view` access accepts.
 *
 * `ExplainActiveScheme` and `ListSchemeRules` have no entity to ask when their
 * gate runs, so they name permissions (`refusedUnlessAnyOf()`). Those must be
 * the permissions the entity's access handler grants `view` to, or an account
 * the handler lets view is refused by the tool. The handler owns the list;
 * this fails when the two stop agreeing.
 *
 * Two handler shapes are read: `ColorSchemeAccessControlHandler` names the
 * administer permission inside its `'view'` arm, and
 * `ColorSchemeRuleAccessControlHandler` returns early for
 * `hasPermission('administer …')` before its `match`.
 *
 * A Unit test reading source, because it needs no container.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class ReadGateHandlerDriftTest extends UnitTestCase {

  /**
   * The tool plugin directory.
   */
  private const TOOLS = __DIR__ . '/../../../src/Plugin/AiFunctionCall/';

  /**
   * The apex_schemes source directory, which owns the handlers.
   */
  private const SCHEMES = __DIR__ . '/../../../../apex_schemes/src/';

  /**
   * Each read tool with the handler that owns its entity's `view` list.
   *
   * @return iterable<string, array{string, string}>
   *   Tool file, handler file.
   */
  public static function pairs(): iterable {
    yield 'explain_active_scheme' => ['ExplainActiveScheme.php', 'ColorSchemeAccessControlHandler.php'];
    yield 'list_scheme_rules' => ['ListSchemeRules.php', 'ColorSchemeRuleAccessControlHandler.php'];
  }

  /**
   * The tool's accepted permissions equal the handler's `view` permissions.
   *
   * @param string $toolFile
   *   The tool source file name.
   * @param string $handlerFile
   *   The handler source file name.
   */
  #[DataProvider('pairs')]
  public function testTheToolAcceptsExactlyWhatTheHandlerGrantsViewTo(string $toolFile, string $handlerFile): void {
    $handler = file_get_contents(self::SCHEMES . $handlerFile);
    $tool = file_get_contents(self::TOOLS . $toolFile);
    self::assertIsString($handler, $handlerFile . ' could not be read.');
    self::assertIsString($tool, $toolFile . ' could not be read.');

    $fromHandler = $this->handlerViewPermissions($handler);
    $fromTool = $this->toolGatePermissions($tool);

    // Control: both extractions found something, or equality is vacuous.
    self::assertGreaterThanOrEqual(2, count($fromHandler), 'The scan found fewer than two permissions in ' . $handlerFile . '.');
    self::assertNotSame([], $fromTool, 'The scan found no gate in ' . $toolFile . '.');
    self::assertSame($fromHandler, $fromTool, sprintf(
      '%s accepts [%s] but %s grants view to [%s].',
      $toolFile,
      implode(', ', $fromTool),
      $handlerFile,
      implode(', ', $fromHandler),
    ));
  }

  /**
   * The extractors see a changed list, so the test above can go red.
   */
  public function testTheExtractorsDetectADifference(): void {
    // Shape 1: the administer permission inside the view arm.
    $schemeHandler = "<?php return match (\$operation) {\n  'view' => AccessResult::allowedIfHasPermission(\$account, 'view color schemes')"
      . "->orIf(AccessResult::allowedIfHasPermission(\$account, 'administer color schemes')),\n"
      . "  'update' => AccessResult::allowedIfHasPermission(\$account, 'edit color schemes'),\n  default => X };";
    self::assertSame(
      ['administer color schemes', 'view color schemes'],
      $this->handlerViewPermissions($schemeHandler),
      'Only the view arm is read, and sorted.',
    );

    // Shape 2: an early return for the administer permission, then the arms.
    $ruleHandler = "<?php if (\$account->hasPermission('administer color scheme rules')) { return AccessResult::allowed(); }\n"
      . "return match (\$operation) {\n  'view' => AccessResult::allowedIfHasPermission(\$account, 'view color scheme rules'),\n"
      . "  'update' => AccessResult::allowedIfHasPermission(\$account, 'edit color scheme rules'),\n  default => X };";
    self::assertSame(
      ['administer color scheme rules', 'view color scheme rules'],
      $this->handlerViewPermissions($ruleHandler),
      'The early return and the view arm are read; the update arm is not.',
    );

    $tool = "<?php if (\$this->refusedUnlessAnyOf(['view color scheme rules'])) { return; }";
    self::assertSame(['view color scheme rules'], $this->toolGatePermissions($tool));
    self::assertNotSame(
      $this->handlerViewPermissions($ruleHandler),
      $this->toolGatePermissions($tool),
      'A gate missing the administer permission differs from the handler.',
    );

    self::assertSame([], $this->toolGatePermissions('<?php if ($this->refusedFor(\'x\')) { return; }'));
  }

  /**
   * The permissions that open `view`, sorted.
   *
   * Reads the `hasPermission('…')` early returns and the permissions in the
   * `'view' =>` match arm.
   *
   * @param string $source
   *   The handler source.
   *
   * @return list<string>
   *   The permission names.
   */
  private function handlerViewPermissions(string $source): array {
    $names = [];
    preg_match_all("/hasPermission\(\s*'([^']+)'/", $source, $early);
    $names = array_merge($names, $early[1]);

    if (preg_match("/'view'\s*=>(.*?)'update'\s*=>/s", $source, $arm) === 1) {
      preg_match_all("/allowedIfHasPermission\(\s*\\\$account\s*,\s*'([^']+)'/", $arm[1], $found);
      $names = array_merge($names, $found[1]);
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
  }

  /**
   * The permissions in the tool's `refusedUnlessAnyOf([...])` call, sorted.
   *
   * @param string $source
   *   The tool source.
   *
   * @return list<string>
   *   The permission names.
   */
  private function toolGatePermissions(string $source): array {
    if (preg_match('/refusedUnlessAnyOf\(\s*\[(.*?)\]/s', $source, $list) !== 1) {
      return [];
    }
    preg_match_all("/'([^']+)'/", $list[1], $found);
    $names = $found[1];
    sort($names);

    return $names;
  }

}
