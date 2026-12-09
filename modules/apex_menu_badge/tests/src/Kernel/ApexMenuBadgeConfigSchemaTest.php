<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_menu_badge's settings config validates against schema.
 *
 * KernelTestBase enables strict config-schema checking. Installing the
 * module imports config/install/apex_menu_badge.settings.yml under strict
 * schema, validating every shipped key against apex_menu_badge.settings; a
 * missing or wrong schema entry throws a SchemaIncompleteException on save.
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class ApexMenuBadgeConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'menu_link_content',
    'apex',
    'apex_theme_settings',
    'apex_menu',
    'apex_menu_badge',
  ];

  /**
   * The shipped settings config validates against schema on install.
   */
  public function testConfigKeysHaveSchema(): void {
    $this->installConfig(['apex_menu_badge']);
    $config = $this->config('apex_menu_badge.settings');
    $this->assertNotEmpty($config->getRawData());
  }

}
