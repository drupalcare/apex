<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Unit;

use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\apex_comment\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the toggle reset for apex_comment's one gated setting.
 *
 * "Show comment date" gates the date-format select with `#states`, which is
 * client-side only: unchecking the box hides the select's wrapper but leaves
 * the select enabled inside the form, so the chosen format posts anyway and
 * outlives the switch. Nothing else can see it (visibility, schema and save
 * all pass); the only symptom is a format reappearing when the box is
 * re-ticked.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_comment')]
final class ThemeSettingsResetTest extends UnitTestCase {

  /**
   * An unchecked toggle sends its gated setting back to the default.
   */
  public function testUncheckedToggleRestoresTheGatedDefault(): void {
    $formState = new FormState();
    $formState->setValue('comment__show_date_on', 0);
    $formState->setValue('comment__date_format', 'long');

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame(
      ApexCommentDefaults::DATE_FORMAT,
      $formState->getValue('comment__date_format'),
      'The hidden select still posts, so an unchecked toggle must reset it.',
    );
  }

  /**
   * A checked toggle leaves its gated setting exactly as submitted.
   *
   * A reset applied unconditionally would discard every format the site
   * builder ever chose.
   */
  public function testCheckedToggleKeepsTheSubmittedValue(): void {
    $formState = new FormState();
    $formState->setValue('comment__show_date_on', 1);
    $formState->setValue('comment__date_format', 'long');

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame('long', $formState->getValue('comment__date_format'));
  }

  /**
   * A toggle absent from the submission is not treated as switched off.
   *
   * The fieldsets exist only where their form location does, so a submission
   * that never carried them must not rewrite the stored format. Absent and
   * FALSE are different facts.
   */
  public function testAnAbsentToggleRewritesNothing(): void {
    $formState = new FormState();
    $formState->setValue('comment__date_format', 'long');

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    $this->assertSame('long', $formState->getValue('comment__date_format'));
  }

  /**
   * Every default in the gated map is the canonical constant, not a copy.
   *
   * A literal default here would be a second declaration of a value
   * ApexCommentDefaults owns, and the reset could restore something the schema
   * and form disagree with.
   */
  public function testTheGatedMapRestoresCanonicalDefaults(): void {
    $map = ApexCommentDefaults::gatedSettings();

    $this->assertSame(
      ['comment__show_date_on' => ['comment__date_format' => ApexCommentDefaults::DATE_FORMAT]],
      $map,
    );
  }

}
