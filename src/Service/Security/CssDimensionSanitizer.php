<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

use Psr\Log\LoggerInterface;

/**
 * Default implementation of the CSS dimension sanitizer.
 *
 * Uses a strict grammar for every value: a number, optionally followed by a
 * single allowed unit and nothing else. Injection payloads never parse, so the
 * service either returns a canonical clamped value or the caller's known-safe
 * fallback.
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CssDimensionSanitizer implements CssDimensionSanitizerInterface {

  /**
   * Constructs a CssDimensionSanitizer.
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
  public function sanitizeLength(
    mixed $value,
    array $allowedUnits,
    float $min,
    float $max,
    string $fallback,
  ): string {
    $raw = $this->toStringValue($value);
    if ($raw === NULL) {
      return $fallback;
    }

    if (!preg_match('/^(-?\d+(?:\.\d+)?)\s*([a-z%]+)$/i', $raw, $m)) {
      $this->logRejected('length', $raw);
      return $fallback;
    }

    $unit = strtolower($m[2]);
    $allowed = array_map('strtolower', $allowedUnits);
    if (!in_array($unit, $allowed, TRUE)) {
      $this->logRejected('length unit', $raw);
      return $fallback;
    }

    // 309+ digits cast to INF, which an unbounded max would keep; INF is not
    // a CSS number.
    $number = (float) $m[1];
    if (!is_finite($number)) {
      $this->logRejected('length', $raw);
      return $fallback;
    }

    $number = $this->clamp($number, $min, $max);
    return $this->formatNumber($number) . $unit;
  }

  /**
   * {@inheritdoc}
   */
  public function sanitizeNumber(
    mixed $value,
    float $min,
    float $max,
    float $fallback,
  ): float {
    $raw = $this->toStringValue($value);
    if ($raw === NULL || !is_numeric($raw)) {
      return $fallback;
    }

    $number = (float) $raw;
    // is_numeric('1e309') is TRUE and the cast gives INF, which an unbounded
    // max would keep; INF is not a usable number.
    if (!is_finite($number)) {
      return $fallback;
    }

    return $this->clamp($number, $min, $max);
  }

  /**
   * {@inheritdoc}
   */
  public function sanitizeTime(
    mixed $value,
    float $minMs,
    float $maxMs,
    string $fallback,
  ): string {
    $raw = $this->toStringValue($value);
    if ($raw === NULL) {
      return $fallback;
    }

    if (!preg_match('/^(-?\d+(?:\.\d+)?)\s*(ms|s)?$/i', $raw, $m)) {
      $this->logRejected('time', $raw);
      return $fallback;
    }

    $number = (float) $m[1];
    if (strtolower($m[2] ?? '') === 's') {
      $number *= 1000;
    }

    // Checked after the seconds multiply, which can overflow a finite number.
    if (!is_finite($number)) {
      $this->logRejected('time', $raw);
      return $fallback;
    }

    $number = $this->clamp($number, $minMs, $maxMs);
    return $this->formatNumber($number) . 'ms';
  }

  /**
   * Clamps a value to an inclusive range.
   *
   * @param float $value
   *   The value to clamp.
   * @param float $min
   *   Minimum value, inclusive.
   * @param float $max
   *   Maximum value, inclusive.
   *
   * @return float
   *   The clamped value.
   */
  private function clamp(float $value, float $min, float $max): float {
    return max($min, min($max, $value));
  }

  /**
   * Formats a float as the shortest exact decimal string.
   *
   * Integer-valued floats lose their trailing ".0"; fractional values keep
   * up to four decimals with trailing zeros trimmed.
   *
   * @param float $number
   *   The number to format.
   *
   * @return string
   *   The formatted number.
   */
  private function formatNumber(float $number): string {
    if (is_finite($number) && $number === floor($number)) {
      // An (int) cast of a float at or past PHP_INT_MAX is undefined; print
      // such a value as a plain decimal instead.
      return abs($number) < (float) PHP_INT_MAX
        ? (string) (int) $number
        : sprintf('%.0f', $number);
    }

    return rtrim(rtrim(sprintf('%.4f', $number), '0'), '.');
  }

  /**
   * Normalizes a raw config value to a trimmed string, or NULL.
   *
   * @param mixed $value
   *   The raw value from config.
   *
   * @return string|null
   *   The trimmed string, or NULL for empty/unsupported types.
   */
  private function toStringValue(mixed $value): ?string {
    if (is_string($value)) {
      $value = trim($value);
      return $value === '' ? NULL : $value;
    }

    if (is_int($value) || is_float($value)) {
      return (string) $value;
    }

    return NULL;
  }

  /**
   * Logs a rejected value at debug level.
   *
   * @param string $kind
   *   A short label for the value kind (e.g. "length", "time").
   * @param string $raw
   *   The raw value that failed to parse.
   */
  private function logRejected(string $kind, string $raw): void {
    $this->logger->debug('CSS dimension rejected @kind: @value', [
      '@kind' => $kind,
      '@value' => substr($raw, 0, 50),
    ]);
  }

}
