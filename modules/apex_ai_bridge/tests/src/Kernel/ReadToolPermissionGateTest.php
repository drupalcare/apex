<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every read tool refuses an account with no permissions, by name.
 *
 * A read gate leaks the site's configuration when it is removed, and a passing
 * gate and a missing one look identical from the success side. So each tool is
 * run twice: as an account with nothing, which must be refused with every
 * accepted permission named, and as an account with exactly one accepted
 * permission, which must not be. The second half is the positive control, and
 * it also catches a `refusedUnlessAnyOf()` list that loses a permission.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ReadToolPermissionGateTest extends KernelTestBase {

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
    'apex_preloader',
    'apex_color',
    'apex_schemes',
    'apex_blueprint',
    'apex_ai_gateway',
    'apex_ai_bridge',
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
  }

  /**
   * The read tools, the permissions each accepts, and a valid request.
   *
   * The context is what a working call would send, so a removed gate produces
   * a real answer rather than a "missing argument" sentence.
   *
   * @return iterable<string, array{string, list<string>, array<string, string>}>
   *   Tool id, accepted permissions, context values.
   */
  public static function readTools(): iterable {
    yield 'describe_settings' => [
      'apex_design:describe_settings',
      ['administer themes'],
      ['module' => 'apex_preloader'],
    ];
    yield 'explain_active_scheme' => [
      'apex_design:explain_active_scheme',
      ['view color schemes', 'administer color schemes'],
      [],
    ];
    yield 'list_scheme_rules' => [
      'apex_design:list_scheme_rules',
      ['view color scheme rules', 'administer color scheme rules'],
      [],
    ];
    yield 'list_schemes' => [
      'apex_design:list_schemes',
      ['view color schemes', 'administer themes'],
      [],
    ];
    yield 'check_contrast' => [
      'apex_design:check_contrast',
      ['view color schemes', 'administer themes'],
      ['foreground' => '#767676', 'background' => '#ffffff'],
    ];
    yield 'describe_features' => [
      'apex_design:describe_features',
      ['view apex theme information', 'administer themes'],
      [],
    ];
    yield 'describe_page_structure' => [
      'apex_design:describe_page_structure',
      ['view apex theme information', 'administer themes'],
      [],
    ];
    yield 'describe_theme' => [
      'apex_design:describe_theme',
      ['view apex theme information', 'administer themes'],
      [],
    ];
    yield 'list_regions' => [
      'apex_design:list_regions',
      ['view apex theme information', 'administer themes'],
      [],
    ];
  }

  /**
   * An account with no permissions is refused, and told what it needs.
   *
   * @param string $id
   *   The tool plugin id.
   * @param list<string> $permissions
   *   The permissions the tool accepts.
   * @param array<string, string> $context
   *   Context values.
   */
  #[DataProvider('readTools')]
  public function testTheToolRefusesAnAccountWithNoPermissions(string $id, array $permissions, array $context): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool($id, $context);

    self::assertStringContainsString('cannot be done', $output, $id . ' answered an account with no permissions.');

    foreach ($permissions as $permission) {
      self::assertStringContainsString(
        $permission,
        $output,
        $id . ' refused without naming "' . $permission . '".',
      );
    }
  }

  /**
   * Control: each accepted permission on its own opens the tool.
   *
   * @param string $id
   *   The tool plugin id.
   * @param list<string> $permissions
   *   The permissions the tool accepts.
   * @param array<string, string> $context
   *   Context values.
   */
  #[DataProvider('readTools')]
  public function testEachAcceptedPermissionOpensTheTool(string $id, array $permissions, array $context): void {
    foreach ($permissions as $permission) {
      $this->setUpCurrentUser(permissions: [$permission]);

      $output = $this->runTool($id, $context);

      self::assertNotSame('', trim($output), $id . ' said nothing to "' . $permission . '".');
      self::assertStringNotContainsString(
        'cannot be done',
        $output,
        $id . ' refused an account holding "' . $permission . '".',
      );
    }
  }

  /**
   * Runs one tool with context values.
   *
   * @param string $id
   *   The tool plugin id.
   * @param array<string, string> $context
   *   Context values.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id, array $context): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
