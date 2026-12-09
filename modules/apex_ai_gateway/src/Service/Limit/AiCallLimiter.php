<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Limit;

use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Per-user AI call cap, on core's flood service.
 *
 * Uses core's flood service. `apex_builder_ai` caps its own gateway the same
 * way; the tighter of the two ceilings wins.
 *
 * Prompt length is deliberately not capped: the site owner pays for the call.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiCallLimiter implements AiCallLimiterInterface {

  /**
   * The flood event name.
   */
  private const EVENT = 'apex_ai_gateway.provider_call';

  /**
   * Calls one account may make per window.
   *
   * A ceiling against a runaway loop or abusive account, not a quota; matches
   * `apex_builder_ai`'s own cap.
   */
  private const MAX_CALLS = 60;

  /**
   * The window, in seconds.
   */
  private const WINDOW = 3600;

  /**
   * Constructs an AiCallLimiter.
   *
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   Core flood control.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The account the window is counted against.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly FloodInterface $flood,
    private readonly AccountInterface $currentUser,
    private readonly LoggerChannelInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function enforce(): void {
    $identifier = 'user:' . $this->currentUser->id();

    if (!$this->flood->isAllowed(self::EVENT, self::MAX_CALLS, self::WINDOW, $identifier)) {
      $this->logger->warning(
        'AI call refused: @identifier reached @max calls in @window seconds.',
        [
          '@identifier' => $identifier,
          '@max' => self::MAX_CALLS,
          '@window' => self::WINDOW,
        ],
      );

      throw new \RuntimeException(sprintf(
        'AI call limit reached: %d calls per %d seconds per user.',
        self::MAX_CALLS,
        self::WINDOW,
      ));
    }

    // Registered before the call so a request that hangs or fails still
    // counts; the vendor bills for it either way.
    $this->flood->register(self::EVENT, self::WINDOW, $identifier);
  }

}
