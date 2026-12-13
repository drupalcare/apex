<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Form\FormState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins CLAUDE.md rule 27a for every apex_animation feature toggle.
 *
 * Theme settings have no per-module save path, so an unchecked toggle would
 * otherwise leave its gated values in THEME.settings verbatim — '#states' is
 * client-side only and the hidden fieldset still posts. Each toggle is
 * exercised in both directions: off restores the defaults, on leaves the
 * submitted values untouched.
 *
 * @group apex_animation
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_animation')]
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

    foreach (array_keys($gated) as $setting) {
      self::assertSame(
        $gated[$setting],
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
    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      $cases[$toggle] = [$toggle, $gated];
    }
    return $cases;
  }

  /**
   * A toggle that was never on the form leaves its settings alone.
   *
   * The animation fieldsets are only added where their form location exists,
   * so an absent toggle must not be read as "switched off" — that would
   * overwrite stored values the site builder never saw.
   */
  public function testAbsentToggleIsSkipped(): void {
    $submitted = $this->dirtyValues();
    unset($submitted['animation__page_load_on']);

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    self::assertSame(
      $submitted['animation__page_load_duration_value'],
      $formState->getValue('animation__page_load_duration_value'),
    );
  }

  /**
   * The hover toggles gate nothing, so nothing may key off them.
   */
  public function testHoverTogglesGateNothing(): void {
    $gated = ApexAnimationDefaults::gatedSettings();

    foreach (array_keys(ApexAnimationDefaults::toggleDefaults()) as $toggle) {
      if (!str_ends_with($toggle, '_hover_on')) {
        continue;
      }
      self::assertArrayNotHasKey($toggle, $gated);
    }
  }

  /**
   * Builds a submission where every toggle is on and non-default.
   *
   * @return array<string, mixed>
   *   Submitted form values.
   */
  private function dirtyValues(): array {
    $values = [];

    foreach (ApexAnimationDefaults::gatedSettings() as $toggle => $gated) {
      $values[$toggle] = 1;

      foreach ($gated as $setting => $default) {
        $values[$setting] = match (TRUE) {
          is_int($default) => $default + 7,
          default => 'dashed',
        };
      }
    }

    return $values;
  }

}
