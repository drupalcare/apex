<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

/**
 * Interface for field display class builder service.
 *
 * Builds CSS classes for field display output to control label positioning,
 * items direction (stacked vs inline), and visual presentation styles.
 *
 * Core offers only label positioning; this applies APEX classes for all 8
 * label-position x items-direction combinations.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FieldDisplayClassBuilderInterface {

  /**
   * Label position: above the field items.
   */
  public const LABEL_ABOVE = 'above';

  /**
   * Label position: inline with the field items.
   */
  public const LABEL_INLINE = 'inline';

  /**
   * Label position: hidden (not rendered).
   */
  public const LABEL_HIDDEN = 'hidden';

  /**
   * Label position: visually hidden (accessible to screen readers).
   */
  public const LABEL_VISUALLY_HIDDEN = 'visually_hidden';

  /**
   * Items direction: stacked vertically (default).
   */
  public const ITEMS_STACKED = 'stacked';

  /**
   * Items direction: displayed inline horizontally.
   */
  public const ITEMS_INLINE = 'inline';

  /**
   * CSS class prefix for all APEX field display classes.
   */
  public const CLASS_PREFIX = 'apex-field';

  /**
   * CSS class for label position: above.
   */
  public const CLASS_LABEL_ABOVE = 'apex-field--label-above';

  /**
   * CSS class for label position: inline.
   */
  public const CLASS_LABEL_INLINE = 'apex-field--label-inline';

  /**
   * CSS class for label position: hidden.
   */
  public const CLASS_LABEL_HIDDEN = 'apex-field--label-hidden';

  /**
   * CSS class for label position: visually hidden.
   */
  public const CLASS_LABEL_VHIDDEN = 'apex-field--label-vhidden';

  /**
   * CSS class for items displayed inline.
   */
  public const CLASS_ITEMS_INLINE = 'apex-field--items-inline';

  /**
   * CSS class for items displayed stacked.
   */
  public const CLASS_ITEMS_STACKED = 'apex-field--items-stacked';

  /**
   * CSS class for label above with inline items.
   */
  public const CLASS_LABEL_ABOVE_ITEMS_INLINE = 'apex-field--label-above-items-inline';

  /**
   * CSS class for label inline with inline items.
   */
  public const CLASS_LABEL_INLINE_ITEMS_INLINE = 'apex-field--label-inline-items-inline';

  /**
   * CSS class for label inline with stacked items.
   */
  public const CLASS_LABEL_INLINE_ITEMS_STACKED = 'apex-field--label-inline-items-stacked';

  /**
   * CSS class for label hidden with inline items.
   */
  public const CLASS_LABEL_HIDDEN_ITEMS_INLINE = 'apex-field--label-hidden-items-inline';

  /**
   * CSS class for label visually hidden with inline items.
   */
  public const CLASS_LABEL_VHIDDEN_ITEMS_INLINE = 'apex-field--label-vhidden-items-inline';

  /**
   * CSS class for separator: comma.
   */
  public const CLASS_SEPARATOR_COMMA = 'apex-field--separator-comma';

  /**
   * CSS class for separator: pipe.
   */
  public const CLASS_SEPARATOR_PIPE = 'apex-field--separator-pipe';

  /**
   * CSS class for separator: bullet.
   */
  public const CLASS_SEPARATOR_BULLET = 'apex-field--separator-bullet';

  /**
   * CSS class for separator: slash.
   */
  public const CLASS_SEPARATOR_SLASH = 'apex-field--separator-slash';

  /**
   * CSS class for formatted text fields (text_long, text_with_summary).
   */
  public const CLASS_TEXT_FORMATTED = 'apex-field--text-formatted';

  /**
   * CSS class for plain text fields (string, string_long).
   */
  public const CLASS_TEXT_PLAIN = 'apex-field--text-plain';

  /**
   * CSS class for numeric fields (integer, decimal, float).
   */
  public const CLASS_NUMERIC = 'apex-field--numeric';

  /**
   * CSS class for date/time fields (datetime, daterange, timestamp).
   */
  public const CLASS_DATETIME = 'apex-field--datetime';

  /**
   * CSS class for date range fields with start and end dates (daterange).
   */
  public const CLASS_DATE_RANGE = 'apex-field--date-range';

  /**
   * CSS class for media fields (image, file).
   */
  public const CLASS_MEDIA = 'apex-field--media';

  /**
   * Builds CSS classes for a field based on label position and items direction.
   *
   * @param string $labelPosition
   *   The label position: 'above', 'inline', 'hidden', 'visually_hidden'.
   * @param string $itemsDirection
   *   The items direction: 'stacked' or 'inline'.
   * @param string $separator
   *   Optional separator style: 'none', 'comma', 'pipe', 'bullet', 'slash'.
   *
   * @return list<string>
   *   Array of CSS class names to apply to the field wrapper.
   */
  public function buildClasses(
    string $labelPosition = self::LABEL_ABOVE,
    string $itemsDirection = self::ITEMS_STACKED,
    string $separator = 'none',
  ): array;

  /**
   * Applies APEX field display classes to a field render array.
   *
   * Detects the label position from the element and applies the appropriate
   * combination class along with items direction and separator classes.
   *
   * @param array<string, mixed> $element
   *   The field render array (passed by reference).
   * @param string $itemsDirection
   *   The items direction: 'stacked' or 'inline'.
   * @param string $separator
   *   Optional separator style: 'none', 'comma', 'pipe', 'bullet', 'slash'.
   */
  public function applyToField(
    array &$element,
    string $itemsDirection = self::ITEMS_STACKED,
    string $separator = 'none',
  ): void;

  /**
   * Detects the label position from a field render array.
   *
   * @param array<string, mixed> $element
   *   The field render array.
   *
   * @return string
   *   The label position: 'above', 'inline', 'hidden', 'visually_hidden'.
   */
  public function detectLabelPosition(array $element): string;

  /**
   * Returns all valid label positions.
   *
   * @return list<string>
   *   Array of valid label position strings.
   */
  public function getValidLabelPositions(): array;

  /**
   * Returns all valid items directions.
   *
   * @return list<string>
   *   Array of valid items direction strings.
   */
  public function getValidItemsDirections(): array;

  /**
   * Returns all valid separator styles.
   *
   * @return list<string>
   *   Array of valid separator style strings.
   */
  public function getValidSeparators(): array;

  /**
   * Determines if a field type is a formatted text field.
   *
   * Groups text_long and text_with_summary under a single classification
   * so they can be targeted with one CSS class (apex-field--text-formatted).
   *
   * @param string $fieldType
   *   The Drupal field type machine name (e.g., 'text_long').
   *
   * @return bool
   *   TRUE if the field type is a formatted text field.
   */
  public function isTextFormattedField(string $fieldType): bool;

  /**
   * Gets CSS classification classes for a field type.
   *
   * Returns all applicable type classification classes for a given Drupal
   * field type. Some field types may return multiple classes (e.g., daterange
   * returns both apex-field--datetime and apex-field--date-range).
   *
   * Field type groupings:
   * - text-formatted: text_long, text_with_summary
   * - text-plain: string, string_long
   * - numeric: integer, decimal, float
   * - datetime: datetime, daterange, timestamp
   * - date-range: daterange (additional, alongside datetime)
   * - media: image, file
   *
   * @param string $fieldType
   *   The Drupal field type machine name.
   *
   * @return list<string>
   *   Array of CSS class names, or empty array if no classification applies.
   */
  public function getFieldTypeClasses(string $fieldType): array;

}
