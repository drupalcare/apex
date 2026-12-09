<?php

declare(strict_types=1);

namespace Drupal\apex_performance\Service\Performance;

use Drupal\Component\Serialization\Json;

/**
 * Builds Speculation Rules API JSON for prefetch/prerender.
 *
 * Generates a JSON payload for `<script type="speculationrules">` that
 * instructs the browser to prefetch or prerender same-origin navigations.
 * Unsupported browsers silently ignore the unknown script type.
 *
 * @package Drupal\apex_performance\Service\Performance
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @see https://developer.chrome.com/docs/web-platform/prerender-pages
  */
final class SpeculationRulesBuilder implements SpeculationRulesBuilderInterface {

  /**
   * URL patterns always excluded from speculation (admin, logout, Ajax).
   *
   * @var array<int, string>
   */
  private const DEFAULT_EXCLUDES = [
    '/admin/*',
    '/user/logout',
    '/batch*',
    '/ajax/*',
    '/system/*',
    '/editor/*',
    '/contextual/*',
    '/media/*/edit',
    '/node/*/edit',
    '/node/add/*',
  ];

  /**
   * Constructs the SpeculationRulesBuilder.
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
  public function build(): ?string {
    if (!$this->settings->isSpeculationRulesEnabled()) {
      return NULL;
    }

    $mode = $this->settings->getSpeculationMode();
    $eagerness = $this->settings->getSpeculationEagerness();
    $excludePatterns = $this->buildExcludePatterns();

    $rule = [
      'source' => 'document',
      'where' => [
        'and' => [
          ['href_matches' => '/*'],
          ['not' => ['href_matches' => $excludePatterns]],
        ],
      ],
      'eagerness' => $eagerness,
    ];

    $rules = [$mode => [$rule]];

    // This JSON is emitted verbatim inside a
    // <script type="speculationrules"> element, so it is an HTML sink.
    // Core Json::encode() sets JSON_HEX_TAG|HEX_AMP|HEX_APOS|HEX_QUOT, so a
    // user-supplied exclude pattern containing "<" or ">" is escaped to the
    // "<" / ">" JSON escapes and cannot break out of the element.
    // Forward slashes in URL patterns are escaped to "\/", which the
    // browser's JSON parser decodes back to "/" — still a valid match.
    return Json::encode($rules);
  }

  /**
   * Builds the combined exclude patterns array.
   *
   * Merges default excludes with user-configured exclude patterns.
   *
   * @return array<int, string>
   *   Array of URL patterns to exclude from speculation.
   */
  private function buildExcludePatterns(): array {
    $patterns = self::DEFAULT_EXCLUDES;

    $userPatterns = $this->settings->getSpeculationExcludePatterns();
    if ($userPatterns !== '') {
      $lines = preg_split('/[\r\n]+/', $userPatterns);
      if ($lines !== FALSE) {
        foreach ($lines as $line) {
          $trimmed = trim($line);
          if ($trimmed !== '') {
            $patterns[] = $trimmed;
          }
        }
      }
    }

    return $patterns;
  }

}
