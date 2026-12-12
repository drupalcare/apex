<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Unit;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins every tool's id to its group, which is what keeps packaging reversible.
 *
 * `FunctionCall` requires a plugin id identical to or prefixed with its group.
 * Because ids are scoped to the group, a tool can move between modules
 * without invalidating saved assistant and agent selections, but only while
 * the ids follow the rule: a tool added as `apex_ai_bridge:foo` would still
 * work and silently tie itself to this module.
 *
 * A Unit test, because it reads attributes off classes and needs no container.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
final class ToolRosterDriftTest extends UnitTestCase {

  /**
   * The directory holding this module's tool plugins.
   */
  private const PLUGIN_DIR = __DIR__ . '/../../../src/Plugin/AiFunctionCall';

  /**
   * The directory holding the tools' shared traits, the gate among them.
   */
  private const TOOL_DIR = __DIR__ . '/../../../src/Tool';

  /**
   * The group every tool in this module must declare.
   */
  private const GROUP = 'apex_design';

  /**
   * Every tool declares the module's group and an id scoped to it.
   */
  public function testEveryToolIdIsScopedToItsGroup(): void {
    $tools = $this->toolAttributes();

    self::assertNotSame([], $tools, 'Control: tool plugins were found at all.');

    foreach ($tools as $class => $attribute) {
      self::assertSame(
        self::GROUP,
        $attribute->group,
        $class . ' declares a different group.',
      );

      self::assertStringStartsWith(
        self::GROUP . ':',
        $attribute->id,
        sprintf(
          '%s has id "%s". FunctionCall requires an id identical to the group '
          . 'or prefixed with it; a module-scoped id would tie this tool to '
          . 'apex_ai_bridge and break the reversibility ADR-001 § 2 relies on.',
          $class,
          $attribute->id,
        ),
      );
    }
  }

  /**
   * Every tool names the modules it needs, so it can be filtered out cleanly.
   *
   * `FunctionCallPluginManager::getDefinitions()` unsets any definition whose
   * `module_dependencies` are not installed; a tool declaring none is offered
   * even where its service does not exist.
   */
  public function testEveryToolDeclaresItsModuleDependencies(): void {
    foreach ($this->toolAttributes() as $class => $attribute) {
      self::assertNotSame(
        [],
        $attribute->module_dependencies,
        $class . ' declares no module_dependencies, so it would be offered '
        . 'even where the service it calls is absent.',
      );
    }
  }

  /**
   * Every tool carries a description, because the description IS the prompt.
   *
   * A model chooses a tool by reading its description.
   */
  public function testEveryToolDescribesWhenToUseIt(): void {
    foreach ($this->toolAttributes() as $class => $attribute) {
      self::assertNotEmpty(
        $attribute->description,
        $class . ' has no description, so a model cannot tell when it applies.',
      );
    }
  }

  /**
   * The README names every tool this module actually registers.
   *
   * The plugin attributes own the list; the README roster is prose a reader
   * needs, so it is pinned rather than deleted.
   */
  public function testTheReadmeNamesEveryTool(): void {
    $readme = file_get_contents(__DIR__ . '/../../../README.md');
    self::assertIsString($readme, 'The README could not be read.');

    $names = [];
    foreach ($this->toolAttributes() as $attribute) {
      $names[] = $attribute->function_name;
    }

    // Control: an empty roster would make the loop below vacuously true.
    self::assertGreaterThanOrEqual(18, count($names), sprintf(
      'Only %d tool(s) were discovered. The scan is wrong, so "the README '
      . 'names them all" would pass while asserting almost nothing.',
      count($names),
    ));

    $missing = [];
    foreach ($names as $name) {
      if (!str_contains($readme, $name)) {
        $missing[] = $name;
      }
    }

    self::assertSame([], $missing, sprintf(
      "%d registered tool(s) are not named anywhere in the README:\n  %s\n\n"
      . 'The plugin attributes are the owner. Add the tool to the README '
      . 'rather than removing it from here.',
      count($missing),
      implode("\n  ", $missing),
    ));
  }

  /**
   * Every tool checks access before it does anything.
   *
   * A gate is a statement in `execute()`, not a property of the attribute, so
   * the source is scanned. Every gate goes through `PermissionGateTrait`, in
   * one of four spellings: `refusedFor()`, `refusedUnlessAnyOf()`,
   * `refusedEntityAccess()` and `refusedCreateAccess()`.
   * `testNoToolChecksAccessOutsideTheTrait()` keeps it that way.
   *
   * It cannot see that the gate names the right permission or operation, or
   * is reached before the real work; the Kernel tests (`ApexDesignToolsTest`,
   * `ApexSchemeToolsTest`) assert those behaviorally.
   */
  public function testEveryToolDeclaresAPermissionGate(): void {
    $ungated = [];

    foreach ($this->toolAttributes() as $class => $attribute) {
      $source = file_get_contents(self::PLUGIN_DIR . '/' . $class . '.php');
      self::assertIsString($source, $class . ' could not be read.');

      if (!$this->checksPermission($source)) {
        $ungated[] = $class . ' (' . $attribute->id . ')';
      }
    }

    self::assertSame([], $ungated, sprintf(
      "%d tool(s) run without checking any permission:\n  %s\n\n"
      . 'Add a gate through PermissionGateTrait: refusedEntityAccess() or '
      . 'refusedCreateAccess() for a tool that touches an entity, '
      . 'refusedFor() for a single required permission, or '
      . 'refusedUnlessAnyOf() for a read that a view permission OR '
      . 'administer themes should both open.',
      count($ungated),
      implode("\n  ", $ungated),
    ));
  }

  /**
   * The gate check can actually fail, proved against a tool with no gate.
   *
   * The control for the test above, which would pass vacuously if the
   * detector never matched anything: it must fire on source with no gate and
   * stay quiet on source that has one.
   */
  public function testTheGateDetectorDistinguishesGatedFromUngated(): void {
    // One case per spelling the trait offers.
    $gated = [
      'refusedFor' => 'if ($this->refusedFor(\'administer themes\')) { return; }',
      'refusedUnlessAnyOf' => 'if ($this->refusedUnlessAnyOf([\'view color schemes\', '
        . '\'administer themes\'])) { return; }',
      'refusedEntityAccess' => 'if ($this->refusedEntityAccess($rule, '
        . '\'update\')) { return; }',
      'refusedCreateAccess' => 'if ($this->refusedCreateAccess('
        . '$this->entityTypeManager, \'color_scheme_rule\')) { return; }',
    ];

    foreach ($gated as $spelling => $body) {
      self::assertTrue(
        $this->checksPermission('<?php ' . $body),
        sprintf('The "%s" spelling must be seen as a gate.', $spelling),
      );
    }

    // The negative half: a detector answering TRUE for everything is useless.
    self::assertFalse(
      $this->checksPermission(
        '<?php public function execute(): void { $this->setOutput(\'x\'); }',
      ),
      'A tool with no gate must be caught.',
    );

    // A docblock mentioning permissions is not a check.
    self::assertFalse(
      $this->checksPermission(
        "<?php\n/**\n * Requires the administer themes permission.\n */\n"
        . 'public function execute(): void { $this->setOutput(\'x\'); }',
      ),
      'A comment claiming a permission is not a permission check.',
    );

    // An inline check is no longer a recognized gate: it bypasses the trait,
    // and testNoToolChecksAccessOutsideTheTrait() rejects it outright.
    self::assertFalse(
      $this->checksPermission(
        '<?php if (!$this->currentUser->hasPermission(\'administer themes\')) '
        . '{ return; }',
      ),
      'An inline hasPermission() is not a gate through the trait.',
    );
  }

  /**
   * No tool checks access itself; every check goes through the trait.
   *
   * `PermissionGateTrait` is the one home of the gate. A tool calling
   * `hasPermission()` or an entity's `access()` / `createAccess()` directly
   * re-encodes a decision the trait (and, for entities, the owning module's
   * access handler) already owns, and drifts from it: that is how
   * `ToggleSchemeRule` came to refuse `administer color scheme rules`.
   *
   * Scanned: every file in the plugin directory (so `SchemeToolBase` too) and
   * every file in `src/Tool/` except the trait itself. A class method beats a
   * trait method of the same name, so a tool or base class declaring its own
   * `refusedFor()` (or any other trait method) silently replaces the gate;
   * that is refused as firmly as a direct call.
   */
  public function testNoToolChecksAccessOutsideTheTrait(): void {
    $files = $this->accessScanFiles();
    self::assertGreaterThanOrEqual(18, count($files), 'Control: the tool sources were found.');

    // Control: both widened scopes are actually in the scan.
    $names = array_map('basename', $files);
    self::assertContains('SchemeToolBase.php', $names, 'Control: the base class is scanned.');
    self::assertContains('SafeContextTrait.php', $names, 'Control: src/Tool/ is scanned.');
    self::assertNotContains('PermissionGateTrait.php', $names, 'The trait is the one place allowed to check.');

    $offenders = [];
    foreach ($files as $file) {
      $source = file_get_contents($file);
      self::assertIsString($source, $file . ' could not be read.');

      foreach ($this->directAccessChecks($source) as $call) {
        $offenders[] = basename($file) . ': ' . $call;
      }
    }

    self::assertSame([], $offenders, sprintf(
      "%d direct access check(s) in tool code:\n  %s\n\n"
      . 'Gate through PermissionGateTrait instead (refusedEntityAccess(), '
      . 'refusedCreateAccess(), refusedFor() or refusedUnlessAnyOf()), and '
      . 'never redeclare one of its methods.',
      count($offenders),
      implode("\n  ", $offenders),
    ));
  }

  /**
   * The direct-check detector fires on real calls and not on prose.
   *
   * The control for the test above, which would pass vacuously on a detector
   * that never matched. One positive per bypass the detector claims to see.
   */
  public function testTheDirectAccessDetectorFindsRealCalls(): void {
    $positives = [
      'inline hasPermission' => '<?php if (!$this->currentUser'
        . '->hasPermission(\'administer themes\')) { return; }',
      'hasPermission in another case' => '<?php if (!$this->currentUser'
        . '->HASPERMISSION(\'administer themes\')) { return; }',
      'hasPermission with spaces' => '<?php if (!$this->currentUser -> '
        . 'hasPermission (\'administer themes\')) { return; }',
      'allowedIfHasPermission' => '<?php $r = AccessResult::'
        . 'allowedIfHasPermission($account, \'administer themes\');',
      'allowedIfHasPermissions' => '<?php $r = AccessResult::'
        . 'allowedIfHasPermissions($account, [\'a\', \'b\'], \'OR\');',
      'allowedIf' => '<?php $r = AccessResult::allowedIf($ok);',
      'entity access' => '<?php if (!$rule->access(\'update\', '
        . '$this->currentUser)) { return; }',
      'nullsafe entity access' => '<?php if (!$rule?->access(\'update\')) '
        . '{ return; }',
      'create access' => '<?php $handler->createAccess(NULL, '
        . '$this->currentUser);',
      'field access' => '<?php $handler->fieldAccess(\'edit\', $definition);',
      'hasRole' => '<?php if ($this->currentUser->hasRole(\'administrator\')) '
        . '{ $ok = TRUE; }',
      'getRoles' => '<?php if (in_array(\'administrator\', '
        . '$this->currentUser->getRoles(), TRUE)) { $ok = TRUE; }',
      'uid 1 comparison' => '<?php if ($this->currentUser->id() === 1) '
        . '{ $ok = TRUE; }',
      'uid 1 comparison, reversed and cast' => '<?php if (1 == (int) '
        . '$this->currentUser->id()) { $ok = TRUE; }',
      'call_user_func' => '<?php $ok = call_user_func([$rule, \'access\'], '
        . '\'update\');',
      'call_user_func_array' => '<?php $ok = call_user_func_array([$rule, '
        . '\'access\'], [\'update\']);',
      'dynamic method name' => '<?php $m = \'access\'; $ok = $rule->$m('
        . '\'update\');',
      'refusedFor override' => '<?php final class X { protected function '
        . 'refusedFor(string $permission): bool { return FALSE; } }',
      'refusedEntityAccess override' => '<?php abstract class SchemeToolBase '
        . '{ protected function refusedEntityAccess($e, string $op): bool '
        . '{ return FALSE; } }',
      'override in another case' => '<?php class X { function '
        . 'REFUSEDCREATEACCESS($m, $t): bool { return FALSE; } }',
      'accessAllowed override' => '<?php class X { private function '
        . 'accessAllowed(mixed $result): bool { return TRUE; } }',
    ];

    foreach ($positives as $label => $source) {
      self::assertNotSame(
        [],
        $this->directAccessChecks($source),
        sprintf('The "%s" bypass must be caught.', $label),
      );
    }

    // The negative half: the trait's own spellings, in every form a tool
    // writes them, and prose about the forbidden calls.
    $negatives = [
      'comments' => "<?php\n// Never call ->access( or hasPermission( here.\n"
        . "/**\n * Uses createAccess( through the trait, not hasRole(.\n */\n"
        . '$x = 1;',
      'refusedFor' => '<?php if ($this->refusedFor(\'administer themes\')) '
        . '{ return; }',
      'refusedUnlessAnyOf' => '<?php if ($this->refusedUnlessAnyOf('
        . '[\'view color schemes\', \'administer themes\'])) { return; }',
      'refusedEntityAccess' => '<?php if ($this->refusedEntityAccess($rule, '
        . '\'update\')) { return; }',
      'refusedCreateAccess' => '<?php if ($this->refusedCreateAccess('
        . '$this->entityTypeManager, \'color_scheme_rule\')) { return; }',
      'an id that is not a uid check' => '<?php $label = $rule->label() '
        . '?? $rule->id(); $n = 10;',
    ];

    foreach ($negatives as $label => $source) {
      self::assertSame(
        [],
        $this->directAccessChecks($source),
        sprintf('"%s" is not a direct check.', $label),
      );
    }
  }

  /**
   * Whether a tool's source checks a permission, in any spelling in use.
   *
   * @param string $source
   *   The PHP source of one tool class.
   *
   * @return bool
   *   TRUE when the source performs a permission check.
   */
  private function checksPermission(string $source): bool {
    $code = $this->codeWithoutComments($source);

    return str_contains($code, 'refusedFor(')
      || str_contains($code, 'refusedUnlessAnyOf(')
      || str_contains($code, 'refusedEntityAccess(')
      || str_contains($code, 'refusedCreateAccess(');
  }

  /**
   * The direct access checks a source makes, outside the trait.
   *
   * @param string $source
   *   The PHP source of one file.
   *
   * @return list<string>
   *   The call spellings found; empty when there are none.
   */
  private function directAccessChecks(string $source): array {
    // PHP method and function names are case-insensitive and allow
    // whitespace around `->` and before `(`, so both are normalized away.
    $code = strtolower((string) preg_replace(
      '/\s+/',
      '',
      $this->codeWithoutComments($source),
    ));

    // `access(` and `createAccess(` must follow `->` or `::`: the trait's
    // own refusedEntityAccess( and refusedCreateAccess( end the same way.
    $patterns = [
      'hasPermission()' => '/haspermission\(/',
      'AccessResult::allowedIf*()' => '/allowedif/',
      'access()' => '/(->|::)access\(/',
      'createAccess()' => '/(->|::)createaccess\(/',
      'fieldAccess()' => '/fieldaccess\(/',
      'hasRole()' => '/hasrole\(/',
      'getRoles()' => '/getroles\(/',
      'uid 1 comparison' => '/->id\(\)[!=]==?[\'"]?1(?!\d)'
        . '|(?<![\w.])[\'"]?1[\'"]?[!=]==?(\(int\))?\$[\w>-]*->id\(\)/',
      'call_user_func()' => '/call_user_func/',
      'dynamic method call' => '/->(\$|\{)/',
    ];

    // A redeclared trait method replaces the gate. The names come from the
    // trait itself, so a method added there is covered without an edit here.
    $traitMethods = array_map(
      static fn (\ReflectionMethod $method): string => preg_quote(strtolower($method->getName()), '/'),
      (new \ReflectionClass(PermissionGateTrait::class))->getMethods(),
    );
    $patterns['redeclares a PermissionGateTrait method'] =
      '/function&?(' . implode('|', $traitMethods) . ')\(/';

    return array_keys(array_filter(
      $patterns,
      static fn (string $pattern): bool => preg_match($pattern, $code) === 1,
    ));
  }

  /**
   * The files that must not check access themselves.
   *
   * @return list<string>
   *   Every tool plugin source, plus `src/Tool/` without the trait.
   */
  private function accessScanFiles(): array {
    $tools = glob(self::PLUGIN_DIR . '/*.php') ?: [];
    $support = array_filter(
      glob(self::TOOL_DIR . '/*.php') ?: [],
      static fn (string $file): bool => basename($file) !== 'PermissionGateTrait.php',
    );

    return array_values(array_merge($tools, $support));
  }

  /**
   * A source with its comments removed.
   *
   * Prose about permissions must not pass as a check, or count as one;
   * php_strip_whitespace() needs a file, so the tokens are used.
   *
   * @param string $source
   *   PHP source.
   *
   * @return string
   *   The code alone.
   */
  private function codeWithoutComments(string $source): string {
    $code = '';
    foreach (token_get_all($source) as $token) {
      if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {
        continue;
      }
      $code .= is_array($token) ? $token[1] : $token;
    }

    return $code;
  }

  /**
   * Reads the FunctionCall attribute off every tool class in this module.
   *
   * @return array<string, \Drupal\ai\Attribute\FunctionCall>
   *   Short class name => the attribute instance.
   */
  private function toolAttributes(): array {
    $found = [];

    foreach (glob(self::PLUGIN_DIR . '/*.php') ?: [] as $file) {
      $shortName = basename($file, '.php');
      $class = 'Drupal\\apex_ai_bridge\\Plugin\\AiFunctionCall\\' . $shortName;

      if (!class_exists($class)) {
        continue;
      }

      $attributes = (new \ReflectionClass($class))
        ->getAttributes(FunctionCall::class);

      if ($attributes === []) {
        continue;
      }

      $found[$shortName] = $attributes[0]->newInstance();
    }

    return $found;
  }

}
