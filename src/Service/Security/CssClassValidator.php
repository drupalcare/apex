<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

use Psr\Log\LoggerInterface;

/**
 * Provides CSS class validation and sanitization.
 *
 * Validates CSS class names according to CSS specification and
 * removes potentially dangerous content.
 *
 * CSS class name rules (per CSS spec):
 * - Must start with a letter (a-z, A-Z), underscore, or hyphen
 * - Can contain letters, digits, hyphens, and underscores
 * - Cannot start with a digit or two hyphens
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CssClassValidator implements CssClassValidatorInterface {

  /**
   * Valid CSS class name pattern.
   *
   * Matches valid CSS identifiers per CSS specification.
   * Allows BEM naming convention (block__element--modifier).
   */
  private const VALID_CLASS_PATTERN = '/^-?[_a-zA-Z][_a-zA-Z0-9-]*$/';

  /**
   * Dangerous patterns that should not appear in class values.
   *
   * @var array<string>
   */
  private const DANGEROUS_PATTERNS = [
    // Script injection attempts.
    '/javascript:/i',
    '/vbscript:/i',
    '/data:/i',
    // Expression/behavior CSS (IE-specific XSS vectors).
    '/expression\s*\(/i',
    '/behavior\s*:/i',
    '/binding\s*:/i',
    // URL functions that could load external resources.
    '/url\s*\(/i',
    // Event handlers.
    '/\bon\w+\s*=/i',
    // Style tags.
    '/<style/i',
    '/<\/style/i',
    // Script tags.
    '/<script/i',
    '/<\/script/i',
    // HTML entities that could be XSS vectors.
    '/&#/i',
    // CSS at-rules that could be exploited.
    '/@import/i',
    '/@charset/i',
  ];

  /**
   * Maximum allowed length for a single class name.
   */
  private const MAX_CLASS_LENGTH = 128;

  /**
   * Maximum number of classes allowed.
   */
  private const MAX_CLASS_COUNT = 50;

  /**
   * Constructs a CssClassValidator.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function sanitize(string $classes): string {
    $classes = trim($classes);

    if (empty($classes)) {
      return '';
    }

    // The dangerous-pattern scan is not run across the whole string: every
    // DANGEROUS_PATTERN needs a character VALID_CLASS_PATTERN already forbids
    // (colon, parenthesis, angle bracket, ampersand, equals), so the
    // per-class check rejects each one alone, and a whole-string rejection
    // would only discard the innocent neighbours. The scan still runs per
    // class so the log names what was blocked.
    // Split into individual classes.
    $classArray = preg_split('/\s+/', $classes);
    if ($classArray === FALSE) {
      return '';
    }

    // Limit number of classes.
    if (count($classArray) > self::MAX_CLASS_COUNT) {
      $this->logger->warning('CSS class validation: Too many classes provided (max: @max)', [
        '@max' => self::MAX_CLASS_COUNT,
      ]);
      $classArray = array_slice($classArray, 0, self::MAX_CLASS_COUNT);
    }

    // Validate each class.
    $validClasses = [];
    foreach ($classArray as $class) {
      $class = trim($class);

      if (empty($class)) {
        continue;
      }

      // Check length.
      if (strlen($class) > self::MAX_CLASS_LENGTH) {
        $this->logger->warning('CSS class validation: Class name too long: @class', [
          '@class' => substr($class, 0, 50) . '...',
        ]);
        continue;
      }

      // Flag a dangerous token so the log says why it went; the format check
      // would reject it anyway.
      $dangerous = FALSE;
      foreach (self::DANGEROUS_PATTERNS as $pattern) {
        if (preg_match($pattern, $class)) {
          $this->logger->warning('CSS class validation: Blocked potentially dangerous class: @class', [
            '@class' => substr($class, 0, 100),
          ]);
          $dangerous = TRUE;
          break;
        }
      }
      if ($dangerous) {
        continue;
      }

      // Validate class name format.
      if (preg_match(self::VALID_CLASS_PATTERN, $class)) {
        $validClasses[] = $class;
      }
      else {
        $this->logger->warning('CSS class validation: Invalid class name format: @class', [
          '@class' => substr($class, 0, 50),
        ]);
      }
    }

    return implode(' ', $validClasses);
  }

  /**
   * {@inheritdoc}
   */
  public function getRejectedClasses(string $classes): array {
    $classes = trim($classes);
    if ($classes === '') {
      return [];
    }

    $classArray = preg_split('/\s+/', $classes);
    if ($classArray === FALSE) {
      return [];
    }

    $kept = $this->sanitize($classes);
    $keptArray = $kept === '' ? [] : preg_split('/\s+/', $kept);
    if ($keptArray === FALSE) {
      $keptArray = [];
    }

    $rejected = [];
    foreach ($classArray as $class) {
      $class = trim($class);
      if ($class !== '' && !in_array($class, $keptArray, TRUE)) {
        $rejected[] = $class;
      }
    }

    return array_values(array_unique($rejected));
  }

  /**
   * {@inheritdoc}
   */
  public function isValid(string $classes): bool {
    $classes = trim($classes);

    if (empty($classes)) {
      return TRUE;
    }

    // Check for dangerous patterns.
    foreach (self::DANGEROUS_PATTERNS as $pattern) {
      if (preg_match($pattern, $classes)) {
        return FALSE;
      }
    }

    // Split and validate each class.
    $classArray = preg_split('/\s+/', $classes);
    if ($classArray === FALSE) {
      return FALSE;
    }

    if (count($classArray) > self::MAX_CLASS_COUNT) {
      return FALSE;
    }

    foreach ($classArray as $class) {
      $class = trim($class);

      if (empty($class)) {
        continue;
      }

      if (strlen($class) > self::MAX_CLASS_LENGTH) {
        return FALSE;
      }

      if (!preg_match(self::VALID_CLASS_PATTERN, $class)) {
        return FALSE;
      }
    }

    return TRUE;
  }

}
