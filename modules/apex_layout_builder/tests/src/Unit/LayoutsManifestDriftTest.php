<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Unit;

use Drupal\apex_layout_builder\Plugin\Layout\ApexLayoutBase;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * The `apex_layout_builder.layouts.yml` file names classes by STRING.
 *
 * Six layouts each name a PHP class and a template path as plain text that
 * nothing else checks; the breakage would appear only when a site builder
 * places the layout.
 *
 * - `class:` a renamed Layout plugin class still parses but is a fatal at
 *   instantiation.
 * - `template:` the plugin builds and Twig cannot find the template.
 * - `regions:` a region never printed by its template is a slot the UI
 *   offers and then silently drops at render.
 * - The fixture's copy, `LayoutBuilderSectionTrait::LAYOUT_REGIONS`,
 *   restates the region map deliberately (deriving it would be circular), so
 *   it is pinned here.
 *
 * Unit tier: reading a manifest needs no bootstrapped site.
 *
 * @group apex_layout_builder
 */
#[Group('apex_layout_builder')]
final class LayoutsManifestDriftTest extends UnitTestCase {

  /**
   * Every declared class exists and extends the module's own base.
   */
  public function testEveryLayoutClassResolves(): void {
    foreach ($this->manifest() as $id => $definition) {
      $class = $definition['class'] ?? NULL;
      $this->assertIsString($class, $id . ' declares a class.');

      $this->assertTrue(
        class_exists($class),
        "The layout '" . $id . "' names the class " . $class . ', which does '
        . 'not exist. The YAML still parses and the plugin still appears in '
        . 'the Layout Builder UI — it fails when a builder picks it.',
      );
      $this->assertTrue(
        is_a($class, ApexLayoutBase::class, TRUE),
        "The layout '" . $id . "' names " . $class . ', which is not an '
        . 'ApexLayoutBase. The shared padding/gap/breakpoint handling lives '
        . 'there, so a layout outside that hierarchy silently loses it.',
      );
    }
  }

  /**
   * Every declared template path resolves to a file that exists.
   */
  public function testEveryTemplateResolves(): void {
    foreach ($this->manifest() as $id => $definition) {
      $template = $definition['template'] ?? NULL;
      $this->assertIsString($template, $id . ' declares a template.');

      $path = $this->moduleRoot() . '/' . $template . '.html.twig';
      $this->assertFileExists(
        $path,
        "The layout '" . $id . "' points at " . $template . ', which is not '
        . 'on disk. Drupal appends .html.twig to this path, so a renamed or '
        . 'moved template leaves the definition valid and the render fatal.',
      );
    }
  }

  /**
   * Every declared region is actually printed by its own template.
   */
  public function testEveryDeclaredRegionIsRendered(): void {
    foreach ($this->manifest() as $id => $definition) {
      $declared = array_keys($definition['regions'] ?? []);
      $this->assertNotEmpty($declared, $id . ' declares regions.');

      $source = (string) file_get_contents(
        $this->moduleRoot() . '/' . $definition['template'] . '.html.twig',
      );

      foreach ($declared as $region) {
        // Recursive domain guard: gate the non-string key before using it.
        if (!is_string($region)) {
          continue;
        }
        // Matched without a following "(" so a method call such as
        // content.addClass() cannot masquerade as a region named "add".
        $this->assertMatchesRegularExpression(
          '/content\.' . preg_quote($region, '/') . '\b(?!\s*\()/',
          $source,
          "The layout '" . $id . "' declares the region '" . $region . "' but "
          . 'its template never prints it. Layout Builder will offer that '
          . 'slot, accept blocks into it, and drop them at render with no '
          . 'error — the block is saved and simply never appears.',
        );
      }
    }
  }

  /**
   * The Functional fixture's region map still matches the manifest.
   */
  public function testTheFixtureCopyStillMatchesTheManifest(): void {
    $fixture = (new \ReflectionClassConstant(
      'Drupal\Tests\apex_layout_builder\Traits\LayoutBuilderSectionTrait',
      'LAYOUT_REGIONS',
    ))->getValue();

    $manifest = [];
    foreach ($this->manifest() as $id => $definition) {
      $manifest[$id] = array_keys($definition['regions'] ?? []);
    }

    // Control: both sides must be non-empty before a difference means
    // anything. Two empty maps compare equal.
    $this->assertNotEmpty($fixture, 'The fixture declares a region map.');
    $this->assertNotEmpty($manifest, 'The manifest declares layouts.');

    ksort($fixture);
    ksort($manifest);

    $this->assertSame(
      $manifest,
      $fixture,
      'LayoutBuilderSectionTrait::LAYOUT_REGIONS and '
      . 'apex_layout_builder.layouts.yml disagree. The copy in the fixture is '
      . 'DELIBERATE — deriving it would make the fixture circular — so it has '
      . 'to be pinned instead. Left un-pinned, the fixture builds sections '
      . 'against region names that no longer ship, and roughly forty '
      . 'Functional tests go on passing against a shape no site can produce.',
    );
  }

  /**
   * Decodes the layouts manifest.
   *
   * @return array<string, array<string, mixed>>
   *   Layout definitions keyed by plugin ID.
   */
  private function manifest(): array {
    $path = $this->moduleRoot() . '/apex_layout_builder.layouts.yml';
    // Fail loudly: an empty map would make every foreach pass.
    $this->assertFileExists($path, 'The layouts manifest is at ' . $path);

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertNotEmpty($decoded, 'The manifest declares layouts.');

    return $decoded;
  }

  /**
   * Absolute path to this module's root.
   *
   * @return string
   *   The directory.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

}
