<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_ai_bridge\Stub\ThemeDetectionStub;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The settings tools write real config and refuse what the schema rejects.
 *
 * End to end: a tool call reaches the writer, the writer validates against
 * registry and schema, and the value lands in `<theme>.settings`, asserted by
 * reading config back. The APEX-theme gate is stubbed (see ThemeDetectionStub);
 * everything else is the real service.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class ApexSettingsToolsTest extends KernelTestBase {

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
    'apex_color_editor',
    'apex_schemes',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * The theme whose settings are written.
   */
  private const THEME = 'apex_theme';

  /**
   * The tool plugin manager.
   */
  private object $tools;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('apex.theme_detection', ThemeDetectionStub::class);
    $container->setAlias(ThemeDetectionServiceInterface::class, 'apex.theme_detection');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->tools = $this->container->get('plugin.manager.ai.function_calls');
    $this->setUpCurrentUser(permissions: ['administer themes']);
  }

  /**
   * Control: the four tools are discovered.
   */
  public function testTheSettingsToolsAreDiscovered(): void {
    $definitions = $this->tools->getDefinitions();

    foreach ([
      'apex_design:set_settings',
      'apex_design:describe_settings',
      'apex_design:reset_settings',
      'apex_design:apply_scheme',
    ] as $id) {
      self::assertArrayHasKey($id, $definitions, $id . ' is missing.');
    }
  }

  /**
   * Describe_settings reports real keys with their allowed values.
   */
  public function testDescribeSettingsReportsTheSchemasVocabulary(): void {
    $output = $this->runTool('apex_design:describe_settings', ['module' => 'apex_preloader']);

    self::assertStringContainsString('preloader__style', $output);
    self::assertStringContainsString('owned by apex_preloader', $output);
    self::assertStringContainsString('allowed:', $output);
  }

  /**
   * An unknown module is answered with what does exist.
   */
  public function testDescribeSettingsForAnUnknownModuleListsWhatExists(): void {
    $output = $this->runTool('apex_design:describe_settings', ['module' => 'apex_nonsense']);

    self::assertStringContainsString('No installed module matches', $output);
    self::assertStringContainsString('apex_preloader', $output);
  }

  /**
   * A valid setting is written to config, not merely reported.
   */
  public function testSetSettingsWritesRealConfig(): void {
    $allowed = $this->anAllowedStyle();

    $output = $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $allowed]),
    ]);

    self::assertSame(
      $allowed,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'The value reached config.',
    );
    self::assertStringContainsString('preloader__style = ' . $allowed, $output);
    self::assertStringNotContainsString('Not applied', $output);
  }

  /**
   * A value the schema forbids is refused, and nothing is written.
   *
   * Proves validation is real rather than a pass-through.
   */
  public function testSetSettingsRefusesAValueOutsideTheAllowedSet(): void {
    $output = $this->runTool('apex_design:set_settings', [
      'settings' => '{"preloader__style":"not_a_real_style"}',
    ]);

    self::assertStringContainsString('Not applied', $output);
    self::assertStringContainsString('accepts one of', $output);
    self::assertNull($this->config(self::THEME . '.settings')->get('preloader__style'));
  }

  /**
   * A key no module owns is refused.
   */
  public function testSetSettingsRefusesAnUnownedKey(): void {
    $output = $this->runTool('apex_design:set_settings', [
      'settings' => '{"nobody__owns_this":"x"}',
    ]);

    self::assertStringContainsString('No installed module owns', $output);
    self::assertNull($this->config(self::THEME . '.settings')->get('nobody__owns_this'));
  }

  /**
   * Malformed JSON is answered, not thrown.
   */
  public function testSetSettingsWithMalformedJsonIsAnswered(): void {
    $output = $this->runTool('apex_design:set_settings', ['settings' => 'not json']);

    self::assertStringContainsString('JSON object', $output);
  }

  /**
   * On a non-APEX theme the tool refuses and writes nothing.
   */
  public function testSetSettingsRefusesOnANonApexTheme(): void {
    $this->container->get('apex.theme_detection')->isApex = FALSE;

    $output = $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $this->anAllowedStyle()]),
    ]);

    self::assertStringContainsString('not APEX-based', $output);
    self::assertNull($this->config(self::THEME . '.settings')->get('preloader__style'));
  }

  /**
   * Without the permission nothing is written.
   */
  public function testSetSettingsRequiresThePermission(): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $this->anAllowedStyle()]),
    ]);

    self::assertStringContainsString('administer themes', $output);
    self::assertNull($this->config(self::THEME . '.settings')->get('preloader__style'));
  }

  /**
   * Without the permission, reset refuses and the changed value survives.
   *
   * The value is changed first, as an administrator, so a removed gate shows
   * up twice: the refusal sentence is missing and the default comes back.
   */
  public function testResetSettingsRequiresThePermission(): void {
    $allowed = $this->anAllowedStyle();

    $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $allowed]),
    ]);
    self::assertSame(
      $allowed,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'Control: the administrator changed the value.',
    );

    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool('apex_design:reset_settings', ['module' => 'apex_preloader']);

    self::assertStringContainsString('cannot be done', $output);
    self::assertStringContainsString('administer themes', $output);
    self::assertStringNotContainsString('restored defaults', $output);
    self::assertSame(
      $allowed,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'A refused reset must not put the default back.',
    );
  }

  /**
   * Without the permission, apply_scheme refuses and writes nothing.
   *
   * `ai-violet` is a real scheme (the success test below writes it), so a
   * removed gate would reach config.
   */
  public function testApplySchemeRequiresThePermission(): void {
    $this->setUpCurrentUser(permissions: []);

    $output = $this->runTool('apex_design:apply_scheme', ['scheme_id' => 'ai-violet']);

    self::assertStringContainsString('cannot be done', $output);
    self::assertStringContainsString('administer themes', $output);
    self::assertStringNotContainsString('Applied', $output);
    self::assertNull(
      $this->config(self::THEME . '.settings')->get('schemes__active'),
      'A refused apply must not reach config.',
    );
  }

  /**
   * Reset puts a changed setting back to its declared default.
   */
  public function testResetSettingsRestoresDeclaredDefaults(): void {
    $allowed = $this->anAllowedStyle();
    $default = $this->container
      ->get('apex_theme_settings.schema_defaults_resolver')
      ->getDefault('preloader__style');

    self::assertNotNull($default, 'Control: the key declares a default.');
    self::assertNotSame($default, $allowed, 'Control: the fixture value differs from it.');

    $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $allowed]),
    ]);
    self::assertSame($allowed, $this->config(self::THEME . '.settings')->get('preloader__style'));

    $output = $this->runTool('apex_design:reset_settings', ['module' => 'apex_preloader']);

    self::assertSame(
      $default,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'The declared default is back.',
    );
    self::assertStringContainsString('restored defaults, not whatever the values were before', $output);
  }

  /**
   * Applying a scheme writes schemes__active, and warns about rules.
   *
   * The headline action of the tool set.
   */
  public function testApplySchemeWritesTheActiveSchemeSetting(): void {
    $output = $this->runTool('apex_design:apply_scheme', ['scheme_id' => 'ai-violet']);

    self::assertSame(
      'ai-violet',
      $this->config(self::THEME . '.settings')->get('schemes__active'),
      'The scheme setting reached config.',
    );
    self::assertStringContainsString('schemes__active = ai-violet', $output);

    // A rule can override this per page, so the warning is required.
    self::assertStringContainsString('apex_explain_active_scheme', $output);
  }

  /**
   * Applying with no id is answered rather than writing an empty scheme.
   */
  public function testApplySchemeWithoutAnIdIsRefused(): void {
    $output = $this->runTool('apex_design:apply_scheme', ['scheme_id' => '  ']);

    self::assertStringContainsString('scheme id is required', $output);
    self::assertNull($this->config(self::THEME . '.settings')->get('schemes__active'));
  }

  /**
   * An OMITTED scheme id is answered, not thrown.
   *
   * Distinct from the whitespace case: a model that leaves the argument out
   * never sets the context, and reading it throws `ContextException` unless
   * read through `SafeContextTrait`.
   */
  public function testApplySchemeWithNoIdContextAtAllIsRefused(): void {
    $tool = $this->tools->createInstance('apex_design:apply_scheme');

    // setContextValue() is deliberately not called.
    $tool->execute();

    self::assertStringContainsString('scheme id is required', $tool->getReadableOutput());
    self::assertNull($this->config(self::THEME . '.settings')->get('schemes__active'));
  }

  /**
   * A scheme id that does not exist is refused instead of written.
   *
   * `schemes__active` is a free string in the schema (ids come from YAML
   * providers and config entities), so ownership and type checks pass an
   * invented id. A model produces plausible ids like "dark-mode", so the tool
   * must check existence itself.
   */
  public function testApplySchemeRefusesAnIdTheSiteDoesNotHave(): void {
    // The neighboring test proves a real id does reach config.
    $output = $this->runTool(
      'apex_design:apply_scheme',
      ['scheme_id' => 'no-such-scheme'],
    );

    self::assertNull(
      $this->config(self::THEME . '.settings')->get('schemes__active'),
      'An invented scheme id must not reach config.',
    );
    self::assertStringContainsString('no color scheme with the id', $output);
    self::assertStringContainsString('apex_list_schemes', $output);
    self::assertStringNotContainsString('Applied', $output);
  }

  /**
   * A settings change can be undone.
   */
  public function testASettingsChangeCanBeUndone(): void {
    $allowed = $this->anAllowedStyle();

    self::assertNull(
      $this->config(self::THEME . '.settings')->get('preloader__style'),
      'Precondition: unset before the change.',
    );

    $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $allowed]),
    ]);
    self::assertSame($allowed, $this->config(self::THEME . '.settings')->get('preloader__style'));

    $output = $this->runTool('apex_design:undo_last_change');

    self::assertStringContainsString('theme setting(s)', $output);

    // The key was unset and no service can clear a theme setting, so it comes
    // back as the schema default, and the tool must say so.
    self::assertStringContainsString('returned to its default', $output);

    $default = $this->container
      ->get('apex_theme_settings.schema_defaults_resolver')
      ->getDefault('preloader__style');
    self::assertSame(
      $default,
      $this->config(self::THEME . '.settings')->get('preloader__style'),
    );
  }

  /**
   * A key nobody owns never enters the undo history.
   *
   * Capturing every requested key would put unowned ones into the history,
   * and the undo would explain a key that was never written.
   */
  public function testAnUnownedKeyDoesNotPolluteTheUndoHistory(): void {
    $allowed = $this->anAllowedStyle();

    $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode([
        'preloader__style' => $allowed,
        'made__up_key' => 'x',
      ]),
    ]);

    $output = $this->runTool('apex_design:undo_last_change');

    self::assertStringContainsString('Reverted 1 theme setting(s)', $output);
    self::assertStringNotContainsString(
      'made__up_key',
      $output,
      'A key that was never written has no business in an undo report.',
    );
  }

  /**
   * One history: undo reverts whichever kind of change happened last.
   *
   * A single stack, so "undo the last change" means what actually happened
   * last.
   */
  public function testUndoRevertsTheLastChangeWhicheverKindItWas(): void {
    $allowed = $this->anAllowedStyle();

    // A color change, then a settings change.
    $this->runTool('apex_design:set_region_colors', [
      'changes' => '{"header":{"background":"#123456"}}',
    ]);
    $this->runTool('apex_design:set_settings', [
      'settings' => (string) json_encode(['preloader__style' => $allowed]),
    ]);

    // The newest is the settings change, so that is what comes back first.
    $first = $this->runTool('apex_design:undo_last_change');
    self::assertStringContainsString('theme setting(s)', $first);
    self::assertSame(
      '#123456',
      $this->config(self::THEME . '.settings')->get('color__header_background'),
      'The color is untouched — only the newest entry was reverted.',
    );

    // The next undo reaches the color change.
    $second = $this->runTool('apex_design:undo_last_change');
    self::assertStringContainsString('color setting(s)', $second);
    self::assertNull(
      $this->config(self::THEME . '.settings')->get('color__header_background'),
      'A color that was unset before is cleared, not defaulted.',
    );
  }

  /**
   * An allowed value for the preloader style, taken from the schema.
   *
   * @return string
   *   A legal value.
   */
  private function anAllowedStyle(): string {
    $description = $this->container
      ->get('apex_theme_settings.settings_writer')
      ->describe('preloader__style');

    self::assertNotNull($description, 'Control: the key is owned and described.');
    self::assertNotSame([], $description['choices'], 'Control: it is constrained.');

    // Not choices[0]: if it equalled the default, the reset test would pass
    // without exercising anything.
    foreach ($description['choices'] as $choice) {
      if ($choice !== (string) $description['default']) {
        return $choice;
      }
    }

    self::fail('Every allowed value equals the default; nothing to change to.');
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
  private function runTool(string $id, array $context = []): string {
    $tool = $this->tools->createInstance($id);

    foreach ($context as $name => $value) {
      $tool->setContextValue($name, $value);
    }

    $tool->execute();

    return $tool->getReadableOutput();
  }

}
