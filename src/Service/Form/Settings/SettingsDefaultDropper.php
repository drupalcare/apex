<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Form\Settings;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Drops submitted theme settings that are only the module's own default.
 *
 * The mechanism is identical everywhere (`'#default_value' => stored ??
 * CONSTANT` plus core saving every rendered value), so it is shared. Each
 * module still owns its own key => default map.
 *
 * @see \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SettingsDefaultDropper implements SettingsDefaultDropperInterface {

  /**
   * Constructs a SettingsDefaultDropper.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, used to clear keys an earlier save already stored.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function drop(FormStateInterface $formState, array $defaults): void {
    // Core sets this #value element in buildForm()
    // (ThemeSettingsForm.php:180-182) and unsets it in its own submit handler
    // (:489), which runs after this one.
    $configName = $formState->getValue('config_key');
    $config = is_string($configName) && $configName !== ''
      ? $this->configFactory->getEditable($configName)
      : NULL;

    foreach ($defaults as $key => $default) {
      // Recursive domain guard: PHP casts a numeric-string array key to int,
      // and a config key is always a string, so a non-string key is a
      // malformed map. The PHPDoc on this public method is a contract, not a
      // proof, so the guard stays (as in
      // ApexFeatureRegistry::getSettingsOwnership():74).
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      // A key this form did not render is not this save's business. Clearing
      // it would delete a choice the administrator was never shown. Presence
      // is asked of the values array, not hasValue(): that is isset()
      // (FormStateValuesTrait.php:61-65), so a key a toggle reset wrote as
      // NULL would read as absent and be stored as `key: null`.
      if (!NestedArray::keyExists($formState->getValues(), [$key])) {
        continue;
      }

      if (!$this->isDefault($formState->getValue($key), $default)) {
        // A real choice. Store it, and let it outrank the default.
        continue;
      }

      $formState->unsetValue($key);

      // No save() here: core reaches the same PHP object later
      // (getConfigCacheKey() returns the bare name for a mutable object,
      // ConfigFactory.php:292-298; doLoadMultiple() returns the cached
      // instance, :150-160; ThemeSettingsForm::submitForm():484 resolves
      // $this->config() to getEditable(), ConfigFormBaseTrait.php:49-52), and
      // onConfigSave() skips the object being saved (:353), so this clear()
      // survives to core's save at ThemeSettingsForm.php:533. A second save
      // would double the write and open a partial-write window. Presence is
      // asked of the raw data, the array clear() edits, so a stored
      // `key: null` (which get() cannot tell from absent) is cleared too.
      if ($config !== NULL
        && NestedArray::keyExists($config->getRawData(), explode('.', $key))) {
        $config->clear($key);
      }
    }
  }

  /**
   * Whether a submitted value carries no information beyond the default.
   *
   * NULL is the default for every key: each reader resolves an unset key
   * to the default (`stored ?? CONSTANT`), and core's Config::get() returns
   * NULL for a stored NULL and an absent key alike (Config.php:93-98), so
   * a stored NULL can never carry a choice. A rule-27a toggle reset writes
   * NULL for a NULL default.
   *
   * For every scalar default the empty string counts as the default: it is
   * the only way a text or color field can say "use the default", and these
   * keys are `nullable` in schema, so `''` was never a valid stored value
   * either. A list default is compared by isListDefault() instead.
   *
   * @param mixed $submitted
   *   The raw submitted value.
   * @param string|int|float|bool|list<string|int>|null $default
   *   The module's canonical default for that key.
   *
   * @return bool
   *   TRUE when the value should not be persisted.
   */
  private function isDefault(mixed $submitted, string|int|float|bool|array|null $default): bool {
    if ($submitted === NULL) {
      return TRUE;
    }

    if (is_array($default)) {
      return $this->isListDefault($submitted, $default);
    }

    if (!is_scalar($submitted)) {
      // Never one of these scalar defaults.
      return FALSE;
    }

    if (is_bool($default)) {
      // A checkbox submits 1 or 0, so the cast is the comparison. Unchecking a
      // box whose default is TRUE is a real choice and survives.
      return (bool) $submitted === $default;
    }

    $normalized = trim((string) $submitted);
    if ($normalized === '') {
      return TRUE;
    }

    if (is_int($default) || is_float($default)) {
      return is_numeric($normalized)
        && (float) $normalized === (float) $default;
    }

    return $default !== NULL && $normalized === $default;
  }

  /**
   * Whether a submitted list holds exactly the default's items, in any order.
   *
   * The caller has already normalized a checkboxes value with core's
   * Checkboxes::getCheckedCheckboxes(), so this compares lists only and knows
   * nothing of checkbox semantics. Order carries no information, so both
   * sides are sorted; a duplicate does, so it is not collapsed. Both sides
   * are cast to string, so a constant written as `[1]` matches a submitted
   * `'1'`. The empty string counts as the empty list only: against a
   * non-empty default it is a real choice ("none") and is kept.
   *
   * @param mixed $submitted
   *   The raw submitted value.
   * @param list<string|int> $default
   *   The module's canonical list default for that key.
   *
   * @return bool
   *   TRUE when the value should not be persisted.
   */
  private function isListDefault(mixed $submitted, array $default): bool {
    if (is_string($submitted) && trim($submitted) === '') {
      $submitted = [];
    }

    if (!is_array($submitted)) {
      // A scalar is never one of these list defaults.
      return FALSE;
    }

    $items = [];
    foreach ($submitted as $item) {
      if (!is_scalar($item)) {
        return FALSE;
      }
      $items[] = (string) $item;
    }

    $expected = array_map(strval(...), $default);

    sort($items, SORT_STRING);
    sort($expected, SORT_STRING);

    return $items === $expected;
  }

}
