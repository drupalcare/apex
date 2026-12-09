<?php

declare(strict_types=1);

namespace Drupal\apex_menu_icon;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Service for managing menu item icons.
 *
 * Also the parent module's MenuIconProviderInterface implementation: every
 * icon `apex_menu` renders is built by ::buildIcon() here, so the per-menu
 * opt-in and the SVG sanitizer are on the only path there is. Nothing else
 * may derive an icon payload from `link.options`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class MenuIconManager implements MenuIconManagerInterface {

  use StringTranslationTrait;

  /**
   * Available icon size options (value => label).
   *
   * @var array<int, string>
   */
  private const ICON_SIZE_OPTIONS = [
    12 => '12px',
    14 => '14px',
    16 => '16px',
    18 => '18px',
    20 => '20px',
    24 => '24px',
    28 => '28px',
    32 => '32px',
    48 => '48px',
    64 => '64px',
  ];

  /**
   * Constructs a MenuIconManager object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The SVG sanitizer service.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The suite's canonical CSS color guard.
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getIconData(MenuLinkContentInterface $menuLink): ?array {
    // Direct property access on the link field; the entity is the only thing
    // this adds over ::buildIcon(), which owns every rule.
    $linkOptions = $menuLink->link->options ?? [];

    return $this->buildIcon(
      is_array($linkOptions) ? $linkOptions : [],
      $menuLink->getMenuName(),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildIcon(array $linkOptions, string $menuName): ?array {
    // The per-menu opt-in; un-ticking hides icons without deleting the payload.
    if (!in_array($menuName, $this->enabledMenus(), TRUE)) {
      return NULL;
    }

    $iconData = $linkOptions['apex_icon'] ?? [];
    if (!is_array($iconData)) {
      return NULL;
    }

    $svg = $iconData['svg'] ?? '';
    if (!is_string($svg) || $svg === '') {
      return NULL;
    }

    // Nothing surviving the allowlist means no icon, not an empty span.
    $svg = $this->sanitizeSvg($svg);
    if ($svg === '') {
      return NULL;
    }

    // Allowlisted: item.twig renders only 'before' / 'replace' / 'after'
    // (item.twig:119, :130, :144), so any other value would render no icon
    // while the item still gets `--has-icon`. Falls back to the default
    // because only the placement, not the icon, is invalid.
    $position = $this->resolvePosition($iconData['position'] ?? NULL);

    $height = $this->clampDimension($iconData['height'] ?? $iconData['size'] ?? NULL);
    $width = $this->clampDimension($iconData['width'] ?? $iconData['size'] ?? NULL);

    // Sanitized here too: writers of link.options that bypass the form (import,
    // migration, JSON:API) feed an inline custom property on render.
    $color = $this->sanitizeColor((string) ($iconData['color'] ?? ''));

    return [
      'svg' => $svg,
      'position' => (string) $position,
      'height' => $height,
      'width' => $width,
      'color' => $color,
    ];
  }

  /**
   * Returns the machine names of menus opted in to icons.
   *
   * Reads through `array_values()` because the forms writing this key differ
   * on list versus map; both store the menu name as the value.
   *
   * @return list<string>
   *   Menu machine names from apex_menu_icon.settings:enabled_menus.
   */
  private function enabledMenus(): array {
    $enabled = $this->configFactory
      ->get('apex_menu_icon.settings')
      ->get('enabled_menus');

    return is_array($enabled) ? array_values($enabled) : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return ['config:apex_menu_icon.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return Cache::PERMANENT;
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailablePositions(): array {
    // Keyed by ICON_POSITIONS so the vocabulary has one owner.
    $labels = [
      'before' => $this->t('Before text'),
      'after' => $this->t('After text'),
      'replace' => $this->t('Replace text (icon only)'),
    ];

    $options = [];
    foreach (self::ICON_POSITIONS as $position) {
      // The `??` is unreachable while the lists agree; it makes a key added
      // to ICON_POSITIONS without a label render as the raw key, not blank.
      // @phpstan-ignore nullCoalesce.offset
      $options[$position] = $labels[$position] ?? $position;
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableSizes(): array {
    return self::ICON_SIZE_OPTIONS;
  }

  /**
   * {@inheritdoc}
   */
  public function sanitizeSvg(string $svg): string {
    // The parent module's allowlist-based sanitizer, not a regex denylist.
    return $this->svgSanitizer->sanitize($svg);
  }

  /**
   * {@inheritdoc}
   */
  public function sanitizeColor(string $color): string {
    if ($color === '') {
      return '';
    }

    if (!str_starts_with($color, '#')) {
      $color = '#' . $color;
    }

    return $this->cssColorSanitizer->sanitize($color) ?? '';
  }

  /**
   * Clamps a stored icon dimension to the form's bounds.
   *
   * @param mixed $value
   *   The stored height or width.
   *
   * @return int
   *   The value within MIN/MAX_ICON_DIMENSION, or the default size when it is
   *   not numeric.
   */
  private function clampDimension(mixed $value): int {
    if (!is_numeric($value)) {
      return self::DEFAULT_ICON_SIZE;
    }

    return max(self::MIN_ICON_DIMENSION, min(self::MAX_ICON_DIMENSION, (int) $value));
  }

  /**
   * Clamps a stored position to one item.twig can actually render.
   *
   * @param mixed $position
   *   The stored value, from any writer.
   *
   * @return string
   *   One of the keys ::getAvailablePositions() offers. Anything else becomes
   *   the default, so the icon still renders somewhere rather than vanishing.
   */
  private function resolvePosition(mixed $position): string {
    if (!is_string($position)) {
      return self::DEFAULT_ICON_POSITION;
    }

    // Checked against the constant, not ::getAvailablePositions(), which
    // builds translated labels and so needs the container.
    return in_array($position, self::ICON_POSITIONS, TRUE)
      ? $position
      : self::DEFAULT_ICON_POSITION;
  }

}
