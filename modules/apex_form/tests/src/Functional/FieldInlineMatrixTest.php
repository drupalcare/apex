<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Functional;

use Behat\Mink\Element\NodeElement;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every inline field type, under every label setting, really goes inline.
 *
 * "Inline Multi-Value Fields" lists seven field types, and Drupal offers four
 * label settings. The hidden label renders `field__items` on the field
 * element itself, not on a child, so a stylesheet written for the other
 * three silently missed it: the class was there, the items stacked. Each of
 * the 28 cases here takes the selector the stylesheet actually uses for its
 * label setting and proves it matches that field's markup.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class FieldInlineMatrixTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_form', 'node', 'field', 'options', 'link'];

  /**
   * The seven field types the setting offers => the formatter used.
   */
  private const TYPES = [
    'entity_reference' => 'entity_reference_label',
    'list_string' => 'list_default',
    'list_integer' => 'list_default',
    'list_float' => 'list_default',
    'link' => 'link',
    'email' => 'basic_string',
    'string' => 'string',
  ];

  /**
   * Drupal's label settings => the combination class APEX adds.
   */
  private const LABELS = [
    'above' => 'apex-field--label-above-items-inline',
    'inline' => 'apex-field--label-inline-items-inline',
    'hidden' => 'apex-field--label-hidden-items-inline',
    'visually_hidden' => 'apex-field--label-vhidden-items-inline',
  ];

  /**
   * All 28 combinations render inline, and the stylesheet's rule reaches each.
   */
  public function testEveryTypeUnderEveryLabelGoesInline(): void {
    $this->createFixture();
    $page = $this->getSession()->getPage();

    foreach (self::LABELS as $label => $combo) {
      $this->setLabel($label);
      $this->drupalGet('node/1');
      $selector = $this->flexSelectorFor($combo);

      foreach (array_keys(self::TYPES) as $type) {
        $field = $this->fieldElement($type);
        $case = "{$type} with the label {$label}";
        $classes = (string) $field->getAttribute('class');
        $this->assertStringContainsString('apex-field--items-inline', $classes, "{$case}: no inline class.");
        $this->assertStringContainsString($combo, $classes, "{$case}: no {$combo}.");

        // The rule that lays the items out must match this field's markup:
        // the field itself or its own items wrapper.
        $matched = FALSE;
        foreach ($page->findAll('css', $selector) as $hit) {
          $hitClass = (string) $hit->getAttribute('class');
          $parentClass = (string) $hit->getParent()->getAttribute('class');
          if (str_contains($hitClass, 'field--name-' . $this->fieldName($type, '-')) || str_contains($parentClass, 'field--name-' . $this->fieldName($type, '-'))) {
            $matched = TRUE;
            break;
          }
        }
        $this->assertTrue($matched, "{$case}: the stylesheet's `{$selector}` does not match the rendered markup, so the items stack.");
      }
    }
  }

  /**
   * A type left out of the setting stacks, under every label setting.
   */
  public function testAnUnlistedTypeStacks(): void {
    $this->createFixture();
    $this->config('apex_theme.settings')->set('form__inline_field_types_list', [])->save();

    foreach (array_keys(self::LABELS) as $label) {
      $this->setLabel($label);
      $this->drupalGet('node/1');
      foreach (array_keys(self::TYPES) as $type) {
        $classes = (string) $this->fieldElement($type)->getAttribute('class');
        $this->assertStringContainsString('apex-field--items-stacked', $classes, "{$type} with the label {$label} did not stack.");
        $this->assertStringNotContainsString('apex-field--items-inline', $classes);
      }
    }
  }

  /**
   * Label above or inline is kept on single-value fields of every type.
   *
   * A single value renders its item straight inside the field element, with
   * no items wrapper, so the inline-label rule must work on the field element
   * itself: label and item are its two flex children.
   */
  public function testSingleValueFieldsKeepTheirLabelPosition(): void {
    $this->createFixture();
    $page = $this->getSession()->getPage();
    $classes = [
      'above' => 'apex-field--label-above',
      'inline' => 'apex-field--label-inline',
      'hidden' => 'apex-field--label-hidden',
      'visually_hidden' => 'apex-field--label-vhidden',
    ];

    foreach ($classes as $label => $class) {
      $this->setLabel($label);
      $this->drupalGet('node/1');
      foreach (array_keys(self::TYPES) as $type) {
        $case = "single {$type} with the label {$label}";
        $field = $this->assertSession()->elementExists('css', '.field--name-' . $this->fieldName($type, '-', 'single'));
        $fieldClasses = (string) $field->getAttribute('class');
        $this->assertStringContainsString($class, $fieldClasses, "{$case}: no {$class}.");
        $this->assertStringNotContainsString('apex-field--items-inline', $fieldClasses, "{$case}: a single value went inline.");

        $labelElement = $field->find('xpath', './div[contains(concat(" ", @class, " "), " field__label ")]');
        if ($label === 'hidden') {
          $this->assertNull($labelElement, "{$case}: a hidden label was rendered.");
          continue;
        }
        $this->assertNotNull($labelElement, "{$case}: the label is not a direct child of the field.");
      }

      if ($label === 'inline') {
        // The rule that puts label and item on one line matches the field
        // element itself, with or without an items wrapper.
        $hits = array_filter(
          $page->findAll('css', $this->flexSelectorFor('apex-field--label-inline')),
          fn ($hit) => str_contains((string) $hit->getAttribute('class'), 'field--name-field-s-'),
        );
        $this->assertCount(count(self::TYPES), $hits, 'The inline-label rule missed a single-value field.');
      }
    }
  }

  /**
   * The field machine name for a type.
   */
  private function fieldName(string $type, string $glue = '_', string $cardinality = 'multi'): string {
    return str_replace('_', $glue, ($cardinality === 'single' ? 'field_s_' : 'field_t_') . $type);
  }

  /**
   * The rendered field element for a type.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The element carrying the field classes.
   */
  private function fieldElement(string $type): NodeElement {
    return $this->assertSession()->elementExists('css', '.field--name-' . $this->fieldName($type, '-'));
  }

  /**
   * The selector of the stylesheet rule that makes a combination's items flex.
   */
  private function flexSelectorFor(string $combo): string {
    $css = (string) file_get_contents(dirname(__DIR__, 3) . '/css/components/apex-form-field-display.css');
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    foreach ($rules as [, $selectors, $body]) {
      if (!str_contains($body, 'display: flex')) {
        continue;
      }
      foreach (explode(',', $selectors) as $selector) {
        if (str_contains($selector, '.' . $combo)) {
          return trim($selector);
        }
      }
    }
    $this->fail("The stylesheet has no flex rule for {$combo}.");
  }

  /**
   * Sets every test field's label to one setting.
   */
  private function setLabel(string $label): void {
    $display = $this->container->get('entity_display.repository')->getViewDisplay('node', 'page');
    foreach (self::TYPES as $type => $formatter) {
      $display->setComponent($this->fieldName($type), ['type' => $formatter, 'label' => $label]);
      $display->setComponent($this->fieldName($type, '_', 'single'), ['type' => $formatter, 'label' => $label]);
    }
    $display->save();
    $this->resetAll();
  }

  /**
   * Per type, a two-value field and a one-value field, on one node.
   */
  private function createFixture(): void {
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $settings = [
      'entity_reference' => ['target_type' => 'user'],
      'list_string' => ['allowed_values' => ['a' => 'Alpha', 'b' => 'Beta']],
      'list_integer' => ['allowed_values' => [1 => 'One', 2 => 'Two']],
      'list_float' => ['allowed_values' => ['1.5' => 'One and a half', '2.5' => 'Two and a half']],
    ];
    foreach (array_keys(self::TYPES) as $type) {
      foreach (['multi' => FieldStorageConfig::CARDINALITY_UNLIMITED, 'single' => 1] as $kind => $cardinality) {
        FieldStorageConfig::create([
          'field_name' => $this->fieldName($type, '_', $kind),
          'entity_type' => 'node',
          'type' => $type,
          'cardinality' => $cardinality,
          'settings' => $settings[$type] ?? [],
        ])->save();
        FieldConfig::create([
          'field_name' => $this->fieldName($type, '_', $kind),
          'entity_type' => 'node',
          'bundle' => 'page',
          'label' => 'Test ' . $kind . ' ' . $type,
        ])->save();
      }
    }

    // Referenced users render only for a viewer allowed to see them.
    $second = $this->drupalCreateUser();
    $this->drupalLogin($this->drupalCreateUser(['access content', 'access user profiles']));
    $this->drupalCreateNode([
      'type' => 'page',
      'title' => 'Inline matrix',
      $this->fieldName('entity_reference') => [['target_id' => 1], ['target_id' => $second->id()]],
      $this->fieldName('list_string') => ['a', 'b'],
      $this->fieldName('list_integer') => [1, 2],
      $this->fieldName('list_float') => ['1.5', '2.5'],
      $this->fieldName('link') => [
        ['uri' => 'https://example.com/a', 'title' => 'Link A'],
        ['uri' => 'https://example.com/b', 'title' => 'Link B'],
      ],
      $this->fieldName('email') => ['a@example.com', 'b@example.com'],
      $this->fieldName('string') => ['alpha', 'beta'],
      $this->fieldName('entity_reference', '_', 'single') => [['target_id' => 1]],
      $this->fieldName('list_string', '_', 'single') => ['a'],
      $this->fieldName('list_integer', '_', 'single') => [1],
      $this->fieldName('list_float', '_', 'single') => ['1.5'],
      $this->fieldName('link', '_', 'single') => [['uri' => 'https://example.com/c', 'title' => 'Link C']],
      $this->fieldName('email', '_', 'single') => ['c@example.com'],
      $this->fieldName('string', '_', 'single') => ['gamma'],
    ]);
  }

}
