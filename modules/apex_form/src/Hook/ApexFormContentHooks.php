<?php

declare(strict_types=1);

namespace Drupal\apex_form\Hook;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * Attaches the APEX content styles to formatted text that uses them.
 *
 * Formatted text renders as a `processed_text` element. Core's
 * ProcessedText::preRenderText() runs the format's filters and puts the
 * result in `#markup`; the #pre_render added here runs after it and attaches
 * apex_form/content-styles only when that markup carries an APEX content
 * class AND the active theme is APEX (rule 12b), so a page with no styled
 * text, or any non-APEX theme, loads nothing.
 *
 * The front-end editor gets the same style sheet another way: the library is
 * a dependency of apex_form/ckeditor5, which ApexFormHooks::libraryInfoAlter()
 * adds to core/ckeditor5 under an APEX theme.
 *
 * The #pre_render is this hook service (hook classes are registered as
 * services under their class name), so it keeps its injected dependencies;
 * TrustedCallbackInterface lets the renderer call it.
 *
 * @see \Drupal\apex_form\Editor\ApexContentStyles
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFormContentHooks implements TrustedCallbackInterface {

  /**
   * Constructs ApexFormContentHooks.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_element_info_alter().
   *
   * Appends the content-style #pre_render after core's own, so it sees the
   * filtered markup.
   *
   * @param array<string, array<string, mixed>> $info
   *   Element type defaults, keyed by element type, passed by reference.
   *
   * @param-out array<string, array<string, mixed>> $info
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(array &$info): void {
    if (!isset($info['processed_text'])) {
      return;
    }
    $info['processed_text']['#pre_render'][] = self::class . ':preRenderContentStyles';
  }

  /**
   * Attaches the content styles when the text uses one, on APEX pages.
   *
   * The decision reads the active theme, so the element varies by `theme`
   * (one of the renderer's required contexts, added here so the dependency
   * is explicit).
   *
   * @param array<string, mixed> $element
   *   The processed_text element after core's filtering.
   *
   * @return array<string, mixed>
   *   The element, with the library attached when it applies.
   */
  public function preRenderContentStyles(array $element): array {
    $markup = $element['#markup'] ?? '';
    if (!is_string($markup) && !$markup instanceof \Stringable) {
      return $element;
    }
    if (!str_contains((string) $markup, ApexContentStyles::CLASS_PREFIX)) {
      return $element;
    }

    CacheableMetadata::createFromRenderArray($element)
      ->addCacheContexts(['theme'])
      ->applyTo($element);

    if (!$this->themeDetection->isApexTheme()) {
      return $element;
    }

    $element['#attached']['library'][] = ApexContentStyles::LIBRARY;
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRenderContentStyles'];
  }

}
