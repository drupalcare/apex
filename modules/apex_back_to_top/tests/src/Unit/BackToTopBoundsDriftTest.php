<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_back_to_top\BackToTopDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps the config schema's Ranges equal to the bounds that own them.
 *
 * `BackToTopDefaults::BOUNDS` is the owner. The settings form's `#min`/`#max`,
 * the help text under the two scroll fields, and the decision service's render
 * clamp all *read* it, so those three cannot drift. The config schema is the
 * one copy that cannot: YAML has no way to reference a PHP constant. So it is
 * pinned here rather than derived — Decision Principle 1's "one owner, every
 * other copy pinned by a drift test".
 *
 * **The bug this exists to prevent has already happened, in both directions.**
 * These numbers used to be stated three times — schema, form, and private
 * constants on the decision service — and disagreed on **six of the nine**
 * numeric keys:
 *
 * - **Schema wider than the form.** `button_size` was schema-legal to 120 and
 *   form-legal to 80. A value that arrived by config import, drush or a recipe
 *   was therefore accepted by the schema and then rendered as
 *   `<input value="120" min="32" max="80">`. Measured on dd.local 2026-08-12:
 *   `form.checkValidity()` on `system-theme-settings` returns **false**, with
 *   that one field the sole blocker — **the entire theme-settings form, every
 *   module's tab, unsubmittable** until a site builder finds it. Nothing
 *   reports why; the only symptom is a Save that does nothing.
 * - **Nothing clamping at render.** Four settings that become raw CSS lengths
 *   reached the page unclamped, so a stored 5000 painted a viewport-covering
 *   button the schema's own Range never allowed.
 *
 * A schema Range that is *wider* than the owner is the dangerous direction:
 * it lets an out-of-range value into config, and everything downstream then
 * disagrees about what to do with it. Equality is what this asserts.
 *
 * @group apex_back_to_top
 */
#[CoversClass(BackToTopDefaults::class)]
#[Group('apex_back_to_top')]
final class BackToTopBoundsDriftTest extends TestCase {

  /**
   * Every bound in the schema equals the constant that owns it.
   */
  public function testTheSchemaRangesEqualTheOwnedBounds(): void {
    $mapping = $this->schemaMapping();

    foreach (BackToTopDefaults::BOUNDS as $key => $owned) {
      if (!is_string($key)) {
        continue;
      }
      $this->assertArrayHasKey($key, $mapping, $key . ' is declared in the schema.');

      $range = $mapping[$key]['constraints']['Range'] ?? NULL;
      $this->assertIsArray(
        $range,
        $key . ' carries a Range constraint. Without one the schema accepts '
        . 'any integer, and a config import can store a value the form will '
        . 'then refuse to submit.',
      );

      $this->assertSame(
        $owned['min'],
        $range['min'] ?? NULL,
        $key . ': schema min disagrees with BackToTopDefaults::BOUNDS.',
      );
      $this->assertSame(
        $owned['max'],
        $range['max'] ?? NULL,
        $key . ': schema max disagrees with BackToTopDefaults::BOUNDS. A '
        . 'schema wider than the owner is the dangerous direction — it admits '
        . 'a value the settings form cannot represent, which takes the whole '
        . 'theme-settings form out of service.',
      );
    }
  }

  /**
   * Every numeric setting with a Range is owned by BOUNDS.
   *
   * The reverse direction, so a bound cannot be added to the schema alone and
   * quietly become a second owner. `hide_below_width` is the one exception and
   * is asserted as such: it is floored at 0 with no ceiling, because any
   * viewport width is a legal answer.
   */
  public function testNoSchemaRangeIsUnowned(): void {
    foreach ($this->schemaMapping() as $key => $definition) {
      $range = $definition['constraints']['Range'] ?? NULL;
      if ($range === NULL) {
        continue;
      }

      if ($key === 'back_to_top__hide_below_width_value') {
        $this->assertSame(['min' => 0], $range, $key . ' is floored only.');
        continue;
      }

      $this->assertArrayHasKey(
        $key,
        BackToTopDefaults::BOUNDS,
        $key . ' declares a Range in the schema but BackToTopDefaults::BOUNDS '
        . 'does not own it. Add it to BOUNDS — a bound that lives only in the '
        . 'schema is a second owner, and the form and the render clamp will '
        . 'not know about it.',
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

}
