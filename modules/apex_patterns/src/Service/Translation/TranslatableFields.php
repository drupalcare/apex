<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Translation;

/**
 * Which registry fields are words for people, and so go through t().
 *
 * ONE OWNER. The generator that writes PatternStrings, the book that translates
 * the fields and the drift test that compares the two all read these lists, so
 * they cannot disagree about what is translatable.
 *
 * Not listed on purpose: a pattern's `authoring` notes. They are long
 * engineering statements about what a style sheet assumes and guarantees, read
 * by developers and AI prompts; they stay English.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TranslatableFields {

  /**
   * Fields of a family.
   */
  public const FAMILY = ['name', 'summary'];

  /**
   * Fields of a pattern.
   */
  public const PATTERN = ['name', 'summary', 'use_when', 'avoid_when', 'a11y'];

  /**
   * Fields of a shape.
   */
  public const SHAPE = ['name', 'why'];

  /**
   * Fields of a component.
   */
  public const COMPONENT = ['name', 'summary'];

  /**
   * Fields of a foundation.
   */
  public const FOUNDATION = ['name'];

  /**
   * Fields of a library group.
   *
   * The `labels` map is collected whole: every value is a readable name for
   * a variant or state word.
   */
  public const GROUP = ['name'];

  /**
   * Every translatable source string in a registry, once each, in file order.
   *
   * @param array<string, mixed> $registry
   *   The decoded registry file.
   *
   * @return list<string>
   *   The source strings.
   */
  public static function collect(array $registry): array {
    $sources = [];
    $groups = [
      'families' => self::FAMILY,
      'patterns' => self::PATTERN,
      'shapes' => self::SHAPE,
      'components' => self::COMPONENT,
      'foundations' => self::FOUNDATION,
    ];
    foreach ($groups as $section => $fields) {
      foreach ($registry[$section] ?? [] as $item) {
        foreach ($fields as $field) {
          if (isset($item[$field]) && is_string($item[$field])) {
            $sources[$item[$field]] = $item[$field];
          }
        }
      }
    }
    foreach ($registry['labels'] ?? [] as $label) {
      if (is_string($label)) {
        $sources[$label] = $label;
      }
    }
    foreach ($registry['library']['groups'] ?? [] as $group) {
      foreach (self::GROUP as $field) {
        if (isset($group[$field]) && is_string($group[$field])) {
          $sources[$group[$field]] = $group[$field];
        }
      }
    }
    return array_values($sources);
  }

  /**
   * Every translatable sample string, once each, in file order.
   *
   * The words of every content kind and the alt text of every image.
   *
   * @param array<string, mixed> $samples
   *   The decoded samples file.
   *
   * @return list<string>
   *   The source strings.
   */
  public static function collectSamples(array $samples): array {
    $sources = [];
    foreach ($samples['words'] ?? [] as $words) {
      foreach ($words as $word) {
        if (is_string($word)) {
          $sources[$word] = $word;
        }
      }
    }
    foreach ($samples['rich'] ?? [] as $passage) {
      if (is_string($passage)) {
        $sources[$passage] = $passage;
      }
    }
    foreach ($samples['images'] ?? [] as $image) {
      if (isset($image['alt']) && is_string($image['alt'])) {
        $sources[$image['alt']] = $image['alt'];
      }
    }
    return array_values($sources);
  }

}
