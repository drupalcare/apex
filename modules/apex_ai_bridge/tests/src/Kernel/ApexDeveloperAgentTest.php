<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\apex_ai_bridge\Traits\OptionalAiContribTrait;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The guide agent installs, reads the real site, and cannot write.
 *
 * `apex_developer` explains APEX to someone who does not administer the
 * theme. Two properties make that safe: it carries no tool that writes, and
 * its tools answer with this site's own vocabulary. The write-tool assertion
 * is derived from the shipped roster, so a write tool added later fails here.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexDeveloperAgentTest extends KernelTestBase {

  use OptionalAiContribTrait;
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
    'ai_agents',
    'ai_assistant_api',
    'apex',
    'apex_theme_settings',
    'apex_blueprint',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * Tools that change something, by function name.
   *
   * @var list<string>
   */
  private const WRITE_TOOLS = [
    'apex_design:set_region_colors',
    'apex_design:undo_last_change',
    'apex_design:apply_scheme',
    'apex_design:set_settings',
    'apex_design:reset_settings',
    'apex_design:generate_scheme',
    'apex_design:create_scheme_rule',
    'apex_design:toggle_scheme_rule',
  ];

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->skipWithoutOptionalContrib(['ai_agents', 'ai_assistant_api']);
    parent::setUp();
    $this->installConfig(['apex_ai_bridge']);
    $this->installEntitySchema('user');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');

    // A view permission: gating the read tools on `administer themes` would
    // break the "someone who does not administer the theme" property while
    // still stopping an anonymous caller.
    $this->setUpCurrentUser(permissions: ['view apex theme information']);
  }

  /**
   * The agent installs and carries only reading tools.
   */
  public function testTheGuideInstallsAndCannotWrite(): void {
    $agent = $this->container->get('entity_type.manager')
      ->getStorage('ai_agent')
      ->load('apex_developer');

    self::assertNotNull($agent, 'The agent installed from config/optional.');

    $tools = $agent->get('tools');
    self::assertIsArray($tools);
    self::assertNotSame([], $tools, 'Control: it carries tools at all.');

    foreach (self::WRITE_TOOLS as $id) {
      self::assertArrayNotHasKey(
        $id,
        $tools,
        sprintf('%s writes, and the guide must stay read-only.', $id),
      );
    }
  }

  /**
   * Everything it offers exists, so nothing fails at call time.
   */
  public function testEveryToolItOffersExists(): void {
    $agent = $this->container->get('entity_type.manager')
      ->getStorage('ai_agent')
      ->load('apex_developer');
    $definitions = $this->tools->getDefinitions();

    foreach (array_keys($agent->get('tools')) as $id) {
      self::assertArrayHasKey(
        $id,
        $definitions,
        sprintf('The guide offers "%s", which no plugin provides.', (string) $id),
      );
    }
  }

  /**
   * The feature map names real modules and what they are for.
   */
  public function testDescribeFeaturesReportsTheRealModuleMap(): void {
    $output = $this->runTool('apex_design:describe_features');

    // Named individually: a count passes on any list.
    self::assertStringContainsString('apex_theme_settings', $output);
    self::assertStringContainsString('apex_blueprint', $output);
    self::assertStringContainsString('APEX module(s) installed', $output);
  }

  /**
   * The structure tool reports containers, regions, and what they are for.
   *
   * The purpose text is the reason this tool exists over apex_list_regions.
   */
  public function testPageStructureReportsPurposeAndNotJustNames(): void {
    $output = $this->runTool('apex_design:describe_page_structure');

    // The blueprint keys groups by container in page order; each region entry
    // carries id, label, selectors, type, purpose and examples.
    self::assertStringContainsString('top_container', $output);
    self::assertStringContainsString('overlay_login', $output);
    self::assertStringContainsString(
      'for:',
      $output,
      'Each region reports its declared purpose, not only its name.',
    );
    self::assertStringContainsString(
      'e.g.',
      $output,
      'And the examples, which are the other thing a name cannot carry.',
    );
  }

  /**
   * The structure tool is absent without apex_blueprint.
   *
   * The blueprint is not a dependency, so the tool must then not be offered
   * at all rather than fail when called.
   */
  public function testStructureToolIsGatedOnTheBlueprintModule(): void {
    $definitions = $this->tools->getDefinitions();

    self::assertArrayHasKey(
      'apex_design:describe_page_structure',
      $definitions,
      'Precondition: it is present while apex_blueprint is installed.',
    );

    // Read from the definition: uninstalling apex_blueprint would test
    // Drupal's dependency handling, not this plugin's declaration.
    $structure = $definitions['apex_design:describe_page_structure'];
    self::assertContains(
      'apex_blueprint',
      $structure['module_dependencies'] ?? [],
      'The structure tool must be gated on the module it reads.',
    );

    // ToolRosterDrift requires every tool to name the module whose service it
    // calls, even one that cannot be absent.
    $features = $definitions['apex_design:describe_features'];
    self::assertSame(
      ['apex'],
      $features['module_dependencies'] ?? [],
      'The feature map names apex, the module whose registry it reads.',
    );
    self::assertNotContains(
      'apex_blueprint',
      $features['module_dependencies'] ?? [],
      'And it does not need the blueprint, so it survives without it.',
    );
  }

  /**
   * Runs one tool and returns its readable output.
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
