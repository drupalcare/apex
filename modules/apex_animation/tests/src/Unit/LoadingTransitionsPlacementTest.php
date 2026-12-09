<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_animation\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_animation\Service\Animation\AnimationFormBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * This module's three features land in Loading & Transitions, not Apex Page.
 *
 * 🚨 THIS HALF OF THE 2026-09-09 MOVE WAS UNPINNED, AND A COLD AUDIT SAID SO.
 * The preloader half had assertions; the animation half had none. Measured by
 * that audit: grepping the test tree for `LOADING_TRANSITIONS` or
 * `transitions_fades` returned ONE hit, and it was a form-skeleton builder in
 * apex_preloader's test rather than an assertion (control: `PRELOADER_BEHAVIOR`
 * returned two, both real assertions).
 *
 * ⚠ AND THE OBVIOUS TEST WOULD NOT HAVE CAUGHT IT. `AnimationSettingsFormTest`
 * uses `fieldExists()`, which searches the whole page -- so every one of these
 * fields would still be "found" if they rendered in the wrong accordion, or
 * loose at the bottom of the form. Its own docblock now says exactly that.
 * Placement has to be asserted against the tree, not the rendered page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
final class LoadingTransitionsPlacementTest extends TestCase {

  /**
   * Runs the subscriber over a parent-shaped skeleton.
   *
   * @return array<string, mixed>
   *   The `preloader` (Loading & Transitions) section after the alter.
   */
  private function section(): array {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

    $subscriber = new ThemeSettingsSubscriber(
      $this->createMock(AnimationFormBuilderInterface::class),
      $settings,
      // Placement is what is under test, and the color field lives in the
      // animated-border fieldset rather than Loading & Transitions, so a bare
      // mock is enough: build() returns [] and nothing here reads it.
      $this->createMock(ColorFieldBuilderInterface::class),
      // The drop handler is only registered here, never run.
      $this->createMock(SettingsDefaultDropperInterface::class),
      $this->createMock(SchemaDefaultsResolverInterface::class),
    );
    // It DOES use StringTranslationTrait, which falls back to the container,
    // so the translator has to be injected or every t() call fatals.
    $translation = $this->createMock(TranslationInterface::class);
    $translation->method('translateString')->willReturnCallback(
      static fn($string) => $string->getUntranslatedString(),
    );
    $subscriber->setStringTranslation($translation);

    // ⚠ NO setThemeSettingsProvider() HERE, UNLIKE apex_preloader's test.
    // This subscriber injects its provider through the constructor and reads
    // it via its own setting() helper; it does not use
    // ThemeSettingsProviderTrait, so there is no setter and no container
    // fallback to satisfy.

    // Only the two panes the parent builds; this module fills them.
    $section = [];
    foreach ([ApexFormLocation::LOADING_ON_CLICK, ApexFormLocation::LOADING_TRANSITIONS] as $pane) {
      $section[(string) $pane->getTab()] = [
        '#type' => 'details',
        '#group' => 'preloader_tabs',
      ];
    }

    $event = new ThemeSettingsFormEvent(
      ['#submit' => [], 'apex_settings' => ['preloader' => $section]],
      new FormState(),
      'apex_theme',
    );
    $subscriber->onThemeSettingsFormAlter($event);

    return $event->getForm()['apex_settings']['preloader'] ?? [];
  }

  /**
   * All three fieldsets, and all five settings, are in Transitions & fades.
   */
  public function testTheThreeFieldsetsLandInTheTransitionsPane(): void {
    $pane = $this->section()[(string) ApexFormLocation::LOADING_TRANSITIONS->getTab()] ?? [];

    foreach ([
      'view_transitions_fieldset',
      'page_load_fieldset',
      'scroll_opacity_fieldset',
    ] as $fieldset) {
      $this->assertArrayHasKey($fieldset, $pane, sprintf(
        '"%s" is not in Transitions & fades. It lived in the deleted '
        . '`Apex Page > Animation Settings` tab until 2026-09-09.',
        $fieldset,
      ));
      $this->assertSame('fieldset', $pane[$fieldset]['#type'] ?? NULL);
    }
  }

  /**
   * Each switch sits inside the fieldset holding the settings it reveals.
   *
   * The maintainer's rule, 2026-09-09: *"move all three checkboxes on the top
   * of its config field, so when the user check it it will see the config for
   * it."* They were split into a separate tab earlier that day and moved back.
   */
  public function testEachSwitchSitsAboveItsOwnSettings(): void {
    $pane = $this->section()[(string) ApexFormLocation::LOADING_TRANSITIONS->getTab()] ?? [];

    $pairs = [
      'view_transitions_fieldset' => ['animation__view_transitions_on', 'view_transitions_settings'],
      'page_load_fieldset' => ['animation__page_load_on', 'page_load_settings'],
      'scroll_opacity_fieldset' => ['animation__scroll_opacity_on', 'scroll_opacity_settings'],
    ];

    foreach ($pairs as $fieldset => [$switch, $container]) {
      $this->assertArrayHasKey($switch, $pane[$fieldset] ?? [], sprintf(
        'The switch %s is not inside %s -- a toggle in one place and its '
        . 'settings in another means ticking a box and seeing nothing change.',
        $switch,
        $fieldset,
      ));
      $this->assertArrayHasKey($container, $pane[$fieldset] ?? [], sprintf(
        'The settings container %s is not inside %s.',
        $container,
        $fieldset,
      ));
      $this->assertSame(
        [':input[name="' . $switch . '"]' => ['checked' => TRUE]],
        $pane[$fieldset][$container]['#states']['visible'] ?? NULL,
        sprintf('%s is not gated on its own switch.', $container),
      );
    }
  }

  /**
   * Tab 1 gets this module's explanation and NOT one of its controls.
   */
  public function testItWritesProseIntoTabOneAndNoControls(): void {
    $pane = $this->section()[(string) ApexFormLocation::LOADING_ON_CLICK->getTab()] ?? [];

    $this->assertArrayHasKey('animation_explainer', $pane,
      'This module contributes no paragraph to "What happens on click", so a '
      . 'builder reading that tab is not told the three effects exist.');

    foreach ($pane as $key => $child) {
      $this->assertNotContains($child['#type'] ?? '', ['checkbox', 'number', 'select'], sprintf(
        '"%s" is a control, and tab 1 is explanation only.',
        $key,
      ));
    }
  }

}
