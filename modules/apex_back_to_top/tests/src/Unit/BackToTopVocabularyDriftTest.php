<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_back_to_top\BackToTopDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps the four keyword vocabularies equal to the constant that owns them.
 *
 * `BackToTopDefaults::VOCABULARIES` is the owner.
 * `BackToTopDecisionService::sanitizeKeyword()` *reads* it, so the render-time
 * allowlist cannot drift. Two copies cannot read a PHP constant and are pinned
 * here instead of derived:
 *
 * - `config/schema/apex_back_to_top.schema.yml` — `constraints.Choice.choices`
 * - `components/button/button.component.yml` — `props.properties.<prop>.enum`
 *
 * The third copy, the settings form's `#options`, keeps a translatable label
 * per member and so stays a literal map; its **keys** are pinned against this
 * same owner from the rendered form by
 * `BackToTopSettingsFormTest::testTheSelectOptionsAreTheDeclaredRosters()` —
 * the tier that can see the select a builder is actually given.
 *
 * **Why a roster gets its own test when every member already works.** A
 * vocabulary does not fail by holding a wrong value; it fails by **losing or
 * gaining a member**, and that is invisible to every assertion that checks one
 * value at a time. Both directions are asserted below for that reason — a
 * missing member and an extra one are different bugs.
 *
 * **The bug this prevents is this module's signature defect class: a control a
 * builder can set and watch do nothing.** Add a fifth shape to the schema and
 * the form but not to the owner, and the select offers it, the config object
 * accepts it, and `sanitizeKeyword()` rewrites it to `circle` before it
 * reaches `button.twig`. Nothing errors and nothing logs. The same module has
 * already shipped that shape twice — the scroll threshold that never moved the
 * button (Stage 1 FAIL 7) and the border style that never changed a pixel in
 * `apex_animation`.
 *
 * **The SDC copy in particular cannot defend itself.** A `*.component.yml`
 * `enum` is enforced by `ComponentValidator` only under `zend.assertions=1`;
 * the production ini setting leaves it unevaluated, so at runtime that file is
 * documentation. It is pinned here precisely because nothing else reads it.
 *
 * @group apex_back_to_top
 *
 * @see \Drupal\Tests\apex_back_to_top\Unit\BackToTopBoundsDriftTest
 *   The same contract for the numeric bounds — the sibling roster on the same
 *   owner, written after those numbers were found disagreeing on six of nine
 *   keys.
 */
#[CoversClass(BackToTopDefaults::class)]
#[Group('apex_back_to_top')]
final class BackToTopVocabularyDriftTest extends TestCase {

  /**
   * Every schema Choice list equals the vocabulary that owns it.
   */
  public function testTheSchemaChoicesEqualTheOwnedVocabularies(): void {
    $mapping = $this->schemaMapping();

    foreach (BackToTopDefaults::VOCABULARIES as $key => $owned) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertArrayHasKey($key, $mapping, $key . ' is declared in the schema.');

      $choices = $mapping[$key]['constraints']['Choice']['choices'] ?? NULL;
      $this->assertIsArray(
        $choices,
        $key . ' carries a Choice constraint. Without one the schema accepts '
        . 'any string, so a config import can store a keyword the decision '
        . 'service will silently rewrite to the default.',
      );

      $this->assertSame(
        $owned,
        array_values($choices),
        $key . ': the schema Choice list disagrees with '
        . 'BackToTopDefaults::VOCABULARIES. Order is compared too — these '
        . 'lists are read side by side by anyone adding a member, and a '
        . 'reordered copy is how one gets missed.',
      );
    }
  }

  /**
   * Every SDC enum equals the vocabulary that owns it.
   *
   * The prop name is derived from the config key by stripping the module's
   * `back_to_top__` prefix rather than restated, so this test cannot itself
   * become a fifth copy of the roster.
   */
  public function testTheComponentEnumsEqualTheOwnedVocabularies(): void {
    $properties = $this->componentProperties();

    foreach (BackToTopDefaults::VOCABULARIES as $key => $owned) {
      if (!is_string($key)) {
        continue;
      }
      $prop = str_replace('back_to_top__', '', $key);
      $this->assertArrayHasKey(
        $prop,
        $properties,
        $prop . ' is declared as a prop in button.component.yml.',
      );

      $this->assertSame(
        $owned,
        $properties[$prop]['enum'] ?? NULL,
        $prop . ': the SDC enum disagrees with '
        . 'BackToTopDefaults::VOCABULARIES. This copy is never validated at '
        . 'runtime under the production zend.assertions setting, so nothing '
        . 'but this assertion will report it.',
      );
    }
  }

  /**
   * No keyword setting declares a vocabulary the owner does not know about.
   *
   * The reverse direction. Without it a member could be added to the schema
   * alone and quietly become a second owner — which is how the numeric bounds
   * ended up stated three times and disagreeing.
   */
  public function testNoSchemaChoiceListIsUnowned(): void {
    foreach ($this->schemaMapping() as $key => $definition) {
      if (!isset($definition['constraints']['Choice'])) {
        continue;
      }

      $this->assertArrayHasKey(
        $key,
        BackToTopDefaults::VOCABULARIES,
        $key . ' declares a Choice constraint in the schema but '
        . 'BackToTopDefaults::VOCABULARIES does not own it. Add it to '
        . 'VOCABULARIES — a vocabulary that lives only in the schema is a '
        . 'second owner, and the decision service will reject every one of '
        . 'its members as unrecognized.',
      );
    }
  }

  /**
   * Each keyword default is a member of its own vocabulary.
   *
   * A default outside its vocabulary is unreachable from the form and is
   * rewritten by the decision service to itself — so the setting would appear
   * to work while the select's own initial value was not a legal choice.
   */
  public function testEachDefaultIsAMemberOfItsVocabulary(): void {
    $defaults = [
      'back_to_top__position' => BackToTopDefaults::POSITION,
      'back_to_top__shape' => BackToTopDefaults::SHAPE,
      'back_to_top__style' => BackToTopDefaults::STYLE,
      'back_to_top__icon' => BackToTopDefaults::ICON,
    ];

    foreach ($defaults as $key => $default) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertContains(
        $default,
        BackToTopDefaults::VOCABULARIES[$key],
        $key . ": the default '" . $default . "' is not a member of its own "
        . 'vocabulary.',
      );
    }
  }

  /**
   * Returns the module's theme-settings schema mapping.
   *
   * Fails loudly rather than returning an empty array: a drift test that
   * silently finds nothing to compare is an absence dressed as a clean result,
   * which is the shape CLAUDE.md rule 33 exists to stop.
   *
   * @return array<string, array<string, mixed>>
   *   The mapping, key => definition.
   */
  private function schemaMapping(): array {
    $path = dirname(__DIR__, 3) . '/config/schema/apex_back_to_top.schema.yml';
    $this->assertFileExists($path, 'The module ships a config schema.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);

    $mapping = NULL;
    foreach ($decoded as $definition) {
      if (is_array($definition) && isset($definition['mapping'])) {
        $mapping = $definition['mapping'];
        break;
      }
    }

    $this->assertIsArray($mapping, 'The schema declares a theme-settings mapping.');
    $this->assertNotEmpty($mapping, 'The schema mapping is not empty.');

    return $mapping;
  }

  /**
   * Returns the SDC's declared props.
   *
   * @return array<string, array<string, mixed>>
   *   The properties, prop name => definition.
   */
  private function componentProperties(): array {
    $path = dirname(__DIR__, 3) . '/components/button/button.component.yml';
    $this->assertFileExists($path, 'The module ships the button SDC metadata.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);

    $properties = $decoded['props']['properties'] ?? NULL;
    $this->assertIsArray($properties, 'The SDC declares props.properties.');
    $this->assertNotEmpty($properties, 'The SDC prop list is not empty.');

    return $properties;
  }

}
