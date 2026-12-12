<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every shipped config object, and every formatter setting, fits its schema.
 *
 * Installing already validates under strict schema checking; this states it
 * per object so a failure names the file, and it exercises the formatter
 * settings' Choice constraint with a value outside it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class ApexWidgetsConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTestTrait;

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
    // The schema of the widgets' field and form display settings lives in
    // these core modules (apex_widgets.info.yml dependencies).
    'text',
    'options',
    'link',
    'image',
    'datetime',
    'datetime_range',
    'apex_widgets',
  ];

  /**
   * Each shipped file validates against the schema.
   */
  public function testShippedConfigMatchesSchema(): void {
    $typed = $this->container->get('config.typed');
    $files = glob(dirname(__DIR__, 3) . '/config/optional/*.yml');
    $files = is_array($files) ? $files : [];
    $this->assertNotEmpty($files);

    foreach ($files as $file) {
      $name = basename($file, '.yml');
      $data = Yaml::decode((string) file_get_contents($file));
      $this->assertIsArray($data);
      $this->assertConfigSchema($typed, $name, $data);
    }
  }

  /**
   * An arrangement outside the allowed set is a validation error.
   */
  public function testArrangementOutsideTheChoiceIsRefused(): void {
    $typed = $this->container->get('config.typed');
    $name = 'field.formatter.settings.wg_figure_default';
    $good = $typed->createFromNameAndData($name, ['arrangement' => 'inline']);
    $this->assertCount(0, $good->validate());
    $bad = $typed->createFromNameAndData($name, ['arrangement' => 'diagonal']);
    $this->assertGreaterThan(0, count($bad->validate()));
  }

}
