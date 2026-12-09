<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Gateway;

/**
 * Sends a prompt to a configured AI provider and returns what came back.
 *
 * The whole public surface of apex_ai_gateway, deliberately domain-free: it
 * knows keys, providers, models and cost, nothing about what a caller
 * generates. Consumers treat it as optional: inject it with `@?` and hide the
 * feature when it does not resolve.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AiGatewayInterface {

  /**
   * The providers that have a usable key right now.
   *
   * @return array<string, string>
   *   Provider id => human-readable label. Empty when none is configured;
   *   callers hide their AI affordances then.
   */
  public function getAvailableProviders(): array;

  /**
   * Whether a provider can be called.
   *
   * @param string|null $provider
   *   The provider id, or NULL for the site default.
   *
   * @return bool
   *   TRUE when a key is configured for it.
   */
  public function isAvailable(?string $provider = NULL): bool;

  /**
   * Why a provider cannot be called.
   *
   * Unlike a provider's own error text, this string is written by this module
   * and names the missing setting, so it is safe to show a site owner.
   *
   * @param string|null $provider
   *   The provider id, or NULL for the site default.
   *
   * @return string|null
   *   The reason, or NULL when the provider is available.
   */
  public function getUnavailabilityReason(?string $provider = NULL): ?string;

  /**
   * The provider the site is configured to use.
   *
   * @return string
   *   The provider id.
   */
  public function getDefaultProvider(): string;

  /**
   * Sends one prompt and returns the model's reply.
   *
   * The prompt is sent exactly as given. Cost control is a per-account call cap
   * in the provider plus a cheapest-band default model.
   *
   * @param string $systemPrompt
   *   Instruction text that sets the model's behavior.
   * @param string $userPrompt
   *   The request itself.
   * @param string|null $imagePath
   *   An absolute local path to an image to send with the prompt, or NULL.
   *   The caller is responsible for having established that the requester is
   *   allowed to send this file; this method only checks that it exists.
   * @param string|null $provider
   *   The provider id to use, or NULL for the site default.
   *
   * @return \Drupal\apex_ai_gateway\Service\Gateway\AiGatewayResult
   *   The outcome. Never throws — a failed call is a result, not an
   *   exception, because every caller has to render the failure anyway.
   */
  public function generate(
    string $systemPrompt,
    string $userPrompt,
    ?string $imagePath = NULL,
    ?string $provider = NULL,
  ): AiGatewayResult;

}
