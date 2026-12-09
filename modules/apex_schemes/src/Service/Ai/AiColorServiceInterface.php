<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

use Drupal\apex_schemes\GroundSet;

/**
 * Turns a description or an image into a full set of region colors.
 *
 * Builds the color prompt, sends it through whatever AI transport is
 * installed (apex_ai_gateway's gateway, the only step needing an API key),
 * and reads the reply back as 32 regions of 15 fields.
 *
 * The gateway is injected optionally: with apex_ai_gateway uninstalled
 * ::isAvailable() answers FALSE, so callers hide their AI affordances
 * instead of fataling. The provider is a parameter, not shared state.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AiColorServiceInterface {

  /**
   * Whether AI generation can be offered at all.
   *
   * @return bool
   *   FALSE when apex_ai_gateway is not installed, or is installed with no key.
   */
  public function isAvailable(): bool;

  /**
   * The providers that have a usable key.
   *
   * @return array<string, string>
   *   Provider id => label. Empty when AI is unavailable, which is the
   *   signal the scheme form uses to omit the AI option entirely.
   */
  public function getAvailableProviders(): array;

  /**
   * Why AI generation is unavailable.
   *
   * Safe to show a site owner: it names the missing module or setting and
   * never carries provider text.
   *
   * @return string|null
   *   The reason, or NULL when available.
   */
  public function getUnavailabilityReason(): ?string;

  /**
   * Generates a scheme from a description.
   *
   * @param string $prompt
   *   The editor's description of the scheme they want.
   * @param string $mode
   *   The page mode to ask for: light, dark or mixed.
   * @param string|null $provider
   *   The provider id to use, or NULL for the site default.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   Which ground set the engine applies to the palette the model returns.
   *   The model is never asked for backgrounds — it proposes five colors
   *   and a mode, and the engine resolves the 32 grounds — so this is the
   *   editor's answer, not the provider's.
   *
   * @return \Drupal\apex_schemes\Service\Ai\AiSchemeResult
   *   The generated regions, or a failure.
   */
  public function generateFromPrompt(
    string $prompt,
    string $mode = 'mixed',
    ?string $provider = NULL,
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): AiSchemeResult;

  /**
   * Generates a scheme from an image.
   *
   * @param string $imagePath
   *   An absolute local path. The caller must already have established that
   *   the requester is allowed to send this file.
   * @param string $mode
   *   The page mode to ask for: light, dark or mixed.
   * @param string|null $provider
   *   The provider id to use, or NULL for the site default.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   Which ground set the engine applies to the palette the model returns.
   *   The model is never asked for backgrounds — it proposes five colors
   *   and a mode, and the engine resolves the 32 grounds — so this is the
   *   editor's answer, not the provider's.
   *
   * @return \Drupal\apex_schemes\Service\Ai\AiSchemeResult
   *   The generated regions, or a failure.
   */
  public function generateFromImage(
    string $imagePath,
    string $mode = 'mixed',
    ?string $provider = NULL,
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): AiSchemeResult;

}
