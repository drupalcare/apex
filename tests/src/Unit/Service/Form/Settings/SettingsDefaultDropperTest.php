<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Form\Settings;

use Drupal\Component\Utility\NestedArray;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropper;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins what SettingsDefaultDropper drops, keeps and clears.
 *
 * The dropper is the one shared cure for core saving every rendered value
 * (ThemeSettingsForm.php:533), and every module that adopts it inherits these
 * answers. A real FormState is used because hasValue(), getValue() and
 * unsetValue() are the contract under test; mocking them would test the mock.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SettingsDefaultDropper::class)]
#[Group('apex')]
final class SettingsDefaultDropperTest extends UnitTestCase {

  /**
   * The config object a theme-settings form saves.
   */
  private const CONFIG_NAME = 'apex_theme.settings';

  /**
   * Submitted value against default: dropped (TRUE) or kept (FALSE).
   *
   * @return array<string, array{mixed, string|int|float|bool|null, bool}>
   *   Submitted value, the module default, and whether it is dropped.
   */
  public static function valueProvider(): array {
    return [
      'checkbox on, default TRUE' => [1, TRUE, TRUE],
      'checkbox off, default FALSE' => [0, FALSE, TRUE],
      'unchecking a TRUE default is a choice' => [0, TRUE, FALSE],
      'checking a FALSE default is a choice' => [1, FALSE, FALSE],
      'number string equals int default' => ['400', 400, TRUE],
      'decimal string equals int default' => ['400.0', 400, TRUE],
      'number string equals float default' => ['1.5', 1.5, TRUE],
      'different number is a choice' => ['401', 400, FALSE],
      'non-numeric against a number is kept' => ['abc', 400, FALSE],
      // A truncating cast would read '1.5' as 1.
      'fraction against a whole float default is a choice' => ['1.5', 1.0, FALSE],
      // (float) 'abc' is 0.0, so only is_numeric() keeps this choice.
      'non-numeric against a zero default is kept' => ['abc', 0, FALSE],
      'exponent string equals int default' => ['1e2', 100, TRUE],
      // A string default is compared as text, never as a number.
      'exponent string against a string default is a choice' => ['1e2', '100', FALSE],
      'string equals string default' => ['red', 'red', TRUE],
      'surrounding space is trimmed' => [' red ', 'red', TRUE],
      'different string is a choice' => ['blue', 'red', FALSE],
      'case differs is a choice' => ['RED', 'red', FALSE],
      'empty string means use the default' => ['', 'red', TRUE],
      'blank string means use the default' => ['   ', 400, TRUE],
      'empty string against a NULL default' => ['', NULL, TRUE],
      'text against a NULL default is a choice' => ['x', NULL, FALSE],
      'an array is never a scalar default' => [['a'], 'a', FALSE],
    ];
  }

  /**
   * Each submitted value is dropped or kept as the default requires.
   *
   * @param mixed $submitted
   *   The submitted value.
   * @param string|int|float|bool|null $default
   *   The module's default.
   * @param bool $dropped
   *   Whether the value must be dropped.
   */
  #[DataProvider('valueProvider')]
  public function testDropsOnlyTheDefault(mixed $submitted, string|int|float|bool|null $default, bool $dropped): void {
    $formState = $this->formState(['probe__key' => $submitted]);

    $this->dropper($this->config([]))
      ->drop($formState, ['probe__key' => $default]);

    $this->assertSame(!$dropped, $formState->hasValue('probe__key'));
  }

  /**
   * Submitted value against a list default: dropped (TRUE) or kept (FALSE).
   *
   * A list default comes from a checkboxes field the module has already
   * normalized with core's Checkboxes::getCheckedCheckboxes(), so the
   * dropper compares lists and knows nothing of checkbox semantics.
   *
   * @return array<string, array{mixed, list<string|int>, bool}>
   *   Submitted value, the module's list default, and whether it is dropped.
   */
  public static function listProvider(): array {
    return [
      'equal list' => [['x', 'facebook'], ['x', 'facebook'], TRUE],
      'reordered equal list' => [['facebook', 'x'], ['x', 'facebook'], TRUE],
      'empty submission against an empty default' => [[], [], TRUE],
      'empty string against an empty default' => ['', [], TRUE],
      'empty string against a non-empty default is kept' => ['', ['x'], FALSE],
      'blank string against an empty default' => ['  ', [], TRUE],
      // A constant written as [1] must still match the submitted '1'.
      'int default item matches its string submission' => [['1'], [1], TRUE],
      // Checkboxes::getCheckedCheckboxes() returns array_keys(), so numeric
      // option ids arrive as ints.
      'int items from getCheckedCheckboxes' => [[2, 1], [1, 2], TRUE],
      'int submission matches its string default' => [[1], ['1'], TRUE],
      // Items compare as text: a loose compare reads '01' as 1.
      'a numeric-looking item is not the default' => [['01'], [1], FALSE],
      'a subset is a choice' => [['x'], ['x', 'facebook'], FALSE],
      'a superset is a choice' => [['x', 'facebook', 'mail'], ['x', 'facebook'], FALSE],
      'a different list is a choice' => [['mail'], ['x'], FALSE],
      'unchecking every box is a choice' => [[], ['x'], FALSE],
      'a duplicate is not the same list' => [['x', 'x'], ['x'], FALSE],
      'a scalar against a list default is kept' => ['x', ['x'], FALSE],
      'a nested array is never a list of strings' => [[['x']], ['x'], FALSE],
    ];
  }

  /**
   * Each submitted value is dropped or kept as the list default requires.
   *
   * @param mixed $submitted
   *   The submitted value.
   * @param list<string|int> $default
   *   The module's list default.
   * @param bool $dropped
   *   Whether the value must be dropped.
   */
  #[DataProvider('listProvider')]
  public function testDropsOnlyTheListDefault(mixed $submitted, array $default, bool $dropped): void {
    $formState = $this->formState(['probe__list' => $submitted]);

    $this->dropper($this->config([]))
      ->drop($formState, ['probe__list' => $default]);

    $this->assertSame(!$dropped, $formState->hasValue('probe__list'));
  }

  /**
   * Defaults a NULL submission is checked against.
   *
   * @return array<string, array{string|int|float|bool|list<string|int>|null}>
   *   The module default.
   */
  public static function nullProvider(): array {
    return [
      'NULL default' => [NULL],
      'string default' => ['red'],
      'int default' => [400],
      'float default' => [1.5],
      'TRUE default' => [TRUE],
      'FALSE default' => [FALSE],
      'list default' => [['x', 'facebook']],
      'empty list default' => [[]],
    ];
  }

  /**
   * A key submitted as NULL is present, and is dropped as the default.
   *
   * A rule-27a toggle reset writes NULL for a NULL default. hasValue() is
   * isset(), so it cannot see that key; presence is asserted with
   * NestedArray::keyExists() for the same reason, or a kept NULL would pass.
   *
   * @param string|int|float|bool|list<string|int>|null $default
   *   The module's default.
   */
  #[DataProvider('nullProvider')]
  public function testDropsANullSubmission(string|int|float|bool|array|null $default): void {
    $formState = $this->formState(['probe__key' => NULL]);

    $this->dropper($this->config([]))
      ->drop($formState, ['probe__key' => $default]);

    $this->assertFalse(
      NestedArray::keyExists($formState->getValues(), ['probe__key']),
    );
  }

  /**
   * A NULL submission clears a stored copy, a stored NULL included.
   *
   * Config::get() returns NULL for a stored `key: null` and for an absent
   * key alike, so only the raw data can say there is something to clear.
   *
   * @param mixed $stored
   *   The value an earlier save stored.
   */
  #[DataProvider('storedProvider')]
  public function testANullSubmissionClearsAStoredCopy(mixed $stored): void {
    $config = $this->config(['probe__key' => $stored]);
    $config->expects($this->once())->method('clear')->with('probe__key');

    $formState = $this->formState(['probe__key' => NULL]);
    $this->dropper($config)->drop($formState, ['probe__key' => NULL]);

    $this->assertFalse(
      NestedArray::keyExists($formState->getValues(), ['probe__key']),
    );
  }

  /**
   * Stored values a NULL submission must clear.
   *
   * @return array<string, array{mixed}>
   *   The stored value.
   */
  public static function storedProvider(): array {
    return [
      'a stored NULL' => [NULL],
      'a stored string' => ['#336699'],
    ];
  }

  /**
   * A key absent from the submission is skipped, beside a NULL sibling.
   *
   * The keyExists() test must not widen into "every key in the map": the
   * absent key keeps its stored value, and only the submitted NULL is
   * dropped.
   */
  public function testSkipsAnAbsentKeyBesideANullOne(): void {
    $config = $this->config(['probe__hidden' => 'stored']);
    $config->expects($this->never())->method('clear');

    $formState = $this->formState(['probe__shown' => NULL]);
    $this->dropper($config)->drop($formState, [
      'probe__hidden' => NULL,
      'probe__shown' => NULL,
    ]);

    $values = $formState->getValues();
    $this->assertFalse(NestedArray::keyExists($values, ['probe__hidden']));
    $this->assertFalse(NestedArray::keyExists($values, ['probe__shown']));
  }

  /**
   * A dropped list key that an earlier save stored is cleared from config.
   */
  public function testClearsAStoredCopyOfADroppedList(): void {
    $config = $this->config(['probe__list' => ['x', 'facebook']]);
    $config->expects($this->once())->method('clear')->with('probe__list');

    $formState = $this->formState(['probe__list' => ['facebook', 'x']]);
    $this->dropper($config)->drop($formState, [
      'probe__list' => ['x', 'facebook'],
    ]);

    $this->assertFalse($formState->hasValue('probe__list'));
  }

  /**
   * A dropped key that an earlier save stored is cleared from config.
   *
   * Unsetting the submitted value alone would leave the stored copy, so the
   * default would still have two owners.
   */
  public function testClearsAStoredCopyOfADroppedKey(): void {
    $config = $this->config(['probe__on' => TRUE, 'probe__kept' => 5]);
    $config->expects($this->once())->method('clear')->with('probe__on');

    $formState = $this->formState(['probe__on' => 1, 'probe__kept' => '5']);
    $this->dropper($config)->drop($formState, [
      'probe__on' => TRUE,
      'probe__kept' => 4,
    ]);

    $this->assertFalse($formState->hasValue('probe__on'));
    $this->assertSame('5', $formState->getValue('probe__kept'));
  }

  /**
   * A dotted key is a flat form-values key but a nested config path.
   *
   * The form-values presence check does not split the key; the stored-copy
   * check does (explode on '.'), because Config::clear() treats dots as
   * nesting. Both halves must agree on one key.
   */
  public function testADottedKeyIsFlatInTheFormAndNestedInConfig(): void {
    $config = $this->config(['probe' => ['on' => TRUE]]);
    $config->expects($this->once())->method('clear')->with('probe.on');

    $formState = $this->formState(['probe.on' => 1]);
    $this->dropper($config)->drop($formState, ['probe.on' => TRUE]);

    $this->assertFalse($formState->hasValue('probe.on'));
  }

  /**
   * A dropped key with nothing stored is not cleared.
   */
  public function testDoesNotClearAKeyThatWasNeverStored(): void {
    $config = $this->config([]);
    $config->expects($this->never())->method('clear');

    $formState = $this->formState(['probe__on' => 1]);
    $this->dropper($config)->drop($formState, ['probe__on' => TRUE]);

    $this->assertFalse($formState->hasValue('probe__on'));
  }

  /**
   * A key the form did not render is left alone, stored value included.
   *
   * Clearing it would delete a choice the administrator was never shown.
   */
  public function testLeavesAKeyTheFormDidNotRender(): void {
    $config = $this->config(['probe__hidden' => 'stored']);
    $config->expects($this->never())->method('clear');

    $formState = $this->formState(['probe__shown' => 'x']);
    $this->dropper($config)->drop($formState, [
      'probe__hidden' => 'stored',
    ]);

    $this->assertFalse($formState->hasValue('probe__hidden'));
    $this->assertSame('x', $formState->getValue('probe__shown'));
  }

  /**
   * Form values with no usable config_key.
   *
   * @return array<string, array{array<string, string>}>
   *   The config_key value to submit, if any.
   */
  public static function missingConfigKeyProvider(): array {
    return [
      'no config_key' => [[]],
      'an empty config_key' => [['config_key' => '']],
    ];
  }

  /**
   * Without a config_key the values are still dropped, and config untouched.
   *
   * @param array<string, string> $configKey
   *   The config_key value to submit, if any.
   */
  #[DataProvider('missingConfigKeyProvider')]
  public function testWithoutAConfigKeyOnlyTheFormStateChanges(array $configKey): void {
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->expects($this->never())->method('getEditable');

    $formState = new FormState();
    $formState->setValues(['probe__on' => 1] + $configKey);
    (new SettingsDefaultDropper($factory))
      ->drop($formState, ['probe__on' => TRUE]);

    $this->assertFalse($formState->hasValue('probe__on'));
  }

  /**
   * A non-string key in the map is skipped, not matched against a value.
   */
  public function testSkipsANonStringKey(): void {
    $formState = $this->formState([0 => 'x', 'probe__key' => 'x']);

    // @phpstan-ignore argument.type
    $this->dropper($this->config([]))->drop($formState, [0 => 'x']);

    $this->assertSame('x', $formState->getValue(0));
    $this->assertSame('x', $formState->getValue('probe__key'));
  }

  /**
   * A form state carrying the given values and core's config_key.
   *
   * @param array<int|string, mixed> $values
   *   The submitted values.
   *
   * @return \Drupal\Core\Form\FormState
   *   The form state.
   */
  private function formState(array $values): FormState {
    $formState = new FormState();
    $formState->setValues($values + ['config_key' => self::CONFIG_NAME]);

    return $formState;
  }

  /**
   * A mutable config object holding the given stored data.
   *
   * @param array<string, mixed> $stored
   *   The stored data.
   *
   * @return \Drupal\Core\Config\Config&\PHPUnit\Framework\MockObject\MockObject
   *   The config mock.
   */
  private function config(array $stored): Config {
    $config = $this->createMock(Config::class);
    $config->method('get')->willReturnCallback(
      static fn (string $key): mixed => $stored[$key] ?? NULL,
    );
    $config->method('getRawData')->willReturn($stored);

    return $config;
  }

  /**
   * A dropper whose factory returns the given config for CONFIG_NAME.
   *
   * @param \Drupal\Core\Config\Config $config
   *   The config object.
   *
   * @return \Drupal\apex\Service\Form\Settings\SettingsDefaultDropper
   *   The dropper under test.
   */
  private function dropper(Config $config): SettingsDefaultDropper {
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('getEditable')
      ->with(self::CONFIG_NAME)
      ->willReturn($config);

    return new SettingsDefaultDropper($factory);
  }

}
