<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Gateway;

/**
 * What one call to an AI provider produced.
 *
 * A value object carrying only the transport outcome. Whether the text means
 * anything is the caller's question.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final readonly class AiGatewayResult {

  /**
   * Constructs an AiGatewayResult.
   *
   * @param bool $success
   *   Whether the provider returned usable text.
   * @param string $text
   *   The model's reply. Empty when $success is FALSE.
   * @param string|null $error
   *   Why the call failed, for the log. Never show this to a user: a
   *   provider's own message can carry a partially masked echo of the
   *   submitted key, and a local failure can carry an absolute path.
   * @param string $provider
   *   The provider that answered, or would have.
   */
  public function __construct(
    public bool $success,
    public string $text = '',
    public ?string $error = NULL,
    public string $provider = '',
  ) {}

  /**
   * A successful call.
   *
   * @param string $text
   *   The model's reply.
   * @param string $provider
   *   The provider that answered.
   *
   * @return self
   *   The result.
   */
  public static function ok(string $text, string $provider): self {
    return new self(TRUE, $text, NULL, $provider);
  }

  /**
   * A failed call.
   *
   * @param string $error
   *   Why it failed. Log-only; see the constructor.
   * @param string $provider
   *   The provider that was asked.
   *
   * @return self
   *   The result.
   */
  public static function fail(string $error, string $provider = ''): self {
    return new self(FALSE, '', $error, $provider);
  }

}
