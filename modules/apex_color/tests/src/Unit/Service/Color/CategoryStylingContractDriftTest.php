<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A category id added to the config must be styled, or it renders unstyled.
 *
 * The category ids are config data that three stylesheets in three modules
 * hard-code by name, and the class carrying them into the DOM is built from
 * the config key by JavaScript (`live-editor.js:553` writes
 * `apex-color-field--${groupKey}`). A fifth category in
 * `apex_color.fields.yml` would render with no border, swatch or legend color,
 * and nothing would error.
 *
 * CSS cannot read a YAML key, so the copies are structural and get pinned
 * rather than deduplicated. What each file needs:
 * - `modules/apex/css/admin-color-picker.css`:
 *   `.apex-color-field__wrapper--{id}`
 * - `apex_schemes/css/admin/admin-scheme-form.css`:
 *   `.apex-color-legend__color--{id}` (the wrapper selector is owned by
 *   `admin-color-picker.css`, which `apex_schemes/scheme-form` depends on)
 * - `apex_color_editor/css/live-editor.css`: `.apex-color-field--{id}`
 *
 * @group apex_color
 */
#[Group('apex_color')]
final class CategoryStylingContractDriftTest extends TestCase {

  /**
   * Every category the config declares is styled in all three stylesheets.
   */
  public function testEveryCategoryIsStyledEverywhereItIsRendered(): void {
    $categories = $this->categories();

    // Control: an empty roster would make the loop assert nothing.
    $this->assertNotEmpty($categories, 'The config declares categories.');

    foreach ($this->stylesheets() as $label => [$path, $patterns]) {
      $css = $this->read($path, $label);
      foreach ($categories as $id) {
        foreach ($patterns as $pattern) {
          $selector = str_replace('{id}', $id, $pattern);
          $this->assertStringContainsString(
            $selector,
            $css,
            "Category '" . $id . "' is declared in apex_color.fields.yml but "
            . $label . ' has no `' . $selector . '` rule. The class reaches '
            . 'the DOM regardless — live-editor.js builds it from the config '
            . 'key — so that category renders unstyled and nothing reports it.',
          );
        }
      }
    }
  }

  /**
   * The control: a category that does not exist is styled nowhere.
   *
   * Without this, a substring match that found everything would satisfy the
   * test above.
   */
  public function testAnUndeclaredCategoryIsFoundInNoStylesheet(): void {
    $this->assertNotContains(
      'ghostcategory',
      $this->categories(),
      'The control id must genuinely not be a real category.',
    );

    foreach ($this->stylesheets() as $label => [$path, $patterns]) {
      $css = $this->read($path, $label);
      foreach ($patterns as $pattern) {
        $this->assertStringNotContainsString(
          str_replace('{id}', 'ghostcategory', $pattern),
          $css,
          $label . ' matched a category that does not exist, so the search '
          . 'above proves nothing.',
        );
      }
    }
  }

  /**
   * Returns the category ids the config declares.
   *
   * @return list<string>
   *   Category ids.
   */
  private function categories(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex_color.fields.yml';
    $this->assertFileExists($path, 'Expected the shipped config at ' . $path);

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertIsArray($decoded['fields_by_category'] ?? NULL);

    return array_map('strval', array_keys($decoded['fields_by_category']));
  }

  /**
   * Returns each stylesheet and the selector shapes it must carry.
   *
   * @return array<string, array{0: string, 1: list<string>}>
   *   Label => [absolute path, selector patterns with a `{id}` placeholder].
   */
  private function stylesheets(): array {
    $apex = dirname(__DIR__, 7);

    return [
      'the parent module\'s admin-color-picker.css' => [
        $apex . '/css/admin-color-picker.css',
        ['.apex-color-field__wrapper--{id}'],
      ],
      'apex_schemes\' admin-scheme-form.css' => [
        $apex . '/modules/apex_schemes/css/admin/admin-scheme-form.css',
        ['.apex-color-legend__color--{id}'],
      ],
      'apex_color_editor\'s live-editor.css' => [
        $apex . '/modules/apex_color_editor/css/live-editor.css',
        ['.apex-color-field--{id}'],
      ],
    ];
  }

  /**
   * Reads a stylesheet, failing loudly when it has moved.
   *
   * @param string $path
   *   Absolute path.
   * @param string $label
   *   Human label for the failure message.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path, string $label): string {
    $this->assertFileExists($path, $label . ' is not at ' . $path);
    $css = file_get_contents($path);
    $this->assertIsString($css);
    $this->assertNotSame('', $css, $label . ' is empty.');

    return $css;
  }

}
