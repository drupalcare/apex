<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Provider;

/**
 * Interface for AI provider services.
 *
 * Defines a common contract for calling AI APIs (Claude, OpenAI, etc.).
 *
 * @package Drupal\apex_ai_gateway\Service\Provider
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AiProviderInterface {

  /**
   * Gets the provider identifier.
   *
   * @return string
   *   The provider ID (e.g., 'claude', 'openai').
   */
  public function getProviderId(): string;

  /**
   * Checks if this provider is available (has valid API key).
   *
   * @return bool
   *   TRUE if available, FALSE otherwise.
   */
  public function isAvailable(): bool;

  /**
   * Calls the AI API with a text prompt.
   *
   * @param string $systemPrompt
   *   The system prompt that sets AI behavior.
   * @param string $userPrompt
   *   The user prompt with the actual request.
   *
   * @return string
   *   The AI response text.
   *
   * @throws \RuntimeException
   *   When the API call fails.
   */
  public function call(string $systemPrompt, string $userPrompt): string;

  /**
   * Calls the AI API with an image.
   *
   * @param string $systemPrompt
   *   The system prompt that sets AI behavior.
   * @param string $userPrompt
   *   The user prompt with the actual request.
   * @param string $imagePath
   *   The absolute path to the image file.
   *
   * @return string
   *   The AI response text.
   *
   * @throws \RuntimeException
   *   When the API call fails or image cannot be read.
   */
  public function callWithImage(string $systemPrompt, string $userPrompt, string $imagePath): string;

}
