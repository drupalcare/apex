<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_subtheme_helper\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\apex_subtheme_helper\Subtheme\ApexGovernment;
use Drupal\apex_subtheme_helper\Subtheme\SubthemeInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Each sub-theme handler service, its class and its theme agree.
 *
 * SubthemeHandlers binds a theme to its handler by the service id suffix
 * (apex_subtheme_helper.subtheme.<theme>). This test fails when:
 * - a service tagged apex_subtheme_helper.subtheme has an id suffix that is
 *   not its class's THEME constant;
 * - that theme has no themes/<THEME>/<THEME>.info.yml;
 * - that info.yml lacks the dependency apex:apex_subtheme_helper, or its
 *   base theme chain does not reach apex_theme;
 * - a class in src/Subtheme/ implementing SubthemeInterface has no service.
 *
 * The checker takes the services array and the theme info as arguments, so
 * the controls feed it known-bad input without touching the module's files.
 *
 * Plan: plan-apex-subtheme-helper.html (2026-12-05), section 6, T2.
 */
#[Group('apex_subtheme_helper')]
final class SubthemeClassThemeDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The tag every handler service carries.
   */
  private const TAG = 'apex_subtheme_helper.subtheme';

  /**
   * The id prefix of every handler service; the theme name follows it.
   */
  private const PREFIX = 'apex_subtheme_helper.subtheme.';

  /**
   * The info.yml dependency that makes a theme require this module.
   */
  private const DEPENDENCY = 'apex:apex_subtheme_helper';

  /**
   * The base theme every served sub-theme chain must reach.
   */
  private const ROOT_THEME = 'apex_theme';

  /**
   * The namespace of the classes in src/Subtheme/.
   */
  private const SUBTHEME_NAMESPACE = 'Drupal\\apex_subtheme_helper\\Subtheme\\';

  /**
   * The module's services, classes and themes agree.
   */
  public function testServicesClassesAndThemesAgree(): void {
    $services = $this->moduleServices();
    $classes = $this->subthemeClasses();
    $themes = $this->themeInfo();

    // Coverage: there is something to check on each side.
    $this->assertNotSame([], $classes, 'src/Subtheme/ must hold handler classes.');
    $this->assertNotSame([], self::taggedServices($services), 'The services file must tag handlers.');
    $this->assertArrayHasKey(self::ROOT_THEME, $themes);

    $problems = self::problems($services, $themes, $classes);
    $this->assertSame([], $problems, implode("\n", $problems));
  }

  /**
   * Control: an id suffix naming no theme and not the class's THEME is red.
   */
  public function testControlUnknownThemeSuffix(): void {
    $services = [
      self::PREFIX . 'apex_nope' => [
        'class' => ApexGovernment::class,
        'tags' => [['name' => self::TAG]],
      ],
    ];
    $problems = self::problems($services, $this->themeInfo(), []);

    $this->assertNotSame([], $problems);
    $joined = implode("\n", $problems);
    $this->assertStringContainsString('apex_nope', $joined);
    $this->assertStringContainsString('is not the THEME constant', $joined);
    $this->assertStringContainsString('themes/apex_nope/apex_nope.info.yml', $joined);
  }

  /**
   * Control: a handler class with no service is red.
   */
  public function testControlClassWithoutService(): void {
    $problems = self::problems([], $this->themeInfo(), [ApexGovernment::class]);

    $this->assertSame([ApexGovernment::class . ' implements SubthemeInterface but no tagged service names it.'], $problems);
  }

  /**
   * Control: a theme without the dependency or the apex_theme chain is red.
   */
  public function testControlThemeInfo(): void {
    $handler = new class() {
      public const THEME = 'apex_lone';
    };
    $services = [
      self::PREFIX . 'apex_lone' => [
        'class' => get_class($handler),
        'tags' => [['name' => self::TAG]],
      ],
    ];
    $themes = [
      'apex_lone' => ['base theme' => 'stable9', 'dependencies' => ['apex:apex']],
      self::ROOT_THEME => ['base theme' => FALSE],
    ];
    $joined = implode("\n", self::problems($services, $themes, []));

    $this->assertStringContainsString('lacks the dependency ' . self::DEPENDENCY, $joined);
    $this->assertStringContainsString('does not reach apex_theme', $joined);

    // The same theme made right passes: the control can also go green.
    $themes['apex_lone'] = ['base theme' => self::ROOT_THEME, 'dependencies' => [self::DEPENDENCY]];
    $this->assertSame([], self::problems($services, $themes, []));
  }

  /**
   * Returns every disagreement between services, classes and themes.
   *
   * @param array<string, mixed> $services
   *   The `services` map of a services.yml file.
   * @param array<string, array<string, mixed>> $themes
   *   Parsed info.yml per theme folder name.
   * @param list<class-string> $classes
   *   Classes in src/Subtheme/ that implement SubthemeInterface.
   *
   * @return list<string>
   *   One line per problem; empty when everything agrees.
   */
  public static function problems(array $services, array $themes, array $classes): array {
    $problems = [];
    $served = [];

    foreach (self::taggedServices($services) as $id => $definition) {
      if (!str_starts_with($id, self::PREFIX)) {
        $problems[] = sprintf('%s is tagged %s but its id does not start with %s.', $id, self::TAG, self::PREFIX);
        continue;
      }
      $suffix = substr($id, strlen(self::PREFIX));
      $class = is_string($definition['class'] ?? NULL) ? $definition['class'] : $id;
      $served[] = ltrim($class, '\\');

      $theme = NULL;
      if (!class_exists($class)) {
        $problems[] = sprintf('%s: class %s does not exist.', $id, $class);
      }
      else {
        $constant = (new \ReflectionClass($class))->getConstant('THEME');
        if (!is_string($constant)) {
          $problems[] = sprintf('%s: class %s has no string THEME constant.', $id, $class);
        }
        else {
          $theme = $constant;
          if ($constant !== $suffix) {
            $problems[] = sprintf("%s: id suffix '%s' is not the THEME constant '%s' of %s.", $id, $suffix, $constant, $class);
          }
        }
      }

      foreach (array_unique(array_filter([$suffix, $theme])) as $name) {
        foreach (self::themeProblems($id, $name, $themes) as $problem) {
          $problems[] = $problem;
        }
      }
    }

    foreach ($classes as $class) {
      if (!in_array(ltrim($class, '\\'), $served, TRUE)) {
        $problems[] = sprintf('%s implements SubthemeInterface but no tagged service names it.', $class);
      }
    }

    return $problems;
  }

  /**
   * Checks one theme's info: present, depends on the helper, built on APEX.
   *
   * @param string $id
   *   The service id, for messages.
   * @param string $theme
   *   The theme machine name.
   * @param array<string, array<string, mixed>> $themes
   *   Parsed info.yml per theme folder name.
   *
   * @return list<string>
   *   Problems found.
   */
  private static function themeProblems(string $id, string $theme, array $themes): array {
    if (!isset($themes[$theme])) {
      return [sprintf('%s: themes/%s/%s.info.yml does not exist.', $id, $theme, $theme)];
    }
    $problems = [];
    $dependencies = $themes[$theme]['dependencies'] ?? [];
    if (!is_array($dependencies) || !in_array(self::DEPENDENCY, $dependencies, TRUE)) {
      $problems[] = sprintf('%s: themes/%s/%s.info.yml lacks the dependency %s.', $id, $theme, $theme, self::DEPENDENCY);
    }

    $current = $theme;
    $seen = [];
    while ($current !== self::ROOT_THEME) {
      $seen[] = $current;
      $base = $themes[$current]['base theme'] ?? NULL;
      if (!is_string($base) || !isset($themes[$base]) || in_array($base, $seen, TRUE)) {
        $problems[] = sprintf('%s: the base theme chain of %s does not reach apex_theme (stops at %s).', $id, $theme, $current);
        break;
      }
      $current = $base;
    }

    return $problems;
  }

  /**
   * Filters a services map to the definitions tagged as handlers.
   *
   * @param array<string, mixed> $services
   *   The `services` map.
   *
   * @return array<string, array<string, mixed>>
   *   Tagged definitions by service id.
   */
  private static function taggedServices(array $services): array {
    $tagged = [];
    foreach ($services as $id => $definition) {
      if (!is_string($id) || !is_array($definition)) {
        continue;
      }
      foreach ($definition['tags'] ?? [] as $tag) {
        $name = is_array($tag) ? ($tag['name'] ?? NULL) : $tag;
        if ($name === self::TAG) {
          $tagged[$id] = $definition;
          break;
        }
      }
    }
    return $tagged;
  }

  /**
   * Reads the module's own services map.
   *
   * @return array<string, mixed>
   *   The `services` map.
   */
  private function moduleServices(): array {
    $file = $this->moduleRoot() . '/apex_subtheme_helper.services.yml';
    $this->assertFileExists($file);
    $parsed = Yaml::parseFile($file);
    $this->assertIsArray($parsed);
    $this->assertIsArray($parsed['services'] ?? NULL);
    return $parsed['services'];
  }

  /**
   * Lists the concrete classes in src/Subtheme/ implementing the interface.
   *
   * @return list<class-string>
   *   Class names.
   */
  private function subthemeClasses(): array {
    $classes = [];
    foreach (glob($this->moduleRoot() . '/src/Subtheme/*.php') ?: [] as $file) {
      $class = self::SUBTHEME_NAMESPACE . basename($file, '.php');
      $this->assertTrue(class_exists($class) || interface_exists($class), sprintf('%s must autoload as %s.', $file, $class));
      $reflection = new \ReflectionClass($class);
      if ($reflection->isInstantiable() && $reflection->implementsInterface(SubthemeInterface::class)) {
        $classes[] = $class;
      }
    }
    return $classes;
  }

  /**
   * Parses every themes/<name>/<name>.info.yml of the monorepo.
   *
   * @return array<string, array<string, mixed>>
   *   Info by theme folder name.
   */
  private function themeInfo(): array {
    $root = self::requireMonorepoRoot();
    $info = [];
    foreach (array_filter(glob($root . '/themes/*') ?: [], 'is_dir') as $dir) {
      $name = basename($dir);
      $file = $dir . '/' . $name . '.info.yml';
      if (is_file($file)) {
        $parsed = Yaml::parseFile($file);
        $info[$name] = is_array($parsed) ? $parsed : [];
      }
    }
    return $info;
  }

  /**
   * Returns the module directory.
   */
  private function moduleRoot(): string {
    // tests/src/Unit -> tests/src -> tests -> the module.
    return dirname(__DIR__, 3);
  }

}
