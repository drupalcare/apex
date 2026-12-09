<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex_schemes\PaletteRole;

/**
 * Parses and validates v3 scheme YAML templates.
 *
 * Schema v3 has top-level infrastructure keys (`schema_version`, `id`,
 * `name`, `category`, `description`) and a `curator:` block, the only part
 * curators edit: `curator.palette` (5 hex values: primary, secondary, accent,
 * ink_light, ink_dark) and `curator.tags` (the picker's taxonomy).
 *
 * A template supplies five colors and nothing else, so `curator.regions` and
 * `curator.ground_set` are rejected rather than ignored: a background pin
 * would be a second owner of what the Region backgrounds dropdown owns, and
 * a silently accepted key does nothing. See
 * docs/color-scheme-system/scheme-creation-contract.html § 6 C.
 *
 * Two-pass validation:
 *
 * 1. Structural — required keys, unknown keys, value types.
 * 2. Semantic — hex format, known category, palette distinctness.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeTemplateParser implements SchemeTemplateParserInterface {

  /**
   * The only supported schema version.
   */
  private const SCHEMA_VERSION_V3 = 3;

  /**
   * Required top-level infrastructure keys.
   *
   * @var array<int, string>
   */
  private const REQUIRED_KEYS = [
    'schema_version',
    'id',
    'name',
    'category',
    'curator',
  ];

  /**
   * Allowed top-level keys (anything else is rejected).
   *
   * @var array<int, string>
   */
  private const ALLOWED_KEYS = [
    'schema_version',
    'id',
    'name',
    'category',
    'description',
    'curator',
  ];

  /**
   * Required curator block keys.
   *
   * @var array<int, string>
   */
  private const REQUIRED_CURATOR_KEYS = [
    'palette',
  ];

  /**
   * Allowed curator block keys.
   *
   * @var array<int, string>
   */
  private const ALLOWED_CURATOR_KEYS = [
    'palette',
    'tags',
  ];

  /**
   * Allowed curator tag dimensions.
   *
   * Each dimension maps to a list of free-form string values.
   *
   * @var array<int, string>
   */
  private const ALLOWED_TAG_DIMENSIONS = [
    'mood',
    'style',
    'saturation',
    'use_case',
  ];

  /**
   * Allowed audience categories.
   *
   * @var array<int, string>
   */
  private const ALLOWED_CATEGORIES = [
    'government',
    'enterprise',
    'healthcare',
    'technology',
    'creative',
    'nonprofit',
    'media',
    'ecommerce',
    'higher-education',
    // 'neutral' (apex_studio's default) and 'events' (apex_events' default)
    // are non-vertical buckets backing sub-theme defaults; no schemes yet.
    'neutral',
    'events',
  ];

  /**
   * {@inheritdoc}
   *
   * @param array<int|string, mixed> $template
   *   The decoded YAML template data.
   */
  public function parse(array $template): SchemeTemplateResult {
    $errors = [];

    $this->validateStructure($template, $errors);
    if (!empty($errors)) {
      return SchemeTemplateResult::failure($errors);
    }

    $this->validateSemantics($template, $errors);
    if (!empty($errors)) {
      return SchemeTemplateResult::failure($errors);
    }

    return SchemeTemplateResult::success($this->normalize($template));
  }

  /**
   * Pass 1 — structural validation.
   *
   * Checks required keys, rejects unknown top-level keys, validates
   * value types of the keys that are present.
   *
   * @param array<int|string, mixed> $template
   *   The raw decoded template.
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validateStructure(
    array $template,
    array &$errors,
  ): void {
    // Schema version.
    if (!isset($template['schema_version'])) {
      $errors[] = "Missing required key: 'schema_version'.";
    }
    elseif ((int) $template['schema_version'] !== self::SCHEMA_VERSION_V3) {
      $errors[] = sprintf(
        "Unsupported schema_version: '%s'. Expected: %d.",
        (string) $template['schema_version'],
        self::SCHEMA_VERSION_V3,
      );
      return;
    }

    foreach (self::REQUIRED_KEYS as $key) {
      if (!array_key_exists($key, $template)) {
        $errors[] = sprintf("Missing required key: '%s'.", $key);
      }
    }

    foreach (array_keys($template) as $key) {
      if (!is_string($key)) {
        continue;
      }
      if (!in_array($key, self::ALLOWED_KEYS, TRUE)) {
        $errors[] = sprintf(
          "Unknown top-level key: '%s'. Allowed: %s.",
          $key,
          implode(', ', self::ALLOWED_KEYS),
        );
      }
    }

    foreach (['id', 'name', 'category'] as $field) {
      if (isset($template[$field]) && !is_string($template[$field])) {
        $errors[] = sprintf("'%s' must be a string.", $field);
      }
    }

    if (
      isset($template['description'])
      && !is_string($template['description'])
    ) {
      $errors[] = "'description' must be a string.";
    }

    if (
      isset($template['id'])
      && is_string($template['id'])
      && !preg_match('/^[a-z][a-z0-9_-]*$/', $template['id'])
    ) {
      $errors[] = "'id' must be a valid machine name (lowercase, alphanumeric, hyphens, underscores).";
    }

    if (isset($template['curator'])) {
      $this->validateCuratorStructure($template['curator'], $errors);
    }
  }

  /**
   * Structural validation for the curator block.
   *
   * @param mixed $curator
   *   The raw curator block (may be anything until validated).
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validateCuratorStructure(
    mixed $curator,
    array &$errors,
  ): void {
    if (!is_array($curator)) {
      $errors[] = "'curator' must be a mapping.";
      return;
    }

    foreach (self::REQUIRED_CURATOR_KEYS as $key) {
      if (!array_key_exists($key, $curator)) {
        $errors[] = sprintf("Missing required curator key: '%s'.", $key);
      }
    }

    foreach (array_keys($curator) as $key) {
      if (!is_string($key)) {
        continue;
      }
      if (!in_array($key, self::ALLOWED_CURATOR_KEYS, TRUE)) {
        $errors[] = sprintf(
          "Unknown curator key: '%s'. Allowed: %s.",
          $key,
          implode(', ', self::ALLOWED_CURATOR_KEYS),
        );
      }
    }

    if (isset($curator['palette'])) {
      $this->validatePaletteStructure($curator['palette'], $errors);
    }

    if (isset($curator['tags'])) {
      $this->validateTagsStructure($curator['tags'], $errors);
    }
  }

  /**
   * Structural + semantic validation for the curator.tags block.
   *
   * Shape: `tags: { dimension: string|list<string> }`. Allowed
   * dimensions are allowlisted in {@see self::ALLOWED_TAG_DIMENSIONS}.
   * Dimension values are free-form strings chosen by curators.
   *
   * @param mixed $tags
   *   The raw tags value.
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validateTagsStructure(
    mixed $tags,
    array &$errors,
  ): void {
    if (!is_array($tags)) {
      $errors[] = "'curator.tags' must be a mapping of dimension => list.";
      return;
    }

    foreach ($tags as $dimension => $value) {
      if (!is_string($dimension)) {
        $errors[] = 'curator.tags dimensions must be strings.';
        continue;
      }
      if (!in_array($dimension, self::ALLOWED_TAG_DIMENSIONS, TRUE)) {
        $errors[] = sprintf(
          "Unknown curator.tags dimension: '%s'. Allowed: %s.",
          $dimension,
          implode(', ', self::ALLOWED_TAG_DIMENSIONS),
        );
        continue;
      }
      $values = is_array($value) ? $value : [$value];
      foreach ($values as $tag) {
        if (!is_string($tag) || $tag === '') {
          $errors[] = sprintf(
            "curator.tags.%s must contain non-empty string values.",
            $dimension,
          );
          break;
        }
      }
    }
  }

  /**
   * Structural validation for the palette block.
   *
   * @param mixed $palette
   *   The raw palette block.
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validatePaletteStructure(
    mixed $palette,
    array &$errors,
  ): void {
    if (!is_array($palette)) {
      $errors[] = "'curator.palette' must be a mapping with the 5 required keys.";
      return;
    }

    foreach (PaletteRole::keys() as $key) {
      if (!isset($palette[$key])) {
        $errors[] = sprintf(
          "Missing required palette key: '%s'.",
          $key,
        );
      }
    }

    foreach (array_keys($palette) as $key) {
      if (!is_string($key)) {
        continue;
      }
      if (!in_array($key, PaletteRole::keys(), TRUE)) {
        $errors[] = sprintf(
          "Unknown palette key: '%s'. Allowed: %s.",
          $key,
          implode(', ', PaletteRole::keys()),
        );
      }
    }
  }

  /**
   * Pass 2 — semantic validation.
   *
   * Checks values against domain rules: allowed category, palette hex
   * format and distinctness.
   *
   * @param array<int|string, mixed> $template
   *   The raw decoded template (already passed structural validation).
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validateSemantics(
    array $template,
    array &$errors,
  ): void {
    if (
      isset($template['category'])
      && is_string($template['category'])
      && !in_array(
        $template['category'],
        self::ALLOWED_CATEGORIES,
        TRUE,
      )
    ) {
      $errors[] = sprintf(
        "Invalid category: '%s'. Allowed: %s.",
        $template['category'],
        implode(', ', self::ALLOWED_CATEGORIES),
      );
    }

    $curator = $template['curator'] ?? [];
    if (!is_array($curator)) {
      return;
    }

    $this->validatePaletteSemantics($curator['palette'] ?? NULL, $errors);
  }

  /**
   * Semantic validation for the palette (hex format + distinctness).
   *
   * @param mixed $palette
   *   The palette block (may be NULL if structural validation failed).
   * @param array<int, string> &$errors
   *   Error messages, appended in place.
   */
  private function validatePaletteSemantics(
    mixed $palette,
    array &$errors,
  ): void {
    if (!is_array($palette)) {
      return;
    }

    foreach ($palette as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      if (!self::isValidHex($value)) {
        $errors[] = sprintf(
          "Palette '%s' must be a 6-digit hex color (e.g. #1d4ed8). Got: '%s'.",
          $key,
          is_string($value) ? $value : gettype($value),
        );
      }
    }

    $hexes = array_filter(
      array_values($palette),
      'is_string',
    );
    $normalized = array_map('strtolower', $hexes);
    if (count(array_unique($normalized)) !== count($normalized)) {
      $errors[] = "Palette must contain 5 distinct hex values; one or more colors are repeated.";
    }
  }

  /**
   * Normalizes the template for downstream consumers.
   *
   * - Fills in `description` if missing.
   * - Normalizes `curator.tags` into lists.
   *
   * @param array<int|string, mixed> $template
   *   The validated template data.
   *
   * @return array<int|string, mixed>
   *   The normalized template.
   */
  private function normalize(array $template): array {
    $template['schema_version'] = self::SCHEMA_VERSION_V3;
    $template['description'] = $template['description'] ?? '';

    $curator = is_array($template['curator'] ?? NULL)
      ? $template['curator']
      : [];

    $curator['palette'] = is_array($curator['palette'] ?? NULL)
      ? $curator['palette']
      : [];

    $curator['tags'] = $this->normalizeTags(
      is_array($curator['tags'] ?? NULL) ? $curator['tags'] : [],
    );

    $template['curator'] = $curator;
    return $template;
  }

  /**
   * Normalizes the curator.tags block.
   *
   * Single-value entries become one-element lists. Empty dimensions
   * are dropped. Unknown dimensions are dropped (structural pass
   * already errored on them).
   *
   * @param array<string, mixed> $tags
   *   The validated tags block.
   *
   * @return array<string, array<int, string>>
   *   Dimension => list of tag values.
   */
  private function normalizeTags(array $tags): array {
    $normalized = [];
    foreach (self::ALLOWED_TAG_DIMENSIONS as $dimension) {
      if (!isset($tags[$dimension])) {
        continue;
      }
      $value = $tags[$dimension];
      $values = is_array($value) ? $value : [$value];
      $clean = [];
      foreach ($values as $tag) {
        if (is_string($tag) && $tag !== '') {
          $clean[] = $tag;
        }
      }
      if ($clean !== []) {
        $normalized[$dimension] = array_values(array_unique($clean));
      }
    }
    return $normalized;
  }

  /**
   * Returns TRUE if the given value is a valid 6-digit hex color.
   *
   * @param mixed $value
   *   The value to check.
   *
   * @return bool
   *   TRUE if valid hex.
   */
  private static function isValidHex(mixed $value): bool {
    return is_string($value)
      && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
  }

}
