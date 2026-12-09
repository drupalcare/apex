<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex_search\ApexSearchDefaults;
use Drupal\apex_search\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Switching the facets toggle off restores the values it gates.
 *
 * Submit with the toggle off and assert the gated values came back to their
 * defaults. `#states` is client-side only: unchecking `search__facets_on`
 * hides the gated fields but leaves them in the DOM, so the browser still
 * posts `search__facet_style: list`. Without this handler core would store it
 * and re-checking the toggle later would bring back an abandoned style.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class GatedSettingsResetTest extends TestCase {

  /**
   * A form array shaped the way Form API passes one to a submit handler.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private static function form(): array {
    return ['#submit' => []];
  }

  /**
   * With the toggle off, the gated values are replaced by their defaults.
   */
  public function testTheGatedValuesAreResetWhenTheToggleIsOff(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('search__facets_on', FALSE);
    // What the browser posts from the hidden-but-present inputs.
    $formState->setValue('search__facet_style', 'list');
    $formState->setValue('search__facet_counts', FALSE);

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      ApexSearchDefaults::FACET_STYLE,
      $formState->getValue('search__facet_style'),
      'The posted facet style survived a switched-off toggle, so it would be '
      . 'stored and would reappear when the toggle is re-checked.',
    );
    $this->assertSame(
      ApexSearchDefaults::FACET_COUNTS,
      $formState->getValue('search__facet_counts'),
      'The posted facet-counts value survived a switched-off toggle.',
    );
  }

  /**
   * With the toggle on, the submitted values are left alone.
   *
   * The negative half: a handler resetting unconditionally would pass the test
   * above while making the two settings impossible to change.
   */
  public function testTheGatedValuesAreKeptWhenTheToggleIsOn(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('search__facets_on', TRUE);
    $formState->setValue('search__facet_style', 'list');
    $formState->setValue('search__facet_counts', FALSE);

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      'list',
      $formState->getValue('search__facet_style'),
      'The handler overwrote a value the builder deliberately chose while the '
      . 'toggle was on.',
    );
    $this->assertFalse(
      $formState->getValue('search__facet_counts'),
      'The handler overwrote a deliberately unchecked box while the toggle '
      . 'was on.',
    );
  }

  /**
   * A form that never carried the toggle is not touched.
   *
   * Theme settings are one shared form; resetting on a submit that never
   * mentioned the toggle would write values from nowhere.
   */
  public function testAFormWithoutTheToggleIsLeftAlone(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('something_else', 'untouched');

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertNull(
      $formState->getValue('search__facet_style'),
      'The handler invented a value on a submit that never carried the '
      . 'toggle.',
    );
    $this->assertSame('untouched', $formState->getValue('something_else'));
  }

  /**
   * The gated map names real settings, and the toggle is one of them.
   *
   * The control: an emptied or renamed map would pass every assertion above.
   */
  public function testTheGatedMapNamesTheRealSettings(): void {
    $map = ApexSearchDefaults::gatedSettings();

    $this->assertArrayHasKey('search__facets_on', $map);
    $this->assertSame(
      ['search__facet_style', 'search__facet_counts'],
      array_keys($map['search__facets_on']),
      'The facets toggle gates exactly the two fields the form hides behind '
      . 'it. If that changed deliberately, update this list and the #states.',
    );
  }

}
