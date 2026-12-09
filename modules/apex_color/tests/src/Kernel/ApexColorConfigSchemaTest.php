<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_color's saved config objects have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving the
 * apex_color.fields config object validates every key against the schema
 * apex_color ships. A missing schema entry throws on save. The dynamic
 * `color__{region}_{attribute}` theme-settings keys are covered by
 * apex_color's own hook_config_schema_info_alter() and are not repeated
 * here.
 */
#[Group('apex_color')]
#[RunTestsInSeparateProcesses]
final class ApexColorConfigSchemaTest extends KernelTestBase {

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
    'apex_color',
  ];

  /**
   * The apex_color.fields config object validates against schema on save.
   */
  public function testFieldsConfigHasSchema(): void {
    $config = $this->config('apex_color.fields');
    $config->set('fields', [
      'background' => 'Background',
      'text' => 'Text',
      'heading' => 'Headings and site name',
    ]);
    // Ids only -- the label for each lives once, in `fields:` above.
    $config->set('fields_by_category', [
      'background' => ['background', 'text'],
    ]);
    $config->set('category_legend', [
      'background' => [
        'label' => 'Background & Text',
        'color' => '#2271b1',
      ],
    ]);
    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertSame('Background', $config->get('fields.background'));
  }

  /**
   * The apex_color.fields config shipped in config/install validates.
   *
   * Installing the module imports config/install/apex_color.fields.yml
   * under strict schema checking, exercising the real shipped data.
   */
  public function testShippedFieldsConfigInstalls(): void {
    $this->installConfig(['apex_color']);
    $config = $this->config('apex_color.fields');
    $this->assertNotEmpty($config->get('fields'));
    $this->assertSame('Background', $config->get('fields.background'));
  }

}
