<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Service\Chat;

/**
 * Decides whether the APEX Designer chat appears, and builds it.
 *
 * It owns the availability gate and the render array; the calling hook holds
 * no logic of its own.
 *
 * @package Drupal\apex_ai_bridge\Service\Chat
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ChatSurfaceInterface {

  /**
   * The assistant this surface opens.
   *
   * Shipped as config by this module (config/optional), so the id is fixed.
   */
  public const ASSISTANT_ID = 'apex_designer';

  /**
   * The drupal/ai chatbot block this surface renders.
   */
  public const BLOCK_PLUGIN_ID = 'ai_chatbot_block';

  /**
   * Whether the chat should appear for this request.
   *
   * @return bool
   *   TRUE when every condition holds: the chatbot module is installed, the
   *   shipped assistant still exists, the active theme is APEX-based, and the
   *   current user may administer themes.
   */
  public function isAvailable(): bool;

  /**
   * Builds the chat's render array.
   *
   * @return array<string, mixed>
   *   A render array, or an empty array when the chat is unavailable. Callers
   *   may attach the result unconditionally; an empty array renders nothing.
   */
  public function build(): array;

}
