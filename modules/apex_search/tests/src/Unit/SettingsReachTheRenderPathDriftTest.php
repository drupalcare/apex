<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every declared setting is reachable, read, and answered by a CSS rule.
 *
 * SearchDefaultsDriftTest proves the copies of each default agree; agreeing is
 * not working. This checks the chain, one assertion per link so a failure
 * names which one broke:
 *
 *   schema key -> form field -> hook reads it -> CSS rule for the emitted class
 *
 * It is source-derived, so it proves each link exists but not that the
 * rendered result changes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SettingsReachTheRenderPathDriftTest extends TestCase {

  /**
   * Reads a PHP file under the module root with its comments removed.
   *
   * Comments are stripped because a raw substring search cannot tell a live
   * read from a docblock sentence about one, and a setting discussed in a
   * comment but read nowhere is the defect this file catches.
   *
   * @param string $relative
   *   Path relative to the module directory.
   *
   * @return string
   *   The file's PHP code, with comments and docblocks removed.
   */
  private static function readCode(string $relative): string {
    $source = self::read($relative);
    $code = '';
    foreach (token_get_all($source) as $token) {
      if (is_array($token)) {
        if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
          continue;
        }
        $code .= $token[1];
        continue;
      }
      $code .= $token;
    }

    return $code;
  }

  /**
   * Reads a file under the module root verbatim.
   *
   * @param string $relative
   *   Path relative to the module directory.
   *
   * @return string
   *   The file contents.
   */
  private static function read(string $relative): string {
    $path = dirname(__DIR__, 3) . '/' . $relative;
    self::assertFileExists($path, sprintf(
      'Control: %s must exist for this test to measure anything.',
      $relative,
    ));

    return (string) file_get_contents($path);
  }

  /**
   * Every setting key the config schema declares.
   *
   * @return list<string>
   *   The setting names, for example `search__summary_on`.
   */
  private static function declaredKeys(): array {
    $parsed = Yaml::decode(
      self::read('config/schema/apex_search.schema.yml'),
    );
    $mapping = $parsed['apex_apex_search.theme_settings']['mapping'] ?? [];

    return array_values(array_keys($mapping));
  }

  /**
   * The schema declares the settings this test is written about.
   *
   * The control for every other method: an empty mapping would pass them all.
   */
  public function testTheSchemaDeclaresTheExpectedSettings(): void {
    $keys = self::declaredKeys();

    $this->assertCount(6, $keys, sprintf(
      'Expected 6 settings, found %d (%s). Update this count when one is '
      . 'deliberately added or removed -- it is what stops the rest of this '
      . 'test passing on an empty list.',
      count($keys),
      implode(', ', $keys),
    ));

    foreach ($keys as $key) {
      $this->assertStringStartsWith('search__', $key, sprintf(
        'Setting "%s" does not follow the {module_suffix}__{feature} naming '
        . 'rule (CLAUDE.md rule 8).',
        $key,
      ));
    }
  }

  /**
   * Every declared setting has a field on the theme settings form.
   */
  public function testEverySettingHasAFormField(): void {
    $subscriber = self::readCode(
      'src/EventSubscriber/ThemeSettingsSubscriber.php',
    );

    $this->assertStringContainsString(
      'search__summary_on',
      $subscriber,
      'Control: the subscriber must name a known setting, or an emptied file '
      . 'would let every assertion below pass.',
    );

    foreach (self::declaredKeys() as $key) {
      $this->assertStringContainsString($key, $subscriber, sprintf(
        'Setting "%s" is in the schema but no field offers it. A setting '
        . 'nobody can reach is not a feature.',
        $key,
      ));
    }
  }

  /**
   * Every declared setting is read by the render path.
   */
  public function testEverySettingIsReadByAHook(): void {
    $hooks = self::readCode('src/Hook/ApexSearchHooks.php');

    $this->assertStringContainsString(
      'preprocess_html',
      $hooks,
      'Control: the hook class must still implement preprocess_html, which is '
      . 'where the settings become classes.',
    );

    foreach (self::declaredKeys() as $key) {
      // The key must be an argument to a reader, not merely in the file: a key
      // in a dead array literal would satisfy a substring search.
      $this->assertMatchesRegularExpression(
        sprintf("/->(bool|string)\(\s*'%s'/", preg_quote($key, '/')),
        $hooks,
        sprintf(
          'Setting "%s" is named in ApexSearchHooks but never passed to a '
          . 'reader (->bool() / ->string()), so nothing consults it. A key '
          . 'sitting in a dead array literal satisfies a substring search and '
          . 'changes no pixel.',
          $key,
        ),
      );
    }
  }

  /**
   * Every class the hook emits has a rule in the stylesheet.
   */
  public function testEveryEmittedClassHasACssRule(): void {
    $hooks = self::readCode('src/Hook/ApexSearchHooks.php');
    $css = self::read('css/search-presentation.css');

    preg_match_all("/'(apex-search--[a-z0-9-]+)'/", $hooks, $matches);
    $classes = array_unique($matches[1]);

    $this->assertGreaterThanOrEqual(5, count($classes), sprintf(
      'Control: expected at least 5 state classes, found %d (%s). A regex '
      . 'that matches nothing and a hook that emits nothing give the same '
      . 'empty result, so this bound is what makes the loop meaningful.',
      count($classes),
      implode(', ', $classes),
    ));

    foreach ($classes as $class) {
      $this->assertStringContainsString('.' . $class, $css, sprintf(
        'The hook emits "%s" but the stylesheet has no rule for it, so the '
        . 'setting behind it changes the markup and nothing visible.',
        $class,
      ));
    }
  }

  /**
   * Every block-level class the stylesheet hangs rules from is emitted.
   *
   * The chain above checks the `apex-search--*` state classes; this checks the
   * component roots their rules descend from. Facets emits `facet-item*` and
   * knows nothing of APEX, so this module must add `.apex-search-facets`, and
   * a rule whose root is never emitted looks fine until Facets is installed.
   */
  public function testTheFacetRootClassIsActuallyEmitted(): void {
    $css = self::read('css/search-presentation.css');
    $hooks = self::readCode('src/Hook/ApexSearchHooks.php');

    $this->assertStringContainsString(
      '.apex-search-facets',
      $css,
      'Control: the stylesheet must still carry facet rules for this test to '
      . 'be measuring anything.',
    );
    $this->assertStringContainsString(
      'apex-search-facets',
      $hooks,
      'The stylesheet hangs its facet rules from .apex-search-facets and no '
      . 'hook emits that class, so every one of them is dead. Facets renders '
      . 'facet-item/facet-item__count and knows nothing about APEX -- this '
      . 'module has to add the class to the facet block.',
    );
    $this->assertStringContainsString(
      'facet_block:',
      $hooks,
      'The facet class is emitted without matching the facet block plugin id, '
      . 'so it is landing on the wrong blocks or on all of them.',
    );
  }

  /**
   * Each non-default facet style changes something.
   */
  public function testEveryFacetStyleValueHasAClassOrIsTheDefault(): void {
    $defaults = self::readCode('src/ApexSearchDefaults.php');
    $css = self::read('css/search-presentation.css');

    preg_match("/FACET_STYLES\s*=\s*\[(.*?)\]/s", $defaults, $listMatch);
    preg_match_all("/'([a-z]+)'/", $listMatch[1] ?? '', $valueMatch);

    $this->assertSame(
      ['chips', 'list', 'dropdown'],
      $valueMatch[1] ?? [],
      'Control: the allowed styles must be readable from the constant.',
    );

    // 'chips' is the default, painted by the base .apex-search-facets rule.
    foreach (['list', 'dropdown'] as $value) {
      $this->assertStringContainsString(
        '.apex-search--facet-style-' . $value,
        $css,
        sprintf(
          'Facet style "%s" is offered in the select but no rule '
          . 'distinguishes it, so choosing it does nothing.',
          $value,
        ),
      );
    }
  }

}
