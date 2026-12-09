<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Code moved from apex_studio.theme.
 *
 * Owner rule 2026-11-03: no APEX theme carries a .theme file.
 */
final class ApexStudio implements SubthemeInterface {

  /**
   * The theme this class serves; equals its service id suffix.
   */
  public const THEME = 'apex_studio';

  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Passes variables only; it attaches no libraries.
   */
  public function preprocessPage(array &$variables): void {
    // `content_below` is the owner's, filled from the suite; no band injected.
    $this->suiteAvailability($variables);
  }

  /**
   * Flags the suite modules this vertical ships styling for.
   *
   * Sets `paragraphs_bundles_active` so `page.html.twig` can attach
   * `apex_studio/paragraphs-bundles` only on a site that has the module. The
   * attach itself is in Twig.
   *
   * The gate is the module, not the page's content: page preprocess cannot
   * see whether a paragraph rendered. The parent's `apex_modules` map cannot
   * answer this because `paragraphs_bundles` implements no APEX feature
   * provider.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array.
   */
  private function suiteAvailability(array &$variables): void {
    $variables['paragraphs_bundles_active'] = $this->moduleHandler
      ->moduleExists('paragraphs_bundles');
  }

}
