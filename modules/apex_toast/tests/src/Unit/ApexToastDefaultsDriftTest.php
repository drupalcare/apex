<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Unit;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The schema and the settings form agree with ApexToastDefaults.
 *
 * The PHP reads the owner; YAML cannot, so this pins the schema and the form
 * to it.
 */
#[Group('apex_toast')]
final class ApexToastDefaultsDriftTest extends UnitTestCase {

  /**
   * Defaults and Range bounds equal the owner's.
   *
   * The Choice lists are pinned by ToastVocabularyDriftTest.
   */
  public function testTheSchemaMatchesTheOwner(): void {
    $schema = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/config/schema/apex_toast.schema.yml',
    ));
    $map = $schema['apex_apex_toast.theme_settings']['mapping'] ?? NULL;
    $this->assertIsArray($map, 'The schema root key moved.');

    $this->assertSame(ApexToastDefaults::ENABLED_ON, $map['toast__enabled_on']['default_value']);
    $this->assertSame(ApexToastDefaults::POSITION, $map['toast__position_value']['default_value']);
    $this->assertSame(ApexToastDefaults::ANIMATION, $map['toast__animation_value']['default_value']);
    $this->assertSame(ApexToastDefaults::DELAY, $map['toast__delay_value']['default_value']);
    $this->assertSame(ApexToastDefaults::DELAY_RANGE, $map['toast__delay_value']['constraints']['Range']);
    $this->assertSame(ApexToastDefaults::MAX_VISIBLE, $map['toast__max_visible_value']['default_value']);
    $this->assertSame(ApexToastDefaults::MAX_VISIBLE_RANGE, $map['toast__max_visible_value']['constraints']['Range']);
  }

  /**
   * The form offers exactly the owned positions and animations.
   */
  public function testTheFormOptionKeysMatchTheOwner(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/EventSubscriber/ThemeSettingsSubscriber.php',
    );

    $lists = [
      'toast__position_value' => ApexToastDefaults::POSITIONS,
      'toast__animation_value' => ApexToastDefaults::ANIMATIONS,
    ];
    foreach ($lists as $key => $owned) {
      $start = strpos($source, "'" . $key . "'");
      $this->assertNotFalse($start, $key . ' is not built by the form.');
      $options = (int) strpos($source, "'#options' => [", $start);
      $end = (int) strpos($source, ']', $options);
      preg_match_all("/'([a-z-]+)' =>/", substr($source, $options, $end - $options), $matches);
      $this->assertSame($owned, $matches[1], $key . ': the form options drifted.');
    }
  }

}
