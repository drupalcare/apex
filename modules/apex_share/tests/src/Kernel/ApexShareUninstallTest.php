<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalling apex_share removes its extra field from saved displays.
 *
 * Core leaves extra-field components in entity_view_display config when the
 * defining module is uninstalled (stranger-install report 05, finding 4).
 * apex_share_uninstall() removes them through the entity API.
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class ApexShareUninstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_social',
    'apex_share',
  ];

  /**
   * The apex_share component is gone from every display after uninstall.
   */
  public function testUninstallRemovesExtraFieldFromDisplays(): void {
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'node']);
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $storage = $this->container->get('entity_type.manager')
      ->getStorage('entity_view_display');
    // One display shows the component, one hides it.
    $storage->create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'default',
      'status' => TRUE,
    ])->setComponent('apex_share', ['weight' => 100, 'region' => 'content'])
      ->save();
    $storage->create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'teaser',
      'status' => TRUE,
    ])->removeComponent('apex_share')->save();

    // Control: both entries really are stored before the uninstall.
    $this->assertArrayHasKey(
      'apex_share',
      $this->config('core.entity_view_display.node.article.default')->get('content') ?? [],
      'Setup stored no content component.',
    );
    $this->assertArrayHasKey(
      'apex_share',
      $this->config('core.entity_view_display.node.article.teaser')->get('hidden') ?? [],
      'Setup stored no hidden entry.',
    );

    $this->container->get('module_installer')->uninstall(['apex_share']);

    foreach (['default', 'teaser'] as $mode) {
      $config = $this->config("core.entity_view_display.node.article.$mode");
      $this->assertArrayNotHasKey('apex_share', $config->get('content') ?? []);
      $this->assertArrayNotHasKey('apex_share', $config->get('hidden') ?? []);
    }
  }

}
