<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Functional;

use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\apex_back_to_top\Feature\ApexBackToTopFeatureProvider;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_back_to_top\Traits\ApexBackToTopFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * Like `apex_preloader` and unlike `apex_animation`, `apex_typography` and
 * `apex_region_backgrounds`, this module's controls do not split into a
 * reachable population and an unreachable one:
 * `ThemeSettingsBuilder::buildBackToTopSettings()` builds the accordion
 * unconditionally, with no region, container or placed block involved, so all
 * twenty settings are reachable on a stock install. That is asserted rather
 * than assumed, because it is the exception in this suite.
 *
 * What is unusual here is the **write path**, in two ways. There is no
 * module-owned submit handler at all — core's `ThemeSettingsForm::submitForm()`
 * writes every flat value, and this module adds nothing to it, which is why
 * there is no dead-handler finding of the kind `apex_preloader` carries. And
 * the `#default_value` fallbacks that name `BackToTopDefaults::` constants are
 * dead on every APEX site, because the theme's install config always answers
 * first — see finding (c) in the output half.
 *
 * FINDING (d) — **FIXED.** The color fields were validated only in the
 * browser: all five were plain textfields carrying an HTML `pattern` attribute
 * and no `#element_validate`, so any submit that did not come from a browser
 * stored what it was given. Identical in shape to `apex_region_backgrounds`
 * (c), `apex_animation` (a) and `apex_preloader` (e) — **the fourth module in a
 * row**, which settles it as a suite pattern rather than four local oversights.
 * The number fields in the same form are the counter-example, asserted beside
 * it: they declare no `#element_validate` either, so they keep core's
 * `validateNumber` and their bounds hold server-side. What was stored could not
 * reach the page — `sanitizeHex()` re-validates at render — so the defect was a
 * config object violating its own schema `Regex`, not a CSS injection.
 * `FieldValueReporter::validateHexColor()`, via the shared color builder, now
 * closes it, and normalizes the three shorthand forms core accepts into the
 * one the schema names.
 *
 * NO FIX on what remains. Findings are filed, not fixed — the maintainer's
 * call:
 *
 * FINDING (e): **a margin the schema forbids is reachable from the UI.** The
 * two margin fields declare `#min => 0` and no `#max`, while the merged schema
 * constrains both to `Range: 0-200`. They are the only two numeric fields in
 * the form without a ceiling, and they are also among the four the decision
 * service does not clamp, so a typed 500 is stored, is schema-invalid, and
 * paints. Behind it sits the shape this suite keeps producing: every numeric
 * bound is declared three times — schema `Range`, form `#min`/`#max`, service
 * clamp — and here the three disagree almost everywhere (threshold 0-5000 /
 * 200-800 / 200-800; duration 0-5000 / 100-1000 / 100-1000; button 24-120 /
 * 32-80 / unclamped; icon 8-80 / 12-48 / unclamped; border 0-20 / 0-10 / 0-10;
 * progress 1-20 / 1-10 / 1-10). The margins are where the disagreement becomes
 * something a site builder can trip over without a config editor.
 *
 * FINDING (f) — **FIXED.** The progress controls were not gated by the progress
 * toggle: `back_to_top__progress_on` decides whether the ring renders at all,
 * and the two settings that only matter when it does — the stroke size and the
 * ring color — carried no `#states`, so they stayed visible and editable with
 * the ring off. That is rule 27 (hide what is not in use). Both now carry
 * `ThemeSettingsSubscriber::PROGRESS_RING_ON`.
 *
 * **Rule 27a's reset obligation does not follow, and an earlier draft of this
 * docblock said it did.** 27a exists because a value outliving its toggle can
 * leave "is the feature on?" with two disagreeing answers — which is why it
 * also says to derive the checkbox from the stored values rather than store a
 * second flag. Here the checkbox is not redundant: `progress_on` is the single
 * owner of whether the ring renders, and a stroke size means nothing on its
 * own. So the surviving values cannot contradict it, and a builder who clears
 * and re-ticks should get their own size and color back.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_back_to_top')]
#[RunTestsInSeparateProcesses]
final class BackToTopSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexBackToTopFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_back_to_top'];

  /**
   * Every declared setting is reachable on a stock install.
   *
   * This is a drift assertion as much as a form one. The feature provider's key
   * list is what the parent registry, the uninstall cleanup and the ownership
   * validator all work from; the form is a second, independent declaration of
   * the same set. A key added to one and not the other leaves either a control
   * nothing owns or an owned setting nobody can set.
   *
   * It is also worth asserting that the accordion needs nothing — no region, no
   * placed block, no companion module — because that is not the norm in this
   * suite: `ThemeSettingsBuilder::buildBackToTopSettings()` builds it
   * unconditionally, so all twenty settings are reachable the moment the module
   * is installed.
   */
  public function testEveryDeclaredSettingHasReachableField(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $keys = (new ApexBackToTopFeatureProvider())->getSettingsKeys();
    self::assertCount(20, $keys);
    foreach ($keys as $key) {
      $assert->fieldExists($key);
    }
  }

  /**
   * The four vertical tabs are all present.
   */
  public function testTheFourTabsAreReachable(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $assert->pageTextContains('Position');
    $assert->pageTextContains('Appearance');
    $assert->pageTextContains('Visibility & behavior');
    $assert->pageTextContains('Colors');
  }

  /**
   * The rendered select offers exactly the vocabulary that owns it.
   *
   * **This is the form's half of the vocabulary contract**, and it is the only
   * tier that can hold it: `#options` is assembled by an event subscriber into
   * a form built by every APEX module at once, so nothing short of rendering
   * the page shows the select a site builder is actually given.
   *
   * The expected roster is **read from `BackToTopDefaults::VOCABULARIES`**, not
   * restated. This assertion used to carry its own literal copy of all four
   * lists — a fifth copy of a fact stated four times already — and its docblock
   * correctly said *"nothing ties the five together."* That is what
   * `BackToTopVocabularyDriftTest` now does for the schema and the SDC; this
   * method closes the loop on the copy those two cannot see, because the form's
   * `#options` keys carry a translatable label per member and so must stay a
   * literal map a translator can read.
   *
   * **What breaks without it.** An option added to `#options` alone is offered,
   * stored, and then rewritten to the default by
   * `BackToTopDecisionService::sanitizeKeyword()` — the select changes nothing
   * and nothing reports why. An option *removed* from `#options` alone is
   * simply unreachable while the schema still calls it legal.
   *
   * Order is asserted, not just membership: these lists are read side by side
   * by anyone adding a member, and a reordered copy is how one gets missed.
   */
  public function testTheSelectOptionsAreTheDeclaredRosters(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    self::assertNotEmpty(
      BackToTopDefaults::VOCABULARIES,
      'The owner declares at least one vocabulary. An empty owner would make '
      . 'the loop below assert nothing while still passing.',
    );

    foreach (BackToTopDefaults::VOCABULARIES as $field => $options) {
      if (!is_string($field)) {
        continue;
      }
      $select = $assert->selectExists($field);
      $found = [];
      foreach ($select->findAll('css', 'option') as $option) {
        $found[] = (string) $option->getAttribute('value');
      }
      self::assertSame(
        $options,
        $found,
        $field . ': the rendered select disagrees with '
        . 'BackToTopDefaults::VOCABULARIES.',
      );
    }
  }

  /**
   * The form shows the stored values, which a stock site takes from the theme.
   */
  public function testTheFormShowsTheStoredValues(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $assert->fieldValueEquals('back_to_top__button_size_value', (string) BackToTopDefaults::BUTTON_SIZE);
    $assert->fieldValueEquals('back_to_top__background_color', BackToTopDefaults::BACKGROUND_COLOR);

    $assert->fieldValueEquals(
      'back_to_top__position',
      BackToTopDefaults::POSITION,
    );
    $assert->fieldValueEquals('back_to_top__shape', BackToTopDefaults::SHAPE);
    $assert->fieldValueEquals('back_to_top__style', BackToTopDefaults::STYLE);
    $assert->fieldValueEquals('back_to_top__icon', BackToTopDefaults::ICON);
  }

  /**
   * A submit round-trips every kind of value to config.
   *
   * Checkbox, select, number and color together, because the four take
   * different paths through core's theme-settings submit and a per-type
   * regression would otherwise hide behind whichever type the test picked.
   */
  public function testSubmitRoundTripsEveryKindOfValue(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'back_to_top__progress_on' => FALSE,
      'back_to_top__disable_authenticated_on' => TRUE,
      'back_to_top__position' => 'center',
      'back_to_top__shape' => 'rounded-square',
      'back_to_top__style' => 'outline',
      'back_to_top__icon' => 'chevron-up',
      'back_to_top__button_size_value' => 64,
      'back_to_top__icon_size_value' => 32,
      'back_to_top__border_size_value' => 4,
      'back_to_top__progress_size_value' => 5,
      'back_to_top__scroll_threshold_value' => 250,
      'back_to_top__scroll_duration_value' => 300,
      'back_to_top__hide_below_width_value' => 640,
      'back_to_top__background_color' => '#123456',
    ]);
    $this->assertSession()->statusMessageContains('have been saved');

    self::assertFalse((bool) $this->storedSetting('back_to_top__progress_on'));
    self::assertTrue(
      (bool) $this->storedSetting('back_to_top__disable_authenticated_on'),
    );
    self::assertSame('center', $this->storedSetting('back_to_top__position'));
    self::assertSame(
      'rounded-square',
      $this->storedSetting('back_to_top__shape'),
    );
    self::assertSame('outline', $this->storedSetting('back_to_top__style'));
    self::assertSame('chevron-up', $this->storedSetting('back_to_top__icon'));
    self::assertSame(
      '64',
      (string) $this->storedSetting('back_to_top__button_size_value'),
    );
    self::assertSame(
      '640',
      (string) $this->storedSetting('back_to_top__hide_below_width_value'),
    );
    self::assertSame(
      '#123456',
      $this->storedSetting('back_to_top__background_color'),
    );
  }

  /**
   * The number fields keep core's server-side bounds.
   *
   * They declare no `#element_validate` of their own, so core's
   * `validateNumber` applies and `#min`/`#max` are enforced on the server, not
   * only by the browser. This is the counter-example that makes the color
   * finding below a real gap rather than a house style.
   */
  public function testTheNumberFieldsAreValidatedOnTheServer(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'back_to_top__scroll_threshold_value' => 5000,
    ]);

    $this->assertSession()
      ->statusMessageContains('must be lower than or equal to 800');
    self::assertSame(
      400,
      $this->storedSetting('back_to_top__scroll_threshold_value'),
    );
  }

  /**
   * A color that is not a hex value is rejected on the server.
   *
   * FINDING (d), fixed. The HTML `pattern` attribute is client-side only and a
   * theme-settings save does not run the schema's `Regex`, so before
   * `validateHexColor()` this exact submit stored the string `red` and reported
   * success. The old value has to survive, because a rejected form must not
   * write anything.
   */
  public function testNonHexColorIsRejectedOnTheServer(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'back_to_top__icon_color' => 'red',
    ]);

    $this->assertSession()
      ->statusMessageContains('must be a six-digit hex color such as #1a2b3c');
    self::assertSame(
      '#ffffff',
      $this->storedSetting('back_to_top__icon_color'),
    );
  }

  /**
   * The five color inputs are the shared APEX color field.
   *
   * They were hand-built with a typed `#maxlength` of 7 and a local wrapper
   * around the parent validator. They now come from
   * `apex.form.color_field_builder`, which derives the 7 from the schema's
   * `Length` and keeps this module's `data-group` and wrapper modifier.
   */
  public function testTheColorInputsAreTheSharedColorField(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    foreach (['background', 'border', 'icon', 'progress', 'hover'] as $part) {
      $field = $assert->fieldExists('back_to_top__' . $part . '_color');
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $field->getAttribute('class'),
      );
      $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
      $this->assertSame('7', $field->getAttribute('maxlength'));
      $this->assertSame('back_to_top', $field->getAttribute('data-group'));
    }
    $assert->elementsCount(
      'css',
      '.apex-color-field__wrapper--back_to_top[data-drupal-selector="apex-color-picker"]',
      5,
    );
  }

  /**
   * The three shorthand forms core accepts are normalized, not rejected.
   *
   * `Color::validateHex()` is the validity authority (rule 26), but it accepts
   * more than this module stores: `abc`, `#abc` and `112233` all pass it and
   * all three fail the schema's `/^#[0-9a-fA-F]{6}$/`. Delegating to it alone
   * would therefore have left the finding open in three of its four input
   * shapes, which is why the callback normalizes through
   * `Color::normalizeHexLength()` rather than only checking.
   *
   * The padded case is a shorthand one, and that is forced rather than chosen.
   * `#maxlength => 7` is enforced on the server too — `FormValidator.php:339`,
   * and it runs *before* any `#element_validate` — so ` #A1B2C3` is 8
   * characters and never reaches this callback at all; core rejects it first.
   * Padding can only fit alongside the 3-digit form, which is exactly the case
   * the callback's `trim()` exists for.
   */
  public function testShorthandAndBareHexAreNormalizedToTheStoredForm(): void {
    $this->loginAsThemeAdmin();

    $inputs = [
      '#abc' => '#aabbcc',
      'abc' => '#aabbcc',
      'a1b2c3' => '#a1b2c3',
      ' #ABC ' => '#AABBCC',
    ];
    foreach ($inputs as $typed => $stored) {
      if (!is_string($typed)) {
        continue;
      }
      $this->submitSettingsForm([
        'back_to_top__icon_color' => $typed,
      ]);

      $this->assertSession()->statusMessageContains('have been saved');
      self::assertSame(
        $stored,
        $this->storedSetting('back_to_top__icon_color'),
        sprintf('"%s" is stored as "%s".', $typed, $stored),
      );
    }
  }

  /**
   * Clearing a color field hands the property back to the theme.
   *
   * The field carries no `#required`, so clearing it is how a builder says "no
   * opinion" — and under CLAUDE.md rule 34 that instruction now travels all
   * the way to the page: the module omits the declaration and `apex_theme`'s
   * `@layer apex.tokens` default applies. It used to be swallowed one step
   * earlier, with `sanitizeHex()` substituting the module's own constant, so
   * the theme's declaration could never win and the fact had two owners in the
   * render path.
   *
   * **The empty string is what reaches config, and that is why the schema
   * allows it.** Core's theme-settings submit writes every form value, so
   * there is no point at which the key could be deleted instead; a pattern
   * that rejected '' would have made the supported gesture store
   * schema-invalid config. Asserted here rather than assumed, because the
   * schema allowance and this form path have to agree or one of them is
   * describing a state the other cannot produce.
   *
   * The second color is the control (rule 33): it was not cleared, so it must
   * still be written. Without it an assertion that something is absent could
   * be passing because the whole rule failed to render.
   */
  public function testClearedColorFieldIsHandedBackToTheTheme(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'back_to_top__icon_color' => '',
    ]);

    $this->assertSession()->statusMessageContains('have been saved');
    self::assertSame(
      '',
      $this->storedSetting('back_to_top__icon_color'),
      'Clearing the field stores the empty string, which the config schema '
      . 'allows precisely because it is how "unset" is spelled here.',
    );

    $this->drupalGet('<front>');
    $this->assertNoButtonDeclaration('--apex-back-to-top-icon');
    $this->assertButtonDeclaration('--apex-back-to-top-background:#1c1917');
  }

  /**
   * A margin the schema forbids is accepted, because the form has no ceiling.
   *
   * FINDING (e), fixed by `ea8608b05` — and this test is how that was found to
   * be only half-checked. It used to assert the defect: the two margin fields
   * declared `#min => 0` and no `#max` while the merged schema constrained both
   * to `Range: 0-200`, so a typed 500 was saved, violated the config object's
   * own schema, and painted — the margins being among the four settings the
   * decision service does not clamp.
   *
   * `ea8608b05` gave both margins `boundsFor()`, so core's `validateNumber` now
   * refuses 500 on the server. **That commit did not update this test**, which
   * kept expecting the save to succeed and had been failing ever since:
   * Functional suites are deliberately not gated on push (they need a web
   * server), so nothing reported it. Recorded here because the gap is the
   * lesson, not the assertion.
   *
   * The schema `Range` is still read back afterwards, because the point of the
   * fix was that the form and the schema now agree on the same 200.
   */
  public function testMarginAboveTheSchemaRangeIsRefused(): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm([
      'back_to_top__margin_horizontal_value' => 500,
    ]);

    $this->assertSession()
      ->statusMessageContains('must be lower than or equal to 200');
    self::assertSame(
      24,
      $this->storedSetting('back_to_top__margin_horizontal_value'),
    );

    $definition = $this->container->get('config.typed')
      ->getDefinition('apex_theme.settings');
    $constraints = $definition['mapping']['back_to_top__margin_horizontal_value']['constraints'] ?? [];
    self::assertSame(200, $constraints['Range']['max'] ?? NULL);
  }

  /**
   * Both progress controls are tied to the progress toggle by `#states`.
   *
   * FINDING (f), fixed. The two settings that only matter when the ring renders
   * are the stroke size — alone in its own "Progress" fieldset, which is why
   * the fieldset rather than the field carries the states — and the ring color
   * over in the Colors tab. Asserted through the rendered `data-drupal-states`
   * attribute rather than the form array, because that attribute is what core's
   * `states.js` actually reads.
   *
   * The values themselves must survive it being unchecked: `progress_on` is the
   * single owner of whether the ring renders, so nothing is stranded and rule
   * 27a's reset does not apply. Pinned here so a later reading of 27a does not
   * add one.
   */
  public function testBothProgressControlsAreGatedByTheirToggle(): void {
    $this->submitSettingsFormAsAdmin([
      'back_to_top__progress_on' => FALSE,
      'back_to_top__progress_size_value' => 7,
      'back_to_top__progress_color' => '#123456',
    ]);
    $assert = $this->assertSession();

    $assert->fieldExists('back_to_top__progress_size_value');
    $assert->fieldExists('back_to_top__progress_color');

    $gated = $this->getSession()->getPage()->findAll(
      'css',
      '[data-drupal-states*="back_to_top__progress_on"]',
    );
    self::assertCount(2, $gated, 'Two elements are gated by the toggle.');

    self::assertSame(
      7,
      $this->storedSetting('back_to_top__progress_size_value'),
    );
    self::assertSame(
      '#123456',
      $this->storedSetting('back_to_top__progress_color'),
    );
  }

  /**
   * Submits the form as a theme administrator and returns to it.
   *
   * @param array<string, string|int|bool> $values
   *   Form field name / value pairs.
   */
  private function submitSettingsFormAsAdmin(array $values): void {
    $this->loginAsThemeAdmin();
    $this->submitSettingsForm($values);
    $this->drupalGet('admin/appearance/settings/apex_theme');
  }

}
