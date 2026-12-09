<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use Drupal\apex_ai_bridge_access_test\Hook\ApexAiBridgeAccessTestHooks;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\AiColorServiceStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The entity-gated tools obey site access hooks, anonymous and bad input.
 *
 * ApexSchemeToolsTest proves the permission half (an administer permission
 * opens, a view permission does not). This proves the half a bare
 * permission check could never satisfy: a hook_ENTITY_TYPE_access() forbid
 * refuses even an administrator, through the real tool and the real handler.
 * It also pins the anonymous account and malformed ids.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_bridge')]
#[RunTestsInSeparateProcesses]
final class EntityAccessGateTest extends KernelTestBase {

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
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // Replaces the provider call, not the tool: GenerateScheme then reaches
    // a real save when its gate is open, and a refusal shows as zero calls.
    $container->register('apex_schemes.ai_color_service', AiColorServiceStub::class);
    $container->setAlias(AiColorServiceInterface::class, 'apex_schemes.ai_color_service');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['apex_color', 'apex_schemes']);
    // Take uid 1 so no account below is the super user.
    $this->setUpCurrentUser();
  }

  /**
   * A hook forbid refuses a rule administrator; without it, the toggle lands.
   */
  public function testAHookForbidRefusesARuleAdministratorsToggle(): void {
    $id = $this->createRule('hook_toggle');
    $user = $this->setUpCurrentUser(permissions: ['administer color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $this->forbid(['update']);
    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);

    self::assertTrue($this->storedRuleStatus($id), 'The forbidden toggle left the rule enabled.');
    self::assertStringContainsString('update this color scheme rule', $output);
    self::assertStringContainsString('Locked by site policy.', $output);
    self::assertStringNotContainsString('Hook_toggle', $output, 'The refusal does not name the rule.');

    // Control: the same account, the hook neutral, succeeds.
    $this->forbid([]);
    $output = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $id,
      'enabled' => 'false',
    ]);
    self::assertFalse($this->storedRuleStatus($id), 'Control: the toggle lands. Output: ' . $output);
  }

  /**
   * A hook forbidding view refuses a scheme administrator's validation.
   */
  public function testAHookForbidRefusesASchemeAdministratorsValidation(): void {
    $id = $this->createScheme('hook_validate');
    $user = $this->setUpCurrentUser(permissions: ['administer color schemes']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');

    $this->forbid(['view']);
    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $id]);
    self::assertDoesNotMatchRegularExpression('/contrast failure|passes: no contrast failures/', $output);
    self::assertStringContainsString('Locked by site policy.', $output);

    $this->forbid([]);
    $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $id]);
    self::assertMatchesRegularExpression('/contrast failure|passes: no contrast failures/', $output, 'Control.');
  }

  /**
   * The anonymous account is refused by both entity-gated tools.
   */
  public function testTheAnonymousAccountIsRefused(): void {
    $rule = $this->createRule('anon_toggle');
    $scheme = $this->createScheme('anon_validate');
    $this->setCurrentUser($this->container->get('entity_type.manager')->getStorage('user')->load(0));
    self::assertSame(0, (int) $this->container->get('current_user')->id());

    $toggle = $this->runTool('apex_design:toggle_scheme_rule', [
      'rule_id' => $rule,
      'enabled' => 'false',
    ]);
    self::assertTrue($this->storedRuleStatus($rule), 'Anonymous changed nothing.');
    self::assertStringContainsString('cannot be done', $toggle);

    $validate = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $scheme]);
    self::assertStringContainsString('cannot be done', $validate);
    self::assertDoesNotMatchRegularExpression('/contrast failure|passes: no contrast failures/', $validate);
  }

  /**
   * Malformed ids are answered, never thrown, and change nothing.
   */
  public function testMalformedIdsAreAnswered(): void {
    $rule = $this->createRule('malformed');
    $this->setUpCurrentUser(permissions: ['administer color scheme rules', 'administer color schemes']);

    foreach (['', '   ', "\n"] as $blank) {
      $output = $this->runTool('apex_design:toggle_scheme_rule', ['rule_id' => $blank, 'enabled' => 'false']);
      self::assertStringContainsString('A rule id is required', $output, var_export($blank, TRUE));
      $output = $this->runTool('apex_design:validate_scheme', ['scheme_id' => $blank]);
      self::assertStringNotContainsString('passes', $output, var_export($blank, TRUE));
    }

    foreach (['../malformed', 'malformed; DROP TABLE config', str_repeat('x', 300)] as $bad) {
      $output = $this->runTool('apex_design:toggle_scheme_rule', ['rule_id' => $bad, 'enabled' => 'false']);
      self::assertStringContainsString('no color scheme rule with the id', $output, $bad);
    }

    // Surrounding whitespace is trimmed, so a padded real id still resolves.
    $output = $this->runTool('apex_design:toggle_scheme_rule', ['rule_id' => '  ' . $rule . ' ', 'enabled' => 'off']);
    self::assertFalse($this->storedRuleStatus($rule), 'A padded id resolved. Output: ' . $output);
  }

  /**
   * A create-access hook forbid refuses a rule administrator's new rule.
   *
   * `refusedCreateAccess()` asks the handler, so a site's
   * hook_ENTITY_TYPE_create_access() applies; the control proves the same
   * account creates the rule when the hook is neutral.
   */
  public function testAHookForbidRefusesARuleAdministratorsRuleCreation(): void {
    $scheme = $this->createScheme('hook_rule_target');
    $user = $this->setUpCurrentUser(permissions: ['administer color scheme rules']);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');
    $context = ['label' => 'Hook created', 'scheme_id' => 'custom:' . $scheme];

    $this->forbid(['create']);
    $output = $this->runTool('apex_design:create_scheme_rule', $context);

    self::assertSame([], $this->storedRuleIds(), 'The forbidden create stored nothing.');
    self::assertStringContainsString('create a color scheme rule', $output);
    self::assertStringContainsString('Locked by site policy.', $output);

    // Control: the same account, the hook neutral, creates the rule.
    $this->forbid([]);
    $output = $this->runTool('apex_design:create_scheme_rule', $context);
    self::assertSame(['hook_created'], $this->storedRuleIds(), 'Control: the rule was created. Output: ' . $output);
  }

  /**
   * A create-access hook forbid stops generation before any AI call.
   *
   * Both gates run first: a forbidden create must not spend the AI budget.
   */
  public function testAHookForbidRefusesSchemeGenerationBeforeTheAiCall(): void {
    $aiColor = $this->container->get('apex_schemes.ai_color_service');
    $user = $this->setUpCurrentUser(permissions: [
      'administer color schemes',
      'use ai color generation',
    ]);
    self::assertNotSame(1, (int) $user->id(), 'uid 1 bypasses every check.');
    $context = ['description' => 'Calm navy and sand', 'label' => 'Hook Generated'];

    $this->forbid(['create']);
    $output = $this->runTool('apex_design:generate_scheme', $context);

    self::assertSame([], $aiColor->calls, 'The AI budget must not be spent.');
    self::assertSame([], $this->storedSchemeIds(), 'No scheme was saved.');
    self::assertStringContainsString('create a color scheme', $output);
    self::assertStringContainsString('Locked by site policy.', $output);

    // Control: the same account, the hook neutral, generates the scheme.
    $this->forbid([]);
    $output = $this->runTool('apex_design:generate_scheme', $context);
    self::assertCount(1, $aiColor->calls, 'Control: the provider was called. Output: ' . $output);
    self::assertSame(['hook_generated'], $this->storedSchemeIds());
  }

  /**
   * Sets the operations the test hook forbids, and drops cached answers.
   *
   * @param list<string> $operations
   *   The operations to forbid.
   */
  private function forbid(array $operations): void {
    $this->container->get('state')->set(ApexAiBridgeAccessTestHooks::FORBID_KEY, $operations);
    $etm = $this->container->get('entity_type.manager');
    $etm->getAccessControlHandler('color_scheme_rule')->resetCache();
    $etm->getAccessControlHandler('color_scheme')->resetCache();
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
   *   The rule id.
   *
   * @return string
   *   The created id.
   */
  private function createRule(string $id): string {
    $scheme = $this->createScheme($id . '_scheme');

    $this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')
      ->create([
        'id' => $id,
        'label' => ucfirst($id),
        'status' => TRUE,
        'scheme_id' => 'custom:' . $scheme,
      ])
      ->save();

    return $id;
  }

  /**
   * The ids of every stored color scheme rule.
   *
   * @return list<string>
   *   The ids.
   */
  private function storedRuleIds(): array {
    return array_map('strval', array_keys($this->container->get('entity_type.manager')
      ->getStorage('color_scheme_rule')->loadMultiple()));
  }

  /**
   * The ids of every stored color scheme.
   *
   * @return list<string>
   *   The ids.
   */
  private function storedSchemeIds(): array {
    return array_map('strval', array_keys($this->container->get('entity_type.manager')
      ->getStorage('color_scheme')->loadMultiple()));
  }

  /**
   * Reads a rule's status from storage.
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
   * @param string $id
   *   The tool plugin id.
   * @param array<string, string> $context
   *   Context values to set.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id, array $context = []): string {
    $tool = $this->container->get('plugin.manager.ai.function_calls')->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return (string) $tool->getReadableOutput();
  }

}
