<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Functional;

use Drupal\apex_preloader\Feature\ApexPreloaderFeatureProvider;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_preloader\Traits\ApexPreloaderFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * Unlike `apex_animation`, `apex_typography` and `apex_region_backgrounds`,
 * this module's controls do not split into a reachable population and an
 * unreachable one. `ThemeSettingsBuilder::buildPreloaderSettings()` builds the
 * Preloader accordion unconditionally — no region, no container and no placed
 * block is involved — so all 28 settings are reachable on a stock install. That
 * is worth asserting rather than assuming, because it is the exception in this
 * suite.
 *
 * What is unusual here instead is the **write path**, and it is where the
 * module's largest defect lived.
 *
 * FINDING (d), FIXED 2026-08-17 — the six tests below were written to pin the
 * broken behavior and are now inverted, which is the whole record of what
 * changed. **Two of the module's three submit handlers never ran.**
 * `revertUnusedPreloaderValuesSubmit()` and `flattenPreloaderToConfigSubmit()`
 * both began by reading `$form_state->getValue(['apex_settings',
 * 'preloader'])`. The APEX theme-settings containers are **not `#tree`**, so a
 * child's `#parents` is its own key alone (`FormBuilder.php:1117`), every value
 * lands flat, and that nested path was always NULL. Nothing looked broken,
 * because core's `ThemeSettingsForm::submitForm()` writes every flat value to
 * the theme config on its own (`core/includes/theme.inc:249-251`) — so the
 * config-flatten handler was redundant as well as dead, and it is deleted
 * rather than revived.
 *
 * **The revert handler is the one that was actually missed.** It is this
 * module's entire implementation of rule 27a, and none of it happened:
 * switching Loader style away from Logo left `preloader__logo_url` and the
 * three logo dimensions stored; away from Text left `preloader__text_text` and
 * its font size; switching Background type away from Gradient left both
 * gradient stops; away from Image left the image path; to Transparent left the
 * opacity and the background color; and re-checking "Use the logo supplied by
 * the theme" left the custom path it supersedes. Every one of those values is
 * `#states`-hidden rather than absent, so the site builder could not see it,
 * could not clear it, and got it back the moment they returned to that style.
 * Measured on `dd.local` before and after the fix: the identical POST left nine
 * values stranded, and now restores all nine.
 *
 * The trap inside the fix, and the reason each assertion below names a
 * constant: the handler's gradient and image branches assigned `''` rather than
 * the module's declared defaults, while its logo and text branches assigned
 * `PreloaderDefaults::` constants by name. The schema constrains both gradient
 * keys with `Regex: /^#[0-9a-fA-F]{6}$/`, which `''` cannot satisfy — so wiring
 * the handler up as written would have started storing schema-invalid config
 * the moment it began to run. The logo branch was the shape to copy.
 *
 * The two findings below are still open and are still filed, not fixed:
 *
 * FINDING (e): **the color fields are validated only in the browser.** All four
 * are plain textfields carrying an HTML `pattern` attribute and no
 * `#element_validate`, so any submit that does not come from a browser stores
 * what it is given. Identical in shape to `apex_region_backgrounds` (c) and
 * `apex_animation` (a) — the third module in a row, which makes it a suite
 * pattern rather than three local oversights. The number fields in the same
 * tabs are the counter-example in the same form: they declare no
 * `#element_validate` either, so they keep core's `validateNumber` and their
 * bounds are enforced server-side. Both are asserted below, side by side.
 *
 * FINDING (f): **every numeric bound in this module is declared three times and
 * nothing ties the three together.** The schema `Range`, the form `#min`/`#max`
 * and the decision service's clamp each state the same limits independently —
 * the service holds four of them as private constants and hard-codes the rest
 * as literals (1/124 for text size, 1/512 for logo width and height, 0/100 for
 * both opacities). They all agree today, and `PreloaderDefaultsDriftTest`
 * cannot see it: that test pins *default values* only, and `PreloaderDefaults`
 * declares no ranges at all. The values a page actually paints come from the
 * clamp, so a schema or form bound edited alone would be silently ignored. Rule
 * 29 solves exactly this for px/rem dimension fields by making one object own
 * the numbers; these are plain number fields and have no such owner.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[RunTestsInSeparateProcesses]
final class PreloaderSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexPreloaderFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_preloader'];

  /**
   * The one declared setting with no field of its own.
   *
   * `preloader__message_format` is not a control: it is the second half of the
   * welcome message's `text_format` widget, split out by the flatten handler.
   */
  private const DERIVED_SETTING = 'preloader__message_format';

  /**
   * Every declared setting is reachable on a stock install.
   *
   * This is a drift assertion as much as a form one. The feature provider's key
   * list is what the parent registry, the uninstall cleanup and the ownership
   * validator all work from; the form is a second, independent declaration of
   * the same set. A key added to one and not the other leaves either a control
   * nothing owns or an owned setting nobody can set.
   */
  public function testEveryDeclaredSettingHasAReachableField(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach ((new ApexPreloaderFeatureProvider())->getSettingsKeys() as $key) {
      if ($key === self::DERIVED_SETTING) {
        continue;
      }
      // The welcome message is a text_format widget, so its input name carries
      // the sub-element the widget posts.
      $name = $key === 'preloader__message' ? $key . '[value]' : $key;
      $assert->fieldExists($name);
    }
  }

  /**
   * The five tabs are built with no block placed anywhere.
   *
   * The contrast with this module's neighbors is the point: nothing here is
   * gated on a container having content, so a stock install shows the whole
   * feature.
   */
  public function testTheFiveTabsExistOnAStockInstall(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    // RENAMED BY 782fca86 ("Loading & Transitions: one accordion for the
    // click moment"), which prefixed every pane so the five read as one
    // module's group inside a shared accordion. The old titles --
    // "Visibility & where to show", "Background & colors", "Progress &
    // message" -- survive in this module only as SECTION COMMENTS
    // (ThemeSettingsSubscriber.php:23 and :244), never as rendered text, so
    // asserting them was asserting a comment. These are read off the
    // subscriber's '#title' lines, 206-233.
    $assert->pageTextContains('Preloader - Visibility');
    $assert->pageTextContains('Preloader - Appearance');
    $assert->pageTextContains('Preloader - Colors');
    $assert->pageTextContains('Preloader - Timing');
    $assert->pageTextContains('Preloader - Message');
  }

  /**
   * The '#default_tab' value names THIS module's own Visibility pane.
   *
   * Found by `SWEEP-states-selectors.md:153` and discharged in the row-25 walk
   * (2026-08-17). The value was 'edit-apex-settings-preloader-behavior', built
   * from the enum's full dotted path, and no element carried it: core falls
   * back to the first pane (core/misc/vertical-tabs.js:104 sets tabFocus only
   * on an exact id match, lines 111-119 default to '.eq(0)'), and Visibility
   * IS the first pane, so the control was inert and symptomless.
   *
   * Asserting only "some element carries this id" is not enough, and measuring
   * on dd.local is what showed why: apex_back_to_top, apex_preloader and
   * apex_share all render a pane keyed 'behavior', so the id core would derive
   * ('edit-behavior') belongs to whichever of them rendered first — on that
   * site, apex_back_to_top. A test that only checked existence would have gone
   * green while '#default_tab' pointed at another module's pane. So this
   * asserts the named element is the details whose title is ours.
   *
   * The title it looks for is 'Preloader - Visibility' since 782fca86
   * prefixed every pane. The reasoning above is unchanged and is exactly
   * why the prefix matters: with three modules rendering a pane keyed
   * 'behavior', the prefix is what makes ours identifiable at all.
   */
  public function testTheDefaultTabNamesThisModulesOwnPane(): void {
    $this->loginAsThemeAdmin();

    $page = $this->getSession()->getPage();
    $hidden = $page->find(
      'css',
      'input.vertical-tabs__active-tab[name="preloader_tabs__active_tab"]',
    );
    $this->assertNotNull($hidden, 'The preloader vertical tabs did not render.');

    $defaultTab = (string) $hidden->getValue();
    $this->assertNotSame('', $defaultTab, 'No default tab was declared.');

    $named = $page->find('css', '#' . $defaultTab);
    $this->assertNotNull(
      $named,
      sprintf('#default_tab names "%s", which no element carries.', $defaultTab),
    );
    $this->assertStringContainsString(
      'Preloader - Visibility',
      $named->getText(),
      sprintf(
        '#default_tab names "%s", but that element is not this module\'s pane.',
        $defaultTab,
      ),
    );
  }

  /**
   * A submit lands every tab's values at the top level of theme config.
   *
   * One value from each of the five tabs. The keys are checked at the top level
   * specifically, because that is where everything downstream reads them — the
   * decision service, the theme settings provider, the drift test.
   *
   * This is also the pin behind deleting `flattenPreloaderToConfigSubmit()` on
   * 2026-08-17: the module writes no config of its own, and core's
   * `ThemeSettingsForm::submitForm()` hands every form value to
   * `theme_settings_convert_to_config()` (core/includes/theme.inc:249-251),
   * which sets each one. A module-side re-implementation of that would be a
   * second writer for the same fact.
   */
  public function testASubmitFlattensEveryTabToTopLevelConfig(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__visibility' => 'front_only',
      'preloader__animation' => 'pulse',
      'preloader__background_type' => 'transparent',
      'preloader__min_display_time_value' => 700,
      'preloader__progress' => 'bar',
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    self::assertSame('front_only', $this->storedSetting('preloader__visibility'));
    self::assertSame('pulse', $this->storedSetting('preloader__animation'));
    self::assertSame(
      'transparent',
      $this->storedSetting('preloader__background_type'),
    );
    self::assertSame(
      700,
      $this->storedSetting('preloader__min_display_time_value'),
    );
    self::assertSame('bar', $this->storedSetting('preloader__progress'));
  }

  /**
   * The four colors are the shared APEX color field, and required.
   *
   * They were hand-built with a typed `#maxlength` and no `#required`, while
   * their schema Regex is strict (`/^#[0-9a-fA-F]{6}$/`, empty not allowed):
   * clearing one stored `''` against its own schema, because a theme-settings
   * save never runs config constraints. They now come from
   * `apex.form.color_field_builder`, which derives the 7 from the schema, and
   * carry `#required`, so an empty submit is refused and nothing is stored.
   */
  public function testTheColorFieldsAreSharedAndRequired(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $keys = [
      'preloader__spinner_color',
      'preloader__background_color',
      'preloader__background_gradient_from',
      'preloader__background_gradient_to',
    ];
    foreach ($keys as $key) {
      $field = $assert->fieldExists($key);
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $field->getAttribute('class'),
      );
      $this->assertSame('7', $field->getAttribute('maxlength'));
      $this->assertSame('preloader', $field->getAttribute('data-group'));
      $this->assertTrue($field->hasAttribute('required'), "{$key} is required.");
    }

    $before = $this->storedSetting('preloader__spinner_color');
    $this->submitForm([
      'preloader__on' => TRUE,
      'preloader__spinner_color' => '',
    ], 'Save configuration');
    $assert->statusCodeEquals(200);
    $assert->elementExists('css', '.messages--error');
    self::assertSame($before, $this->storedSetting('preloader__spinner_color'));
  }

  /**
   * The welcome message is split into two plain string keys.
   *
   * Without the flatten handler the `{value, format}` array reaches
   * `Config::save()` against a schema that says string, and the save throws.
   * The unit test proves the handler transforms a FormState; this proves it is
   * registered early enough to run before core writes — and, unlike the
   * module's other two handlers, that it reads a path the form actually
   * produces.
   *
   * The stored format is set to `plain_text` first. The widget takes its
   * `#format` from config and falls back to `basic_html`, which the testing
   * profile does not ship; core then renders the textarea disabled and the
   * posted value is discarded, so a test that skipped this step would be
   * asserting against a field the browser could not have filled either.
   */
  public function testTheWelcomeMessageIsSplitIntoTwoStringKeys(): void {
    $this->setPreloaderSettings([
      ['preloader__message_format', 'plain_text'],
    ]);
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__message[value]' => 'Nearly there',
    ], 'Save configuration');

    $this->assertSession()->statusCodeEquals(200);
    self::assertSame(
      'Nearly there',
      $this->storedSetting('preloader__message'),
    );
    self::assertSame(
      'plain_text',
      $this->storedSetting(self::DERIVED_SETTING),
    );
  }

  /**
   * Rule 27a: leaving Gradient restores both stops to their defaults.
   *
   * The stops must come back as `#ffffff`/`#e0e0e0`, never as `''`: the schema
   * constrains both with `Regex: /^#[0-9a-fA-F]{6}$/`, so blanking them would
   * store config the schema rejects. That is the trap the original handler
   * carried, and it is why this test asserts the constants by name rather than
   * merely asserting the posted colors are gone.
   */
  public function testLeavingGradientRestoresBothStopDefaults(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'gradient',
      'preloader__background_gradient_from' => '#111111',
      'preloader__background_gradient_to' => '#222222',
    ], 'Save configuration');

    self::assertSame(
      '#111111',
      $this->storedSetting('preloader__background_gradient_from'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'solid',
    ], 'Save configuration');

    self::assertSame(
      'solid',
      $this->storedSetting('preloader__background_type'),
    );
    self::assertSame(
      PreloaderDefaults::GRADIENT_FROM,
      $this->storedSetting('preloader__background_gradient_from'),
    );
    self::assertSame(
      PreloaderDefaults::GRADIENT_TO,
      $this->storedSetting('preloader__background_gradient_to'),
    );
  }

  /**
   * Rule 27a: leaving a logo style restores the path and the dimensions.
   *
   * All four keys go back to their `PreloaderDefaults` constants. The width and
   * opacity assertions matter as much as the path: they are the two the site
   * builder would meet again, already changed, the next time they pick a logo
   * style.
   */
  public function testLeavingALogoStyleRestoresTheLogoDefaults(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'logo',
      'preloader__logo_use_default_on' => FALSE,
      'preloader__logo_url' => 'public://brand.svg',
      'preloader__logo_width_value' => 300,
      'preloader__logo_opacity_value' => 40,
    ], 'Save configuration');

    self::assertSame(
      'public://brand.svg',
      $this->storedSetting('preloader__logo_url'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'spinner',
    ], 'Save configuration');

    self::assertSame('spinner', $this->storedSetting('preloader__style'));
    self::assertSame(
      PreloaderDefaults::LOGO_URL,
      $this->storedSetting('preloader__logo_url'),
    );
    self::assertSame(
      PreloaderDefaults::LOGO_WIDTH,
      $this->storedSetting('preloader__logo_width_value'),
    );
    self::assertSame(
      PreloaderDefaults::LOGO_OPACITY,
      $this->storedSetting('preloader__logo_opacity_value'),
    );
  }

  /**
   * Rule 27a: leaving a text style restores the text and its size.
   *
   * The target style here is `logo`, not `spinner`, so this also proves the two
   * appearance groups are gated independently — the logo branch must not run
   * while a logo style is being selected.
   */
  public function testLeavingATextStyleRestoresTheTextDefaults(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'text',
      'preloader__text_text' => 'One moment',
      'preloader__text_font_size_value' => 40,
    ], 'Save configuration');

    self::assertSame(
      'One moment',
      $this->storedSetting('preloader__text_text'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'logo',
    ], 'Save configuration');

    self::assertSame('logo', $this->storedSetting('preloader__style'));
    self::assertSame(
      PreloaderDefaults::TEXT_TEXT,
      $this->storedSetting('preloader__text_text'),
    );
    self::assertSame(
      PreloaderDefaults::TEXT_FONT_SIZE,
      $this->storedSetting('preloader__text_font_size_value'),
    );
  }

  /**
   * Rule 27a: re-checking "use the theme logo" clears the custom path.
   *
   * The checkbox is what the decision service reads first, so a path left
   * behind it is config the site builder can neither see nor reach — and it
   * would come back, unannounced, the day they unchecked the box again. The
   * style stays `logo` throughout, so the checkbox is the only gate under test.
   */
  public function testCheckingUseTheThemeLogoClearsTheCustomPath(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'logo',
      'preloader__logo_use_default_on' => FALSE,
      'preloader__logo_url' => 'public://brand.svg',
    ], 'Save configuration');

    self::assertSame(
      'public://brand.svg',
      $this->storedSetting('preloader__logo_url'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__style' => 'logo',
      'preloader__logo_use_default_on' => TRUE,
    ], 'Save configuration');

    self::assertTrue(
      (bool) $this->storedSetting('preloader__logo_use_default_on'),
    );
    self::assertSame(
      PreloaderDefaults::LOGO_URL,
      $this->storedSetting('preloader__logo_url'),
    );
  }

  /**
   * Rule 27a: a transparent background restores the opacity and the color.
   *
   * Opacity has no meaning for a type that paints nothing, and the color is
   * offered for `solid` and `image` only — so both are restored, and neither is
   * left as a stored value with no control behind it.
   */
  public function testATransparentBackgroundRestoresOpacityAndColor(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'solid',
      'preloader__background_color' => '#123456',
      'preloader__background_opacity_value' => 30,
    ], 'Save configuration');

    self::assertSame(
      30,
      $this->storedSetting('preloader__background_opacity_value'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'transparent',
    ], 'Save configuration');

    self::assertSame(
      PreloaderDefaults::BACKGROUND_OPACITY,
      $this->storedSetting('preloader__background_opacity_value'),
    );
    self::assertSame(
      PreloaderDefaults::BACKGROUND_COLOR,
      $this->storedSetting('preloader__background_color'),
    );
  }

  /**
   * Rule 27a: leaving the image type clears the path, and keeps the color.
   *
   * The two halves are the point. The image path is gated on the type and goes;
   * the background color is *not* gated on it — `solid` uses the color too,
   * and `buildImageBackgroundLines()` uses it as the image's own fallback — so
   * a handler that cleared everything it saw would take a value still in use.
   */
  public function testLeavingTheImageTypeClearsThePathButKeepsTheColor(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'image',
      'preloader__background_image_url' => 'public://bg.jpg',
      'preloader__background_color' => '#123456',
    ], 'Save configuration');

    self::assertSame(
      'public://bg.jpg',
      $this->storedSetting('preloader__background_image_url'),
    );

    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__background_type' => 'solid',
    ], 'Save configuration');

    self::assertSame(
      PreloaderDefaults::BACKGROUND_IMAGE_URL,
      $this->storedSetting('preloader__background_image_url'),
    );
    self::assertSame(
      '#123456',
      $this->storedSetting('preloader__background_color'),
    );
  }

  /**
   * FINDING (e), FIXED by backlog 5.8: the server now refuses a non-hex color.
   *
   * WHAT THIS ASSERTED UNTIL 2026-09-23, and why it was written that way. The
   * `pattern` attribute is client-side only, and a theme-settings save never
   * runs the config schema's `Regex` constraint — `Config::save()` casts and
   * returns — so any submit that did not come from a browser stored a value
   * this module's own schema rejects. This test PINNED that defect: it posted
   * `#zzzzzz` and asserted it was stored, so the bug could not be fixed
   * silently or reappear unnoticed.
   *
   * It is INVERTED rather than deleted (CLAUDE.md rule 37): the same submit now
   * has to be refused, and the previously stored value has to survive, because
   * a rejected form must not write anything.
   *
   * `#maxlength` of 7 still matters to the shape of the test and is why the
   * payload is exactly seven characters: core enforces that bound in
   * `FormValidator::performRequiredValidation()` BEFORE any
   * `#element_validate` runs, so a longer payload would be rejected for its
   * length and this test would pass while proving nothing about hex.
   */
  public function testANonHexColorIsRefusedByTheServer(): void {
    $this->loginAsThemeAdmin();
    $this->assertSession()->elementAttributeContains(
      'css',
      'input[name="preloader__spinner_color"]',
      'pattern',
      '#[a-fA-F0-9]{6}',
    );

    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__spinner_color' => '#zzzzzz',
    ], 'Save configuration');

    $this->assertSession()
      ->statusMessageContains('must be a six-digit hex color such as #1a2b3c');
    self::assertNotSame(
      '#zzzzzz',
      $this->storedSetting('preloader__spinner_color'),
      'A rejected form must not write anything, so the bad value must not be '
      . 'in config.',
    );
  }

  /**
   * The three shorthand forms core accepts are normalized, not rejected.
   *
   * `Color::validateHex()` is the validity authority (rule 26), and it accepts
   * four shapes where every APEX color schema stores one: `#abc`, `abc` and
   * `aabbcc` all pass it and all three fail `/^#[0-9a-fA-F]{6}$/`. Validating
   * alone would therefore have left finding (e) open in three of its four
   * input shapes, which is why the shared callback normalizes through
   * `Color::normalizeHexLength()` rather than only checking.
   *
   * The expansion is lossless — `#abc` and `#aabbcc` are the same color — so
   * this is the friendly reading of the maintainer's "use strict 6-digit hex":
   * strict at the stored end, permissive at the typed end.
   */
  public function testShorthandHexIsNormalizedRatherThanRejected(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'preloader__on' => TRUE,
      'preloader__spinner_color' => '#abc',
    ], 'Save configuration');

    $this->assertSession()->statusMessageContains('have been saved');
    self::assertSame(
      '#aabbcc',
      $this->storedSetting('preloader__spinner_color'),
      '#abc must be stored as its six-digit equivalent, not rejected and not '
      . 'stored as typed.',
    );
  }

  /**
   * The number fields in the same form are enforced on the server.
   *
   * The counter-example to finding (e), and the reason it is a finding rather
   * than a limitation of the framework: these fields declare no
   * `#element_validate` either, so they keep core's `validateNumber` and the
   * bound holds. The color fields could have the same treatment.
   */
  public function testANumberOutsideItsBoundIsRejectedServerSide(): void {
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__text_font_size_value' => 500,
    ], 'Save configuration');

    $this->assertSession()->pageTextContains(
      'Font size (px) must be lower than or equal to 124.',
    );
    self::assertNotSame(
      500,
      $this->storedSetting('preloader__text_font_size_value'),
    );
  }

  /**
   * The path-rules textarea round-trips its lines unchanged.
   *
   * The rules are parsed at render time, never at save time, so the stored
   * value has to survive verbatim — including the `-/` exclude prefix, which is
   * the one piece of syntax a well-meaning trim would eat.
   */
  public function testThePathRulesTextareaRoundTripsVerbatim(): void {
    $rules = "card/*\n-/admin\nuser/1";
    $this->loginAsThemeAdmin();
    $this->submitForm([
      // RULE 27a, ADDED 2026-09-11. `782fca86` made the preloader's 30
      // gated keys reset when this switch is off -- its own message says
      // \"Purge measured 30 keys -> 0\". A submit without it therefore
      // stores NOTHING, which is correct behavior and is why every
      // assertion below was reading NULL. Keeping the parent feature on
      // is what lets each test measure its OWN sub-feature reset.
      'preloader__on' => TRUE,
      'preloader__path_rules' => $rules,
    ], 'Save configuration');

    self::assertSame(
      $rules,
      $this->storedSetting('preloader__path_rules'),
    );
  }

  /**
   * A site without the default format still saves for a filter admin.
   *
   * The welcome message used to force `#format` to the stored or default
   * format whether or not it existed. Core's TextFormat element then makes the
   * format selector required with no default for anyone holding `administer
   * filters` (filter/src/Element/TextFormat.php: `!$format_exists &&
   * $user_is_admin`), so an untouched save failed with "Text format field is
   * required." and stored nothing.
   */
  public function testAnUntouchedSaveWorksWithoutTheDefaultFormat(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $storage->load(PreloaderDefaults::MESSAGE_FORMAT)?->delete();
    // Control: the default format really is absent from this site.
    self::assertNull($storage->load(PreloaderDefaults::MESSAGE_FORMAT));
    $this->setPreloaderSettings([]);

    $this->drupalLogin($this->drupalCreateUser([
      ...self::THEME_ADMIN_PERMISSIONS,
      'administer filters',
    ]));
    $this->drupalGet(self::SETTINGS_FORM);
    // Control: the message widget is on the form being saved.
    $this->assertSession()->fieldExists('preloader__message[value]');
    $this->submitForm([], 'Save configuration');

    $this->assertSession()->pageTextNotContains('Text format field is required.');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    // Core chose a format the site has, so the render path can use it.
    $stored = $this->storedSetting('preloader__message_format');
    self::assertIsString($stored);
    self::assertNotNull($storage->load($stored));
  }

  /**
   * A message stored in a disabled format is locked, as core locks it.
   *
   * Core's text_format element (filter/src/Element/TextFormat.php, the
   * `!$user_has_access || !$format_exists` branch) disables the field and
   * replaces the source with a notice, so an account cannot read or re-save
   * the unfiltered text under a different format. Dropping `#format` when
   * the stored format is unavailable bypassed that: the raw source showed in
   * an editable textarea under the user's own default format.
   */
  public function testAMessageInADisabledFormatIsLockedOnTheForm(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $retired = $storage->create([
      'format' => 'retired_html',
      'name' => 'Retired HTML',
    ]);
    $retired->save();
    $retired->disable()->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'RAW-SOURCE-MARKER'],
      ['preloader__message_format', 'retired_html'],
    ]);

    $this->loginAsThemeAdmin();
    // Control: the message widget is on the form.
    $this->assertSession()->fieldExists('preloader__message[value]');
    $this->assertSession()->responseNotContains('RAW-SOURCE-MARKER');
    $this->assertSession()->pageTextContains('This field has been disabled because you do not have sufficient permissions to edit it.');

    // The locked field still saves: the stored pair comes back unchanged.
    $this->submitForm([], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    self::assertSame('RAW-SOURCE-MARKER', $this->storedSetting('preloader__message'));
    self::assertSame('retired_html', $this->storedSetting('preloader__message_format'));
  }

  /**
   * A message with no stored format, whose default format is gone, is locked.
   *
   * The dropper does not store a format equal to the default, so a message
   * written in `basic_html` is stored with the format unset. If `basic_html`
   * is then disabled, the field must lock exactly as for a stored format:
   * the message was written for that format, so omitting `#format` would
   * show its unfiltered source editable under another one.
   */
  public function testAMessageWithAnUnsetFormatLocksWhenTheDefaultIsDisabled(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $basic = $storage->load(PreloaderDefaults::MESSAGE_FORMAT)
      ?? $storage->create([
        'format' => PreloaderDefaults::MESSAGE_FORMAT,
        'name' => 'Basic HTML',
      ]);
    $basic->save();
    $basic->disable()->save();
    $this->config('apex_theme.settings')
      ->clear('preloader__message_format')
      ->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'RAW-SOURCE-MARKER'],
    ]);
    // Control: the format really is unset.
    self::assertNull($this->storedSetting('preloader__message_format'));

    $this->loginAsThemeAdmin();
    $this->assertSession()->fieldExists('preloader__message[value]');
    $this->assertSession()->responseNotContains('RAW-SOURCE-MARKER');
    $this->assertSession()->pageTextContains('This field has been disabled because you do not have sufficient permissions to edit it.');
  }

  /**
   * When the stored format exists, an untouched save keeps it.
   *
   * The negative half: a fix that always omitted `#format` would make core
   * pick the user's first format and silently replace the site's choice.
   * Asserted on the stored value, not the selector: with one non-fallback
   * format core hides the selector (TextFormat.php `#access` count > 1).
   */
  public function testAnExistingStoredFormatIsStillPreselected(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $storage->create([
      'format' => 'apex_test_html',
      'name' => 'APEX test HTML',
      // Heavier than plain_text (10), so a fix that always omitted `#format`
      // would preselect plain_text here and this test would fail.
      'weight' => 20,
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message_format', 'apex_test_html'],
    ]);

    $this->drupalLogin($this->drupalCreateUser([
      ...self::THEME_ADMIN_PERMISSIONS,
      'administer filters',
      'use text format apex_test_html',
    ]));
    $this->drupalGet(self::SETTINGS_FORM);
    $this->submitForm([], 'Save configuration');

    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    self::assertSame(
      'apex_test_html',
      $this->storedSetting('preloader__message_format'),
    );
  }

  /**
   * A format the account may not use is refused at save, and nothing stored.
   *
   * Render trusts the stored format id (the APEX allowlist is gone), so the
   * save is the only guard: core's text_format element offers only the
   * formats the account may use, and the select's own validation refuses any
   * other value. The POST is forged below the browser, because a browser
   * cannot pick an option the form never rendered. The control at the end
   * sends the same forged POST with a format the account DOES hold, so the
   * refusal is the permission and not the forging.
   */
  public function testAFormatTheAccountMayNotUseIsRefusedAtSave(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $storage->create([
      'format' => 'apex_test_html',
      'name' => 'APEX test HTML',
    ])->save();
    $storage->create([
      'format' => 'full_html',
      'name' => 'Full HTML',
    ])->save();
    $storage->create([
      'format' => 'second_html',
      'name' => 'Second HTML',
    ])->save();
    $this->setPreloaderSettings([
      ['preloader__message_format', 'apex_test_html'],
    ]);

    $this->drupalLogin($this->drupalCreateUser([
      ...self::THEME_ADMIN_PERMISSIONS,
      'use text format apex_test_html',
      'use text format second_html',
    ]));
    $this->drupalGet(self::SETTINGS_FORM);
    // Control: the selector is rendered and does not offer full_html.
    $this->assertSession()->selectExists('preloader__message[format]');
    $this->assertSession()
      ->optionNotExists('preloader__message[format]', 'full_html');

    $this->forgeSave('PAYLOAD-MARKER <script>x</script>', 'full_html');
    // Core's select validation (FormValidator::performRequiredValidation()).
    $this->assertSession()->pageTextContains('The submitted value full_html in the Text format element is not allowed.');
    $this->assertSession()
      ->pageTextNotContains('The configuration options have been saved.');
    self::assertSame('apex_test_html', $this->storedSetting('preloader__message_format'));
    self::assertNotSame('PAYLOAD-MARKER <script>x</script>', $this->storedSetting('preloader__message'));

    // Control: the identical forged POST with a format the account holds.
    $this->drupalGet(self::SETTINGS_FORM);
    $this->forgeSave('ALLOWED-MARKER', 'second_html');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    self::assertSame('second_html', $this->storedSetting('preloader__message_format'));
    self::assertSame('ALLOWED-MARKER', $this->storedSetting('preloader__message'));
  }

  /**
   * A filter admin must choose a format before a disabled one is re-saved.
   *
   * Core's text_format element (`!$format_exists && $user_is_admin`) makes
   * the selector required with no default, so an untouched save is refused
   * and the stored pair survives; choosing a format then saves.
   */
  public function testAFilterAdminMustChooseAFormatForADisabledOne(): void {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('filter_format');
    $storage->create([
      'format' => 'apex_test_html',
      'name' => 'APEX test HTML',
    ])->save();
    $retired = $storage->create([
      'format' => 'retired_html',
      'name' => 'Retired HTML',
    ]);
    $retired->save();
    $retired->disable()->save();
    $this->setPreloaderSettings([
      ['preloader__message', 'KEEP-MARKER'],
      ['preloader__message_format', 'retired_html'],
    ]);

    $this->drupalLogin($this->drupalCreateUser([
      ...self::THEME_ADMIN_PERMISSIONS,
      'administer filters',
      'use text format apex_test_html',
    ]));
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->selectExists('preloader__message[format]');
    $this->submitForm([], 'Save configuration');

    $this->assertSession()->pageTextContains('Text format field is required.');
    self::assertSame('retired_html', $this->storedSetting('preloader__message_format'));
    self::assertSame('KEEP-MARKER', $this->storedSetting('preloader__message'));

    $this->submitForm(['preloader__message[format]' => 'apex_test_html'], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');
    self::assertSame('apex_test_html', $this->storedSetting('preloader__message_format'));
    self::assertSame('KEEP-MARKER', $this->storedSetting('preloader__message'));
  }

  /**
   * Submits the open settings form with a forged message and format.
   *
   * Uses the BrowserKit form with validation disabled, so a value the
   * rendered select does not offer still reaches the server.
   *
   * @param string $message
   *   The message source to post.
   * @param string $format
   *   The text format id to post.
   */
  private function forgeSave(string $message, string $format): void {
    $client = $this->getSession()->getDriver()->getClient();
    $form = $client->getCrawler()->selectButton('Save configuration')->form();
    $form->disableValidation();
    $form['preloader__message[value]']->setValue($message);
    $form['preloader__message[format]']->setValue($format);
    $client->submit($form);
  }

}
