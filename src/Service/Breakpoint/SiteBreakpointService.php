<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Breakpoint;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Provides main region collapse breakpoint service.
 *
 * Retrieves the main region collapse breakpoint (320-1400 px integer) from
 * theme settings and provides utility methods for generating CSS media queries.
 *
 * @package Drupal\apex\Service\Breakpoint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SiteBreakpointService implements SiteBreakpointServiceInterface {

  /**
   * Offset for max-width to avoid overlap with min-width (0.02px in rem).
   *
   * Avoids a gap or overlap between min-width and max-width queries.
   */
  private const MAX_WIDTH_OFFSET = 0.00125;

  /**
   * Constructs a SiteBreakpointService.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getBreakpointKey(): string {
    $value = $this->getThemeSetting('layout__main_collapse_breakpoint');
    if ($value !== NULL && $value !== '') {
      $px = max(self::MIN_BREAKPOINT, min(self::MAX_BREAKPOINT, (int) $value));
      return (string) $px;
    }

    return self::DEFAULT_BREAKPOINT;
  }

  /**
   * {@inheritdoc}
   */
  public function getBreakpointPx(): int {
    return (int) $this->getBreakpointKey();
  }

  /**
   * {@inheritdoc}
   */
  public function getBreakpointRem(): float {
    return $this->getBreakpointPx() / self::BASE_FONT_SIZE;
  }

  /**
   * {@inheritdoc}
   */
  public function getMinWidthRem(): string {
    $rem = $this->getBreakpointRem();
    return $this->formatRem($rem);
  }

  /**
   * {@inheritdoc}
   */
  public function getMaxWidthRem(): string {
    $rem = $this->getBreakpointRem() - self::MAX_WIDTH_OFFSET;
    return $this->formatRem($rem);
  }

  /**
   * {@inheritdoc}
   */
  public function wrapInMinWidthQuery(string $css): string {
    $minWidth = $this->getMinWidthRem();
    return '@media(min-width:' . $minWidth . '){' . $css . '}';
  }

  /**
   * {@inheritdoc}
   */
  public function wrapInMaxWidthQuery(string $css): string {
    $maxWidth = $this->getMaxWidthRem();
    return '@media(max-width:' . $maxWidth . '){' . $css . '}';
  }

  /**
   * Formats a float as rem string.
   *
   * @param float $value
   *   The rem value.
   *
   * @return string
   *   Formatted rem string (e.g., '62rem' or '61.99875rem').
   */
  private function formatRem(float $value): string {
    // Format with up to 5 decimal places, removing trailing zeros.
    $formatted = rtrim(rtrim(number_format($value, 5), '0'), '.');
    return $formatted . 'rem';
  }

  /**
   * Gets a theme setting value from the default theme.
   *
   * @param string $name
   *   The setting name.
   *
   * @return mixed
   *   The setting value or NULL if not set.
   */
  private function getThemeSetting(string $name): mixed {
    $defaultTheme = $this->configFactory->get('system.theme')->get('default');
    if ($defaultTheme) {
      $themeSettings = $this->configFactory->get($defaultTheme . '.settings');
      return $themeSettings->get($name);
    }
    return NULL;
  }

}
