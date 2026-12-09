<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper;

use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;

/**
 * Answers which APEX sub-themes are in use, by composition on apex.
 *
 * The active hierarchy and the APEX check come from apex.theme_detection
 * (request and persistent cache per active theme), so this class does no
 * hierarchy walk of its own. ThemeDetectionService stays final and untouched.
 *
 * The order of inUse() is taken from each theme's own base theme count, not
 * from the position in getThemeHierarchy(), so it does not depend on that
 * list's order.
 */
final class SubthemeDetection implements SubthemeDetectionInterface {

  /**
   * The APEX base theme, never counted as a served sub-theme.
   */
  private const APEX_THEME = 'apex_theme';

  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isInUse(string $theme): bool {
    return $theme !== ''
      && in_array($theme, $this->themeDetection->getThemeHierarchy(), TRUE)
      && $this->themeDetection->isApexTheme();
  }

  /**
   * {@inheritdoc}
   */
  public function inUse(): array {
    if (!$this->themeDetection->isApexTheme()) {
      return [];
    }
    $depths = [];
    foreach ($this->themeDetection->getThemeHierarchy() as $theme) {
      $extension = $this->theme($theme);
      $depths[$theme] = $extension === NULL ? 0 : count($extension->base_themes ?? []);
    }
    asort($depths, SORT_NUMERIC);
    return array_keys($depths);
  }

  /**
   * {@inheritdoc}
   */
  public function isServedSubthemeInUse(): bool {
    foreach ($this->inUse() as $theme) {
      if ($theme === self::APEX_THEME) {
        continue;
      }
      $dependencies = $this->theme($theme)?->info['dependencies'] ?? [];
      if (is_array($dependencies) && in_array(self::DEPENDENCY, $dependencies, TRUE)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Loads a theme's extension object, or NULL when it is not installed.
   */
  private function theme(string $name): ?Extension {
    try {
      return $this->themeHandler->getTheme($name);
    }
    catch (UnknownExtensionException) {
      return NULL;
    }
  }

}
