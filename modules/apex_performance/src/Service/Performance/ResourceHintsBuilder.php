<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

/**
 * Builds resource hint link elements for preconnect/dns-prefetch.
 *
 * Generates `<link rel="preconnect">` and `<link rel="dns-prefetch">`
 * elements for third-party origins to reduce connection latency.
 * Deduplicates origins already covered by other APEX modules (e.g. apex_font).
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ResourceHintsBuilder implements ResourceHintsBuilderInterface {

  /**
   * Origins already handled by apex_font when it is enabled.
   *
   * @var array<int, string>
   */
  private const APEX_FONT_ORIGINS = [
    'https://fonts.googleapis.com',
    'https://fonts.gstatic.com',
  ];

  /**
   * Constructs the ResourceHintsBuilder.
   *
   * @param \Drupal\apex_performance\Service\Performance\PerformanceSettingsReaderInterface $settings
   *   The performance settings reader.
   */
  public function __construct(
    private readonly PerformanceSettingsReaderInterface $settings,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildHints(): array {
    if (!$this->settings->isResourceHintsEnabled()) {
      return [];
    }

    $origins = $this->parseOrigins();
    if ($origins === []) {
      return [];
    }

    // Drop origins apex_font already handles. Unconditional: apex_font is a
    // hard dependency (apex_performance.info.yml), so it is always present.
    $origins = array_filter(
      $origins,
      static fn(string $origin): bool => !in_array($origin, self::APEX_FONT_ORIGINS, TRUE),
    );

    $hints = [];
    foreach ($origins as $origin) {
      $safeKey = preg_replace('/[^a-z0-9_]/', '_', strtolower($origin));

      // Preconnect (includes TCP + TLS handshake).
      $hints[] = [
        [
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'preconnect',
            'href' => $origin,
            'crossorigin' => 'anonymous',
          ],
        ],
        'apex_performance_preconnect_' . $safeKey,
      ];

      // DNS-prefetch as fallback for browsers without preconnect support.
      $hints[] = [
        [
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'dns-prefetch',
            'href' => $origin,
          ],
        ],
        'apex_performance_dnsprefetch_' . $safeKey,
      ];
    }

    return $hints;
  }

  /**
   * Parses user-configured origins into a clean array.
   *
   * Splits the setting value by newlines/commas, trims whitespace,
   * and removes empty entries and duplicates.
   *
   * @return array<int, string>
   *   Array of unique origin URLs.
   */
  private function parseOrigins(): array {
    $raw = $this->settings->getResourceHintOrigins();
    if ($raw === '') {
      return [];
    }

    $lines = preg_split('/[\r\n,]+/', $raw);
    if ($lines === FALSE) {
      return [];
    }

    $origins = [];
    foreach ($lines as $line) {
      $origin = $this->normalizeOrigin(trim($line));
      if ($origin !== NULL && !in_array($origin, $origins, TRUE)) {
        $origins[] = $origin;
      }
    }

    return $origins;
  }

  /**
   * Validates and normalizes a single origin for use in a hint href.
   *
   * Only an http(s) scheme with a host is accepted; the path, query, and
   * fragment are discarded so the result is a bare origin. This rejects
   * javascript:/data: values, protocol-relative URLs, and bare paths that
   * would otherwise be emitted verbatim into a <link href>.
   *
   * @param string $value
   *   The raw configured value.
   *
   * @return string|null
   *   A normalized "scheme://host[:port]" origin, or NULL if invalid.
   */
  private function normalizeOrigin(string $value): ?string {
    if ($value === '') {
      return NULL;
    }

    $parts = parse_url($value);
    if ($parts === FALSE
      || empty($parts['scheme'])
      || empty($parts['host'])
      || !in_array(strtolower($parts['scheme']), ['http', 'https'], TRUE)) {
      return NULL;
    }

    $origin = strtolower($parts['scheme']) . '://' . $parts['host'];
    if (isset($parts['port'])) {
      $origin .= ':' . $parts['port'];
    }

    return $origin;
  }

}
