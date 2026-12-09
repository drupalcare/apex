<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_bridge\Stub;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\apex_schemes\Service\Ai\AiSchemeResult;

/**
 * An AI color service whose answer the test decides.
 *
 * Without an API key the tool returns early, leaving the code after the
 * provider call (entity, CSS, id, warnings) unmeasured. The seam is at APEX's
 * own service, not inside `drupal/ai`:
 * `SchemeGenerationThroughBridgeTest` already proves a request reaches a real
 * provider, and matching a canned response there means reproducing APEX's
 * exact prompt as a JSON key.
 *
 * It implements the whole interface: a stub answering only
 * `generateFromPrompt()` would leave `isAvailable()` FALSE and the tool would
 * refuse before reaching the code under test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiColorServiceStub implements AiColorServiceInterface {

  /**
   * Whether the service reports itself usable.
   */
  public bool $available = TRUE;

  /**
   * The reason given when it is not.
   */
  public ?string $unavailabilityReason = 'no provider configured for testing.';

  /**
   * The result the next generation call returns.
   */
  public ?AiSchemeResult $nextResult = NULL;

  /**
   * Every generation call, in order, as [prompt, mode, provider, groundSet].
   *
   * Recorded so a test can assert what the tool asked for; mode and ground set
   * are editor decisions to pass through untouched.
   *
   * @var list<array{string, string, string|null, \Drupal\apex_schemes\GroundSet}>
   */
  public array $calls = [];

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->available;
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableProviders(): array {
    return $this->available ? ['stub' => 'Stub provider'] : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getUnavailabilityReason(): ?string {
    return $this->available ? NULL : $this->unavailabilityReason;
  }

  /**
   * {@inheritdoc}
   */
  public function generateFromPrompt(
    string $prompt,
    string $mode = 'mixed',
    ?string $provider = NULL,
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): AiSchemeResult {
    $this->calls[] = [$prompt, $mode, $provider, $groundSet];

    return $this->nextResult ?? AiSchemeResult::ok($this->palette());
  }

  /**
   * {@inheritdoc}
   */
  public function generateFromImage(
    string $imagePath,
    string $mode = 'mixed',
    ?string $provider = NULL,
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): AiSchemeResult {
    $this->calls[] = [$imagePath, $mode, $provider, $groundSet];

    return $this->nextResult ?? AiSchemeResult::ok($this->palette());
  }

  /**
   * A small, valid region palette.
   *
   * Shaped like the real parser's result (region id => color field => value).
   * Ids and field names come from `apex_schemes.schema.yml`: kernel saves run
   * the schema checker, so a plausible `footer` fails where the real region is
   * `footer_container`.
   *
   * @return array<string, array<string, string>>
   *   Regions.
   */
  public function palette(): array {
    return [
      'header' => [
        'background' => '#0b1f3a',
        'text' => '#ffffff',
      ],
      'footer_container' => [
        'background' => '#f4efe6',
        'text' => '#1a1a1a',
      ],
    ];
  }

}
