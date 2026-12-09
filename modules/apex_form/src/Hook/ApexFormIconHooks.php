<?php

declare(strict_types=1);

namespace Drupal\apex_form\Hook;

use Drupal\apex_form\Service\Editor\WysiwygIconDiscoveryInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for the editor's Icon button.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFormIconHooks {

  /**
   * The Icon button's toolbar item (apex_form.ckeditor5.yml).
   */
  public const TOOLBAR_ITEM = 'apexIcon';

  /**
   * Constructs ApexFormIconHooks.
   *
   * @param \Drupal\apex_form\Service\Editor\WysiwygIconDiscoveryInterface $iconDiscovery
   *   The icons the theme folders hold.
   */
  public function __construct(
    private readonly WysiwygIconDiscoveryInterface $iconDiscovery,
  ) {}

  /**
   * Implements hook_editor_js_settings_alter().
   *
   * With no icons in the editor theme's folders, the Icon button would open
   * an empty picker, so it is taken out of every CKEditor 5 toolbar. The
   * plugin itself stays: without it the editor drops every stored
   * `<apex-icon>` on load and save. Runs after core built the settings
   * (EditorManager::getAttachments()).
   *
   * @param array<string, mixed> $settings
   *   The drupalSettings for every editor on the page, passed by reference.
   *
   * @param-out array<string, mixed> $settings
   */
  #[Hook('editor_js_settings_alter')]
  public function editorJsSettingsAlter(array &$settings): void {
    if (!isset($settings['editor']['formats']) || !is_array($settings['editor']['formats'])) {
      return;
    }
    $empty = NULL;
    foreach ($settings['editor']['formats'] as $formatId => $format) {
      if (!is_array($format) || ($format['editor'] ?? NULL) !== 'ckeditor5') {
        continue;
      }
      $items = $format['editorSettings']['toolbar']['items'] ?? NULL;
      if (!is_array($items) || !in_array(self::TOOLBAR_ITEM, $items, TRUE)) {
        continue;
      }
      // Read once, only when some toolbar has the button.
      $empty ??= $this->iconDiscovery->getIcons($this->iconDiscovery->getEditorTheme()) === [];
      if ($empty) {
        $settings['editor']['formats'][$formatId]['editorSettings']['toolbar']['items'] = array_values(array_filter(
          $items,
          static fn (mixed $item): bool => $item !== self::TOOLBAR_ITEM,
        ));
      }
    }
  }

}
