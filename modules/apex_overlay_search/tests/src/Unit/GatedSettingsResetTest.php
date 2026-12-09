<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use Drupal\apex_overlay_search\ApexOverlaySearchDefaults;
use Drupal\apex_overlay_search\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Switching the default trigger off restores the custom trigger SVG.
 *
 * Rule 27a. `#states` hides the SVG textarea while the default trigger is off,
 * but the browser still posts it, so without the reset core would store it
 * and re-checking the toggle would bring the abandoned icon back.
 *
 * Same shape as apex_search's GatedSettingsResetTest, the precedent.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_overlay_search')]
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
   * With the toggle off, the trigger SVG is replaced by its default.
   */
  public function testTheTriggerSvgIsResetWhenTheDefaultTriggerIsOff(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('overlay_search__use_default_trigger', 0);
    // What the browser posts from the hidden-but-present textarea.
    $formState->setValue('overlay_search__trigger_svg', '<svg viewBox="0 0 8 8"></svg>');

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      ApexOverlaySearchDefaults::TRIGGER_SVG,
      $formState->getValue('overlay_search__trigger_svg'),
      'The posted SVG survived a switched-off toggle, so it would be stored '
      . 'and would reappear when the toggle is re-checked.',
    );
  }

  /**
   * With the toggle on, the submitted SVG is left alone.
   *
   * The negative half: a handler resetting unconditionally would pass the
   * test above while making the custom icon impossible to set.
   */
  public function testTheTriggerSvgIsKeptWhenTheDefaultTriggerIsOn(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('overlay_search__use_default_trigger', 1);
    $formState->setValue('overlay_search__trigger_svg', '<svg viewBox="0 0 8 8"></svg>');

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame('<svg viewBox="0 0 8 8"></svg>', $formState->getValue('overlay_search__trigger_svg'));
  }

  /**
   * A form that never carried the toggle is not touched.
   */
  public function testAFormWithoutTheToggleIsLeftAlone(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('overlay_search__trigger_svg', '<svg></svg>');

    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame('<svg></svg>', $formState->getValue('overlay_search__trigger_svg'));
  }

  /**
   * The gated map names the real settings.
   *
   * The control: an emptied or renamed map would pass the negative tests.
   */
  public function testTheGatedMapNamesTheRealSettings(): void {
    $this->assertSame(
      ['overlay_search__use_default_trigger' => ['overlay_search__trigger_svg']],
      array_map('array_keys', ApexOverlaySearchDefaults::gatedSettings()),
      'The toggle gates exactly the field the form hides behind it. If that '
      . 'changed deliberately, update this list and the #states.',
    );
  }

  /**
   * The reset handler is UNSHIFTED onto #submit, ahead of core's save.
   *
   * The tests above hand the handler a bare `#submit` and never run the form
   * alter, so a move to an append would leave them green while the reset ran
   * after core stored the values.
   */
  public function testResetHandlerIsUnshiftedNotAppended(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/EventSubscriber/ThemeSettingsSubscriber.php'
    );
    $this->assertStringContainsString(
      "array_unshift(\$form['#submit'], [static::class, 'resetGatedSettingsSubmit']);",
      $source,
    );
  }

}
