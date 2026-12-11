<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Functional;

use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use Drupal\Tests\apex_animation\Traits\ApexAnimationFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * This module's controls live in two structurally different places, and the
 * split is the fact worth writing down. The three page-level features (page
 * load, scroll fade-in, view transitions) go into the shared
 * `Loading & Transitions` accordion — their switches in "What happens on
 * click" beside apex_preloader's, their durations in "Transitions & fades" —
 * which
 * `ThemeSettingsBuilder` builds unconditionally, so those seven controls are
 * reachable on any install.
 *
 * ⭐ THEY WERE IN `Apex Page > Animation Settings` UNTIL 2026-09-09. That tab
 * held these three fieldsets and nothing else, so moving them emptied it and
 * it was deleted rather than left showing a hollow heading.
 *
 * The 21 per-region controls (five border fields plus a hover checkbox
 * for each of top / bottom / footer) go into grouped-container accordions that
 * exist only once the container has a region with enabled blocks, and
 * `apex_theme` ships **no default block in any of its eleven container
 * regions**. On a stock install every one of those 21 controls is therefore
 * unreachable while its stored value still paints — this module reads config,
 * not the form — the same control-can-vanish-while-its-effect-lives asymmetry
 * `apex_typography` and `apex_region_backgrounds` have.
 *
 * The other thing only a Functional test can show is that rule 27a actually
 * fires. `ThemeSettingsResetTest` proves `resetGatedSettingsSubmit()` does the
 * right thing when handed a FormState; it cannot prove the handler is on
 * `$form['#submit']` at all, or that `array_unshift()` really puts it ahead of
 * core's `ThemeSettingsForm::submitForm()`, which is what writes the values.
 * Get that order wrong and the reset runs after the save and does nothing —
 * with the unit test still green. Both directions are exercised here through a
 * real submit.
 *
 * **FINDING (a) — FIXED 2026-08-11.** The animated-border color had been
 * validated only in the browser: a plain textfield carrying an HTML `pattern`
 * attribute and no `#element_validate`, so a submit that bypassed the browser
 * stored whatever it was given. Nothing rendered wrong — `CssColorSanitizer`
 * rejects it on the way out and the declaration is omitted, leaving the CSS
 * fallback `var(--r-border)` — but stored config then disagreed with the page
 * and the site builder was shown a color that did nothing. It now runs core's
 * `Color::validateHex()` on submit, and empty stays valid because empty is the
 * field's default and means "use the region color".
 *
 * The number fields in the same fieldset were always the counter-example and
 * the contrast is still the point: they declare no `#element_validate` either,
 * so they *do* receive core's `validateNumber` and their `#max` is enforced —
 * `apex_typography` fails exactly there by overriding the callback, and this
 * module does not. The color field is the case where declaring nothing bought
 * nothing, because core has no default validator for a textfield.
 *
 * `apex_region_backgrounds` finding (c) is the same shape and is still open; a
 * shared hex validator on the parent is worth considering when that unit is
 * walked, and was deliberately not built here on one consumer.
 *
 * **FINDING (b) — FIXED 2026-08-11.** The form bounds and the schema bounds had
 * disagreed on two of the five border fields: `#min` on width was 1 while the
 * schema `Range` allowed 0, and `#max` on radius was 50 while the schema
 * allowed
 * 100. Rule 29's "all four layers must agree" is written for the px/rem
 * dimension builder, but the reason generalizes: the form is the only
 * enforcement, so the schema's extra headroom was reachable by config import
 * and by `drush cset` and nothing rejected it, and both ends still rendered —
 * width 0 painting an invisible border, radius 100 clamped by nothing — so the
 * disagreement was silent. The maintainer settled it in **opposite
 * directions**: the form won on width (a 0 px animated border has nothing to
 * draw), the schema won on radius (100 px on a full-width container is a
 * legitimate look).
 *
 * **FINDING (c) — FIXED 2026-08-11.** The gradient roster had been declared
 * twice: `AnimationOptionsProviderInterface::ANIMATION_TYPES` is what
 * `AnimationLibraryBuilder` turns into 24 libraries, and
 * `AnimationOptionsProvider::getAnimationLabels()` was a second, independent
 * list of the same 24 slugs and is what fills both selects. They agreed, and
 * nothing made them: a gradient added to the labels alone would have become an
 * option whose stylesheet did not exist, and one added to the constant alone a
 * library no site builder could select. The labels map keeps its human strings
 * — they have to reach the string catalogue — but it now *derives* from the
 * constant rather than restating it (rule 1): the constant drives the loop, and
 * a slug with no name falls back to its title-cased self.
 * `testBothTextAnimationSelectsOfferEveryGradient()` still asserts the two ends
 * agree, which is now a regression pin rather than the only thing holding them
 * together.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
#[RunTestsInSeparateProcesses]
final class AnimationSettingsFormTest extends ApexThemeBrowserTestBase {

  use ApexAnimationFixtureTrait;
  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_animation', 'block'];

  /**
   * The animated region used for the per-region control assertions.
   *
   * Any of the three would do; `bottom` is used because its container is empty
   * on a stock install, like the other two, and it is not the one the output
   * half places blocks in.
   */
  private const PROBE_REGION = 'bottom';

  /**
   * The page-level fieldsets exist on a stock install, with every control.
   *
   * The `Loading & Transitions` accordion is built unconditionally by
   * ThemeSettingsBuilder::buildPreloaderSettings(), so these seven controls
   * need no block anywhere. Asserted before any block is placed so a regression
   * that made the tab depend on region content fails here.
   *
   * ⚠ THEY LIVED IN `Apex Page > Animation Settings` UNTIL 2026-09-09 and this
   * docblock still said so afterwards. The assertions never broke, because
   * fieldExists() searches the whole page rather than one accordion -- which is
   * exactly why a stale location in a comment can survive a green run.
   */
  public function testThePageLevelControlsExistOnAStockInstall(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    foreach (array_keys(ApexAnimationDefaults::gatedSettings()) as $toggle) {
      if (str_contains($toggle, '_region_')) {
        continue;
      }
      $assert->fieldExists($toggle);
    }

    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      if (str_contains($toggle, '_region_')) {
        continue;
      }
      foreach (array_keys($gated) as $setting) {
        $assert->fieldExists($setting);
      }
    }
  }

  /**
   * The per-region controls appear only with their container's first block.
   *
   * Asserted causally rather than by listing today's stock regions: none of the
   * three containers has a default block, so none of the 21 controls is on the
   * page; place one block in a bottom region and all six bottom controls appear
   * while top and footer stay absent.
   */
  public function testTheRegionControlsAppearWithTheirContainersFirstBlock(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    foreach ($this->animatedRegions() as $region) {
      foreach ($this->regionControls($region) as $field) {
        $assert->fieldNotExists($field);
      }
    }

    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();

    foreach ($this->regionControls(self::PROBE_REGION) as $field) {
      $assert->fieldExists($field);
    }
    foreach ($this->animatedRegions() as $region) {
      if ($region === self::PROBE_REGION) {
        continue;
      }
      foreach ($this->regionControls($region) as $field) {
        $assert->fieldNotExists($field);
      }
    }
  }

  /**
   * Both text-animation selects offer every declared gradient, once each.
   *
   * Drives the assertion from `ANIMATION_TYPES` — the list the library builder
   * uses — so the two independent declarations of the roster (FINDING (c)) are
   * pinned to each other: a gradient in one and not the other fails here rather
   * than shipping as an option with no library, or a library nobody can pick.
   */
  public function testBothTextAnimationSelectsOfferEveryGradient(): void {
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $types = AnimationOptionsProviderInterface::ANIMATION_TYPES;
    $this->assertNotEmpty($types);

    foreach ($types as $gradient) {
      $assert->optionExists('animation__site_name', 'animate-site-' . $gradient);
      $assert->optionExists('animation__title', 'animate-title-' . $gradient);
    }

    // Plus the "- None -" option each select prepends.
    $siteName = $assert->selectExists('animation__site_name');
    $this->assertCount(count($types) + 1, $siteName->findAll('css', 'option'));

    $labels = array_keys(
      $this->container->get('apex_animation.options_provider')
        ->getAnimationLabels(),
    );
    $this->assertSame(
      $types,
      $labels,
      'The labels map and ANIMATION_TYPES have drifted apart.',
    );
  }

  /**
   * Unchecking a toggle through the form restores every value it gated.
   *
   * This is the end-to-end half of rule 27a: the values start dirty in config,
   * the site builder unchecks all three page-level toggles in one submit, and
   * the defaults have to be what is stored afterwards. A handler that ran after
   * core's save — or was never registered — leaves the dirty values behind.
   */
  public function testUncheckingATogglePlacesItsDefaultsBackInConfig(): void {
    $dirty = [];
    $edit = [];
    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      if (str_contains($toggle, '_region_')) {
        continue;
      }
      $dirty[] = [$toggle, TRUE];
      $edit[$toggle] = FALSE;
      foreach (array_keys($gated) as $setting) {
        // Doubling, rather than a fixed offset: every one of these defaults
        // sits at or below half its own '#max', so the dirty value is always
        // different from the default AND still passes the number element's
        // validation on the way back in. A test that posted an out-of-range
        // value would fail at validation and never reach the reset handler.
        $dirty[] = [$setting, ((int) $gated[$setting]) * 2];
      }
    }
    $this->setAnimationSettings($dirty);

    $this->loginAsThemeAdmin();
    $this->submitForm($edit, 'Save configuration');

    // INVERTED 2026-10-10 (Plan A, B4): the reset writes each default and
    // the default dropper then clears it, so "restored" now means absent;
    // the render path falls back to the same ApexAnimationDefaults constant.
    // Asserted on the stored KEYS: `storedSetting()` returns NULL for a key
    // stored as NULL too, so it cannot tell "dropped" from "kept as null".
    $stored = $this->storedKeysWithPrefix('animation__');
    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      if (str_contains($toggle, '_region_')) {
        continue;
      }
      $this->assertNotContains(
        $toggle,
        $stored,
        sprintf('%s off is its default and must not be stored.', $toggle),
      );
      foreach (array_keys($gated) as $setting) {
        $this->assertNotContains(
          $setting,
          $stored,
          sprintf('%s was not cleared when %s went off.', $setting, $toggle),
        );
      }
    }
  }

  /**
   * A toggle left on keeps the values it gates exactly as submitted.
   *
   * The other direction of the same handler: a reset that fired regardless of
   * the checkbox would pass the test above and destroy the site builder's
   * settings here.
   */
  public function testAToggleLeftOnKeepsTheValuesItGates(): void {
    $this->loginAsThemeAdmin();

    $edit = [
      'animation__scroll_opacity_on' => TRUE,
      'animation__scroll_opacity_fade_in_value' => 1400,
      'animation__scroll_opacity_fade_out_value' => 600,
      'animation__scroll_opacity_zone_value' => 22,
    ];
    $this->submitForm($edit, 'Save configuration');

    $this->assertTrue((bool) $this->storedSetting('animation__scroll_opacity_on'));
    $this->assertSame(1400, $this->storedSetting('animation__scroll_opacity_fade_in_value'));
    $this->assertSame(600, $this->storedSetting('animation__scroll_opacity_fade_out_value'));
    $this->assertSame(22, $this->storedSetting('animation__scroll_opacity_zone_value'));
  }

  /**
   * The number fields' declared maximum is enforced server-side.
   *
   * None of this module's number elements overrides `#element_validate`, so
   * `Number::getInfo()`'s `validateNumber` survives `$element += $info` in
   * `FormBuilder::doBuildForm()` and the `#max` is real. This is the direct
   * counter-example to the `apex_typography` finding, where five elements pass
   * their own callback and advertise a ceiling nothing checks.
   *
   * The failure is read off the rebuilt form rather than off a status message:
   * a rejected submit re-renders the form with the offending value still in the
   * field and core's `error` class on it, whereas an accepted one redirects and
   * shows the stored value. That distinction holds regardless of whether the
   * active theme renders a messages region at all.
   */
  public function testTheDurationMaximumIsEnforcedServerSide(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'animation__page_load_on' => TRUE,
      'animation__page_load_duration_value' => 9999,
    ], 'Save configuration');

    $assert = $this->assertSession();
    $assert->fieldValueEquals('animation__page_load_duration_value', '9999');
    $assert->elementExists(
      'css',
      'input[name="animation__page_load_duration_value"].error',
    );
    $this->assertNotSame(
      9999,
      $this->storedSetting('animation__page_load_duration_value'),
    );
  }

  /**
   * A border color that is not a hex is rejected server-side.
   *
   * The HTML `pattern` attribute is a promise only the browser keeps; this
   * asserts the one that holds for every submit. Read off the rebuilt form for
   * the same reason as the number-maximum test above: a rejected submit
   * re-renders with core's `error` class on the field, an accepted one
   * redirects.
   *
   * The value stays inside `#maxlength` on purpose: length is the other thing
   * the field constrains, and a longer string would be rejected for that
   * reason and prove nothing about the hex check.
   */
  public function testANonHexBorderColorIsRejected(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();

    $toggle = 'animation__region_' . self::PROBE_REGION . '_border_on';
    $field = 'animation__region_' . self::PROBE_REGION . '_border_color';
    $this->submitForm([
      $toggle => TRUE,
      $field => '#zzz',
    ], 'Save configuration');

    $this->assertSession()->elementExists(
      'css',
      'input[name="' . $field . '"].error',
    );
    $this->assertNotSame('#zzz', $this->storedSetting($field));
  }

  /**
   * An empty border color is accepted and means "use the region color".
   *
   * The other direction of the same validator, and the one a too-eager check
   * would break: the field's default is NULL and its placeholder says as much,
   * so requiring a hex would make an optional field mandatory.
   */
  public function testAnEmptyBorderColorIsAccepted(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();

    $toggle = 'animation__region_' . self::PROBE_REGION . '_border_on';
    $field = 'animation__region_' . self::PROBE_REGION . '_border_color';
    $this->submitForm([
      $toggle => TRUE,
      $field => '',
    ], 'Save configuration');

    $this->assertSession()->elementNotExists(
      'css',
      'input[name="' . $field . '"].error',
    );
    $this->assertTrue((bool) $this->storedSetting($toggle));
    // INVERTED 2026-10-10 (Plan A, B4): empty is the NULL default, so it is
    // not stored at all rather than stored as '' or as NULL. Asserted on the
    // stored keys, because `storedSetting()` reads NULL either way.
    $this->assertNotContains(
      $field,
      $this->storedKeysWithPrefix('animation__'),
    );
  }

  /**
   * Unchecking a region border toggle drops the color it gated.
   *
   * The one rule-27a reset whose default is NULL: the reset writes NULL and
   * the default dropper must clear the key rather than store `key: null`.
   * Asserted on the stored keys, because `storedSetting()` reads NULL for a
   * stored NULL and an absent key alike, and so cannot see the difference.
   */
  public function testUncheckingARegionBorderToggleDropsItsColor(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();

    $toggle = 'animation__region_' . self::PROBE_REGION . '_border_on';
    $field = 'animation__region_' . self::PROBE_REGION . '_border_color';
    $this->submitForm([
      $toggle => TRUE,
      $field => '#1a2b3c',
    ], 'Save configuration');
    $this->assertSame('#1a2b3c', $this->storedSetting($field));

    $this->submitForm([$toggle => FALSE], 'Save configuration');
    $stored = $this->storedKeysWithPrefix('animation__');
    $this->assertNotContains($toggle, $stored);
    $this->assertNotContains(
      $field,
      $stored,
      'The reset wrote the NULL default and it was kept as key: null.',
    );
  }

  /**
   * A valid hex is stored exactly as submitted.
   *
   * Guards the validator from the opposite failure: one that rejected
   * everything would pass both tests above.
   */
  public function testAValidHexBorderColorIsStored(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();

    $toggle = 'animation__region_' . self::PROBE_REGION . '_border_on';
    $field = 'animation__region_' . self::PROBE_REGION . '_border_color';
    $this->submitForm([
      $toggle => TRUE,
      $field => '#1a2b3c',
    ], 'Save configuration');

    $this->assertSame('#1a2b3c', $this->storedSetting($field));
  }

  /**
   * The rendered border bounds are exactly the bounds the schema declares.
   *
   * The rendered attributes are the only enforcement — the schema `Range` is
   * checked when config is *validated*, which a theme-settings save never does
   * — so any headroom the schema has beyond the form is reachable by config
   * import and `drush cset` and nothing rejects it. Driven off the schema
   * rather than off two hand-typed pairs, so a bound moved on either side
   * fails here.
   *
   * The two that had drifted (FINDING (b)) resolved in opposite directions,
   * which is why neither document simply won: the **form** was right about the
   * width, because a 0 px animated border has nothing to draw, so the schema
   * came up to 1; the **schema** was right about the radius, because a 100 px
   * radius on a full-width container is a legitimate look, so the form's `#max`
   * went up to 100.
   */
  public function testTheBorderFieldBoundsMatchTheSchema(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $schema = $this->container->get('config.typed')
      ->getDefinition('apex_apex_animation.theme_settings')['mapping'];

    foreach (['width', 'radius'] as $field) {
      $key = 'animation__region_' . self::PROBE_REGION . '_border_' . $field;
      $range = $schema[$key]['constraints']['Range'];
      $input = $assert->fieldExists($key);

      $this->assertSame(
        (string) $range['min'],
        $input->getAttribute('min'),
        $key . ': the form and the schema disagree on the minimum.',
      );
      $this->assertSame(
        (string) $range['max'],
        $input->getAttribute('max'),
        $key . ': the form and the schema disagree on the maximum.',
      );
    }

    // The settled values, pinned so a silent re-widening of either shows up as
    // a named failure rather than as two layers quietly agreeing on a new
    // number.
    $widthRange = $schema['animation__region_' . self::PROBE_REGION . '_border_width']['constraints']['Range'];
    $radiusRange = $schema['animation__region_' . self::PROBE_REGION . '_border_radius']['constraints']['Range'];
    $this->assertSame(1, $widthRange['min'], 'A 0 px animated border has nothing to draw.');
    $this->assertSame(100, $radiusRange['max'], 'The radius ceiling moved off the settled 100.');
  }

  /**
   * The hover checkbox gates nothing, so a submit never rewrites anything.
   *
   * `ApexAnimationDefaults` deliberately keeps the hover toggles out of
   * ::gatedSettings(); this is the rendered proof that there is no hover
   * fieldset for them to gate in the first place.
   */
  public function testTheHoverToggleStandsAlone(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->loginAsThemeAdmin();
    $assert = $this->assertSession();

    $hover = 'animation__region_' . self::PROBE_REGION . '_hover_on';
    $assert->fieldExists($hover);
    $this->assertArrayNotHasKey($hover, ApexAnimationDefaults::gatedSettings());

    $this->submitForm([$hover => TRUE], 'Save configuration');
    $this->assertTrue((bool) $this->storedSetting($hover));
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied every rendered default into
   * apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default for every field on the form, the
   * text-animation selects included.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->placeRegionBlock(
      $this->probeRegionFor(self::PROBE_REGION),
      'probe_bottom',
    );
    $this->clearKeysWithPrefix('animation__');
    $this->loginAsThemeAdmin();

    $this->assertUntouchedSaveStoresNothing('animation__', [
      'animation__site_name',
      'animation__site_name_speed',
      'animation__page_load_duration_value',
      'animation__scroll_opacity_zone_value',
      ...$this->regionControls(self::PROBE_REGION),
    ]);
  }

  /**
   * A real choice survives the dropper, beside untouched siblings.
   *
   * The counter-assertion to the untouched save: a dropper that dropped
   * everything would pass it.
   */
  public function testARealChoiceSurvivesTheDefaultDropper(): void {
    $this->clearKeysWithPrefix('animation__');
    $this->loginAsThemeAdmin();
    $this->submitForm([
      'animation__page_load_on' => TRUE,
      'animation__page_load_duration_value' => 900,
      'animation__site_name_speed' => '5s',
    ], 'Save configuration');

    $this->assertTrue($this->storedSetting('animation__page_load_on'));
    $this->assertSame(900, $this->storedSetting('animation__page_load_duration_value'));
    $this->assertSame('5s', $this->storedSetting('animation__site_name_speed'));
    $this->assertSame(
      [
        'animation__page_load_duration_value',
        'animation__page_load_on',
        'animation__site_name_speed',
      ],
      $this->storedKeysWithPrefix('animation__'),
    );
  }

  /**
   * The six form controls this module adds to one animated region.
   *
   * @param string $region
   *   The animated region key.
   *
   * @return list<string>
   *   Form field names.
   */
  private function regionControls(string $region): array {
    return [
      "animation__region_{$region}_border_on",
      "animation__region_{$region}_border_width",
      "animation__region_{$region}_border_style",
      "animation__region_{$region}_border_color",
      "animation__region_{$region}_border_radius",
      "animation__region_{$region}_hover_on",
    ];
  }

}
