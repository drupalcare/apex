<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The design-system tools answer with real data, not with placeholders.
 *
 * Each assertion checks the content of the answer against something the site
 * actually has, such as a region the theme declares.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexDesignToolsTest extends KernelTestBase {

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
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    // A view permission, not `administer themes`: these reads are available to
    // someone who does not administer the theme (a design property of the
    // `apex_developer` agent, per ApexDeveloperAgentTest).
    $this->setUpCurrentUser(permissions: ['view apex theme information']);
  }

  /**
   * The module's tools are discovered alongside drupal/ai's own.
   */
  public function testTheToolsAreDiscovered(): void {
    $definitions = $this->tools->getDefinitions();

    self::assertNotSame(
      [],
      $definitions,
      'Control: the manager discovers tools at all.',
    );
    self::assertArrayHasKey('apex_design:list_regions', $definitions);
    self::assertArrayHasKey('apex_design:describe_theme', $definitions);
  }

  /**
   * The group is registered, so the tools are filed rather than orphaned.
   */
  public function testTheGroupIsRegistered(): void {
    $groups = $this->container
      ->get('plugin.manager.ai.function_groups')
      ->getDefinitions();

    self::assertArrayHasKey('apex_design', $groups);
  }

  /**
   * The region tool returns regions the theme actually declares.
   */
  public function testListRegionsReturnsTheRealRoster(): void {
    $output = $this->runTool('apex_design:list_regions');

    // Named individually: a count passes on any 32 strings.
    self::assertStringContainsString('header', $output);
    self::assertStringContainsString('nav_primary', $output);
    self::assertStringContainsString('content', $output);
    self::assertStringContainsString('copyright', $output);
  }

  /**
   * The theme tool reports the active theme rather than a guess.
   */
  public function testDescribeThemeReportsTheActiveTheme(): void {
    $output = $this->runTool('apex_design:describe_theme');

    // A bare kernel test has no theme installed, so the active theme name is a
    // harness property and is not asserted. The tool must notice the theme is
    // not APEX-based and say so.
    self::assertStringContainsString('not APEX-based', $output);
    self::assertStringContainsString('Active theme:', $output);
  }

  /**
   * Without the permission, neither tool answers.
   *
   * The negative control: a passing gate and a working gate look identical
   * from the success side. The leak is asserted too, since a refusal that
   * still printed the roster would pass a message-only assertion.
   */
  public function testTheReadToolsRefuseWithoutThePermission(): void {
    $this->setUpCurrentUser(permissions: []);

    foreach (['apex_design:list_regions', 'apex_design:describe_theme'] as $id) {
      $output = $this->runTool($id);

      self::assertStringContainsString(
        'view apex theme information',
        $output,
        $id . ' answered for an account with no permissions.',
      );
      self::assertStringNotContainsString(
        'nav_primary',
        $output,
        $id . ' refused and leaked the roster anyway.',
      );
    }
  }

  /**
   * A theme administrator reaches them without holding the view permission.
   *
   * Permissions do not nest: `ChatSurface::isAvailable()` gates the chat on
   * `administer themes` alone, and the agent behind it calls both tools.
   */
  public function testAdministerThemesAlsoOpensTheReadTools(): void {
    $this->setUpCurrentUser(permissions: ['administer themes']);

    $output = $this->runTool('apex_design:list_regions');

    self::assertStringContainsString('nav_primary', $output);
    self::assertStringNotContainsString('permission', $output);
  }

  /**
   * Runs one tool and returns its readable output.
   *
   * Named runTool(): PHPUnit\Framework\TestCase::run() is final.
   *
   * @param string $id
   *   The tool plugin id.
   *
   * @return string
   *   What the tool would tell a model.
   */
  private function runTool(string $id): string {
    $tool = $this->tools->createInstance($id);
    $tool->execute();

    return $tool->getReadableOutput();
  }

}
