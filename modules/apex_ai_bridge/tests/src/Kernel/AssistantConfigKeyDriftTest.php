<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Kernel;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\apex_ai_bridge\Traits\OptionalAiContribTrait;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * Shipped assistant config uses only keys the installed entity knows.
 *
 * A config key an entity does not export is silently dropped on install.
 * `assistant_message`, `no_results_message`, `system_role` and
 * `preprompt_instructions` are exported by neither ai 1.4 nor 1.5;
 * `history_context_length` was removed in 1.5; `allow_history` is a mode
 * string in 1.4 and a chat-memory plugin id in 1.5.
 *
 * This module depends on `ai:ai` with no version bound, so the only safe set
 * is what both versions export. The test reads the installed entity's
 * `config_export` and fails on any shipped key outside it.
 *
 * @group apex_ai_bridge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[RunTestsInSeparateProcesses]
#[Group('apex_ai_bridge')]
final class AssistantConfigKeyDriftTest extends KernelTestBase {

  use OptionalAiContribTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    $this->skipWithoutOptionalContrib(['ai_assistant_api']);
    parent::setUp();
  }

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
    'ai_assistant_api',
    'apex',
    'apex_ai_gateway',
    'apex_ai_bridge',
  ];

  /**
   * Keys every config entity file carries that are not entity properties.
   *
   * @var list<string>
   */
  private const CONFIG_META = ['langcode', 'status', 'dependencies', '_core', 'uuid'];

  /**
   * Every shipped assistant file uses only exported keys.
   */
  public function testShippedAssistantsUseOnlySupportedKeys(): void {
    $definition = $this->container->get('entity_type.manager')
      ->getDefinition('ai_assistant');
    $exported = $definition->get('config_export');

    self::assertIsArray($exported);
    self::assertNotSame([], $exported, 'Control: the entity exports something.');

    $supported = array_merge($exported, self::CONFIG_META);
    $files = $this->shippedAssistantFiles();

    // Control: finding no files would pass having checked nothing.
    self::assertNotSame([], $files, 'Control: shipped assistant files were found.');

    foreach ($files as $path) {
      $parsed = Yaml::parse((string) file_get_contents($path));
      self::assertIsArray($parsed);

      foreach (array_keys($parsed) as $key) {
        self::assertContains(
          $key,
          $supported,
          sprintf(
            '%s ships "%s", which this ai version does not export. It would be '
            . 'dropped on install and look configured while doing nothing.',
            basename($path),
            (string) $key,
          ),
        );
      }
    }
  }

  /**
   * Every key the entity exports and we deliberately omit is still omitted.
   *
   * Omitting a key is a choice (chat history is left to the site, because its
   * shape differs by version); shipping an unknown one is always a defect.
   */
  public function testChatHistoryIsLeftToTheSite(): void {
    foreach ($this->shippedAssistantFiles() as $path) {
      $parsed = Yaml::parse((string) file_get_contents($path));

      // Shipped but empty: in ai 1.4 it is a non-nullable string the entity
      // needs to construct, and any value is wrong on one of the two versions.
      self::assertArrayHasKey('allow_history', $parsed, basename($path));
      self::assertSame(
        '',
        $parsed['allow_history'],
        basename($path) . ' must ship allow_history EMPTY: any value is wrong '
        . 'on one of the two supported ai versions.',
      );
    }
  }

  /**
   * The shipped assistant files in this module.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private function shippedAssistantFiles(): array {
    $dir = dirname(__DIR__, 3) . '/config/optional';
    $found = glob($dir . '/ai_assistant_api.ai_assistant.*.yml');

    return is_array($found) ? $found : [];
  }

}
