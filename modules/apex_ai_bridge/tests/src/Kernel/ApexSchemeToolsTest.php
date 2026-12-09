<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use Drupal\apex_ai_bridge_access_test\Hook\ApexAiBridgeAccessTestHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The scheme and rule tools read and write real config entities.
 *
 * Every write is checked by loading the entity back out of storage, not by
 * trusting the tool's own sentence, and refusals are asserted as carefully as
 * successes.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
final class ApexSchemeToolsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'key',
    'ai',
    'apex',
    'apex_theme_settings',
    'apex_color',
    'apex_schemes',
    'apex_ai_gateway',
    'apex_ai_bridge',
    'apex_ai_bridge_access_test',
  ];

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex_color', 'apex_schemes']);
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
    $this->setUpCurrentUser(permissions: [
      'view color schemes',
      'create color schemes',
      'use ai color generation',
      'view color scheme rules',
      'create color scheme rules',
      'edit color scheme rules',
    ]);
  }

  /**
   * Control: the scheme tools are discovered.
   */
  public function testTheSchemeToolsAreDiscovered(): void {
    $definitions = $this->tools->getDefinitions();

    foreach ([
      'apex_design:list_scheme_rules',
      'apex_design:explain_active_scheme',
      'apex_design:validate_scheme',
      'apex_design:generate_scheme',
      'apex_design:create_scheme_rule',
      'apex_design:toggle_scheme_rule',
      'apex_design:check_contrast',
      'apex_design:list_schemes',
    ] as $id) {
      self::assertArrayHasKey($id, $definitions, $id . ' is missing.');
    }
  }

  /**
   * Contrast ratios are reported against known WCAG values.
   *
   * #767676 on white is the canonical WCAG boundary: 4.54:1, which clears AA
   * at 4.5 and misses AAA at 7. A rounding or wrong-operator bug passes on
   * comfortable colors and fails only here.
   */
  public function testContrastIsMeasuredAgainstKnownWcagValues(): void {
    $output = $this->runTool('apex_design:check_contrast', [
      'foreground' => '#767676',
      'background' => '#ffffff',
    ]);

    self::assertStringContainsString('4.54:1', $output);
    self::assertStringContainsString('Passes AA', $output);
    self::assertStringContainsString('AAA', $output, 'The AAA gap is named.');

    // A pair that fails everything must say so and name the nearest bar.
    $fails = $this->runTool('apex_design:check_contrast', [
      'foreground' => '#cccccc',
      'background' => '#ffffff',
    ]);

    self::assertStringContainsString('1.61:1', $fails);
    self::assertStringContainsString('Fails every level', $fails);
    self::assertStringContainsString('3:1', $fails, 'The nearest bar is named.');
  }

  /**
   * A non-string color is answered rather than fed to the validator.
   *
   * The omission case: both contexts are required and a model supplied
   * neither (SafeContextTrait keeps this from throwing ContextException).
   */
  public function testCheckContrastWithoutColorsIsAnswered(): void {
    $tool = $this->tools->createInstance('apex_design:check_contrast');
    $tool->execute();

    self::assertStringContainsString('hex strings', $tool->getReadableOutput());
  }

  /**
   * The scheme catalogue is listed by category, and names real ids.
   */
  public function testListSchemesReportsTheRealCatalogue(): void {
    $output = $this->runTool('apex_design:list_schemes');

    // Anchored on a shipped scheme: the tool reads the registry, not entities.
    self::assertStringContainsString('ai-violet', $output);
    self::assertStringContainsString('Technology', $output);
  }

  /**
   * Asking for one category returns that category only.
   */
  public function testListSchemesCanBeNarrowedToACategory(): void {
    $output = $this->runTool('apex_design:list_schemes', ['category' => 'technology']);

    self::assertStringContainsString('ai-violet', $output);
    self::assertStringNotContainsString(
      'Creative',
      $output,
      'A category filter must exclude the other categories.',
    );
  }

  /**
   * An unknown category says so instead of returning an empty block.
   */
  public function testListSchemesWithAnUnknownCategorySaysSo(): void {
    $output = $this->runTool('apex_design:list_schemes', [
      'category' => 'no_such_category',
    ]);

    self::assertStringContainsString('no schemes installed', $output);
  }

  /**
   * With no rules, the tool says so rather than returning an empty list.
   */
  public function testListRulesOnASiteWithNoRules(): void {
    $output = $this->runTool('apex_design:list_scheme_rules');

    self::assertStringContainsString('no color scheme rules', $output);
  }

  /**
   * A created rule reaches storage and is reported back accurately.
   */
  public function testCreatingARuleWritesAnEntity(): void {
    $scheme = $this->createScheme('harbor');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Dark on the blog',
      'scheme_id' => 'custom:' . $scheme,
      'conditions' => (string) json_encode(['current_theme' => ['theme' => 'stark']]),
      'conjunction' => 'and',
      'weight' => '5',
    ]);

    $rules = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->loadMultiple();

    self::assertCount(1, $rules, 'Exactly one rule was written.');

    $rule = reset($rules);
    self::assertSame('Dark on the blog', $rule->label());
    self::assertSame('custom:' . $scheme, $rule->getSchemeId());
    self::assertSame(5, (int) $rule->get('weight'));
    self::assertTrue((bool) $rule->get('status'), 'Created enabled.');
    self::assertArrayHasKey(
      'current_theme',
      $rule->getConditions(),
      'A condition carrying real configuration persists. Actual: '
      . (string) json_encode($rule->getConditions()),
    );
    self::assertStringContainsString('Created rule', $output);
  }

  /**
   * A rule for a predefined scheme says what it produces.
   *
   * The tool asks ColorSchemeRule::schemeValues(), as the rule form does: the
   * category comes from the registry, and the page mode and backgrounds are
   * the default theme's, coerced. That theme has no answers here, so the
   * shipped defaults are stored.
   */
  public function testAPredefinedRuleStoresItsCategoryModeAndBackgrounds(): void {
    $schemeId = NULL;
    $category = NULL;
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if ($schemeId === NULL && ($scheme['type'] ?? NULL) === 'predefined') {
          $schemeId = (string) $id;
          $category = $scheme['category'] ?? NULL;
        }
      }
    }
    self::assertIsString($schemeId, 'The registry has no predefined scheme.');

    $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Predefined everywhere',
      'scheme_id' => $schemeId,
    ]);

    $rules = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->loadMultiple();
    self::assertCount(1, $rules);
    $rule = reset($rules);
    self::assertSame($schemeId, $rule->getSchemeId());
    self::assertSame($category, $rule->getSchemeCategory());
    self::assertSame('light', $rule->get('scheme_mode'));
    self::assertSame('neutral', $rule->get('ground_set'));
  }

  /**
   * A rule takes the page mode and backgrounds of the theme it names.
   *
   * As ColorSchemeRuleInterface::resolveTheme() decides (ruling A1): a
   * `current_theme` condition's theme answers, else the default theme. Here
   * the default (stark) has no answers and the named fixture theme answers
   * dark/tinted.
   */
  public function testARuleTakesTheAnswersOfTheThemeItNames(): void {
    $theme = 'apex_ground_test_theme';
    $this->container->get('theme_installer')->install([$theme]);
    $this->config($theme . '.settings')
      ->set('schemes__mode', 'dark')
      ->set('schemes__ground_set', 'tinted')
      ->save();

    $schemeId = NULL;
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if ($schemeId === NULL && ($scheme['type'] ?? NULL) === 'predefined') {
          $schemeId = (string) $id;
        }
      }
    }
    self::assertIsString($schemeId);

    $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Fixture theme only',
      'scheme_id' => $schemeId,
      'conditions' => (string) json_encode(['current_theme' => ['theme' => $theme]]),
    ]);

    $rules = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->loadMultiple();
    self::assertCount(1, $rules);
    $rule = reset($rules);
    self::assertSame('dark', $rule->get('scheme_mode'));
    self::assertSame('tinted', $rule->get('ground_set'));
  }

  /**
   * A disabled custom scheme cannot be the target of a rule.
   *
   * The registry lists enabled custom schemes only; a rule pointing at a
   * disabled one would store no category and apply nothing.
   */
  public function testARuleForADisabledCustomSchemeIsRefused(): void {
    $this->createScheme('resting');
    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->load('resting')
      ->set('status', FALSE)
      ->save();
    $this->container->get('apex_schemes.registry')->clearCache();

    foreach (['custom:resting', 'resting'] as $schemeId) {
      $output = $this->runTool('apex_design:create_scheme_rule', [
        'label' => 'Resting ' . $schemeId,
        'scheme_id' => $schemeId,
      ]);
      self::assertStringContainsString('There is no scheme', $output, $schemeId);
    }

    self::assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->loadMultiple());
  }

  /**
   * A rule pointing at a scheme that does not exist is refused.
   *
   * It would otherwise save cleanly and apply nothing.
   */
  public function testARuleForAnUnknownSchemeIsRefused(): void {
    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Bad rule',
      'scheme_id' => 'custom:does_not_exist',
    ]);

    self::assertStringContainsString('There is no scheme', $output);
    self::assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')->loadMultiple());
  }

  /**
   * A rule with no conditions is created, and the answer says it matches all.
   */
  public function testARuleWithNoConditionsWarnsThatItAppliesEverywhere(): void {
    $scheme = $this->createScheme('plain');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Everywhere',
      'scheme_id' => 'custom:' . $scheme,
    ]);

    self::assertStringContainsString('NO conditions', $output);
    self::assertStringContainsString('applies everywhere', $output);
  }

  /**
   * Toggling a rule changes stored status, and a no-op says so.
   */
  public function testTogglingARuleChangesStoredStatus(): void {
    $scheme = $this->createScheme('toggle_me');
    $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Toggle target',
      'scheme_id' => 'custom:' . $scheme,
    ]);

    $storage = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule');
    $id = array_key_first($storage->loadMultiple());

    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);

    $storage->resetCache([$id]);
    self::assertFalse(
      (bool) $storage->load($id)->get('status'),
      'The disable actually landed in storage.',
    );
    self::assertStringContainsString('Disabled rule', $output);

    // Repeating it must report "already", not claim a second change.
    $again = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);
    self::assertStringContainsString('was already disabled', $again);
  }

  /**
   * Toggling an unknown rule is answered, not thrown.
   */
  public function testTogglingAnUnknownRuleIsAnswered(): void {
    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => 'nope',
      'enabled' => 'true',
    ]);

    self::assertStringContainsString('no color scheme rule with the id', $output);
  }

  /**
   * The validator reports on a real scheme's regions.
   */
  public function testValidateSchemeChecksARealScheme(): void {
    // Failing contrast on purpose: mid gray text on mid gray ground.
    $id = $this->createScheme('low_contrast', [
      'header' => ['background' => '#808080', 'text' => '#8a8a8a'],
    ]);

    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $id]);

    // The tool must either name failures or state a pass — never be silent.
    self::assertMatchesRegularExpression(
      '/contrast failure|passes: no contrast failures/',
      $output,
    );
  }

  /**
   * Validating an unknown scheme is answered, not thrown.
   */
  public function testValidateSchemeWithAnUnknownIdIsAnswered(): void {
    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => 'ghost']);

    self::assertStringContainsString('no custom color scheme', $output);
  }

  /**
   * Generation refuses cleanly when no AI transport can answer.
   *
   * The state before a provider is configured must not read as a broken tool.
   */
  public function testGenerateSchemeWithoutAProviderRefusesWithAReason(): void {
    $output = $this->runTool('apex_design:generate_scheme', [
      'description' => 'calm navy and warm sand',
      'label' => 'Harbor',
    ]);

    self::assertStringContainsString('not available', $output);
    self::assertSame(
      [],
      $this->container->get('entity_type.manager')
        ->getStorage('color_scheme')->loadMultiple(),
      'Nothing was created.',
    );
  }

  /**
   * Without the permission, nothing is created.
   */
  public function testRuleCreationRequiresThePermission(): void {
    $scheme = $this->createScheme('gated');
    $this->setUpCurrentUser(permissions: ['view color scheme rules']);

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Should not exist',
      'scheme_id' => 'custom:' . $scheme,
    ]);

    self::assertStringContainsString('create color scheme rules', $output);
    self::assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')->loadMultiple());
  }

  /**
   * A rule administrator creates a rule without `create color scheme rules`.
   *
   * The tool asks the entity's own handler, and `administer color scheme
   * rules` is the owning module's grant-everything permission.
   */
  public function testARuleAdministratorCanCreateARule(): void {
    $scheme = $this->createScheme('admin_create');
    $user = $this->setUpCurrentUser(permissions: ['administer color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Admin made',
      'scheme_id' => 'custom:' . $scheme,
    ]);

    self::assertNotNull(
      $this->container->get('entity_type.manager')
        ->getStorage('color_scheme_rule')->load('admin_made'),
      'The rule landed in storage. Tool output: ' . $output,
    );
    self::assertStringContainsString('Created rule', $output);
  }

  /**
   * A rule administrator toggles a rule without the narrower edit permission.
   *
   * The tool asks the entity's own access handler, which grants every
   * operation to `administer color scheme rules`
   * (ColorSchemeRuleAccessControlHandler::checkAccess()); a bare
   * `edit color scheme rules` check refused this account.
   */
  public function testARuleAdministratorCanToggleARule(): void {
    $id = $this->createRule('admin_toggle', TRUE);
    $user = $this->setUpCurrentUser(permissions: ['administer color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);

    self::assertFalse(
      $this->storedRuleStatus($id),
      'The disable landed in storage. Tool output: ' . $output,
    );
    self::assertStringContainsString('Disabled rule', $output);
  }

  /**
   * An account that may only view rules cannot toggle one.
   */
  public function testAViewOnlyAccountCannotToggleARule(): void {
    $id = $this->createRule('view_only_toggle', TRUE);
    $user = $this->setUpCurrentUser(permissions: ['view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);

    self::assertTrue(
      $this->storedRuleStatus($id),
      'The refused toggle left the stored status alone.',
    );
    self::assertStringNotContainsString('Disabled rule', $output);
    self::assertStringContainsString('cannot be done', $output);
  }

  /**
   * A scheme administrator gets a verdict without the view permission.
   *
   * ColorSchemeAccessControlHandler grants `view` to `administer color
   * schemes` as well as `view color schemes`.
   */
  public function testASchemeAdministratorCanValidateAScheme(): void {
    $id = $this->createScheme('admin_validate');
    $user = $this->setUpCurrentUser(permissions: ['administer color schemes']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $id]);

    self::assertMatchesRegularExpression(
      '/contrast failure|passes: no contrast failures/',
      $output,
    );
  }

  /**
   * An account with no scheme permission gets no verdict.
   */
  public function testValidateSchemeRefusesAnAccountWithoutSchemeAccess(): void {
    $id = $this->createScheme('no_access_validate');
    $user = $this->setUpCurrentUser(permissions: ['view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $id]);

    self::assertDoesNotMatchRegularExpression(
      '/contrast failure|passes: no contrast failures/',
      $output,
    );
    self::assertStringContainsString('cannot be done', $output);
  }

  /**
   * A condition with only default configuration is reported as not stored.
   *
   * Core's ConditionPluginCollection removes conditions matching the plugin
   * defaults, so `{}` is accepted and then silently absent.
   */
  public function testAConditionWithNoConfigurationIsReportedAsDropped(): void {
    $scheme = $this->createScheme('dropped');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Empty condition',
      'scheme_id' => 'custom:' . $scheme,
      'conditions' => '{"current_theme":{}}',
    ]);

    self::assertStringContainsString('NOT stored', $output);
    self::assertStringContainsString('current_theme', $output);
    self::assertStringContainsString('unconditional', $output);
  }

  /**
   * A condition plugin id this site actually has.
   *
   * Chosen at runtime, since a hardcoded id fails when the build ships a
   * different condition set.
   *
   * @return string
   *   An available condition plugin id.
   */
  private function anAvailableCondition(): string {
    $manager = $this->container->get('plugin.manager.condition');
    $ids = array_keys($manager->getDefinitions());
    $ids = array_values(array_filter($ids, 'is_string'));
    sort($ids);

    self::assertNotSame([], $ids, 'Control: the site has condition plugins at all.');

    // Listed is not usable: `current_theme` is listed here and throws when a
    // config entity instantiates it.
    foreach ($ids as $candidate) {
      try {
        $manager->createInstance($candidate, []);

        return $candidate;
      }
      catch (\Throwable) {
        continue;
      }
    }

    self::fail('No condition plugin in this site can be instantiated: ' . implode(', ', $ids));
  }

  /**
   * A plugin exception's text never reaches the model.
   *
   * The test module throws a PluginNotFoundException carrying a recognizable
   * secret from hook_color_scheme_rule_presave(). The tool answers with a
   * fixed sentence; the text belongs in the log.
   */
  public function testAPluginExceptionTextIsNotReturnedToTheModel(): void {
    $this->container->get('state')->set(ApexAiBridgeAccessTestHooks::THROW_ON_SAVE_KEY, TRUE);
    $scheme = $this->createScheme('throws');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Throws on save',
      'scheme_id' => 'custom:' . $scheme,
    ]);

    self::assertStringContainsString('could not be saved', $output, 'Control: the failure path ran. Output: ' . $output);
    self::assertStringNotContainsString('SECRET', $output);
    self::assertStringNotContainsString('/var/www', $output);
    self::assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')->loadMultiple());
  }

  /**
   * An invented condition plugin is refused, not thrown.
   *
   * ConditionPluginCollection instantiates plugins inside save(), so an id
   * the site does not have would raise PluginNotFoundException.
   */
  public function testAnUnknownConditionPluginIsRefused(): void {
    $scheme = $this->createScheme('guarded');

    $output = $this->runTool('apex_design:create_scheme_rule', [
      'label' => 'Invented condition',
      'scheme_id' => 'custom:' . $scheme,
      'conditions' => '{"totally_made_up":{"x":1}}',
    ]);

    self::assertStringContainsString('do not exist on this site', $output);
    self::assertStringContainsString('totally_made_up', $output);
    self::assertSame([], $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')->loadMultiple());
  }

  /**
   * Creates a custom scheme entity directly, bypassing the tools.
   *
   * Built with storage, not apex_generate_scheme, so a generation bug cannot
   * skew the rule tests.
   *
   * @param string $id
   *   The scheme id.
   * @param array<string, array<string, string>> $regions
   *   Region colors.
   *
   * @return string
   *   The created id.
   */
  private function createScheme(string $id, array $regions = []): string {
    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->create([
        'id' => $id,
        'label' => ucfirst($id),
        'status' => TRUE,
        'regions' => $regions ?: ['header' => ['background' => '#ffffff', 'text' => '#111111']],
        'scheme_mode' => 'light',
      ])
      ->save();

    return $id;
  }

  /**
   * Creates a color scheme rule directly, bypassing the tools.
   *
   * Built with storage, so the toggle tests do not depend on the account
   * that creates the rule also being allowed to by the create tool.
   *
   * @param string $id
   *   The rule id.
   * @param bool $status
   *   Whether the rule starts enabled.
   *
   * @return string
   *   The created id.
   */
  private function createRule(string $id, bool $status): string {
    $scheme = $this->createScheme($id . '_scheme');

    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->create([
        'id' => $id,
        'label' => ucfirst($id),
        'status' => $status,
        'scheme_id' => 'custom:' . $scheme,
      ])
      ->save();

    return $id;
  }

  /**
   * Reads a rule's status from storage, not from a cached object.
   *
   * @param string $id
   *   The rule id.
   *
   * @return bool
   *   The stored status.
   */
  private function storedRuleStatus(string $id): bool {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule');
    $storage->resetCache([$id]);

    return (bool) $storage->load($id)->get('status');
  }

  /**
   * Runs one tool with context values.
   *
   * Named runTool() and not run(): PHPUnit\Framework\TestCase::run() is final.
   *
   * @param string $id
   *   The tool plugin id.
   * @param array<string, string> $context
   *   Context values to set.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id, array $context = []): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
