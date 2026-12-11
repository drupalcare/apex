<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Unit;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\apex_toast\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Switching the toast toggle off restores the four values it gates.
 *
 * Rule 27a. `#states` is client-side only: unchecking `toast__enabled_on`
 * hides the position, animation, delay and max-visible fields but leaves them
 * in the DOM, so the browser still posts them. Without the reset core would
 * store them and re-checking the toggle would bring them back. Writing the
 * defaults lets dropDefaultsSubmit(), which runs next, clear the stored keys.
 *
 * Same shape as apex_search's GatedSettingsResetTest, the precedent.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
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
   * A form state carrying the toggle and non-default gated values.
   *
   * @param bool $enabled
   *   The posted toggle value.
   *
   * @return \Drupal\Core\Form\FormState
   *   The form state.
   */
  private static function formState(bool $enabled): FormState {
    $formState = new FormState();
    $formState->setValue('toast__enabled_on', $enabled);
    // What the browser posts from the hidden-but-present inputs.
    $formState->setValue('toast__position_value', 'top-start');
    $formState->setValue('toast__animation_value', 'fade');
    $formState->setValue('toast__delay_value', '1500');
    $formState->setValue('toast__max_visible_value', '2');

    return $formState;
  }

  /**
   * With the toggle off, the gated values are replaced by their defaults.
   */
  public function testTheGatedValuesAreResetWhenTheToggleIsOff(): void {
    $form = self::form();
    $formState = self::formState(FALSE);

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      ApexToastDefaults::POSITION,
      $formState->getValue('toast__position_value'),
      'The posted position survived a switched-off toggle, so it would be '
      . 'stored and would reappear when the toggle is re-checked.',
    );
    $this->assertSame(ApexToastDefaults::ANIMATION, $formState->getValue('toast__animation_value'));
    $this->assertSame(ApexToastDefaults::DELAY, $formState->getValue('toast__delay_value'));
    $this->assertSame(ApexToastDefaults::MAX_VISIBLE, $formState->getValue('toast__max_visible_value'));
  }

  /**
   * With the toggle on, the submitted values are left alone.
   *
   * The negative half: a handler resetting unconditionally would pass the test
   * above while making the four settings impossible to change.
   */
  public function testTheGatedValuesAreKeptWhenTheToggleIsOn(): void {
    $form = self::form();
    $formState = self::formState(TRUE);

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame('top-start', $formState->getValue('toast__position_value'));
    $this->assertSame('fade', $formState->getValue('toast__animation_value'));
    $this->assertSame('1500', $formState->getValue('toast__delay_value'));
    $this->assertSame('2', $formState->getValue('toast__max_visible_value'));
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

    $this->assertNull($formState->getValue('toast__position_value'));
    $this->assertSame('untouched', $formState->getValue('something_else'));
  }

  /**
   * The gated map names the real settings.
   *
   * The control: an emptied or renamed map would pass every assertion above
   * except the first.
   */
  public function testTheGatedMapNamesTheRealSettings(): void {
    $map = ApexToastDefaults::gatedSettings();

    $this->assertSame(['toast__enabled_on'], array_keys($map));
    $this->assertSame(
      [
        'toast__position_value',
        'toast__animation_value',
        'toast__delay_value',
        'toast__max_visible_value',
      ],
      array_keys($map['toast__enabled_on']),
      'The toggle gates exactly the four fields the form hides behind it. If '
      . 'that changed deliberately, update this list and the #states.',
    );
  }

  /**
   * The reset handler is UNSHIFTED onto #submit, ahead of core's save.
   *
   * The tests above hand the handler a bare `#submit` and never run the form
   * alter, so a move to an append would leave them green while the reset ran
   * after core stored the values. Order must be reset, drop, core: reset is
   * unshifted last.
   */
  public function testResetHandlerIsUnshiftedNotAppended(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/EventSubscriber/ThemeSettingsSubscriber.php'
    );
    $reset = strpos($source, "array_unshift(\$form['#submit'], [static::class, 'resetGatedSettingsSubmit']);");
    $drop = strpos($source, "array_unshift(\$form['#submit'], [\$this, 'dropDefaultsSubmit']);");
    $this->assertIsInt($reset, 'The reset handler is unshifted.');
    $this->assertIsInt($drop, 'The drop handler is unshifted.');
    $this->assertGreaterThan($drop, $reset, 'Reset is unshifted after the drop, so it runs first.');
    $this->assertStringNotContainsString("\$form['#submit'][] =", $source);
  }

}
