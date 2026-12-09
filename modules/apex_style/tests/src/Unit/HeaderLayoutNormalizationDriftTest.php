<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_style\Service\Style\StylePreprocessor;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against a second legacy header-layout map appearing anywhere.
 *
 * `ApexStyleDefaults::HEADER_LAYOUT_LEGACY_MAP` is the one owner; the render
 * path (`StylePreprocessor`) and the settings form (`ThemeSettingsSubscriber`)
 * both call `ApexStyleDefaults::normalizeHeaderLayout()`. This test pins that
 * behavior and scans both consumer sources for a reintroduced legacy-map
 * literal, so a second copy cannot drift silently.
 *
 * @group apex_style
 */
#[Group('apex_style')]
final class HeaderLayoutNormalizationDriftTest extends UnitTestCase {

  /**
   * Every legacy and current value normalizes the same way everywhere.
   *
   * @param string $stored
   *   A value that might be found in stored theme-settings config.
   * @param string $expected
   *   The valid option it must resolve to.
   */
  #[DataProvider('valuesProvider')]
  public function testValueNormalizes(string $stored, string $expected): void {
    self::assertSame(
      $expected,
      ApexStyleDefaults::normalizeHeaderLayout($stored),
    );
  }

  /**
   * Data provider of legacy and current header layout values.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function valuesProvider(): array {
    return [
      'end -> flipped' => ['end', 'flipped'],
      'stacked-responsive -> default-stacked' => [
        'stacked-responsive',
        'default-stacked',
      ],
      'flipped-stacked -> default-stacked' => [
        'flipped-stacked',
        'default-stacked',
      ],
      'center-stacked -> default' => [
        'center-stacked',
        ApexStyleDefaults::HEADER_LAYOUT,
      ],
      'unrecognized -> default' => [
        'bogus-value',
        ApexStyleDefaults::HEADER_LAYOUT,
      ],
      'default -> default' => ['default', 'default'],
      'nav-center -> nav-center' => ['nav-center', 'nav-center'],
      'flipped -> flipped' => ['flipped', 'flipped'],
      'center -> center' => ['center', 'center'],
      'stacked -> stacked' => ['stacked', 'stacked'],
      'default-center -> default-center' => [
        'default-center',
        'default-center',
      ],
      'default-stacked -> default-stacked' => [
        'default-stacked',
        'default-stacked',
      ],
    ];
  }

  /**
   * Neither consumer keeps its own private normalizer method any more.
   *
   * Asserted by reflection, not by name-matching a comment, so only
   * `ApexStyleDefaults::normalizeHeaderLayout()` remains.
   */
  public function testNeitherConsumerOwnsAPrivateNormalizer(): void {
    foreach ([StylePreprocessor::class, ThemeSettingsSubscriber::class] as $class) {
      $reflection = new \ReflectionClass($class);
      foreach ($reflection->getMethods() as $method) {
        self::assertDoesNotMatchRegularExpression(
          '/^normalizeHeaderLayout/i',
          $method->getName(),
          sprintf(
            '%s::%s() re-introduces a private header-layout normalizer; '
            . 'ApexStyleDefaults::normalizeHeaderLayout() is the one owner.',
            $class,
            $method->getName(),
          ),
        );
      }
    }
  }

  /**
   * Neither consumer's source re-declares the three unique legacy keys.
   *
   * `stacked-responsive`, `flipped-stacked`, and `center-stacked` are
   * distinctive enough for a literal match (unlike `end`, also used for
   * unrelated flex-alignment options). A second `'stacked-responsive' =>`
   * literal in either consumer would be two owners of one fact.
   */
  public function testNeitherConsumerRedeclaresTheDistinctiveLegacyKeys(): void {
    $files = [
      dirname(__DIR__, 3) . '/src/Service/Style/StylePreprocessor.php',
      dirname(__DIR__, 3) . '/src/EventSubscriber/ThemeSettingsSubscriber.php',
    ];
    $distinctiveLegacyKeys = [
      'stacked-responsive',
      'flipped-stacked',
      'center-stacked',
    ];

    foreach ($files as $path) {
      self::assertFileExists($path, $path . ' moved; update this test.');
      $source = (string) file_get_contents($path);

      foreach ($distinctiveLegacyKeys as $legacyKey) {
        self::assertStringNotContainsString(
          "'" . $legacyKey . "'",
          $source,
          sprintf(
            '%s appears to re-declare the legacy header layout key "%s"; '
            . 'ApexStyleDefaults::HEADER_LAYOUT_LEGACY_MAP is the one owner.',
            basename($path),
            $legacyKey,
          ),
        );
      }

      self::assertStringContainsString(
        'ApexStyleDefaults::normalizeHeaderLayout(',
        $source,
        basename($path) . ' must call the one owner normalizer.',
      );
    }
  }

  /**
   * The schema's Choice list is exactly the owned option list.
   */
  public function testTheSchemaChoicesMatchTheOwnedOptions(): void {
    $schema = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 3) . '/config/schema/apex_style.schema.yml',
    ));
    $choices = NULL;
    foreach ($schema as $root) {
      $key = $root['mapping']['style__header_layout'] ?? NULL;
      if (is_array($key)) {
        $choices = $key['constraints']['Choice']['choices'] ?? NULL;
      }
    }
    $this->assertSame(ApexStyleDefaults::HEADER_LAYOUT_OPTIONS, $choices);
  }

}
