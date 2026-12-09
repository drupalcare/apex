<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\Component\Utility\Color;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColorsResolverInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Picks the regions the library page offers and reads their wrapper classes.
 *
 * ONE SOURCE. The wrapper classes are never written here: they come from
 * RegionsProviderInterface::getRegionWrapperClasses(), so a band always wears
 * what the theme's own region CSS selects.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBandResolver implements RegionBandResolverInterface {

  /**
   * The regions offered, in order. Missing ones are skipped silently.
   */
  public const REGIONS = ['content', 'highlight', 'hero', 'footer_container', 'copyright', 'nav_footer'];

  /**
   * The prefix of the one bottom region added after REGIONS.
   */
  public const BOTTOM_PREFIX = 'bottom_';

  /**
   * Whether a color value has a contrast ratio: #rgb or #rrggbb.
   *
   * @param string $value
   *   The color value, such as '#1a2b3c' or 'transparent'.
   *
   * @return bool
   *   TRUE for a # hex color, which core's Color validates.
   */
  public static function isHex(string $value): bool {
    return str_starts_with($value, '#') && Color::validateHex($value);
  }

  /**
   * The resolved regions, built on first use.
   *
   * @var array<string, array{label: string, wrapper: array{region: list<string>, inner: string|null}}>|null
   */
  private ?array $resolved = NULL;

  /**
   * Constructs the resolver.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regions
   *   Owns the region list, labels and wrapper classes.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ActiveSchemeColorsResolverInterface|null $schemeColors
   *   The active scheme's region colors, or NULL without apex_schemes.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface|null $utility
   *   Measures contrast, or NULL without apex_color.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regions,
    private readonly ?ActiveSchemeColorsResolverInterface $schemeColors = NULL,
    private readonly ?ColorUtilityInterface $utility = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function offered(): array {
    $labels = [];
    foreach ($this->resolve() as $id => $region) {
      $labels[$id] = $region['label'];
    }
    return $labels;
  }

  /**
   * {@inheritdoc}
   */
  public function wrapper(string $region): ?array {
    return $this->resolve()[$region]['wrapper'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   *
   * The rule: a region is `light` when its background has at least as much
   * contrast against #000000 as against #ffffff (black text would read at
   * least as well as white), otherwise `dark`. The ratio is the one apex_color
   * measures.
   */
  public function tone(string $region): ?string {
    $background = $this->schemeColors?->resolve()->colors[$region]['background'] ?? NULL;
    if ($this->utility === NULL || !is_string($background) || !self::isHex($background)) {
      return NULL;
    }
    return $this->utility->calculateContrastRatio($background, '#000000') >= $this->utility->calculateContrastRatio($background, '#ffffff') ? 'light' : 'dark';
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(): CacheableMetadata {
    return $this->schemeColors === NULL ? new CacheableMetadata() : CacheableMetadata::createFromObject($this->schemeColors->resolve()->cacheability);
  }

  /**
   * Builds the offered regions once.
   *
   * @return array<string, array{label: string, wrapper: array{region: list<string>, inner: string|null}}>
   *   Label and wrapper classes keyed by region.
   */
  private function resolve(): array {
    if ($this->resolved !== NULL) {
      return $this->resolved;
    }
    $known = array_keys($this->regions->getRegions());
    $wanted = self::REGIONS;
    foreach ($known as $id) {
      if (str_starts_with((string) $id, self::BOTTOM_PREFIX)) {
        $wanted[] = (string) $id;
        break;
      }
    }
    $this->resolved = [];
    foreach ($wanted as $id) {
      if (!in_array($id, $known, TRUE)) {
        continue;
      }
      try {
        $wrapper = $this->regions->getRegionWrapperClasses($id);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
      $this->resolved[$id] = [
        'label' => $this->regions->getRegionLabel($id),
        'wrapper' => $wrapper,
      ];
    }
    return $this->resolved;
  }

}
