<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Render;

use Drupal\apex_theme_settings\Render\FieldCondition;
use Drupal\apex_theme_settings\Render\FieldLayout;
use Drupal\Core\Render\Element;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Width marks and dependent-field groups on a settings tab.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FieldLayout::class)]
#[CoversClass(FieldCondition::class)]
#[Group('apex_theme_settings')]
final class FieldLayoutTest extends UnitTestCase {

  /**
   * The longest option decides the width class.
   */
  public function testWidthMarks(): void {
    $select = static fn (int $length): array => [
      '#type' => 'select',
      '#title' => 'S',
      '#options' => ['Group' => ['a' => str_repeat('x', $length)]],
    ];
    $built = $this->layOut([
      'short' => $select(30),
      'long' => $select(31),
      'edge' => $select(45),
      'longest' => $select(46),
    ]);

    $classes = array_map(static fn (array $field): array => $field['#wrapper_attributes']['class'] ?? [], $built);
    $this->assertSame([
      'short' => [],
      'long' => ['apex-admin-field--long'],
      'edge' => ['apex-admin-field--long'],
      'longest' => ['apex-admin-field--longest'],
    ], $classes);
  }

  /**
   * Fields directly under their setting share one line group.
   */
  public function testFieldsUnderTheirSettingAreGrouped(): void {
    $built = $this->layOut([
      'on' => ['#type' => 'checkbox', '#title' => 'Auto mode (fluid)'],
      'first' => $this->shownBy('on'),
      'second' => $this->shownBy('on'),
      'other' => ['#type' => 'textfield', '#title' => 'Other'],
    ]);

    $this->assertSame(['apex_field_set_0_1', 'other'], Element::children($built));
    $set = $built['apex_field_set_0_1'];
    $this->assertSame(['on', 'apex_field_dep_0_1'], Element::children($set));
    $this->assertSame(['apex-admin-set'], $set['#attributes']['class']);
    $group = $set['apex_field_dep_0_1'];
    $this->assertSame(['first', 'second'], Element::children($group));
    $this->assertSame('Settings for Auto mode', $group['#attributes']['aria-label']);
    $this->assertSame(['apex-admin-dep'], $group['#attributes']['class']);
  }

  /**
   * A switch that shows many fields, or one that needs room, is a wide set.
   */
  public function testLargeSetIsWide(): void {
    $switch = ['#type' => 'checkbox', '#title' => 'On'];
    $many = $this->layOut([
      'on' => $switch,
      'a' => $this->shownBy('on'),
      'b' => $this->shownBy('on'),
      'c' => $this->shownBy('on'),
    ]);
    $code = $this->layOut([
      'on' => $switch,
      'css' => ['#type' => 'textarea'] + $this->shownBy('on'),
    ]);

    foreach ([$many, $code] as $built) {
      $this->assertSame(['apex-admin-set', 'apex-admin-set--wide'], $built['apex_field_set_0_1']['#attributes']['class']);
    }
  }

  /**
   * A group takes two columns only where its fields fill two better.
   */
  public function testColumnsFollowTheFields(): void {
    $switch = ['#type' => 'checkbox', '#title' => 'On'];
    $box = ['#type' => 'number', '#title' => 'N'];
    $text = ['#type' => 'textfield', '#title' => 'T'];
    $cases = [
      [FALSE, [$text, $switch, $switch, $switch]],
      [TRUE, [$text, $switch, $switch, $switch, $switch]],
      [FALSE, [$switch, $switch, $switch, $switch, $switch]],
      [TRUE, [$text, $box, $box, $switch, $switch]],
      [FALSE, [$box, $box, $box, $switch, $switch]],
      [FALSE, [$box]],
      [FALSE, array_fill(0, 14, $switch)],
    ];
    foreach ($cases as $index => [$two, $fields]) {
      $children = [];
      foreach ($fields as $number => $field) {
        $children["field_$number"] = $field;
      }
      $classes = $this->layOut($children)['#attributes']['class'] ?? [];
      $this->assertSame($two, in_array('apex-admin-cols-2', $classes, TRUE), "Case $index");
    }
  }

  /**
   * A field that stands apart from its setting gets a caption naming it.
   */
  public function testFieldApartFromItsSettingIsCaptioned(): void {
    $built = $this->layOut([
      'on' => ['#type' => 'checkbox', '#title' => 'Auto mode'],
      'between' => ['#type' => 'textfield', '#title' => 'Between'],
      'apart' => $this->shownBy('on', FALSE),
    ]);

    $keys = Element::children($built);
    $this->assertSame(['on', 'between', 'apex_field_cap_1'], $keys);
    $caption = $built['apex_field_cap_1']['apex_field_caption'];
    $this->assertSame('Shown when Auto mode is off', $caption['#value']);
    $this->assertSame($caption['#attributes']['id'], $built['apex_field_cap_1']['#attributes']['aria-labelledby']);
  }

  /**
   * A plain row does not stand between a setting and its fields.
   */
  public function testRowIsNotBetween(): void {
    $built = $this->layOut([
      'row' => [
        '#type' => 'container',
        'plain' => ['#type' => 'textfield', '#title' => 'Plain'],
        'on' => ['#type' => 'checkbox', '#title' => 'On'],
      ],
      'under' => $this->shownBy('on'),
    ]);

    $this->assertSame(['row', 'apex_field_dep_0_1'], Element::children($built));
    $this->assertSame(['plain', 'on'], Element::children($built['row']));
  }

  /**
   * Fields, their order and their settings are the same inside the wrappers.
   */
  public function testFieldsAndOrderAreUnchanged(): void {
    $tab = [
      'late' => ['#type' => 'textfield', '#title' => 'Late', '#weight' => 9],
      'on' => ['#type' => 'checkbox', '#title' => 'On', '#weight' => 1],
      'under' => $this->shownBy('on') + ['#weight' => 2],
      'group' => [
        '#type' => 'fieldset',
        '#title' => 'Group',
        '#weight' => 3,
        'inner' => $this->shownBy('on'),
      ],
    ];
    $built = $this->layOut($tab);

    $seen = [];
    $walk = static function (array $element) use (&$walk, &$seen): void {
      foreach (Element::children($element, TRUE) as $key) {
        if (!str_starts_with((string) $key, 'apex_field_')) {
          $seen[$key] = array_filter($element[$key], static fn ($name): bool => str_starts_with((string) $name, '#'), ARRAY_FILTER_USE_KEY);
        }
        $walk($element[$key]);
      }
    };
    $walk($built);
    $this->assertSame(['on', 'under', 'group', 'inner', 'late'], array_keys($seen));
    $this->assertSame($tab['under'], $seen['under']);
    $this->assertSame($tab['group']['inner'], $seen['inner']);
  }

  /**
   * Each #states shape the form uses reads as one sentence, or as none.
   *
   * @param array<string, mixed> $states
   *   The #states.
   * @param string|null $expected
   *   The caption, or NULL when there is nothing true to say.
   */
  #[DataProvider('conditions')]
  public function testCaption(array $states, ?string $expected): void {
    $fields = [
      'on' => ['#title' => 'Auto mode'],
      'style' => ['#title' => 'Loader style', '#options' => ['text' => 'Text', 'both' => 'Logo & text']],
    ];
    $condition = FieldCondition::fromStates($states, $fields, $this->getStringTranslationStub());
    $this->assertSame($expected, $condition === NULL ? NULL : (string) $condition->caption($fields));
  }

  /**
   * Provides #states and the caption each gives.
   *
   * @return iterable<string, array{array<string, mixed>, string|null}>
   *   The cases.
   */
  public static function conditions(): iterable {
    $on = ':input[name="a[b][on]"], :input[name="on"], :input[id="edit-on"]';
    $style = ':input[name="style"]';
    $away = ':input[name="elsewhere"]';
    yield 'switch on' => [['visible' => [$on => ['checked' => TRUE]]], 'Shown when Auto mode is on'];
    yield 'invisible' => [['invisible' => [$on => ['checked' => TRUE]]], 'Shown when Auto mode is off'];
    yield 'any choice' => [['visible' => [$style => ['!value' => '']]], 'Shown when Loader style is chosen'];
    yield 'two choices' => [
      ['visible' => [[[$style => ['value' => 'text']], 'or', [$style => ['value' => 'both']]]]],
      'Shown when Loader style is "Text" or "Logo &amp; text"',
    ];
    yield 'and' => [
      ['visible' => [$on => ['checked' => FALSE], $style => ['value' => 'text']]],
      'Shown when Auto mode is off and Loader style is "Text"',
    ];
    yield 'and, setting on another tab' => [
      ['visible' => [$on => ['checked' => TRUE], $away => ['checked' => TRUE]]],
      'Shown when Auto mode is on',
    ];
    yield 'or, setting on another tab' => [
      ['visible' => [[$on => ['checked' => TRUE]], 'or', [$away => ['checked' => TRUE]]]],
      NULL,
    ];
    yield 'xor' => [
      ['visible' => [[$on => ['checked' => TRUE]], 'xor', [$style => ['value' => 'text']]]],
      NULL,
    ];
    yield 'other state' => [['required' => [$on => ['checked' => TRUE]]], NULL];
  }

  /**
   * Runs the callback over a tab.
   *
   * @param array<string, mixed> $tab
   *   The tab's children.
   *
   * @return array<string, mixed>
   *   The tab after the callback.
   */
  private function layOut(array $tab): array {
    $layout = new FieldLayout();
    $layout->setStringTranslation($this->getStringTranslationStub());
    return $layout->preRender($tab);
  }

  /**
   * Builds a field that a checkbox shows.
   *
   * @param string $setting
   *   The checkbox's form key.
   * @param bool $checked
   *   Whether it must be ticked.
   *
   * @return array<string, mixed>
   *   The field.
   */
  private function shownBy(string $setting, bool $checked = TRUE): array {
    return [
      '#type' => 'textfield',
      '#title' => 'Dependent',
      '#states' => ['visible' => [":input[name=\"$setting\"]" => ['checked' => $checked]]],
    ];
  }

}
