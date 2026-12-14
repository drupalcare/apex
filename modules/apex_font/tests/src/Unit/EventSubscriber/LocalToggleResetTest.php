<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit\EventSubscriber;

use Drupal\apex_font\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Rule 27a: a font select at its off value switches its local toggle off.
 *
 * The "load locally" checkbox is `#states`-hidden while its select is off,
 * but the browser still posts it, so a ticked box would be stored and apply
 * when a font is chosen again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_font')]
final class LocalToggleResetTest extends TestCase {

  /**
   * Data provider: every select with its off value and toggle.
   *
   * @return array<string, array{string, string, string}>
   *   Select key, off value, toggle key.
   */
  public static function gatesProvider(): array {
    $cases = [];
    foreach (ThemeSettingsSubscriber::LOCAL_TOGGLE_GATES as $select => [$off, $toggle]) {
      $cases[$select] = [$select, $off, $toggle];
    }
    return $cases;
  }

  /**
   * With the select off, a ticked toggle is reset to 0.
   */
  #[DataProvider('gatesProvider')]
  public function testToggleIsResetWhenSelectIsOff(string $select, string $off, string $toggle): void {
    $formState = new FormState();
    $formState->setValues([$select => $off, $toggle => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(0, $formState->getValue($toggle), "$toggle outlived $select at its off value.");
  }

  /**
   * With a font chosen, the ticked toggle is kept (negative control).
   */
  #[DataProvider('gatesProvider')]
  public function testToggleIsKeptWhenSelectIsOn(string $select, string $off, string $toggle): void {
    $formState = new FormState();
    $formState->setValues([$select => 'chosen-font', $toggle => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(1, $formState->getValue($toggle));
  }

  /**
   * A select that is not on the form leaves its toggle alone.
   */
  public function testAbsentSelectIsSkipped(): void {
    $formState = new FormState();
    $formState->setValues(['font__awesome_local_on' => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(1, $formState->getValue('font__awesome_local_on'));
  }

  /**
   * The reset value 0 is the schema default (false) of every gated toggle.
   */
  public function testResetValueMatchesSchemaDefault(): void {
    $schema = Yaml::decode((string) file_get_contents(dirname(__DIR__, 3) . '/../config/schema/apex_font.schema.yml'));
    $this->assertIsArray($schema);
    $mapping = [];
    foreach ($schema as $definition) {
      if (is_array($definition) && is_array($definition['mapping'] ?? NULL)) {
        $mapping += $definition['mapping'];
      }
    }
    foreach (ThemeSettingsSubscriber::LOCAL_TOGGLE_GATES as [, $toggle]) {
      $this->assertArrayHasKey($toggle, $mapping, "$toggle missing from the schema.");
      $this->assertFalse($mapping[$toggle]['default_value'] ?? NULL, "$toggle default is not false.");
    }
    // Every preload toggle defaults to off: nothing is preloaded unasked.
    foreach (FontAttacherInterface::PRELOAD_TOGGLES as $preload) {
      $this->assertArrayHasKey($preload, $mapping, "$preload missing from the schema.");
      $this->assertFalse($mapping[$preload]['default_value'] ?? NULL, "$preload default is not false.");
    }
  }

  /**
   * Every local toggle has exactly one preload toggle, and the reverse.
   */
  public function testEveryLocalToggleHasPreloadToggle(): void {
    $locals = array_column(ThemeSettingsSubscriber::LOCAL_TOGGLE_GATES, 1);
    sort($locals);
    $paired = array_keys(FontAttacherInterface::PRELOAD_TOGGLES);
    sort($paired);
    $this->assertSame($locals, $paired);
  }

  /**
   * Data provider: every local toggle with its preload toggle.
   *
   * @return array<string, array{string, string}>
   *   Local toggle key, preload toggle key.
   */
  public static function preloadProvider(): array {
    $cases = [];
    foreach (FontAttacherInterface::PRELOAD_TOGGLES as $local => $preload) {
      $cases[$preload] = [$local, $preload];
    }
    return $cases;
  }

  /**
   * A ticked preload box is stored off when its local box is off.
   */
  #[DataProvider('preloadProvider')]
  public function testPreloadIsResetWhenLocalIsOff(string $local, string $preload): void {
    $formState = new FormState();
    $formState->setValues([$local => 0, $preload => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(0, $formState->getValue($preload), "$preload outlived $local being off.");
  }

  /**
   * A select at its off value clears the local box and then its preload box.
   */
  #[DataProvider('gatesProvider')]
  public function testPreloadIsResetWhenSelectIsOff(string $select, string $off, string $toggle): void {
    $preload = FontAttacherInterface::PRELOAD_TOGGLES[$toggle];
    $formState = new FormState();
    $formState->setValues([$select => $off, $toggle => 1, $preload => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(0, $formState->getValue($preload));
  }

  /**
   * With the local box on, the ticked preload box is kept (negative control).
   */
  #[DataProvider('preloadProvider')]
  public function testPreloadIsKeptWhenLocalIsOn(string $local, string $preload): void {
    $formState = new FormState();
    $formState->setValues([$local => 1, $preload => 1]);
    $form = [];

    ThemeSettingsSubscriber::resetLocalToggleSubmit($form, $formState);

    $this->assertSame(1, $formState->getValue($preload));
  }

}
