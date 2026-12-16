<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Render;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Element;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Lays out the fields of one settings tab.
 *
 * Runs as a #pre_render callback on each tab, so it works on the rendered
 * copy only: form keys, #parents, #states, order and saving stay as built.
 * It does three things:
 * - marks selects with long options with a class the stylesheet turns into a
 *   width;
 * - groups the fields another setting shows. Directly under that setting they
 *   go into .apex-admin-dep (a line down the side); with another field in
 *   between they go into .apex-admin-cap, whose caption names the setting.
 *   A switch and the line group under it share .apex-admin-set, so the two
 *   stay together in one column; with more than a few fields the set is wide;
 * - picks two columns instead of three for a group whose fields fill two
 *   better: four switches stand two by two, not three and a lone one.
 *
 * No wrapper carries a js-form-wrapper class: core's states.js toggles
 * the closest one, and must find the field's own.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FieldLayout implements TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * An option longer than this needs two columns.
   */
  private const LONG_OPTION = 30;

  /**
   * An option longer than this is marked as the longest kind.
   */
  private const LONGEST_OPTION = 45;

  /**
   * A switch that shows more fields than this needs the full width.
   */
  private const SMALL_SET = 2;

  /**
   * A run longer than this uses three columns whatever is left over.
   */
  private const LONG_RUN = 6;

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

  /**
   * Pre-render callback: marks and groups the fields of one tab.
   *
   * @param array<string, mixed> $element
   *   The tab, or a section that has no tabs.
   *
   * @return array<string, mixed>
   *   The same element with classes and wrappers added.
   */
  public function preRender(array $element): array {
    $fields = [];
    $this->mark($element, $fields);
    $above = [];
    return $this->withColumns($this->arrange($element, $fields, $above));
  }

  /**
   * Adds the width classes and collects every field by its form key.
   *
   * @param array<array-key, mixed> $element
   *   The element to walk.
   * @param array<string, array<array-key, mixed>> $fields
   *   The fields found so far.
   */
  private function mark(array &$element, array &$fields): void {
    foreach (Element::children($element) as $key) {
      if (!is_array($element[$key])) {
        continue;
      }
      $child = &$element[$key];
      $type = $child['#type'] ?? '';
      if (isset($child['#title']) && !in_array($type, ['details', 'fieldset', 'label'], TRUE)) {
        $fields[(string) $key] = $child;
      }

      $longest = $type === 'select' ? $this->longestOption($child['#options'] ?? []) : 0;
      $classes = array_keys(array_filter([
        'apex-admin-field--long' => $longest > self::LONG_OPTION && $longest <= self::LONGEST_OPTION,
        'apex-admin-field--longest' => $longest > self::LONGEST_OPTION,
      ]));
      if ($classes !== []) {
        $child['#wrapper_attributes']['class'] = [...($child['#wrapper_attributes']['class'] ?? []), ...$classes];
      }

      $this->mark($child, $fields);
      unset($child);
    }
  }

  /**
   * Groups the dependent fields of one block.
   *
   * @param array<array-key, mixed> $element
   *   A tab, a group, or a plain row of fields.
   * @param array<string, array<array-key, mixed>> $fields
   *   Every field of the tab, by form key.
   * @param string[] $above
   *   The form keys of the setting directly above and of the fields already
   *   grouped under it; updated for the field that follows this block.
   *
   * @return array<array-key, mixed>
   *   The block with its children in the same order, some of them wrapped.
   */
  private function arrange(array $element, array $fields, array &$above): array {
    // Each block is a caption (or none) over runs; each run belongs to the
    // setting above it (or to none).
    $blocks = [];
    $start = static function (string $caption, string $owner, bool $newBlock) use (&$blocks): void {
      if ($newBlock || $blocks === []) {
        $blocks[] = ['caption' => $caption, 'runs' => []];
      }
      $blocks[array_key_last($blocks)]['runs'][] = ['owner' => $owner, 'children' => []];
    };
    $start('', '', TRUE);

    foreach (Element::children($element, TRUE) as $key) {
      $child = $element[$key];
      if (is_array($child) && Element::isVisibleElement($child)) {
        $child = $this->place((string) $key, $child, $fields, $above, $blocks, $start);
      }
      $block = array_key_last($blocks);
      $blocks[$block]['runs'][array_key_last($blocks[$block]['runs'])]['children'][$key] = $child;
      unset($element[$key]);
    }

    foreach ($blocks as $number => $block) {
      $content = [];
      foreach ($block['runs'] as $index => $run) {
        if ($run['owner'] === '' || $run['children'] === []) {
          $content += $run['children'];
          continue;
        }
        $group = ["apex_field_dep_{$number}_{$index}" => $this->lineGroup($run['owner'], $run['children'])];
        $last = array_key_last($content);
        if ($last !== NULL && ($content[$last]['#type'] ?? '') === 'checkbox') {
          $switch = array_splice($content, -1, 1, []);
          $group = ["apex_field_set_{$number}_{$index}" => $this->set($switch, $group, $this->fieldCount($run['children']))];
        }
        $content += $group;
      }
      $element += $block['caption'] === '' || $content === []
        ? $content
        : ["apex_field_cap_$number" => $this->captionGroup($block['caption'], $content)];
    }
    return $element;
  }

  /**
   * Decides which run a child joins, and arranges what is inside it.
   *
   * @param string $key
   *   The child's form key.
   * @param array<array-key, mixed> $child
   *   The child.
   * @param array<string, array<array-key, mixed>> $fields
   *   Every field of the tab, by form key.
   * @param string[] $above
   *   See arrange().
   * @param array<int, array{caption: string, runs: non-empty-array<int, array{owner: string, children: array<array-key, mixed>}>}> $blocks
   *   The blocks so far.
   * @param \Closure $start
   *   Opens a run: caption, owner, and whether a new block starts.
   *
   * @return array<array-key, mixed>
   *   The child, arranged.
   */
  private function place(string $key, array $child, array $fields, array &$above, array $blocks, \Closure $start): array {
    $type = $child['#type'] ?? '';
    $isRow = $type === 'container' && !in_array('apex-admin-dim', (array) ($child['#attributes']['class'] ?? []), TRUE);
    $condition = FieldCondition::fromStates($child['#states'] ?? [], $fields, $this->getStringTranslation());
    $keys = $isRow ? $this->rowKeys($child) : [$key];

    if (in_array($type, ['fieldset', 'details'], TRUE)) {
      // A group starts afresh: nothing stands directly above its first field.
      $inside = [];
      $child = $this->withColumns($this->arrange($child, $fields, $inside));
    }

    $block = $blocks[array_key_last($blocks)];
    $run = $block['runs'][array_key_last($block['runs'])];
    if ($condition === NULL) {
      if ($run['owner'] !== '' || $block['caption'] !== '') {
        $start('', '', TRUE);
      }
      if ($isRow) {
        return $keys === [] ? $child : $this->arrange($child, $fields, $above);
      }
      $above = $keys;
      return $child;
    }

    if (array_intersect($condition->settings(), $above) !== []) {
      if ($run['owner'] === '') {
        $start('', FieldCondition::label($fields[$above[0]] ?? [], $above[0]), FALSE);
      }
      $above = [...$above, ...$keys];
      return $child;
    }

    $caption = (string) $condition->caption($fields);
    if ($caption !== $block['caption']) {
      $start($caption, '', TRUE);
    }
    elseif ($run['owner'] !== '') {
      $start('', '', FALSE);
    }
    $above = array_slice($keys, -1);
    return $child;
  }

  /**
   * Builds the group of fields directly under their setting.
   *
   * @param string $owner
   *   The setting's label.
   * @param array<array-key, mixed> $children
   *   The fields.
   *
   * @return array<array-key, mixed>
   *   The wrapper.
   */
  private function lineGroup(string $owner, array $children): array {
    return $this->withColumns([
      '#type' => 'container',
      '#weight' => $this->firstWeight($children),
      '#attributes' => [
        'class' => ['apex-admin-dep'],
        'role' => 'group',
        'aria-label' => PlainTextOutput::renderFromHtml($this->t('Settings for @setting', ['@setting' => $owner])),
      ],
    ] + $children);
  }

  /**
   * Keeps a switch and the fields it shows together.
   *
   * @param array<array-key, mixed> $switch
   *   The switch, by its form key.
   * @param array<array-key, mixed> $group
   *   Its line group, by key.
   * @param int $count
   *   How many fields the switch shows.
   *
   * @return array<array-key, mixed>
   *   The wrapper.
   */
  private function set(array $switch, array $group, int $count): array {
    return [
      '#type' => 'container',
      '#weight' => $this->firstWeight($switch),
      '#attributes' => [
        'class' => $count > self::SMALL_SET ? ['apex-admin-set', 'apex-admin-set--wide'] : ['apex-admin-set'],
      ],
    ] + $switch + $group;
  }

  /**
   * Counts the fields in a group; one that needs room counts as many.
   *
   * @param array<array-key, mixed> $elements
   *   The elements.
   */
  private function fieldCount(array $elements): int {
    $count = 0;
    foreach (Element::children($elements) as $key) {
      $child = $elements[$key];
      if (!is_array($child) || !Element::isVisibleElement($child)) {
        continue;
      }
      $type = $child['#type'] ?? '';
      $classes = (array) ($child['#wrapper_attributes']['class'] ?? []);
      $count += match (TRUE) {
        in_array($type, ['details', 'fieldset', 'textarea', 'text_format'], TRUE),
        array_intersect($classes, ['apex-admin-field--long', 'apex-admin-field--longest']) !== [] => self::SMALL_SET + 1,
        in_array('apex-admin-dim', (array) ($child['#attributes']['class'] ?? []), TRUE) => $this->numberCount($child) > 1 ? self::SMALL_SET + 1 : 1,
        isset($child['#title']) => 1,
        default => $this->fieldCount($child),
      };
    }
    return $count;
  }

  /**
   * Counts the number boxes inside an element.
   *
   * @param array<array-key, mixed> $element
   *   The element.
   */
  private function numberCount(array $element): int {
    $count = ($element['#type'] ?? '') === 'number' ? 1 : 0;
    foreach (Element::children($element) as $key) {
      $count += is_array($element[$key]) ? $this->numberCount($element[$key]) : 0;
    }
    return $count;
  }

  /**
   * Gives a group the class for two columns when its fields fill two better.
   *
   * @param array<array-key, mixed> $group
   *   A tab, a group, or a line group, arranged.
   *
   * @return array<array-key, mixed>
   *   The group.
   */
  private function withColumns(array $group): array {
    $runs = [];
    $this->collectRuns($group, $runs);
    $two = $three = 0;
    foreach ($runs as $index => $run) {
      // A wide set under the run fills the place below a lone switch.
      $closed = ($runs[$index + 1]['kind'] ?? '') === 'wide';
      $two += $this->emptiness($run['count'], 2, $closed);
      $three += $this->emptiness($run['count'], 3, $closed);
    }
    if ($two < $three) {
      $group['#attributes']['class'] = [...(array) ($group['#attributes']['class'] ?? []), 'apex-admin-cols-2'];
    }
    return $group;
  }

  /**
   * Rates the last line of a run: 0 full, 1 a gap, 2 a lone field.
   *
   * @param int $count
   *   The fields in the run.
   * @param int $columns
   *   The columns to try.
   * @param bool $closed
   *   Whether the next line starts under the lone field.
   */
  private function emptiness(int $count, int $columns, bool $closed): int {
    $left = $count % $columns;
    return match (TRUE) {
      $count < 2, $count > self::LONG_RUN, $left === 0, $left === 1 && $closed => 0,
      default => $left === 1 ? 2 : 1,
    };
  }

  /**
   * Collects the runs of fields that share lines: boxes, or switches.
   *
   * @param array<array-key, mixed> $elements
   *   The elements, arranged.
   * @param list<array{kind: string, count: int}> $runs
   *   The runs so far.
   */
  private function collectRuns(array $elements, array &$runs): void {
    $full = ['apex-admin-field--long', 'apex-admin-field--longest', 'apex-admin-dep', 'apex-admin-cap'];
    foreach (Element::children($elements, TRUE) as $key) {
      $child = $elements[$key];
      if (!is_array($child) || !Element::isVisibleElement($child)) {
        continue;
      }
      $type = $child['#type'] ?? '';
      $classes = [
        ...(array) ($child['#attributes']['class'] ?? []),
        ...(array) ($child['#wrapper_attributes']['class'] ?? []),
      ];
      $kind = match (TRUE) {
        in_array('apex-admin-set--wide', $classes, TRUE) => 'wide',
        $type === 'checkbox', in_array('apex-admin-set', $classes, TRUE) => 'switch',
        array_intersect($classes, $full) !== [] => 'full',
        in_array('apex-admin-dim', $classes, TRUE) => $this->numberCount($child) > 1 ? 'full' : 'box',
        in_array($type, ['select', 'number'], TRUE), in_array('apex-color-field__wrapper', $classes, TRUE) => 'box',
        $type === 'container' && !isset($child['#title']) => 'row',
        default => 'full',
      };
      if ($kind === 'row') {
        $ownLine = array_intersect($classes, ['apex-admin-fields-row', 'apex-admin-row', 'apex-admin-color-grid']) !== [];
        if ($ownLine) {
          $runs[] = ['kind' => '', 'count' => 0];
        }
        $this->collectRuns($child, $runs);
        continue;
      }
      $run = array_pop($runs) ?? ['kind' => '', 'count' => 0];
      if ($run['kind'] !== $kind) {
        $runs[] = $run;
        $run = ['kind' => $kind, 'count' => 0];
      }
      $run['count'] += in_array($kind, ['box', 'switch'], TRUE) ? 1 : 0;
      $runs[] = $run;
    }
  }

  /**
   * Builds the group of fields that need a caption.
   *
   * @param string $caption
   *   The caption as escaped HTML, the string of a translated text.
   * @param array<array-key, mixed> $children
   *   The fields.
   *
   * @return array<array-key, mixed>
   *   The wrapper.
   */
  private function captionGroup(string $caption, array $children): array {
    $id = Html::getUniqueId('apex-admin-cap');
    $weight = $this->firstWeight($children);
    return [
      '#type' => 'container',
      '#weight' => $weight,
      '#attributes' => [
        'class' => ['apex-admin-cap'],
        'role' => 'group',
        'aria-labelledby' => $id,
      ],
      'apex_field_caption' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $caption,
        '#attributes' => ['id' => $id, 'class' => ['apex-admin-cap__text']],
        '#weight' => $weight,
      ],
    ] + $children;
  }

  /**
   * Gets the weight a wrapper needs to stand where its first field stood.
   *
   * @param array<array-key, mixed> $children
   *   The fields, in order.
   */
  private function firstWeight(array $children): float|int {
    return reset($children)['#weight'] ?? 0;
  }

  /**
   * Gets the form keys of the fields in a plain row.
   *
   * @param array<array-key, mixed> $row
   *   The row container.
   *
   * @return string[]
   *   The keys in order; none for a container that holds only text.
   */
  private function rowKeys(array $row): array {
    $keys = [];
    foreach (Element::children($row, TRUE) as $key) {
      $child = $row[$key];
      if (!is_array($child) || !Element::isVisibleElement($child)) {
        continue;
      }
      if (isset($child['#title']) || in_array('apex-admin-dim', (array) ($child['#attributes']['class'] ?? []), TRUE)) {
        $keys[] = (string) $key;
      }
      elseif (($child['#type'] ?? '') === 'container') {
        $keys = [...$keys, ...$this->rowKeys($child)];
      }
    }
    return $keys;
  }

  /**
   * Counts the characters of the longest option.
   *
   * @param array<array-key, mixed> $options
   *   The options, possibly in groups.
   */
  private function longestOption(array $options): int {
    $longest = 0;
    foreach ($options as $label) {
      $longest = max($longest, is_array($label) ? $this->longestOption($label) : $this->length($label));
    }
    return $longest;
  }

  /**
   * Counts the characters a person sees.
   *
   * @param mixed $text
   *   A string or markup object; anything else counts as 0.
   */
  private function length(mixed $text): int {
    return is_string($text) || $text instanceof \Stringable
      ? mb_strlen(trim(PlainTextOutput::renderFromHtml($text)))
      : 0;
  }

}
