<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\Core\Field\FieldPurger;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every shipped config object installs, and uninstall leaves none behind.
 *
 * Core refuses to uninstall a module while ANY field storage of a field
 * type it provides exists, data or not
 * (core/modules/field/src/FieldUninstallValidator.php:52-82). So the module's
 * own wg_* storages are deleted and purged first, exactly as a site builder
 * must (README, Troubleshooting); this test fails if that is no longer
 * enough.
 *
 * The roster is the config/optional directory itself, so a new file is
 * covered without editing this test. A file missing `enforced.module`
 * survives uninstall and turns this red (docs/requirements/drupal.md,
 * "Shipped Config Must Declare enforced.module").
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class ApexWidgetsInstallUninstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // Uninstall clears the module's rows from users_data.
    $this->installSchema('user', ['users_data']);
    $this->installEntitySchema('paragraph');
    // The widgets' "CSS Classes" fields are optional config that waits for
    // the pb_display_css_classes storage, which Paragraphs Bundles ships and
    // this module does not. Create the same storage here, as that module
    // would, so the optional field config is installable.
    FieldStorageConfig::create([
      'field_name' => 'pb_display_css_classes',
      'entity_type' => 'paragraph',
      'type' => 'string',
      'settings' => ['max_length' => 255],
    ])->save();
  }

  /**
   * Install creates every shipped object; uninstall removes every one.
   */
  public function testInstallThenUninstall(): void {
    $names = $this->shippedConfigNames();
    $this->assertNotEmpty($names, 'No shipped config found; the roster is empty.');

    $installer = $this->container->get('module_installer');
    $installer->install(['apex_widgets']);
    $storage = $this->container->get('config.storage');
    $missing = array_values(array_filter(
      $names,
      static fn (string $name): bool => !$storage->exists($name),
    ));
    $this->assertSame([], $missing, 'Shipped config that did not install.');

    $storages = $this->container->get('entity_type.manager')
      ->getStorage('field_storage_config')
      ->loadByProperties(['module' => 'apex_widgets']);
    $this->assertNotEmpty($storages, 'No wg field storage was installed.');
    foreach ($storages as $fieldStorage) {
      $fieldStorage->delete();
    }
    // FieldPurger is 11.4+; the module's floor is 11.3, where only the
    // procedural function exists (deprecated from 11.4,
    // drupal.org/node/3494023).
    if (class_exists(FieldPurger::class)) {
      $this->container->get(FieldPurger::class)->purgeBatch(100);
    }
    else {
      field_purge_batch(100);
    }

    $this->container->get('module_installer')->uninstall(['apex_widgets']);
    $storage = $this->container->get('config.storage');
    $left = array_values(array_filter(
      $names,
      static fn (string $name): bool => $storage->exists($name),
    ));
    $this->assertSame([], $left, 'Shipped config left behind by uninstall.');
  }

  /**
   * The config names this module ships, from its own directories.
   *
   * @return list<string>
   *   Config names.
   */
  private function shippedConfigNames(): array {
    $names = [];
    foreach (['install', 'optional'] as $dir) {
      $files = glob(dirname(__DIR__, 3) . '/config/' . $dir . '/*.yml');
      foreach (is_array($files) ? $files : [] as $file) {
        $names[] = basename($file, '.yml');
      }
    }
    sort($names);
    return $names;
  }

}
