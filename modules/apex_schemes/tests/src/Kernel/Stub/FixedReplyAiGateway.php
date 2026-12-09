<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel\Stub;

use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayResult;

/**
 * An AI gateway that answers with whatever the test told it to answer.
 *
 * The AI creation path is the only one of the three that needs a stand-in for
 * a network call. It is stubbed at the gateway, not `AiColorService`, because
 * everything the ground contract governs (`SchemeResponseParser`,
 * `SchemeSeed`, the engine, the ground set) sits below the gateway.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FixedReplyAiGateway implements AiGatewayInterface {

  /**
   * The reply the next ::generate() call returns.
   */
  private string $reply = '';

  /**
   * The user prompts this gateway has been sent, oldest first.
   *
   * @var list<string>
   */
  private array $prompts = [];

  /**
   * Sets the reply the next call returns.
   *
   * @param string $reply
   *   The model's pretend answer.
   */
  public function setReply(string $reply): void {
    $this->reply = $reply;
  }

  /**
   * The user prompts sent so far.
   *
   * @return list<string>
   *   The prompts, oldest first.
   */
  public function getPrompts(): array {
    return $this->prompts;
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableProviders(): array {
    return ['stub' => 'Stub provider'];
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(?string $provider = NULL): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getUnavailabilityReason(?string $provider = NULL): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultProvider(): string {
    return 'stub';
  }

  /**
   * {@inheritdoc}
   */
  public function generate(
    string $systemPrompt,
    string $userPrompt,
    ?string $imagePath = NULL,
    ?string $provider = NULL,
  ): AiGatewayResult {
    $this->prompts[] = $userPrompt;

    return AiGatewayResult::ok($this->reply, 'stub');
  }

}
