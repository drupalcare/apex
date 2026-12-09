<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit;

use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\apex_layout\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Core\Form\FormState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the feature-toggle reset for every apex_layout toggle.
 *
 * '#states' is client-side only and the hidden field still posts. Each toggle
 * is exercised both ways: off restores the defaults, on leaves the submitted
 * values untouched.
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_layout')]
final class ThemeSettingsResetTest extends UnitTestCase {

  /**
   * Content types the fake submission carries per-type overrides for.
   */
  private const CONTENT_TYPES = ['article', 'page'];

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
      // Scalar gate required on every keyed traversal.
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
   * Data provider yielding every fixed-key gating toggle.
   *
   * @return array<string, array{string, array<string, mixed>}>
   *   Test cases.
   */
  public static function gatedSettingsProvider(): array {
    $cases = [];
    foreach (ApexLayoutDefaults::gatedSettings() as $toggle => $gated) {
      $cases[$toggle] = [$toggle, $gated];
    }
    return $cases;
  }

  /**
   * An unchecked per-type toggle restores that region's overrides.
   *
   * @param string $region
   *   The container region under test.
   */
  #[DataProvider('containerRegionProvider')]
  public function testPerTypeToggleOffResetsOverrides(string $region): void {
    $submitted = $this->dirtyValues();
    $submitted[ApexLayoutDefaults::perTypeToggleKey($region)] = 0;

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach ($this->perTypeKeys($region) as $key => $columnCount) {
      self::assertSame(
        ApexLayoutDefaults::layoutFor($region, $columnCount),
        $formState->getValue($key),
        sprintf('%s was not reset when the %s toggle went off.', $key, $region),
      );
    }
  }

  /**
   * A checked per-type toggle keeps that region's overrides as submitted.
   *
   * @param string $region
   *   The container region under test.
   */
  #[DataProvider('containerRegionProvider')]
  public function testPerTypeToggleOnKeepsOverrides(string $region): void {
    $submitted = $this->dirtyValues();
    $submitted[ApexLayoutDefaults::perTypeToggleKey($region)] = 1;

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach (array_keys($this->perTypeKeys($region)) as $key) {
      self::assertSame(
        $submitted[$key],
        $formState->getValue($key),
        sprintf('%s was reset while the %s toggle was still on.', $key, $region),
      );
    }
  }

  /**
   * One region's reset leaves the other regions' overrides alone.
   *
   * Each container region owns its own toggle, so switching one off must not
   * touch a region whose overrides are still enabled.
   */
  public function testPerTypeResetIsScopedToItsOwnRegion(): void {
    $submitted = $this->dirtyValues();
    $submitted[ApexLayoutDefaults::perTypeToggleKey('main')] = 0;

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      if ($region === 'main') {
        continue;
      }
      foreach (array_keys($this->perTypeKeys($region)) as $key) {
        self::assertSame(
          $submitted[$key],
          $formState->getValue($key),
          sprintf('%s was reset by an unrelated region toggle.', $key),
        );
      }
    }
  }

  /**
   * The global (non per-type) layout selects are never reset.
   *
   * `layout__{region}_{n}col` is the site-wide layout and is not gated by
   * anything; only the `_{content type}` suffixed overrides are.
   */
  public function testGlobalLayoutSelectsAreNotGated(): void {
    $submitted = $this->dirtyValues();
    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $submitted[ApexLayoutDefaults::perTypeToggleKey($region)] = 0;
    }

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      foreach ([2, 3] as $columnCount) {
        $key = "layout__{$region}_{$columnCount}col";
        self::assertSame(
          $submitted[$key],
          $formState->getValue($key),
          sprintf('%s is global and must not be reset.', $key),
        );
      }
    }
  }

  /**
   * Data provider yielding every container region.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function containerRegionProvider(): array {
    $cases = [];
    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $cases[$region] = [$region];
    }
    return $cases;
  }

  /**
   * A toggle that was never on the form leaves its settings alone.
   *
   * The layout fields are only added when the form carries apex_settings, so
   * an absent toggle must not be read as "switched off" — that would overwrite
   * stored values the site builder never saw.
   */
  public function testAbsentToggleIsSkipped(): void {
    $submitted = $this->dirtyValues();
    unset($submitted['layout__sidebar_collapse_on']);
    unset($submitted[ApexLayoutDefaults::perTypeToggleKey('main')]);

    $formState = new FormState();
    $formState->setValues($submitted);

    $form = [];
    ThemeSettingsSubscriber::resetGatedSettingsSubmit($form, $formState);

    self::assertSame(
      $submitted['layout__sidebar_scroll_toggle_on'],
      $formState->getValue('layout__sidebar_scroll_toggle_on'),
    );
    foreach (array_keys($this->perTypeKeys('main')) as $key) {
      self::assertSame($submitted[$key], $formState->getValue($key));
    }
  }

  /**
   * The collapse-order toggle gates nothing, so nothing may key off it.
   *
   * `layout__collapse_on` only adds a wrapper class and attaches one library;
   * listing it in the reset map would restore settings that do not exist.
   */
  public function testCollapseToggleGatesNothing(): void {
    self::assertArrayNotHasKey(
      'layout__collapse_on',
      ApexLayoutDefaults::gatedSettings(),
    );
  }

  /**
   * The megamenu row of the toggle sweep is a phantom, not a gate.
   *
   * `nav_primary_megamenu` exists nowhere in the codebase (see
   * MegamenuLayoutRosterDriftTest); the live megamenu layout is apex_menu's
   * per-block `menu__mega_layout`.
   */
  public function testMegamenuIsNotAGate(): void {
    $gated = ApexLayoutDefaults::gatedSettings();

    self::assertArrayNotHasKey('nav_primary_megamenu', $gated);
    foreach ($gated as $settings) {
      self::assertArrayNotHasKey('layout__megamenu_layout', $settings);
    }
  }

  /**
   * Builds the per-type override keys of a region with their column counts.
   *
   * @param string $region
   *   The container region.
   *
   * @return array<string, int>
   *   Override setting key => column count.
   */
  private function perTypeKeys(string $region): array {
    $columnCounts = $region === 'bottom' ? [2, 3, 4] : [2, 3];

    $keys = [];
    foreach (self::CONTENT_TYPES as $type) {
      foreach ($columnCounts as $columnCount) {
        $keys["layout__{$region}_{$columnCount}col_{$type}"] = $columnCount;
      }
    }

    return $keys;
  }

  /**
   * Builds a submission where every toggle is on and every value is non-default.
   *
   * @return array<string, mixed>
   *   Submitted form values.
   */
  private function dirtyValues(): array {
    $values = [];

    foreach (ApexLayoutDefaults::gatedSettings() as $toggle => $gated) {
      $values[$toggle] = 1;

      foreach ($gated as $setting => $default) {
        $values[$setting] = match (TRUE) {
          is_bool($default) => !$default,
          is_int($default) => $default + 7,
          default => 'dirty',
        };
      }
    }

    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $values[ApexLayoutDefaults::perTypeToggleKey($region)] = 1;

      foreach (array_keys($this->perTypeKeys($region)) as $key) {
        $values[$key] = 'apex-grid-4-1';
      }

      // The global selects share the key prefix but are not gated.
      foreach ([2, 3] as $columnCount) {
        $values["layout__{$region}_{$columnCount}col"] = 'apex-grid-4-1';
      }
    }

    return $values;
  }

}
