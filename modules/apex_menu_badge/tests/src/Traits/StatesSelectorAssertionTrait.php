<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Traits;

/**
 * Asserts that every `#states` selector on a page names a real field.
 *
 * A `#states` dependency is a string naming another element that nothing
 * validates: `states.js` finds nothing and evaluates no dependency, so a
 * wrong name leaves the gating silently never running and every field always
 * visible. The form ID does not prefix the input name; a name comes from the
 * element's `#parents`. Asserting that input names exist and that a POST
 * works cannot see the selectors disagreeing with those names, so this trait
 * tests the disagreement directly.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait StatesSelectorAssertionTrait {

  /**
   * Asserts each `data-drupal-states` selector on the page resolves to a field.
   *
   * @param int $expectedCount
   *   How many `#states` dependencies the page is expected to carry, so a
   *   form that stops emitting `#states` fails instead of passing vacuously.
   */
  protected function assertStatesSelectorsResolve(int $expectedCount): void {
    $page = $this->getSession()->getPage();
    $elements = $page->findAll('css', '[data-drupal-states]');

    self::assertCount(
      $expectedCount,
      $elements,
      'The page carries the expected number of #states dependencies.',
    );

    $seen = 0;
    foreach ($elements as $element) {
      $states = json_decode(
        (string) $element->getAttribute('data-drupal-states'),
        TRUE,
      );
      self::assertIsArray($states, 'data-drupal-states holds valid JSON.');

      foreach ($states as $constraints) {
        if (!is_array($constraints)) {
          continue;
        }
        foreach (array_keys($constraints) as $selector) {
          if (!is_string($selector)) {
            continue;
          }
          $name = $this->fieldNameFromSelector($selector);
          self::assertNotNull(
            $name,
            sprintf('The #states selector "%s" is of the :input[name=...] form this assertion understands.', $selector),
          );
          self::assertNotNull(
            $page->findField($name),
            sprintf('The #states selector "%s" names a field the form actually builds.', $selector),
          );
          $seen++;
        }
      }
    }

    self::assertGreaterThan(0, $seen, 'At least one selector was checked.');
  }

  /**
   * Extracts the field name from a `:input[name="..."]` states selector.
   *
   * @param string $selector
   *   The jQuery-style selector stored in `data-drupal-states`.
   *
   * @return string|null
   *   The field name, or NULL when the selector is not of that form.
   */
  private function fieldNameFromSelector(string $selector): ?string {
    return preg_match('/\[name="([^"]+)"\]/', $selector, $matches) === 1
      ? $matches[1]
      : NULL;
  }

}
