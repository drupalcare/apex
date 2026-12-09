<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use Drupal\apex_ai_bridge_access_test\Hook\ApexAiBridgeAccessTestHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The rule lists show only the rules the account may view, and count the rest.
 *
 * `ListSchemeRules` and `ExplainActiveScheme` ask entity access for each rule.
 * A rule the account may not view is left out of the answer by name, label,
 * scheme and conditions, and the answer says how many were left out, so a
 * model does not report "no rules" about a site that has some.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class SchemeRuleViewFilterTest extends KernelTestBase {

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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex_color', 'apex_schemes']);
    // Take uid 1 so no account below is the super user.
    $this->setUpCurrentUser();
    $scheme = $this->createScheme('filter_target');
    foreach (['alpha', 'bravo', 'charlie'] as $id) {
      $this->createRule($id, $scheme);
    }
  }

  /**
   * One hidden rule is left out by id and label, and counted.
   */
  public function testListOmitsAHiddenRuleAndCountsIt(): void {
    $user = $this->setUpCurrentUser(permissions: ['view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    // Control: nothing hidden lists all three and says nothing about hiding.
    $output = $this->runTool('apex_design:list_scheme_rules');
    self::assertStringContainsString('3 color scheme rule(s)', $output);
    foreach (['alpha', 'bravo', 'charlie'] as $id) {
      self::assertStringContainsString('(' . $id . ')', $output, 'Control: ' . $id . ' is listed.');
    }
    self::assertStringNotContainsString('hidden', $output);

    $this->forbidIds(['bravo']);
    $output = $this->runTool('apex_design:list_scheme_rules');

    self::assertStringContainsString('2 color scheme rule(s)', $output);
    self::assertStringContainsString('(alpha)', $output);
    self::assertStringContainsString('(charlie)', $output);
    self::assertStringNotContainsString('bravo', strtolower($output), 'The hidden rule is not named, by id or label.');
    self::assertStringContainsString('1 color scheme rule is hidden because you are not allowed to view it.', $output);
  }

  /**
   * When every rule is hidden the answer is the count, never "no rules".
   */
  public function testListWithEveryRuleHiddenSaysHowManyNotThatThereAreNone(): void {
    $user = $this->setUpCurrentUser(permissions: ['view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $this->forbidIds(['alpha', 'bravo', 'charlie']);
    $output = $this->runTool('apex_design:list_scheme_rules');

    self::assertStringContainsString('3 color scheme rules are hidden because you are not allowed to view them.', $output);
    self::assertStringNotContainsString('There are no color scheme rules', $output);
    foreach (['alpha', 'bravo', 'charlie'] as $id) {
      self::assertStringNotContainsString($id, strtolower($output));
    }
  }

  /**
   * A site with no rules still says so (the empty answer is unchanged).
   */
  public function testListOnASiteWithNoRulesStillSaysSo(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('color_scheme_rule');
    $storage->delete($storage->loadMultiple());
    $user = $this->setUpCurrentUser(permissions: ['view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:list_scheme_rules');

    self::assertStringContainsString('There are no color scheme rules on this site', $output);
    self::assertStringNotContainsString('hidden', $output);
  }

  /**
   * Explain omits a hidden overriding rule and counts it.
   */
  public function testExplainOmitsAHiddenRuleAndCountsIt(): void {
    $user = $this->setUpCurrentUser(permissions: ['view color schemes', 'view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    // Control: all three are named.
    $output = $this->runTool('apex_design:explain_active_scheme');
    self::assertStringContainsString('3 enabled rule(s)', $output);
    self::assertStringContainsString('Bravo', $output, 'Control: bravo is named.');
    self::assertStringNotContainsString('hidden', $output);

    $this->forbidIds(['bravo']);
    $output = $this->runTool('apex_design:explain_active_scheme');

    self::assertStringContainsString('2 enabled rule(s)', $output);
    self::assertStringContainsString('Alpha', $output);
    self::assertStringContainsString('Charlie', $output);
    self::assertStringNotContainsString('Bravo', $output, 'The hidden rule is not named.');
    self::assertStringContainsString('1 color scheme rule you cannot view may affect this result.', $output);
    self::assertStringNotContainsString('enabled and can override', $output, 'The note does not assert the hidden rules are enabled.');
  }

  /**
   * An account that sees no rule is not told that no rule overrides.
   *
   * `view color schemes` alone opens the tool but not the rules: the three
   * enabled rules are counted, and the "no enabled rule overrides" sentence,
   * which would be false, is absent.
   */
  public function testExplainForAnAccountThatCannotViewRulesCountsThemAll(): void {
    $user = $this->setUpCurrentUser(permissions: ['view color schemes']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $output = $this->runTool('apex_design:explain_active_scheme');

    self::assertStringContainsString('3 color scheme rules you cannot view may affect this result.', $output);
    self::assertStringNotContainsString('No enabled rule overrides', $output);
    self::assertStringNotContainsString('CAUTION', $output);
    foreach (['Alpha', 'Bravo', 'Charlie'] as $label) {
      self::assertStringNotContainsString($label, $output);
    }
  }

  /**
   * A hidden rule that is disabled is not counted in Explain.
   *
   * The negotiator only returns enabled rules, so a disabled rule cannot
   * affect the result and must not appear in the count.
   */
  public function testExplainDoesNotCountAHiddenDisabledRule(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('color_scheme_rule');
    $storage->create([
      'id' => 'delta',
      'label' => 'Delta',
      'status' => FALSE,
      'scheme_id' => 'custom:filter_target',
    ])->save();
    $user = $this->setUpCurrentUser(permissions: ['view color schemes', 'view color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');
    $this->forbidIds(['delta']);

    $output = $this->runTool('apex_design:explain_active_scheme');

    self::assertStringContainsString('3 enabled rule(s)', $output, 'Control: the enabled rules are listed.');
    self::assertStringNotContainsString('cannot view', $output, 'The disabled hidden rule is not counted.');
    self::assertStringNotContainsString('Delta', $output);
  }

  /**
   * Explain on a site with no enabled rule keeps its original answer.
   */
  public function testExplainWithNoEnabledRuleKeepsItsAnswer(): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('color_scheme_rule');
    $storage->delete($storage->loadMultiple());
    $this->setUpCurrentUser(permissions: ['view color schemes']);

    $output = $this->runTool('apex_design:explain_active_scheme');

    self::assertStringContainsString('No enabled rule overrides the theme setting', $output);
    self::assertStringNotContainsString('hidden', $output);
  }

  /**
   * Marks entity ids the test hook forbids every operation on.
   *
   * @param list<string> $ids
   *   The entity ids.
   */
  private function forbidIds(array $ids): void {
    $this->container->get('state')->set(ApexAiBridgeAccessTestHooks::FORBID_IDS_KEY, $ids);
    $this->container->get('entity_type.manager')
      ->getAccessControlHandler('color_scheme_rule')->resetCache();
  }

  /**
   * Creates a custom color scheme with storage.
   *
   * @param string $id
   *   The scheme id.
   *
   * @return string
   *   The created id.
   */
  private function createScheme(string $id): string {
    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->create([
        'id' => $id,
        'label' => ucfirst($id),
        'status' => TRUE,
        'regions' => [
          'header' => ['background' => '#ffffff', 'text' => '#000000'],
        ],
        'scheme_mode' => 'light',
      ])
      ->save();

    return $id;
  }

  /**
   * Creates an enabled color scheme rule with storage.
   *
   * @param string $id
   *   The rule id; its label is the capitalized id.
   * @param string $scheme
   *   The custom scheme id the rule applies.
   */
  private function createRule(string $id, string $scheme): void {
    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->create([
        'id' => $id,
        'label' => ucfirst($id),
        'status' => TRUE,
        'scheme_id' => 'custom:' . $scheme,
      ])
      ->save();
  }

  /**
   * Runs one tool.
   *
   * @param string $id
   *   The tool plugin id.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id): string {
    $tool = $this->container->get('plugin.manager.ai.function_calls')->createInstance($id);
    $tool->execute();

    return (string) $tool->getReadableOutput();
  }

}
