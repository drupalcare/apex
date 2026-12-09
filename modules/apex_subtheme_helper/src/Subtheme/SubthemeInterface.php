<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

/**
 * The PHP one APEX sub-theme would have held in its .theme file.
 *
 * One class per sub-theme that has code, registered as the service
 * apex_subtheme_helper.subtheme.<THEME> and tagged
 * apex_subtheme_helper.subtheme. It runs only while THEME is in use
 * (SubthemeHandlers asks SubthemeDetection first).
 */
interface SubthemeInterface {

  /**
   * Runs as the theme's hook_preprocess_HOOK() for page templates.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array.
   */
  public function preprocessPage(array &$variables): void;

}
