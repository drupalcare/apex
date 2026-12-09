<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\apex_subtheme_helper\Subtheme\SubthemeHandlersInterface;

/**
 * Runs each in-use APEX sub-theme's page preprocess where its .theme ran.
 *
 * Core registers a module's preprocess as the string
 * apex_subtheme_helper_preprocess_page in the module position, before the
 * themes' preprocess, and calls it through the invoke map by name. The
 * registry alter moves that string to the end of every entry, so it runs
 * after apex_theme's own preprocess, where a sub-theme's preprocess ran.
 */
final class SubthemePreprocessHooks {

  /**
   * The registry string core gives this module's page preprocess.
   */
  public const PREPROCESS_PAGE = 'apex_subtheme_helper_preprocess_page';

  /**
   * The registry key that holds the preprocess invoke map, not an entry.
   */
  private const PREPROCESS_INVOKES = 'preprocess invokes';

  public function __construct(
    private readonly SubthemeHandlersInterface $handlers,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for page templates.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    foreach ($this->handlers->forActiveTheme() as $handler) {
      $handler->preprocessPage($variables);
    }
  }

  /**
   * Implements hook_theme_registry_alter().
   *
   * Moves this module's page preprocess to the end of each entry's
   * preprocess functions wherever it appears: page, its suggestions, and
   * every entry whose base hook is page.
   *
   * @param array<string, mixed> $theme_registry
   *   The theme registry, altered in place.
   */
  #[Hook('theme_registry_alter', order: Order::Last)]
  public function themeRegistryAlter(array &$theme_registry): void {
    foreach ($theme_registry as $name => &$info) {
      if ($name === self::PREPROCESS_INVOKES || !is_array($info)) {
        continue;
      }
      $functions = $info['preprocess functions'] ?? NULL;
      if (!is_array($functions) || !in_array(self::PREPROCESS_PAGE, $functions, TRUE)) {
        continue;
      }
      $functions = array_values(array_filter(
        $functions,
        static fn(mixed $function): bool => $function !== self::PREPROCESS_PAGE,
      ));
      $functions[] = self::PREPROCESS_PAGE;
      $info['preprocess functions'] = $functions;
    }
    unset($info);
  }

}
