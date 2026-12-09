<?php

declare(strict_types=1);

namespace Drupal\apex_copyright\Hook;

use Drupal\apex_copyright\CopyrightDefaults;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Hook implementations for apex_copyright module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexCopyrightHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexCopyrightHooks.
   *
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   */
  public function __construct(
    private readonly ThemeManagerInterface $themeManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
  ) {}

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   An associative array of theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    // The block is the apex_copyright:block SDC (see CopyrightBlock::build()),
    // so no theme hook is needed.
    return [];
  }

  /**
   * Implements hook_page_attachments().
   *
   * Injects collapse CSS for the two-column and inline layouts. The
   * breakpoint is an admin-configured px integer, which cannot be a custom
   * property inside @media, so it is injected as a <style> tag.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $themeName = $this->themeManager->getActiveTheme()->getName();

    // Load all placed copyright blocks for the active theme.
    $blocks = $this->entityTypeManager->getStorage('block')->loadByProperties([
      'plugin' => 'apex_copyright_block',
      'theme' => $themeName,
      'status' => TRUE,
    ]);

    if (empty($blocks)) {
      return;
    }

    $css = '';
    foreach ($blocks as $block) {
      $settings = $block->get('settings');
      $layout = $settings['copyright__layout'] ?? 'inline';

      if (!in_array($layout, ['two-column', 'inline'], TRUE)) {
        continue;
      }

      $breakpoint = (int) ($settings['copyright__collapse_breakpoint']
        ?? CopyrightDefaults::DEFAULT_BREAKPOINT);
      if ($breakpoint < CopyrightDefaults::MIN_BREAKPOINT
        || $breakpoint > CopyrightDefaults::MAX_BREAKPOINT) {
        $breakpoint = CopyrightDefaults::DEFAULT_BREAKPOINT;
      }

      // Collapse rules mirror the stacked layout.
      $css .= '@media (max-width: ' . $breakpoint . 'px) {'
        // Two-column: unstack primary left/right into column.
        . '.apex-copyright-block--two-column .apex-copyright-block__primary{'
        . 'flex-direction:column;flex-wrap:wrap;align-items:inherit'
        . '}'
        . '.apex-copyright-block--two-column .apex-copyright-block__primary-left,'
        . '.apex-copyright-block--two-column .apex-copyright-block__primary-right{'
        . 'flex:1 1 auto;flex-direction:column;align-items:inherit;inline-size:100%'
        . '}'
        // Both layouts: replicate stacked .apex-copyright-block__content.
        . '.apex-copyright-block--two-column .apex-copyright-block__content,'
        . '.apex-copyright-block--inline .apex-copyright-block__content{'
        . 'flex-direction:column;align-items:inherit;gap:var(--apex-space-xs);inline-size:100%'
        . '}'
        // Replicate stacked .apex-copyright-block__primary (inline only;
        // two-column primary handled above).
        . '.apex-copyright-block--inline .apex-copyright-block__primary{'
        . 'flex-direction:column;align-items:inherit'
        . '}'
        // Replicate stacked .apex-copyright-block__links-list.
        . '.apex-copyright-block--two-column .apex-copyright-block__links-list,'
        . '.apex-copyright-block--inline .apex-copyright-block__links-list{'
        . 'flex-direction:column;gap:var(--apex-space-3xs);align-items:inherit'
        . '}'
        // Reset separator margin in collapsed stacked state.
        . '.apex-copyright-block--two-column .apex-copyright-block__separator,'
        . '.apex-copyright-block--inline .apex-copyright-block__separator{'
        . 'margin-inline:0'
        . '}'
        // Alignment overrides (same as stacked center/right).
        . '.apex-copyright-block--align-center.apex-copyright-block--two-column .apex-copyright-block__content,'
        . '.apex-copyright-block--align-center.apex-copyright-block--inline .apex-copyright-block__content{'
        . 'align-items:center;inline-size:100%'
        . '}'
        . '.apex-copyright-block--align-center.apex-copyright-block--two-column .apex-copyright-block__links-list,'
        . '.apex-copyright-block--align-center.apex-copyright-block--inline .apex-copyright-block__links-list{'
        . 'align-items:center'
        . '}'
        . '.apex-copyright-block--align-right.apex-copyright-block--two-column .apex-copyright-block__content,'
        . '.apex-copyright-block--align-right.apex-copyright-block--inline .apex-copyright-block__content{'
        . 'align-items:flex-end;inline-size:100%'
        . '}'
        . '.apex-copyright-block--align-right.apex-copyright-block--two-column .apex-copyright-block__links-list,'
        . '.apex-copyright-block--align-right.apex-copyright-block--inline .apex-copyright-block__links-list{'
        . 'align-items:flex-end'
        . '}'
        . '}';

      // Only one copyright block expected; stop after first match.
      break;
    }

    if ($css === '') {
      return;
    }

    $this->inlineCssInjector->inject($attachments, $css, 'apex_copyright', 'collapse', 'components');

    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:block.block.' . $block->id()]);
    $cacheMetadata->addCacheContexts(['theme']);
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);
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
    if ($route_name === 'help.page.apex_copyright') {
      return '<p>' . $this->t('Provides a configurable Copyright block for the APEX theme. Place the block in the Copyright region. Configure layout, legal links, and Schema.org in the block settings.') . '</p>';
    }
    return '';
  }

}
