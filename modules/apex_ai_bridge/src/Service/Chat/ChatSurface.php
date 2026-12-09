<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Service\Chat;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Puts drupal/ai's chatbot on every APEX theme, and on no other.
 *
 * A hook rather than a block placement: a `block.block.*` entity names one
 * theme, so a placement would need a file per theme and miss sub-themes.
 * `ThemeDetectionServiceInterface::isApexTheme()` covers every APEX theme,
 * directly or through inheritance (apex/README.md:34), the same mechanism
 * `apex_color_editor` uses (`ApexColorEditorHooks:93-96`, :208-218).
 *
 * @package Drupal\apex_ai_bridge\Service\Chat
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ChatSurface implements ChatSurfaceInterface {

  /**
   * Constructs a ChatSurface.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Whether the active theme is APEX-based, following inheritance.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Used to check for ai_chatbot, which is deliberately not a dependency.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the shipped assistant to confirm it still exists.
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   Builds the chatbot block outside the block layout.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The permission check's subject.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly BlockManagerInterface $blockManager,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    // ai_chatbot is optional: a site may want the tools without a chat widget.
    if (!$this->moduleHandler->moduleExists('ai_chatbot')) {
      return FALSE;
    }

    if (!$this->themeDetection->isApexTheme()) {
      return FALSE;
    }

    // The permission apex_color_editor gates on: the agent can set colors,
    // apply a scheme and write settings, and every write tool checks the same
    // permission itself.
    if (!$this->currentUser->hasPermission('administer themes')) {
      return FALSE;
    }

    return $this->assistantExists();
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    if (!$this->isAvailable()) {
      return [];
    }

    $assistant = $this->entityTypeManager
      ->getStorage('ai_assistant')
      ->load(self::ASSISTANT_ID);

    try {
      // Label and bot name come from the assistant: `#header` is
      // `configuration['label']` and `bot_name` otherwise falls back to the
      // plugin default ("Generic Chatbot").
      $block = $this->blockManager->createInstance(
        self::BLOCK_PLUGIN_ID,
        [
          'ai_assistant' => self::ASSISTANT_ID,
          'label' => $assistant?->label() ?? 'APEX Designer',
          'bot_name' => $assistant?->label() ?? 'APEX Designer',
          'first_message' => $this->firstMessage(),
        ],
      );
    }
    catch (\Throwable) {
      // The plugin belongs to a module this one does not depend on; render
      // nothing rather than a broken widget on every admin page.
      return [];
    }

    $build = $block->build();

    return is_array($build) ? $build : [];
  }

  /**
   * The greeting the widget opens with.
   *
   * Written here because the assistant entity has no such property; the
   * greeting is a block setting (`first_message`).
   *
   * @return string
   *   The opening line.
   */
  private function firstMessage(): string {
    return 'Ask me about how this site looks — its regions, color scheme, or whether a color pair passes contrast.';
  }

  /**
   * Whether the shipped assistant is still present.
   *
   * It is config, so a site owner may delete it; a missing assistant would
   * render a widget that cannot answer.
   *
   * @return bool
   *   TRUE when the assistant entity loads.
   */
  private function assistantExists(): bool {
    if (!$this->entityTypeManager->hasDefinition('ai_assistant')) {
      return FALSE;
    }

    return $this->entityTypeManager
      ->getStorage('ai_assistant')
      ->load(self::ASSISTANT_ID) !== NULL;
  }

}
