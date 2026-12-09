<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColorsResolverInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Prints the scheme's own contrast pairs with their measured ratios.
 *
 * ONE SOURCE. The list of pairs and their minimum ratios come from
 * SchemeColorGeneratorInterface::contrastPairs(), the colors from
 * ActiveSchemeColorsResolverInterface and the ratio from
 * ColorUtilityInterface::calculateContrastRatio(). Nothing is copied or
 * re-implemented here. All three services are optional: without any of them,
 * or without server-side colors, no row is produced.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ContrastPairsBuilder implements ContrastPairsBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface|null $generator
   *   Lists the pairs, or NULL without apex_schemes.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColorsResolverInterface|null $colors
   *   Resolves the active scheme's colors, or NULL without apex_schemes.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface|null $utility
   *   Measures a ratio, or NULL without apex_color.
   */
  public function __construct(
    private readonly ?SchemeColorGeneratorInterface $generator = NULL,
    private readonly ?ActiveSchemeColorsResolverInterface $colors = NULL,
    private readonly ?ColorUtilityInterface $utility = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->generator !== NULL && $this->colors !== NULL && $this->utility !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function pairs(string $region): array {
    $cacheability = new CacheableMetadata();
    if ($this->generator === NULL || $this->colors === NULL || $this->utility === NULL) {
      return ['scheme' => NULL, 'measured' => FALSE, 'rows' => [], 'cacheability' => $cacheability];
    }
    $active = $this->colors->resolve();
    $cacheability->addCacheableDependency($active->cacheability);
    $fields = $active->colors[$region] ?? NULL;
    if ($fields === NULL) {
      return ['scheme' => $active->schemeId, 'measured' => FALSE, 'rows' => [], 'cacheability' => $cacheability];
    }
    $rows = [];
    foreach ($this->generator->contrastPairs() as $pair) {
      $text = $fields[$pair['text']] ?? '';
      $ground = $fields[$pair['ground']] ?? '';
      if (!is_string($text) || !is_string($ground) || !RegionBandResolver::isHex($text) || !RegionBandResolver::isHex($ground)) {
        // 'transparent' or an unknown value has no ratio: say nothing.
        continue;
      }
      $ratio = $this->utility->calculateContrastRatio($text, $ground);
      $rows[] = [
        'text' => $pair['text'],
        'ground' => $pair['ground'],
        'text_hex' => $text,
        'ground_hex' => $ground,
        'ratio' => self::format($ratio),
        'min' => self::format($pair['min_ratio']),
        'pass' => $ratio >= $pair['min_ratio'],
        // Both values passed the hex pattern above.
        'style' => 'color: ' . $text . '; background-color: ' . $ground,
      ];
    }
    return ['scheme' => $active->schemeId, 'measured' => TRUE, 'rows' => $rows, 'cacheability' => $cacheability];
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(): CacheableMetadata {
    return $this->colors === NULL ? new CacheableMetadata() : CacheableMetadata::createFromObject($this->colors->resolve()->cacheability);
  }

  /**
   * Formats a ratio to two decimals, rounding DOWN.
   *
   * Rounding down means a printed "4.50" is never a failing 4.496.
   *
   * @param float $ratio
   *   The ratio.
   *
   * @return string
   *   For example `4.50`.
   */
  private static function format(float $ratio): string {
    return number_format(floor($ratio * 100) / 100, 2, '.', '');
  }

}
