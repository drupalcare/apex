<?php

declare(strict_types=1);

namespace Drupal\apex_comment\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Hook implementations for apex_comment module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexCommentHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexCommentHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface $preprocessor
   *   The comment preprocessor service.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly CommentPreprocessorInterface $preprocessor,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for comment.html.twig.
   *
   * Delegates to the CommentPreprocessor service for enhanced comment display.
   * Only applies to APEX or sub-APEX themes.
   *
   * Library is attached in Twig template for lazy loading (performance).
   * See templates/content/comment.html.twig and field--comment.html.twig.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @see \Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface
   */
  #[Hook('preprocess_comment')]
  public function preprocessComment(array &$variables): void {
    $activeTheme = $this->themeManager->getActiveTheme()->getName();

    if (!$this->themeDetection->isApexBasedTheme($activeTheme)) {
      return;
    }

    $this->preprocessor->preprocess($variables);

    // Module availability flag for lazy loading in Twig.
    $variables['apex_modules']['apex_comment'] = TRUE;
  }

  /**
   * Implements hook_preprocess_HOOK() for field--comment.html.twig.
   *
   * Passes module availability flag and comment form position setting
   * for lazy loading in field wrapper template.
   * Only applies to APEX or sub-APEX themes.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_field__comment')]
  public function preprocessFieldComment(array &$variables): void {
    $activeTheme = $this->themeManager->getActiveTheme()->getName();

    if (!$this->themeDetection->isApexBasedTheme($activeTheme)) {
      return;
    }

    $variables['apex_modules']['apex_comment'] = TRUE;

    // Whether the 'Add comment' form appears before or after the comments.
    $formPosition = $this->themeSettingsProvider
      ->getSetting('comment__form_position', $activeTheme);
    $variables['comment_form_position'] = $formPosition
      ?? ApexCommentDefaults::FORM_POSITION;

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $activeTheme . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help text, or empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_comment') {
      return '<p>' . $this->t('Comment styling and form position for the APEX theme. Configure comment form placement (before/after comments) under Appearance → Settings.') . '</p>';
    }
    return '';
  }

}
