<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit;

use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\apex_typography\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Checking an Auto toggle restores the manual values it hides.
 *
 * Rule 27a, with the gate inverted as in apex_width's resetAutoSpacingSubmit:
 * Auto ON is "manual sizing off". `#states` hides the manual fields while Auto
 * is checked, but a hidden field still posts, so without the reset an old
 * custom value is stored and comes back when Auto is unticked.
 *
 * This module's defaults ship in the theme's install config, so the reset
 * writes the default and core stores it; there is no dropper here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
final class AutoGatedSettingsResetTest extends TestCase {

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
   * Checking Fluid Scale Auto restores the line height.
   */
  public function testTheLineHeightIsResetWhenFluidAutoIsOn(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('typography__fluid_auto_on', 1);
    // What the browser posts from the hidden-but-present input.
    $formState->setValue('typography__line_height', 1.8);

    ThemeSettingsSubscriber::resetAutoGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      ApexTypographyDefaults::LINE_HEIGHT,
      $formState->getValue('typography__line_height'),
      'The posted line height survived a checked Fluid Auto toggle, so it '
      . 'would be stored and would reappear when Auto is unticked.',
    );
  }

  /**
   * Checking Site Name Auto restores both sizes and the unit.
   */
  public function testTheSiteNameSizesAreResetWhenSiteNameAutoIsOn(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('typography__site_name_auto_on', 1);
    $formState->setValue('typography__site_name_font_size_sm', 1.2);
    $formState->setValue('typography__site_name_font_size_lg', 2.5);
    $formState->setValue('typography__site_name_unit', 'rem');

    ThemeSettingsSubscriber::resetAutoGatedSettingsSubmit($form, $formState);

    $this->assertSame(ApexTypographyDefaults::SITE_NAME_SM, $formState->getValue('typography__site_name_font_size_sm'));
    $this->assertSame(ApexTypographyDefaults::SITE_NAME_LG, $formState->getValue('typography__site_name_font_size_lg'));
    $this->assertSame(ApexTypographyDefaults::SIZE_UNIT, $formState->getValue('typography__site_name_unit'));
  }

  /**
   * Checking Page Title Auto restores both sizes and the unit.
   */
  public function testTheTitleSizesAreResetWhenTitleAutoIsOn(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('typography__title_auto_on', 1);
    $formState->setValue('typography__title_font_size_sm', 1.4);
    $formState->setValue('typography__title_font_size_lg', 2.8);
    $formState->setValue('typography__title_unit', 'rem');

    ThemeSettingsSubscriber::resetAutoGatedSettingsSubmit($form, $formState);

    $this->assertSame(ApexTypographyDefaults::TITLE_SM, $formState->getValue('typography__title_font_size_sm'));
    $this->assertSame(ApexTypographyDefaults::TITLE_LG, $formState->getValue('typography__title_font_size_lg'));
    $this->assertSame(ApexTypographyDefaults::SIZE_UNIT, $formState->getValue('typography__title_unit'));
  }

  /**
   * With every Auto toggle off, the manual values are left alone.
   *
   * The negative half: a handler resetting unconditionally would pass the
   * tests above while making the manual sizes impossible to set.
   */
  public function testTheManualValuesAreKeptWhenAutoIsOff(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('typography__fluid_auto_on', 0);
    $formState->setValue('typography__line_height', 1.8);
    $formState->setValue('typography__site_name_auto_on', 0);
    $formState->setValue('typography__site_name_font_size_sm', 1.2);
    $formState->setValue('typography__title_auto_on', 0);
    $formState->setValue('typography__title_unit', 'rem');

    ThemeSettingsSubscriber::resetAutoGatedSettingsSubmit($form, $formState);

    $this->assertSame(1.8, $formState->getValue('typography__line_height'));
    $this->assertSame(1.2, $formState->getValue('typography__site_name_font_size_sm'));
    $this->assertSame('rem', $formState->getValue('typography__title_unit'));
  }

  /**
   * A form that never carried a toggle is not touched.
   *
   * The title toggle renders only when the title tab exists, so a submit
   * without it must not have the title sizes written from nowhere.
   */
  public function testAFormWithoutTheTogglesIsLeftAlone(): void {
    $form = self::form();
    $formState = new FormState();
    $formState->setValue('typography__title_font_size_sm', 1.4);

    ThemeSettingsSubscriber::resetAutoGatedSettingsSubmit($form, $formState);

    $this->assertSame(1.4, $formState->getValue('typography__title_font_size_sm'));
    $this->assertNull($formState->getValue('typography__line_height'));
  }

  /**
   * The gated map names the real settings.
   *
   * The control: an emptied or renamed map would pass the negative tests.
   */
  public function testTheGatedMapNamesTheRealSettings(): void {
    $map = ApexTypographyDefaults::autoGatedSettings();

    $this->assertSame(
      [
        'typography__fluid_auto_on' => ['typography__line_height'],
        'typography__site_name_auto_on' => [
          'typography__site_name_font_size_sm',
          'typography__site_name_font_size_lg',
          'typography__site_name_unit',
        ],
        'typography__title_auto_on' => [
          'typography__title_font_size_sm',
          'typography__title_font_size_lg',
          'typography__title_unit',
        ],
      ],
      array_map('array_keys', $map),
      'Each Auto toggle gates exactly the fields the form hides behind it. If '
      . 'that changed deliberately, update this list and the #states.',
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
      "array_unshift(\$form['#submit'], [static::class, 'resetAutoGatedSettingsSubmit']);",
      $source,
    );
    $this->assertStringNotContainsString("\$form['#submit'][] =", $source);
  }

}
