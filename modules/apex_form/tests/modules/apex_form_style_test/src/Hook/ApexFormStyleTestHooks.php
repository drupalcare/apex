<?php

declare(strict_types=1);

namespace Drupal\apex_form_style_test\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\editor\EditorInterface;

/**
 * Test-only failures, each behind its own state flag.
 *
 * - Editor presave throws: presave runs before the write, so the editor
 *   config stays as it was and ApexStyleInstaller's rollback of the filter
 *   format can be measured.
 * - The icon toolbar logo URL points at a missing file, so the editor's
 *   failed-fetch path can be measured.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFormStyleTestHooks {

  /**
   * The state key that turns the failure on.
   */
  public const FAIL_KEY = 'apex_form_style_test.fail_editor_save';

  /**
   * The state key that breaks the icon toolbar logo URL.
   */
  public const BREAK_LOGO_KEY = 'apex_form_style_test.break_logo_url';

  /**
   * Constructs ApexFormStyleTestHooks.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    private readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for editor entities.
   *
   * @param \Drupal\editor\EditorInterface $editor
   *   The editor being saved.
   */
  #[Hook('editor_presave')]
  public function editorPresave(EditorInterface $editor): void {
    if ($this->state->get(self::FAIL_KEY, FALSE)) {
      throw new \RuntimeException('Editor save refused by apex_form_style_test.');
    }
  }

  /**
   * Implements hook_editor_js_settings_alter().
   *
   * @param array<string, mixed> $settings
   *   The editor settings.
   */
  #[Hook('editor_js_settings_alter')]
  public function editorJsSettingsAlter(array &$settings): void {
    if (!$this->state->get(self::BREAK_LOGO_KEY, FALSE)) {
      return;
    }
    foreach (array_keys($settings['editor']['formats'] ?? []) as $format) {
      if (isset($settings['editor']['formats'][$format]['editorSettings']['config']['apexIcon'])) {
        $settings['editor']['formats'][$format]['editorSettings']['config']['apexIcon']['buttonIconUrl'] = '/apex-form-missing-logo.svg';
      }
    }
  }

}
