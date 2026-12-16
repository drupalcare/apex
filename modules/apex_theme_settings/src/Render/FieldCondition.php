<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Render;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * One field's "shown when" rule, read from its #states.
 *
 * Follows core/misc/states.js: string keys of one state are joined with AND,
 * and a list is an OR. Only rules about settings on the same tab are kept. A
 * rule that cannot be told in full (xor, or an OR with a setting on another
 * tab) is dropped, so a caption never says something untrue.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FieldCondition {

  use StringTranslationTrait;

  /**
   * Constructs a FieldCondition object.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param string $type
   *   One of 'test', 'and' or 'or'.
   * @param string $setting
   *   For a test: the form key of the setting it reads.
   * @param string $trigger
   *   For a test: 'checked', 'value', '!value' or another core trigger.
   * @param mixed $expected
   *   For a test: the value compared with.
   * @param self[] $parts
   *   For 'and' and 'or': the joined rules.
   */
  private function __construct(
    TranslationInterface $translation,
    private readonly string $type,
    private readonly string $setting = '',
    private readonly string $trigger = '',
    private readonly mixed $expected = NULL,
    private readonly array $parts = [],
  ) {
    $this->stringTranslation = $translation;
  }

  /**
   * Reads the rule that shows an element.
   *
   * @param array<array-key, mixed> $states
   *   The element's #states.
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields on this tab, by form key.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   *
   * @return self|null
   *   The rule, or NULL when no setting on this tab shows the element.
   */
  public static function fromStates(array $states, array $fields, TranslationInterface $translation): ?self {
    $parts = [];
    foreach (['visible' => FALSE, 'invisible' => TRUE] as $state => $negate) {
      if (is_array($states[$state] ?? NULL)) {
        $parts[] = self::parse($states[$state], $fields, $translation, $negate);
      }
    }
    return self::join('and', $parts, $translation);
  }

  /**
   * Gets the form keys this rule reads.
   *
   * @return string[]
   *   The keys.
   */
  public function settings(): array {
    if ($this->type === 'test') {
      return [$this->setting];
    }
    return array_merge(...array_map(
      static fn (self $part): array => $part->settings(),
      $this->parts,
    ));
  }

  /**
   * Says the rule in words, for the caption above the field.
   *
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields on this tab, by form key.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   For example "Shown when Auto mode is off".
   */
  public function caption(array $fields): TranslatableMarkup {
    return $this->t('Shown when @condition', ['@condition' => $this->clause($fields)]);
  }

  /**
   * Gets a field's label without its closing explanation.
   *
   * @param array<array-key, mixed> $field
   *   The form element.
   * @param string $fallback
   *   Used when the element has no title.
   *
   * @return string
   *   The label as plain text, for example "Auto mode" for
   *   "Auto mode (fluid defaults)".
   */
  public static function label(array $field, string $fallback = ''): string {
    $title = trim(PlainTextOutput::renderFromHtml($field['#title'] ?? ''));
    $title = explode(': ', (string) preg_replace('/ \([^)]*\)$/', '', $title))[0];
    return $title === '' ? $fallback : $title;
  }

  /**
   * Parses one #states condition array.
   *
   * @param array<array-key, mixed> $conditions
   *   The conditions, as core reads them.
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields on this tab, by form key.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param bool $negate
   *   TRUE for an 'invisible' rule.
   */
  private static function parse(array $conditions, array $fields, TranslationInterface $translation, bool $negate): ?self {
    if (in_array('xor', $conditions, TRUE)) {
      return NULL;
    }
    $parts = [];
    foreach ($conditions as $selector => $condition) {
      if (!is_array($condition)) {
        // The word "or" between two members of a list.
        continue;
      }
      if (!is_string($selector)) {
        $parts[] = self::parse($condition, $fields, $translation, $negate);
        continue;
      }
      $setting = self::settingOf($selector);
      $parts[] = isset($fields[$setting]) ? self::tests($setting, $condition, $translation, $negate) : NULL;
    }
    // "Not (a and b)" is "not a, or not b", and the other way round.
    return self::join(array_is_list($conditions) !== $negate ? 'or' : 'and', $parts, $translation);
  }

  /**
   * Builds the tests one selector asks for.
   *
   * @param string $setting
   *   The form key.
   * @param array<array-key, mixed> $condition
   *   Triggers and their values, or a list of such arrays (any may match).
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   * @param bool $negate
   *   TRUE to turn each test round.
   */
  private static function tests(string $setting, array $condition, TranslationInterface $translation, bool $negate): ?self {
    $parts = [];
    foreach ($condition as $trigger => $expected) {
      if (!is_string($trigger)) {
        $parts[] = is_array($expected) ? self::tests($setting, $expected, $translation, $negate) : NULL;
        continue;
      }
      if ($negate && $trigger === 'checked') {
        $expected = !$expected;
      }
      elseif ($negate) {
        $trigger = str_starts_with($trigger, '!') ? substr($trigger, 1) : '!' . $trigger;
      }
      $parts[] = new self($translation, 'test', $setting, $trigger, $expected);
    }
    return self::join(array_is_list($condition) !== $negate ? 'or' : 'and', $parts, $translation);
  }

  /**
   * Joins rules; one rule stays itself and none gives NULL.
   *
   * @param string $type
   *   Either 'and' or 'or'.
   * @param array<self|null> $parts
   *   The rules; NULL stands for one that could not be read here.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $translation
   *   The string translation service.
   */
  private static function join(string $type, array $parts, TranslationInterface $translation): ?self {
    $known = array_values(array_filter($parts));
    if ($known === [] || ($type === 'or' && count($known) < count($parts))) {
      return NULL;
    }
    return count($known) === 1 ? $known[0] : new self($translation, $type, parts: $known);
  }

  /**
   * Gets the form key a selector names.
   *
   * @param string $selector
   *   For example ':input[name="a[b][key]"], :input[id="edit-key"]'.
   */
  private static function settingOf(string $selector): string {
    if (preg_match('/name="([^"]+)"/', $selector, $match) !== 1) {
      return '';
    }
    $name = rtrim($match[1], ']');
    $bracket = strrpos($name, '[');
    return $bracket === FALSE ? $name : substr($name, $bracket + 1);
  }

  /**
   * Says the rule as a clause, without the "Shown when".
   *
   * Parts are passed on as markup objects, so nothing is escaped twice.
   *
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields on this tab, by form key.
   */
  private function clause(array $fields): MarkupInterface {
    if ($this->type !== 'test') {
      $first = $this->parts[0];
      $oneSetting = $this->type === 'or' && array_filter(
        $this->parts,
        static fn (self $part): bool => $part->trigger !== 'value' || $part->setting !== $first->setting,
      ) === [];
      $clauses = array_map(
        fn (self $part): MarkupInterface => $oneSetting
          ? $this->t('"@value"', ['@value' => $part->valueLabel($fields)])
          : $part->clause($fields),
        $this->parts,
      );
      $mixed = array_filter($this->parts, static fn (self $part): bool => $part->type !== 'test') !== [];
      $text = array_shift($clauses);
      foreach ($clauses as $clause) {
        $args = ['@first' => $text, '@second' => $clause];
        $text = match (TRUE) {
          $this->type === 'and' => $this->t('@first and @second', $args),
          // A comma keeps "a and b, or c and d" readable.
          $mixed => $this->t('@first, or @second', $args),
          default => $this->t('@first or @second', $args),
        };
      }
      return $oneSetting
        ? $this->t('@setting is @values', [
          '@setting' => self::label($fields[$first->setting], $first->setting),
          '@values' => $text,
        ])
        : $text;
    }

    $args = ['@setting' => self::label($fields[$this->setting], $this->setting)];
    $value = ['@value' => $this->valueLabel($fields)];
    return match (TRUE) {
      $this->trigger === 'checked' && $this->expected => $this->t('@setting is on', $args),
      $this->trigger === 'checked' => $this->t('@setting is off', $args),
      $this->trigger === '!value' && $this->expected === '' => $this->t('@setting is chosen', $args),
      $this->trigger === 'value' && $this->expected === '' => $this->t('@setting is empty', $args),
      $this->trigger === '!value' => $this->t('@setting is not "@value"', $args + $value),
      $this->trigger === 'value' => $this->t('@setting is "@value"', $args + $value),
      default => $this->t('@setting asks for it', $args),
    };
  }

  /**
   * Gets the label of the choice a test compares with.
   *
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields on this tab, by form key.
   */
  private function valueLabel(array $fields): string {
    $value = is_scalar($this->expected) ? (string) $this->expected : '';
    $label = $fields[$this->setting]['#options'][$value] ?? $value;
    return is_string($label) || $label instanceof \Stringable
      ? trim(PlainTextOutput::renderFromHtml($label))
      : $value;
  }

}
