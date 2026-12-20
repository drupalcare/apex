<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Unit;

use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards apex_comment setting defaults against drift.
 *
 * Asserts every `default_value` declared in the config schema matches the
 * canonical constant in ApexCommentDefaults, so the schema, the settings
 * form, and the CommentPreprocessor service can never disagree again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexCommentDefaults::class)]
#[Group('apex_comment')]
final class ApexCommentDefaultsDriftTest extends UnitTestCase {

  /**
   * Every schema default_value equals its canonical owner constant.
   */
  public function testSchemaDefaultsMatchOwnerConstants(): void {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_comment.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($schemaFile));
    $mapping = $schema['apex_apex_comment.theme_settings']['mapping'];

    $expected = [
      'comment__author_first_on' => ApexCommentDefaults::AUTHOR_FIRST_ON,
      'comment__form_position' => ApexCommentDefaults::FORM_POSITION,
      'comment__show_author_on' => ApexCommentDefaults::SHOW_AUTHOR_ON,
      'comment__show_date_on' => ApexCommentDefaults::SHOW_DATE_ON,
      'comment__show_picture_on' => ApexCommentDefaults::SHOW_PICTURE_ON,
      'comment__show_permalink_on' => ApexCommentDefaults::SHOW_PERMALINK_ON,
      'comment__show_new_indicator_on'
        => ApexCommentDefaults::SHOW_NEW_INDICATOR_ON,
      'comment__date_format' => ApexCommentDefaults::DATE_FORMAT,
      'comment__title_tag' => ApexCommentDefaults::TITLE_TAG,
    ];

    foreach ($expected as $key => $ownerDefault) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertArrayHasKey(
        $key,
        $mapping,
        sprintf('Schema is missing mapping for "%s".', $key),
      );
      $this->assertArrayHasKey(
        'default_value',
        $mapping[$key],
        sprintf('Schema key "%s" is missing default_value.', $key),
      );
      $this->assertSame(
        $ownerDefault,
        $mapping[$key]['default_value'],
        sprintf('Schema default for "%s" drifted from the owner.', $key),
      );
    }
  }

}
