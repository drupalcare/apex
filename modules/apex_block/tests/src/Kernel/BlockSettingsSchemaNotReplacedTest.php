<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Kernel;

use Drupal\block\BlockInterface;
use Drupal\block\Entity\Block;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins where apex_block stores its per-block values, and core's schema.
 *
 * Apex_block used to declare `block.settings.*` itself. Schema discovery
 * overwrites a duplicate top-level key instead of merging it, so core's
 * `block_settings` mapping (`id`, `label`, `label_display`, `provider`) was
 * replaced for every block plugin without a schema of its own, and a placed
 * page title block failed with "missing schema". The values now live in
 * `third_party_settings.apex_block`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
#[RunTestsInSeparateProcesses]
final class BlockSettingsSchemaNotReplacedTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_block',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('theme_installer')->install(['stark']);
  }

  /**
   * Core's `block.settings.*` still resolves to core's own mapping.
   */
  public function testCoreBlockSettingsMappingIsIntact(): void {
    $typed = $this->container->get('config.typed');
    $resolved = array_keys($typed->getDefinition('block.settings.page_title_block')['mapping'] ?? []);
    $core = array_keys($typed->getDefinition('block_settings')['mapping'] ?? []);
    sort($resolved);
    sort($core);

    // Read core's list rather than restate it; the control proves the lookup
    // found core's real mapping.
    $this->assertContains('label_display', $core);
    $this->assertSame($core, $resolved);
  }

  /**
   * Settings-less and own-schema blocks carrying APEX values validate cleanly.
   */
  public function testBlocksWithApexThirdPartySettingsValidate(): void {
    $title = $this->placeBlock('page_title_block', 'apex_title_probe', 'visually_hidden', 'h4');
    $branding = $this->placeBlock('system_branding_block', 'apex_branding_probe', 'none', 'div');

    foreach ([$title, $branding] as $block) {
      $this->assertSame([], $this->violations($block), $block->id() . ' has schema violations.');
      $this->assertArrayNotHasKey('block__title_tag', $block->get('settings'));
      $this->assertContains('apex_block', $block->getDependencies()['module'] ?? []);
    }

    // Control: a value outside the Choice list must be reported, or the
    // empty result above proves nothing.
    $title->setThirdPartySetting('apex_block', 'block__title_tag', 'script');
    $this->assertNotSame([], $this->violations($title));
  }

  /**
   * CSS classes validate against the schema's Regex; bad names do not.
   */
  public function testCssClassesValidate(): void {
    $block = $this->placeBlock('page_title_block', 'apex_classes_probe', 'visible', 'h2');
    $block->setThirdPartySetting('apex_block', 'block__classes', 'blog-author card');
    $this->assertSame([], $this->violations($block));

    foreach (['1bad', 'card  double-space', ' lead', 'x"y'] as $bad) {
      $block->setThirdPartySetting('apex_block', 'block__classes', $bad);
      $this->assertNotSame([], $this->violations($block), 'Accepted: ' . $bad);
    }
  }

  /**
   * Uninstalling apex_block strips its settings and keeps the block.
   */
  public function testUninstallStripsThirdPartySettingsAndKeepsTheBlock(): void {
    $this->placeBlock('page_title_block', 'uninstall_probe', 'none', 'h6')
      ->setThirdPartySetting('apex_block', 'block__classes', 'blog-author card')
      ->save();
    $this->assertSame('blog-author card', $this->reload('uninstall_probe')->getThirdPartySetting('apex_block', 'block__classes'));

    $this->container->get('module_installer')->uninstall(['apex_block']);

    $block = $this->reload('uninstall_probe');
    $this->assertSame([], $block->getThirdPartySettings('apex_block'));
    $this->assertNotContains('apex_block', $block->getDependencies()['module'] ?? []);
  }

  /**
   * Places a block in stark with both APEX values set.
   *
   * @param string $plugin
   *   The block plugin ID.
   * @param string $id
   *   The block entity ID.
   * @param string $visibility
   *   The title visibility mode.
   * @param string $tag
   *   The title tag.
   *
   * @return \Drupal\block\BlockInterface
   *   The saved block.
   */
  private function placeBlock(string $plugin, string $id, string $visibility, string $tag): BlockInterface {
    $block = Block::create([
      'id' => $id,
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => $plugin,
      'settings' => ['label' => $id, 'label_display' => '0'],
    ]);
    $block->setThirdPartySetting('apex_block', 'block__title_visibility', $visibility);
    $block->setThirdPartySetting('apex_block', 'block__title_tag', $tag);
    $block->save();

    return $block;
  }

  /**
   * Loads a block past the entity cache.
   *
   * @param string $id
   *   The block entity ID.
   *
   * @return \Drupal\block\BlockInterface
   *   The block.
   */
  private function reload(string $id): BlockInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('block');
    $storage->resetCache([$id]);
    $block = $storage->load($id);
    $this->assertInstanceOf(BlockInterface::class, $block);

    return $block;
  }

  /**
   * Validates a block's config data against its schema.
   *
   * @param \Drupal\block\BlockInterface $block
   *   The block.
   *
   * @return list<string>
   *   Violation messages, as "path: message".
   */
  private function violations(BlockInterface $block): array {
    $typed = $this->container->get('config.typed')
      ->createFromNameAndData($block->getConfigDependencyName(), $block->toArray());
    $messages = [];
    foreach ($typed->validate() as $violation) {
      $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
    }

    return $messages;
  }

}
