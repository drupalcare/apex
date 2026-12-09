<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_comment's theme-settings keys have config schema.
 *
 * KernelTestBase enables strict config-schema checking, so saving
 * apex_theme.settings with these keys validates each against the schema
 * apex_comment ships. A missing schema entry throws on save.
 */
#[Group('apex_comment')]
#[RunTestsInSeparateProcesses]
final class ApexCommentConfigSchemaTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'comment',
    'apex',
    'apex_theme_settings',
    'apex_comment',
  ];

  /**
   * Every saved comment setting validates against schema on save.
   */
  public function testCommentSettingsHaveSchema(): void {
    $config = $this->config('apex_theme.settings');

    // Booleans.
    $config->set('comment__author_first_on', TRUE);
    $config->set('comment__show_author_on', TRUE);
    $config->set('comment__show_date_on', TRUE);
    $config->set('comment__show_picture_on', TRUE);
    $config->set('comment__show_permalink_on', TRUE);
    $config->set('comment__show_new_indicator_on', TRUE);

    // Enums (Choice constraint).
    $config->set('comment__form_position', 'after');
    $config->set('comment__title_tag', 'h3');

    // Free string.
    $config->set('comment__date_format', 'medium');

    // Under strict schema checking this save() validates every key; a
    // missing schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertTrue($config->get('comment__author_first_on'));
    $this->assertSame('after', $config->get('comment__form_position'));
    $this->assertSame('h3', $config->get('comment__title_tag'));
  }

  /**
   * The schema roster and the feature provider name the same settings.
   *
   * A provider advertising the wrong roster to the Feature Registry would
   * otherwise fail nothing. This uses the shared `SettingsSchemaRosterTrait`
   * (see its docblock for what it does not catch). The test above names its
   * nine keys explicitly and independently of the schema file, so it detects
   * a deleted key; it proves the keys validate, this proves the runtime
   * registry and the schema agree on which keys exist.
   */
  public function testTheRosterAndTheFeatureProviderAgree(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_comment');

    $this->assertSame(
      'apex_apex_comment.theme_settings',
      $configName,
      'The schema file no longer declares the config name this module merges '
      . 'into apex_theme.settings.',
    );
    $this->assertNotEmpty($mapping, 'The mapping is not empty.');
  }

}
