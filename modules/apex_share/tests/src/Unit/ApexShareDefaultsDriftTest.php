<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards apex_share setting defaults against drift.
 *
 * Asserts every `default_value` declared in the config schema matches the
 * canonical constant in ApexShareDefaults, so the schema, the settings form
 * (ThemeSettingsSubscriber), and the runtime readers (ShareRenderer,
 * ApexShareHooks) can never disagree again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexShareDefaults::class)]
#[Group('apex_share')]
final class ApexShareDefaultsDriftTest extends UnitTestCase {

  /**
   * Every schema default_value equals its canonical owner constant.
   */
  public function testSchemaDefaultsMatchOwnerConstants(): void {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_share.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($schemaFile));
    $mapping = $schema['apex_apex_share.theme_settings']['mapping'];

    $expected = [
      'share__platforms_list' => ApexShareDefaults::PLATFORMS_LIST,
      'share__content_types_list' => ApexShareDefaults::CONTENT_TYPES_LIST,
      'share__style' => ApexShareDefaults::STYLE,
      'share__size' => ApexShareDefaults::SIZE,
      'share__color_mode' => ApexShareDefaults::COLOR_MODE,
      'share__custom_color' => ApexShareDefaults::CUSTOM_COLOR,
      'share__heading' => ApexShareDefaults::HEADING,
      'share__new_window_on' => ApexShareDefaults::NEW_WINDOW_ON,
      'share__copy_link_on' => ApexShareDefaults::COPY_LINK_ON,
      'share__web_share_on' => ApexShareDefaults::WEB_SHARE_ON,
      'share__position' => ApexShareDefaults::POSITION,
      'share__shape' => ApexShareDefaults::SHAPE,
      'share__fill' => ApexShareDefaults::FILL,
      'share__tooltip_on' => ApexShareDefaults::TOOLTIP_ON,
      'share__separator_on' => ApexShareDefaults::SEPARATOR_ON,
      'share__print_on' => ApexShareDefaults::PRINT_ON,
      'share__qrcode_on' => ApexShareDefaults::QRCODE_ON,
      'share__entrance' => ApexShareDefaults::ENTRANCE,
      'share__hover' => ApexShareDefaults::HOVER,
      'share__scroll_toggle_on' => ApexShareDefaults::SCROLL_TOGGLE_ON,
      'share__float_visible_count' => ApexShareDefaults::FLOAT_VISIBLE_COUNT,
      'share__float_breakpoint_value'
        => ApexShareDefaults::FLOAT_BREAKPOINT_VALUE,
      'share__float_breakpoint_on' => ApexShareDefaults::FLOAT_BREAKPOINT_ON,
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

  /**
   * Every schema sequence is a list setting the drop handler normalizes.
   *
   * The dropper compares lists only, so a checkboxes value it is handed
   * un-normalized is never recognized as the default.
   */
  public function testEverySequenceIsNormalizedBeforeTheDrop(): void {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_share.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($schemaFile));
    $mapping = $schema['apex_apex_share.theme_settings']['mapping'];

    $sequences = [];
    foreach ($mapping as $key => $definition) {
      if (is_string($key) && ($definition['type'] ?? NULL) === 'sequence') {
        $sequences[] = $key;
      }
    }
    // Control: the schema declares sequences, so equality is not vacuous.
    $this->assertNotSame([], $sequences);

    $lists = ApexShareDefaults::LIST_SETTINGS;
    sort($sequences);
    sort($lists);
    $this->assertSame($sequences, $lists);
  }

  /**
   * The reset map's defaults are the schema's defaults.
   *
   * ApexShareDefaults::gatedSettings() is what the reset submit handler
   * writes back when a toggle goes off, so a value there that drifted from
   * the schema would silently "reset" a setting to the wrong number.
   */
  public function testGatedSettingsDefaultsMatchSchema(): void {
    $schemaFile = dirname(__DIR__, 3)
      . '/config/schema/apex_share.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($schemaFile));
    $mapping = $schema['apex_apex_share.theme_settings']['mapping'];

    foreach (ApexShareDefaults::gatedSettings() as $toggle => $gated) {
      $this->assertArrayHasKey(
        $toggle,
        $mapping,
        sprintf('Gating toggle "%s" is not in the schema.', $toggle),
      );

      foreach ($gated as $setting => $default) {
        if (!is_string($setting)) {
          continue;
        }
        $this->assertArrayHasKey(
          $setting,
          $mapping,
          sprintf('Gated setting "%s" is not in the schema.', $setting),
        );
        $this->assertSame(
          $mapping[$setting]['default_value'],
          $default,
          sprintf('Reset default for "%s" drifted from the schema.', $setting),
        );
      }
    }
  }

}
