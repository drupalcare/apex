<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Limit;

/**
 * Caps how many AI calls one account may make against the site owner's key.
 *
 * Enforced in both providers (four call sites) because they are the only point
 * every consumer passes through; `apex_builder_ai` injects a provider directly.
 * One service owns the limit, window and flood event name so they cannot drift.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AiCallLimiterInterface {

  /**
   * Registers one call, or refuses when the account is over its limit.
   *
   * @throws \RuntimeException
   *   When the current account has exhausted its window. Arrives like a
   *   transport failure: the gateway turns it into a failed AiGatewayResult.
   */
  public function enforce(): void;

}
