<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_style's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_style ships. A missing schema entry throws on save.
 */
#[Group('apex_style')]
#[RunTestsInSeparateProcesses]
final class ApexStyleConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_style',
  ];

  /**
   * The body-class toggles validate against schema on save.
   */
  public function testBodyClassSettingsHaveSchema(): void {
    $keys = [
      'style__body_class_node_id_on',
      'style__body_class_node_type_on',
      'style__body_class_taxonomy_on',
      'style__body_class_user_id_on',
      'style__body_class_view_id_on',
      'style__body_class_vocabulary_on',
    ];

    $config = $this->config('apex_theme.settings');
    foreach ($keys as $key) {
      $config->set($key, TRUE);
    }
    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertTrue($config->get('style__body_class_node_id_on'));
  }

}
