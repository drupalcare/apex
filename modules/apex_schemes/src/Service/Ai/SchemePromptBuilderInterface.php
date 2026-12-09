<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

/**
 * Interface for AI prompt building.
 *
 * Builds system, user, and image prompts for AI color generation.
 *
 * @package Drupal\apex_ai_gateway\Service\Prompt
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SchemePromptBuilderInterface {

  /**
   * Gets the system prompt for AI requests.
   *
   * Instructs the model to return a v3 engine intent JSON (5-color
   * palette + mode) for the APEX Scheme Engine.
   *
   * @return string
   *   The system prompt.
   */
  public function getSystemPrompt(): string;

  /**
   * Builds the user prompt for text-based generation.
   *
   * @param string $userInput
   *   The user's description or requirements.
   * @param string $mode
   *   The page mode the editor chose: light, dark or mixed. Anything else
   *   coerces to mixed. The instruction text describing each mode belongs
   *   here rather than in the caller — it used to be a const on the form,
   *   which is how it came to disagree with the copy inside
   *   ::buildImagePrompt().
   *
   * @return string
   *   The user prompt segment.
   */
  public function buildUserPrompt(
    string $userInput,
    string $mode = 'mixed',
  ): string;

  /**
   * Builds the prompt for image-based generation.
   *
   * @param string $style
   *   The website style preference ('light', 'dark', or 'mixed').
   *
   * @return string
   *   The image analysis prompt.
   */
  public function buildImagePrompt(string $style = 'mixed'): string;

}
