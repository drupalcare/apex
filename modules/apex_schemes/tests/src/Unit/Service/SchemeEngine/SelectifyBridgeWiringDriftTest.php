<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Everything that writes a scheme stylesheet is fed the Selectify bridge.
 *
 * A bridge wired into only one of the two services that generate scheme CSS
 * (`CustomSchemeCssGenerator` but not `YamlColorSchemeProvider`, which writes
 * the fifty predefined templates) leaves the feature absent on most real
 * sites, and nothing else sees it: the service's own test, PHPStan, PHPCS,
 * the container and the page all pass; the only symptom is a `<select>`
 * keeping its light chrome on a dark ground.
 *
 * The rule is derived, not a list of two service ids: any class that calls
 * `cssFileManager->write()` writes a scheme stylesheet and must be handed the
 * bridge, so a fourth generator is graded the moment it writes a file.
 *
 * Not asserted: that the bridge emits anything (`SelectifyBridgeCssServiceTest`
 * owns that), nor that signature schemes carry the block:
 * `SignatureSchemeProvider` ships finished stylesheets and never calls a
 * generator, so the derivation excludes it.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
final class SelectifyBridgeWiringDriftTest extends TestCase {

  /**
   * The service every scheme-stylesheet generator must be given.
   */
  private const BRIDGE = '@apex_schemes.selectify_bridge_css';

  /**
   * The call that identifies a class as writing a scheme stylesheet.
   */
  private const WRITE_CALL = 'cssFileManager->write(';

  /**
   * A class that must NOT receive the bridge, proving the test discriminates.
   *
   * It generates colors, never files; otherwise "everything has the bridge"
   * would pass against a services.yml that handed it to every service.
   */
  private const NON_GENERATOR = 'ColorHarmonyGenerator';

  /**
   * Every stylesheet generator receives the bridge.
   */
  public function testEveryCssGeneratorIsFedTheBridge(): void {
    $generators = $this->generatorClasses();
    $arguments = $this->serviceArgumentsByClass();

    $this->assertGreaterThanOrEqual(
      2,
      count($generators),
      'Fewer than two scheme-CSS generators found by scanning for "'
      . self::WRITE_CALL . '". Both CustomSchemeCssGenerator and '
      . 'YamlColorSchemeProvider write stylesheets, so a smaller number means '
      . 'the scan is broken and every assertion below passes vacuously.',
    );
    $this->assertNotEmpty(
      $arguments,
      'No service definitions parsed out of apex_schemes.services.yml.',
    );

    foreach ($generators as $class => $file) {
      $this->assertArrayHasKey(
        $class,
        $arguments,
        $class . ' writes a scheme stylesheet (' . $file . ') but has no '
        . 'service definition in apex_schemes.services.yml.',
      );
      $this->assertContains(
        self::BRIDGE,
        $arguments[$class],
        $class . ' writes a scheme stylesheet but is not given '
        . self::BRIDGE . '. Every generated scheme carries Selectify\'s '
        . 'variables — the predefined templates and the custom schemes '
        . 'alike — so a generator without the bridge produces stylesheets '
        . 'where the feature is silently missing. This is the exact wiring '
        . 'that shipped broken: the service was correct and reached only one '
        . 'of the two generators.',
      );
    }
  }

  /**
   * A service that writes no stylesheet is not given the bridge.
   *
   * The negative control.
   */
  public function testANonGeneratorIsNotFedTheBridge(): void {
    $arguments = $this->serviceArgumentsByClass();
    $match = NULL;
    foreach ($arguments as $class => $args) {
      if (str_ends_with($class, '\\' . self::NON_GENERATOR)) {
        $match = $args;
        break;
      }
    }

    $this->assertNotNull(
      $match,
      self::NON_GENERATOR . ' was not found in apex_schemes.services.yml, so '
      . 'this control proves nothing. Point it at another non-generator.',
    );
    $this->assertNotContains(
      self::BRIDGE,
      $match,
      self::NON_GENERATOR . ' generates colors, not files, and should not '
      . 'receive the bridge. If it does, the rule above is no longer '
      . 'discriminating between generators and everything else.',
    );
  }

  /**
   * Classes that write a scheme stylesheet, keyed by fully-qualified name.
   *
   * @return array<string, string>
   *   Class name => the file it was found in.
   */
  private function generatorClasses(): array {
    $found = [];
    $src = $this->moduleRoot() . '/src';
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
      $path = (string) $file;
      if (!str_ends_with($path, '.php')) {
        continue;
      }
      $contents = file_get_contents($path);
      if (!is_string($contents)
        || !str_contains($contents, self::WRITE_CALL)) {
        continue;
      }
      $class = $this->classNameFrom($contents);
      if ($class !== NULL) {
        $found[$class] = basename($path);
      }
    }

    return $found;
  }

  /**
   * The fully-qualified class name declared in a PHP source string.
   *
   * @param string $contents
   *   The file's contents.
   *
   * @return string|null
   *   The FQCN, or NULL when the file declares no class.
   */
  private function classNameFrom(string $contents): ?string {
    $namespace = preg_match('/^namespace\s+([^;]+);/m', $contents, $n) === 1
      ? trim($n[1])
      : '';
    if (preg_match('/^(?:final\s+)?class\s+(\w+)/m', $contents, $c) !== 1) {
      return NULL;
    }

    return $namespace === '' ? $c[1] : $namespace . '\\' . $c[1];
  }

  /**
   * Service arguments from apex_schemes.services.yml, keyed by class.
   *
   * @return array<string, list<string>>
   *   Class name => its argument list, as written.
   */
  private function serviceArgumentsByClass(): array {
    $path = $this->moduleRoot() . '/apex_schemes.services.yml';
    $this->assertFileExists($path);

    // PARSE_CUSTOM_TAGS is required: service files use `!tagged_iterator`,
    // which the parser otherwise throws on. Tagged values come back as
    // TaggedValue objects and the is_string() filter below drops them; a tagged
    // argument is never the bridge.
    $parsed = Yaml::parseFile($path, Yaml::PARSE_CUSTOM_TAGS);
    $services = is_array($parsed) && is_array($parsed['services'] ?? NULL)
      ? $parsed['services']
      : [];

    $byClass = [];
    foreach ($services as $definition) {
      if (!is_array($definition) || !is_string($definition['class'] ?? NULL)) {
        continue;
      }
      $args = [];
      foreach ((array) ($definition['arguments'] ?? []) as $argument) {
        if (is_string($argument)) {
          $args[] = $argument;
        }
      }
      $byClass[$definition['class']] = $args;
    }

    return $byClass;
  }

  /**
   * The apex_schemes module root.
   *
   * @return string
   *   Absolute path.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 5);
  }

}
