<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The platform list agrees in all three places that hold it.
 *
 * `social__links.*.platform` is checked by config schema, while the SDC
 * component `apex_social:icon` declares `platform` as an enum; an unlisted
 * value passes config checks but fails rendering with
 * `InvalidComponentException`. Config schema cannot read a PHP service or
 * another YAML file, so the schema `Choice` copy cannot be designed away and
 * gets this drift test.
 *
 * The registry holds 17 platforms and the component enum 18; the extra is
 * `custom`, handled by `SocialIconsBlock` on its own branch. The invariant is
 * `registry + custom === component enum === schema Choice`.
 */
#[Group('apex_social')]
final class SocialPlatformEnumDriftTest extends TestCase {

  /**
   * The platform handled outside the registry, by name so it is not a magic 1.
   */
  private const REGISTRY_EXEMPT = 'custom';

  /**
   * The config schema's Choice list for the platform key.
   *
   * @return array<int, string>
   *   Platform machine names, sorted.
   */
  private function schemaChoices(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_social.schema.yml';
    self::assertFileExists($file, 'The apex_social config schema is missing.');
    $doc = Yaml::parseFile($file);
    $links = $doc['block.settings.apex_social_icons']['mapping']['social__links'];
    $platform = $links['sequence']['mapping']['platform'] ?? [];
    $choices = $platform['constraints']['Choice']['choices'] ?? NULL;
    self::assertIsArray($choices, sprintf(
      'platform has no Choice constraint in %s. Without it an unknown '
      . 'platform is valid config that throws InvalidComponentException at '
      . 'render and returns HTTP 500.',
      basename($file),
    ));
    sort($choices);

    return $choices;
  }

  /**
   * The component's declared enum for the platform prop.
   *
   * @return array<int, string>
   *   Platform machine names, sorted.
   */
  private function componentEnum(): array {
    $files = glob(dirname(__DIR__, 3) . '/components/*/*.component.yml') ?: [];
    foreach ($files as $file) {
      $enum = Yaml::parseFile($file)['props']['properties']['platform']['enum'] ?? NULL;
      if (is_array($enum)) {
        sort($enum);
        return $enum;
      }
    }
    self::fail('No component declares a platform enum; the scan is looking in the wrong place.');
  }

  /**
   * The registry's platform keys, read from its shipped source.
   *
   * @return array<int, string>
   *   Platform machine names, sorted.
   */
  private function registryPlatforms(): array {
    // Read the data file: `PlatformRegistry` loads `config/platforms.yml`
    // (PlatformRegistry.php:92) and holds no list itself.
    $file = dirname(__DIR__, 3) . '/config/platforms.yml';
    self::assertFileExists($file, sprintf(
      'The registry data file is missing at %s. PlatformRegistry loads its '
      . 'platforms from there, so without it this test proves nothing.',
      $file,
    ));
    $names = array_keys(Yaml::parseFile($file) ?? []);
    sort($names);

    return $names;
  }

  /**
   * The control: all three sources are actually being read.
   *
   * Two empty lists would pass every assertion below while proving nothing.
   */
  public function testAllThreeSourcesAreRead(): void {
    self::assertGreaterThan(10, count($this->schemaChoices()), 'Schema Choice list looks empty.');
    self::assertGreaterThan(10, count($this->componentEnum()), 'Component enum looks empty.');
    self::assertGreaterThan(10, count($this->registryPlatforms()), 'Registry list looks empty.');
  }

  /**
   * The config schema Choice matches the component enum exactly.
   */
  public function testSchemaChoiceMatchesTheComponentEnum(): void {
    self::assertSame($this->componentEnum(), $this->schemaChoices(), sprintf(
      "The config schema Choice and the component enum disagree.\n"
      . "  only in component: %s\n  only in schema:    %s\n"
      . 'A value the component rejects but the schema accepts is an HTTP 500 '
      . 'waiting for someone to save it.',
      implode(', ', array_diff($this->componentEnum(), $this->schemaChoices())) ?: '-',
      implode(', ', array_diff($this->schemaChoices(), $this->componentEnum())) ?: '-',
    ));
  }

  /**
   * The registry plus `custom` accounts for the whole component enum.
   */
  public function testRegistryPlusCustomMatchesTheComponentEnum(): void {
    $expected = $this->componentEnum();
    $actual = $this->registryPlatforms();
    $actual[] = self::REGISTRY_EXEMPT;
    $actual = array_values(array_unique($actual));
    sort($actual);

    self::assertSame($expected, $actual, sprintf(
      "The registry and the component enum disagree.\n"
      . "  in the enum but not the registry (and not '%s'): %s\n"
      . "  in the registry but not the enum: %s",
      self::REGISTRY_EXEMPT,
      implode(', ', array_diff($expected, $actual)) ?: '-',
      implode(', ', array_diff($actual, $expected)) ?: '-',
    ));
  }

  /**
   * The block's default rows cover exactly the registry's platforms.
   *
   * `SocialIconsBlock::getDefaultLinks()` is private with literal keys, so
   * it is read from the source.
   */
  public function testTheBlockDefaultsCoverTheRegistry(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/Plugin/Block/SocialIconsBlock.php',
    );
    $start = strpos($source, 'function getDefaultLinks');
    self::assertNotFalse($start, 'getDefaultLinks() moved.');
    $open = (int) strpos($source, '$defaults = [', $start);
    $close = (int) strpos($source, '];', $open);
    preg_match_all("/'([a-z]+)' =>/", substr($source, $open, $close - $open), $m);
    $defaults = $m[1];
    sort($defaults);

    self::assertGreaterThan(10, count($defaults), 'No default rows were read.');
    self::assertSame($this->registryPlatforms(), $defaults, sprintf(
      "getDefaultLinks() and config/platforms.yml disagree.\n  only in the block: %s\n  only in the registry: %s",
      implode(', ', array_diff($defaults, $this->registryPlatforms())) ?: '-',
      implode(', ', array_diff($this->registryPlatforms(), $defaults)) ?: '-',
    ));
  }

  /**
   * Every registry platform has its brand color variable in icons.css.
   *
   * The SVGs paint with `var(--apex-social-<platform>)`, so a platform with no
   * declaration renders an icon with no fill.
   */
  public function testEveryPlatformHasItsColorVariable(): void {
    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/components/icons/icons.css',
    );
    $missing = [];
    foreach ($this->registryPlatforms() as $platform) {
      if (!str_contains($css, '--apex-social-' . $platform . ':')) {
        $missing[] = $platform;
      }
    }

    self::assertSame([], $missing, 'Platforms with no --apex-social-* color in icons.css: ' . implode(', ', $missing));
  }

}
