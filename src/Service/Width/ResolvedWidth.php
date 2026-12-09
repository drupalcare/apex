<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Width;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Cache\CacheableDependencyTrait;

/**
 * The one site width in force for the page being rendered.
 *
 * The answer to the node > type > global cascade, not a fourth place to store
 * a width: it carries the authored number and unit plus what a consumer would
 * otherwise re-derive. toPx() gives the rem conversion one implementation,
 * through FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
 *
 * It is cacheable because the answer varies per node and content type once
 * apex_width decorates the provider; a consumer emitting width-dependent CSS
 * calls addCacheableDependency() on this object.
 *
 * Immutable: build a new one rather than mutating.
 *
 * @api This class is part of the APEX public API.
 *
 * @see \Drupal\apex\Service\Width\ResolvedWidthProviderInterface
 * @see docs/planning/RESOLVED-SITE-WIDTH-CONTRACT.md
 *
 * @package Drupal\apex\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ResolvedWidth implements CacheableDependencyInterface {

  use CacheableDependencyTrait;

  /**
   * The pixel unit.
   */
  public const UNIT_PX = 'px';

  /**
   * The rem unit.
   */
  public const UNIT_REM = 'rem';

  /**
   * The units a site width may be authored in.
   *
   * @var array<int, string>
   */
  public const UNITS = [self::UNIT_PX, self::UNIT_REM];

  /**
   * The width came from the global theme setting.
   */
  public const SOURCE_GLOBAL = 'global';

  /**
   * The width came from a per-content-type override.
   */
  public const SOURCE_TYPE = 'type';

  /**
   * The width came from a per-node override.
   */
  public const SOURCE_NODE = 'node';

  /**
   * Every level of the cascade, weakest first.
   *
   * @var array<int, string>
   */
  public const SOURCES = [
    self::SOURCE_GLOBAL,
    self::SOURCE_TYPE,
    self::SOURCE_NODE,
  ];

  /**
   * The width used when no site width has been configured at all.
   *
   * Matches what the theme ships (apex_theme.settings.yml) and what
   * apex_width's ApexWidthDefaults::GLOBAL_VALUE declares, so uninstalling
   * apex_width does not move the site width. The parent owns the resolved
   * width, so the fallback belongs here; a drift test locks the sub-module's
   * default to it.
   */
  public const DEFAULT_VALUE = 1400.0;

  /**
   * The unit used when no site width has been configured at all.
   */
  public const DEFAULT_UNIT = self::UNIT_PX;

  /**
   * The CSS length meaning "do not cap the page".
   *
   * A stored width of 0 means full fluid, which in CSS is `none`, not `0px`.
   */
  public const UNCAPPED_CSS = 'none';

  /**
   * Constructs a ResolvedWidth.
   *
   * Strict on purpose: the provider is the trust boundary that normalizes
   * config, so anything reaching this constructor is already valid. Use
   * self::fromSetting() to build one from raw stored values.
   *
   * @param float $value
   *   The authored width. 0 means "no cap" (full fluid).
   * @param string $unit
   *   One of self::UNITS.
   * @param string $source
   *   Which level of the cascade won; one of self::SOURCES.
   * @param \Drupal\Core\Cache\CacheableDependencyInterface|null $cacheability
   *   Cacheability of the data this width was resolved from, or NULL for a
   *   width that varies with nothing (permanent, no tags).
   *
   * @throws \InvalidArgumentException
   *   If the value is negative, or the unit or source is unknown.
   */
  public function __construct(
    public readonly float $value,
    public readonly string $unit = self::DEFAULT_UNIT,
    public readonly string $source = self::SOURCE_GLOBAL,
    ?CacheableDependencyInterface $cacheability = NULL,
  ) {
    if ($value < 0) {
      throw new \InvalidArgumentException(
        sprintf('A resolved width cannot be negative, got %s.', $value),
      );
    }
    if (!in_array($unit, self::UNITS, TRUE)) {
      throw new \InvalidArgumentException(
        sprintf('Unknown width unit "%s".', $unit),
      );
    }
    if (!in_array($source, self::SOURCES, TRUE)) {
      throw new \InvalidArgumentException(
        sprintf('Unknown width source "%s".', $source),
      );
    }

    if ($cacheability !== NULL) {
      $this->setCacheability($cacheability);
    }
  }

  /**
   * Builds a resolved width from raw stored values.
   *
   * The one place config/entity values are normalized, so the parent default
   * provider and the apex_width decorator cannot disagree about what a blank,
   * negative, or nonsense stored value means.
   *
   * @param mixed $value
   *   The stored value; non-numeric falls back to self::DEFAULT_VALUE, and a
   *   negative number clamps to 0 ("no cap") since negatives are meaningless.
   * @param mixed $unit
   *   The stored unit; anything outside self::UNITS falls back to
   *   self::DEFAULT_UNIT.
   * @param string $source
   *   Which level of the cascade won; one of self::SOURCES.
   * @param \Drupal\Core\Cache\CacheableDependencyInterface|null $cacheability
   *   Cacheability of the data the values came from.
   *
   * @return self
   *   The normalized resolved width.
   */
  public static function fromSetting(
    mixed $value,
    mixed $unit,
    string $source = self::SOURCE_GLOBAL,
    ?CacheableDependencyInterface $cacheability = NULL,
  ): self {
    $number = is_numeric($value) ? (float) $value : self::DEFAULT_VALUE;

    return new self(
      max(0.0, $number),
      is_string($unit) && in_array($unit, self::UNITS, TRUE)
        ? $unit
        : self::DEFAULT_UNIT,
      $source,
      $cacheability,
    );
  }

  /**
   * Whether the page is uncapped (full fluid).
   *
   * @return bool
   *   TRUE when no maximum width applies.
   */
  public function isUncapped(): bool {
    return abs($this->value) < 1.0E-9;
  }

  /**
   * The width in pixels.
   *
   * Converts through FluidScaleCalculatorInterface::ROOT_FONT_SIZE.
   *
   * @return float
   *   The width in px, or 0.0 when uncapped. A consumer that needs a concrete
   *   number for an uncapped page (an HTML `sizes` attribute, a fluid scale
   *   ceiling) substitutes its own ceiling after checking isUncapped().
   */
  public function toPx(): float {
    return $this->unit === self::UNIT_REM
      ? $this->value * FluidScaleCalculatorInterface::ROOT_FONT_SIZE
      : $this->value;
  }

  /**
   * The width as a CSS length.
   *
   * @return string
   *   For example '1400px' or '87.5rem', and self::UNCAPPED_CSS ('none') when
   *   uncapped — which is what max-width and --apex-site-width both want.
   */
  public function toCssLength(): string {
    if ($this->isUncapped()) {
      return self::UNCAPPED_CSS;
    }

    return $this->formatNumber($this->value) . $this->unit;
  }

  /**
   * Whether another resolved width says the same thing.
   *
   * Compares the width only — not cacheability, which legitimately differs
   * between an implementation that reads one config object and one that also
   * reads entities. This is what the parent-vs-decorator drift test asserts.
   *
   * @param self $other
   *   The width to compare against.
   *
   * @return bool
   *   TRUE when value, unit, and source all match.
   */
  public function equals(self $other): bool {
    return abs($this->value - $other->value) < 1.0E-9
      && $this->unit === $other->unit
      && $this->source === $other->source;
  }

  /**
   * Formats a float for CSS without a thousands separator or trailing zeros.
   *
   * @param float $value
   *   The number to format.
   *
   * @return string
   *   For example '1400', '87.5', '0.5'.
   */
  private function formatNumber(float $value): string {
    // The empty thousands separator matters: number_format() would otherwise
    // turn a 1400px site width into "1,400px".
    return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
  }

}
