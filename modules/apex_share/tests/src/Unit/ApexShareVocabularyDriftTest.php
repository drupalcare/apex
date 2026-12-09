<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The share settings' fixed choices have one owner, and three readers agree.
 *
 * WHY THIS EXISTS. Five select settings (style, color mode, position,
 * entrance, hover) had no schema Choice, so a config import could store a
 * keyword that renders a class with no stylesheet (DEFECTS.md apex_share
 * #468, verified 2026-09-27). ApexShareDefaults::VOCABULARIES owns the
 * lists; this pins the schema and the settings form to them.
 */
#[Group('apex_share')]
final class ApexShareVocabularyDriftTest extends UnitTestCase {

  /**
   * Every schema Choice list equals its owning vocabulary.
   */
  public function testSchemaChoicesEqualTheVocabularies(): void {
    $schema = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/config/schema/apex_share.schema.yml',
    ));
    $mapping = reset($schema)['mapping'] ?? NULL;
    $this->assertIsArray($mapping);

    foreach (ApexShareDefaults::VOCABULARIES as $key => $owned) {
      $this->assertSame(
        $owned,
        $mapping[$key]['constraints']['Choice']['choices'] ?? NULL,
        $key . ': the schema Choice list disagrees with ApexShareDefaults.',
      );
    }
  }

  /**
   * The settings form offers exactly the owned values, in the same order.
   *
   * Read from the subscriber's source: the options are literal arrays next to
   * translated labels, so the keys are what can drift.
   */
  public function testFormOptionKeysEqualTheVocabularies(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/EventSubscriber/ThemeSettingsSubscriber.php',
    );

    $checked = 0;
    foreach (ApexShareDefaults::VOCABULARIES as $key => $owned) {
      $start = strpos($source, "'" . $key . "'");
      $this->assertNotFalse($start, $key . ' is not built by the form.');
      $options = strpos($source, "'#options' => [", $start);
      $end = strpos($source, ']', (int) $options);
      preg_match_all(
        "/'([a-z_]+)' =>/",
        substr($source, (int) $options, $end - (int) $options),
        $matches,
      );
      $this->assertSame($owned, $matches[1], $key . ': form options drifted.');
      $checked++;
    }

    // Control: zero keys checked and zero mismatches look the same.
    $this->assertSame(count(ApexShareDefaults::VOCABULARIES), $checked);
  }

}
