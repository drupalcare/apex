<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\apex_share\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins CLAUDE.md rule 27a for every apex_share feature toggle.
 *
 * Theme settings have no per-module save path, so an unchecked toggle would
 * otherwise leave its gated values in THEME.settings verbatim — '#states' is
 * client-side only and the hidden field still posts. Each toggle is exercised
 * in both directions: off restores the defaults, on leaves the submitted
 * values untouched.
 *
 * What this cannot reach is the browser: that the '#states'-hidden field
 * really does post, that the handler runs before core's save, and that the
 * value survives the handlers that run after it. ShareThemeSettingsResetTest
 * (Functional) covers that half.
 */
#[Group('apex_share')]
#[CoversClass(ThemeSettingsSubscriber::class)]
final class ThemeSettingsResetTest extends UnitTestCase {

  /**
   * An unchecked toggle restores every value it gates.
   *
   * @param string $toggle
   *   The gating toggle key.
   * @param array<string, mixed> $gated
   *   The gated setting keys mapped to their canonical defaults.
   */
  #[DataProvider('gatedSettingsProvider')]
  public function testToggleOffResetsWhatItGates(
    string $toggle,
    array $gated,
  ): void {
    $submitted = $this->dirtyValues();
    $submitted[$toggle] = 0;

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach ($gated as $setting => $default) {
      if (!is_string($setting)) {
        continue;
      }
      self::assertSame(
        $default,
        $formState->getValue($setting),
        sprintf('%s was not reset when %s went off.', $setting, $toggle),
      );
    }
  }

  /**
   * A checked toggle keeps every value it gates exactly as submitted.
   *
   * @param string $toggle
   *   The gating toggle key.
   * @param array<string, mixed> $gated
   *   The gated setting keys mapped to their canonical defaults.
   */
  #[DataProvider('gatedSettingsProvider')]
  public function testToggleOnKeepsWhatItGates(
    string $toggle,
    array $gated,
  ): void {
    $submitted = $this->dirtyValues();
    $submitted[$toggle] = 1;

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach (array_keys($gated) as $setting) {
      self::assertSame(
        $submitted[$setting],
        $formState->getValue($setting),
        sprintf('%s was reset while %s was still on.', $setting, $toggle),
      );
    }
  }

  /**
   * Data provider yielding every gating toggle with the settings it gates.
   *
   * @return array<string, array{string, array<string, mixed>}>
   *   Test cases.
   */
  public static function gatedSettingsProvider(): array {
    $cases = [];
    foreach (ApexShareDefaults::gatedSettings() as $toggle => $gated) {
      $cases[$toggle] = [$toggle, $gated];
    }
    return $cases;
  }

  /**
   * A toggle that was never on the form leaves its settings alone.
   *
   * The share tabs are only added when the form carries apex_settings, so an
   * absent toggle must not be read as "switched off" — that would overwrite
   * stored values the site builder never saw.
   */
  public function testAbsentToggleIsSkipped(): void {
    $submitted = $this->dirtyValues();
    unset($submitted['share__float_breakpoint_on']);

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    self::assertSame(
      $submitted['share__float_breakpoint_value'],
      $formState->getValue('share__float_breakpoint_value'),
    );
  }

  /**
   * The select-driven '#states' gates are deliberately not toggles.
   *
   * `share__position`, `share__color_mode` and `share__style` hide fields via
   * '#states', but a select has no "off" state — every option is a valid
   * configuration and the select itself answers "which mode is this?". Adding
   * them to the reset map would delete a site builder's float or
   * custom-color setup merely for previewing another position. This test
   * exists so a future '#states' sweep cannot quietly "fix" that.
   */
  public function testSelectDrivenStatesAreNotResetGates(): void {
    $gated = ApexShareDefaults::gatedSettings();

    foreach (['share__position', 'share__color_mode', 'share__style'] as $key) {
      self::assertArrayNotHasKey($key, $gated);
    }
  }

  /**
   * Self-contained checkboxes gate nothing, so nothing may key off them.
   *
   * Each of these is a plain on/off with no values behind it; listing one in
   * the reset map would ask it to restore settings that do not exist.
   */
  public function testSelfContainedTogglesGateNothing(): void {
    $gated = ApexShareDefaults::gatedSettings();

    $selfContained = [
      'share__new_window_on',
      'share__copy_link_on',
      'share__web_share_on',
      'share__print_on',
      'share__qrcode_on',
      'share__tooltip_on',
      'share__separator_on',
      'share__scroll_toggle_on',
    ];

    foreach ($selfContained as $toggle) {
      self::assertArrayNotHasKey($toggle, $gated);
    }
  }

  /**
   * Builds a submission where every toggle is on and every value is non-default.
   *
   * @return array<string, mixed>
   *   Submitted form values.
   */
  private function dirtyValues(): array {
    $values = [];

    foreach (ApexShareDefaults::gatedSettings() as $toggle => $gated) {
      $values[$toggle] = 1;

      foreach ($gated as $setting => $default) {
        $values[$setting] = match (TRUE) {
          is_int($default) => $default + 7,
          default => 'dirty',
        };
      }
    }

    return $values;
  }

}
