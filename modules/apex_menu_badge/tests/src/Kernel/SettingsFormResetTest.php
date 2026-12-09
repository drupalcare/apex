<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Kernel;

use Drupal\apex_menu_badge\Form\SettingsForm;
use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the toggle reset for apex_menu_badge's one feature toggle.
 *
 * "Enable automatic badges" gates the new/updated windows and the badge
 * priority: MenuItemProcessor::processAutoBadge() returns early while it is
 * off, and it is AutoBadgeService's only caller. The fields are hidden by
 * `#states`, which is client-side only — the inputs still POST — so the
 * submit handler has to delete the values rather than skip writing them.
 * These tests submit the real form both ways.
 */
#[Group('apex_menu_badge')]
#[RunTestsInSeparateProcesses]
final class SettingsFormResetTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'menu_link_content',
    'apex',
    'apex_theme_settings',
    'apex_menu',
    'apex_menu_badge',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex_menu_badge']);
  }

  /**
   * With the toggle on, the gated values are stored as submitted.
   */
  public function testGatedValuesAreStoredWhileToggleIsOn(): void {
    $this->submitSettings(TRUE);

    $config = $this->config('apex_menu_badge.settings');
    self::assertTrue($config->get('enable_auto_badges'));
    self::assertSame(30, $config->get('new_content_days'));
    self::assertSame(21, $config->get('updated_content_days'));
    self::assertSame('auto', $config->get('auto_badge_priority'));
  }

  /**
   * Unchecking the toggle restores every gated default.
   */
  public function testUncheckingTheToggleResetsWhatItGates(): void {
    $this->submitSettings(TRUE);
    $this->submitSettings(FALSE);

    $config = $this->config('apex_menu_badge.settings');
    self::assertFalse($config->get('enable_auto_badges'));
    self::assertSame(
      MenuBadgeDefaults::NEW_CONTENT_DAYS,
      $config->get('new_content_days'),
    );
    self::assertSame(
      MenuBadgeDefaults::UPDATED_CONTENT_DAYS,
      $config->get('updated_content_days'),
    );
    self::assertSame(
      MenuBadgeDefaults::AUTO_BADGE_PRIORITY,
      $config->get('auto_badge_priority'),
    );
  }

  /**
   * Re-checking the toggle brings the defaults back, not the old values.
   *
   * A value that outlives its toggle silently reappears, leaving "is it on?"
   * with two disagreeing answers.
   */
  public function testReCheckingTheToggleDoesNotResurrectOldValues(): void {
    $this->submitSettings(TRUE);
    $this->submitSettings(FALSE);

    // Re-check with the values the hidden inputs would still carry.
    $this->submitSettings(TRUE, [
      'new_content_days' => MenuBadgeDefaults::NEW_CONTENT_DAYS,
      'updated_content_days' => MenuBadgeDefaults::UPDATED_CONTENT_DAYS,
      'auto_badge_priority' => MenuBadgeDefaults::AUTO_BADGE_PRIORITY,
    ]);

    $config = $this->config('apex_menu_badge.settings');
    self::assertTrue($config->get('enable_auto_badges'));
    self::assertSame(
      MenuBadgeDefaults::NEW_CONTENT_DAYS,
      $config->get('new_content_days'),
    );
  }

  /**
   * The reset leaves the ungated display and opt-in settings alone.
   *
   * `default_style` is ungated; `enabled_menus` is a
   * per-menu opt-in whose badges are unrecoverable editor content.
   */
  public function testResetLeavesUngatedSettingsAlone(): void {
    $this->submitSettings(FALSE, display: [
      'default_style' => 'pill',
    ]);

    $config = $this->config('apex_menu_badge.settings');
    self::assertSame('pill', $config->get('default_style'));
  }

  /**
   * Submits the settings form.
   *
   * @param bool $autoBadgesOn
   *   Value for the "Enable automatic badges" checkbox.
   * @param array<string, scalar> $gated
   *   Overrides for the three gated fields; defaults to non-default values so
   *   a missing reset is visible.
   * @param array<string, scalar> $display
   *   Overrides for the ungated display fields.
   */
  private function submitSettings(
    bool $autoBadgesOn,
    array $gated = [],
    array $display = [],
  ): void {
    $gated += [
      'new_content_days' => 30,
      'updated_content_days' => 21,
      'auto_badge_priority' => 'auto',
    ];
    $display += [
      'default_style' => 'default',
    ];

    // The handler is called directly with the values a browser posts,
    // including the gated fields `#states` only hides. FormBuilder would let
    // Checkbox::valueCallback() substitute #default_value for an unchecked
    // box on a programmed submit, hiding the case under test.
    $formState = new FormState();
    $formState->setValues([
      'auto_badges' => [
        'enable_auto_badges' => $autoBadgesOn ? 1 : 0,
      ] + $gated,
      'display' => $display,
      'menus' => ['enabled_menus' => []],
    ]);

    $form = [];
    SettingsForm::create($this->container)->submitForm($form, $formState);
  }

}
