<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;

use Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Builds the color prompt, sends it, and reads the reply back as regions.
 *
 * The gateway is nullable and injected with `@?apex_ai_gateway.gateway`. That
 * is the whole optional-dependency mechanism: apex_schemes declares no
 * dependency on apex_ai_gateway, so on a site without it the container passes
 * NULL here, every method answers "unavailable", and the scheme form omits its
 * AI option. With apex_ai_gateway installed the same code path lights up, and
 * nothing else changes.
 *
 * The class references apex_ai_gateway's interface by name, which is safe
 * precisely because it is only a type hint on a nullable argument — PHP never
 * loads AiGatewayInterface when the argument is NULL.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AiColorService implements AiColorServiceInterface {

  use StringTranslationTrait;

  /**
   * How much of an unparsable response is written to the log.
   */
  private const RAW_RESPONSE_LOG_LIMIT = 2000;

  /**
   * Constructs an AiColorService.
   *
   * @param \Drupal\apex_schemes\Service\Ai\SchemePromptBuilderInterface $promptBuilder
   *   Builds the color-scheme system and user prompts.
   * @param \Drupal\apex_schemes\Service\Ai\SchemeResponseParserInterface $responseParser
   *   Reads a model's reply back as regions, and contrast-checks it.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   * @param \Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface|null $gateway
   *   The AI transport, or NULL when apex_ai_gateway is not installed.
   */
  public function __construct(
    private readonly SchemePromptBuilderInterface $promptBuilder,
    private readonly SchemeResponseParserInterface $responseParser,
    private readonly LoggerChannelInterface $logger,
    private readonly ?AiGatewayInterface $gateway = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->gateway !== NULL && $this->gateway->isAvailable();
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableProviders(): array {
    return $this->gateway?->getAvailableProviders() ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getUnavailabilityReason(): ?string {
    if ($this->gateway === NULL) {
      // Translatable because it is now shown on the scheme form: the AI option
      // is always offered, and this is what it says when it cannot run.
      return (string) $this->t('AI generation requires the APEX AI module, which is not installed.');
    }

    return $this->gateway->getUnavailabilityReason();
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
    if ($this->gateway === NULL) {
      return AiSchemeResult::fail((string) $this->getUnavailabilityReason());
    }

    $result = $this->gateway->generate(
      $this->promptBuilder->getSystemPrompt(),
      $this->promptBuilder->buildUserPrompt($prompt, $mode),
      NULL,
      $provider,
    );

    return $this->readReply(
      $result->success,
      $result->text,
      $result->error,
      $groundSet,
      SchemeMode::coerce($mode),
    );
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
    if ($this->gateway === NULL) {
      return AiSchemeResult::fail((string) $this->getUnavailabilityReason());
    }

    $result = $this->gateway->generate(
      $this->promptBuilder->getSystemPrompt(),
      $this->promptBuilder->buildImagePrompt($mode),
      $imagePath,
      $provider,
    );

    return $this->readReply(
      $result->success,
      $result->text,
      $result->error,
      $groundSet,
      SchemeMode::coerce($mode),
    );
  }

  /**
   * Turns a transport outcome into a scheme outcome.
   *
   * Kept separate from transport failure: "the provider answered but the
   * reply was not a scheme" is a prompting problem the gateway cannot see.
   *
   * @param bool $success
   *   Whether the transport succeeded.
   * @param string $text
   *   The model's reply.
   * @param string|null $error
   *   The transport error, if any.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground set the engine applies while expanding the reply.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode the engine builds in: the editor's answer, not the
   *   model's echo of it.
   *
   * @return \Drupal\apex_schemes\Service\Ai\AiSchemeResult
   *   The scheme outcome.
   */
  private function readReply(
    bool $success,
    string $text,
    ?string $error,
    GroundSet $groundSet,
    SchemeMode $mode,
  ): AiSchemeResult {
    if (!$success) {
      return AiSchemeResult::fail($error ?? 'The AI request failed.');
    }

    $parsed = $this->responseParser->parse($text, $groundSet, $mode);

    if ($parsed === NULL) {
      $this->logUnparsedResponse($text);
      return AiSchemeResult::fail(
        'The AI reply could not be read as a color scheme.',
      );
    }

    // ColorSchemeAccessibilityValidator::validateSchemeContrast() pushes
    // arrays (region, pair, ratio, required, color1, color2;
    // ColorSchemeAccessibilityValidator.php:99-106), not strings. Each
    // record is rendered into a sentence, since AiSchemeResult::ok() takes
    // `list<string>`: one t() with placeholders, no concatenation.
    $validation = $this->responseParser->validate($parsed);
    $warnings = [];

    foreach ($validation['warnings'] as $warning) {
      $warnings[] = (string) $this->t(
        'Region @region: the @pair pair has a contrast ratio of @ratio:1, below the @required:1 required.',
        [
          '@region' => $warning['region'],
          '@pair' => $warning['pair'],
          '@ratio' => $warning['ratio'],
          '@required' => $warning['required'],
        ],
      );
    }

    return AiSchemeResult::ok(
      $parsed,
      $warnings,
      $this->responseParser->parsePalette($text) ?? [],
    );
  }

  /**
   * Records a response the parser could not turn into a scheme.
   *
   * The model's actual words are the evidence for a parse failure, so they
   * are logged. Warning, not error: the request succeeded and the model
   * answered in an unexpected shape.
   *
   * Truncated because a model ignoring "return ONLY JSON" can reply with an
   * essay; the expected payload is a couple of hundred characters.
   *
   * @param string $response
   *   The provider's raw text.
   */
  private function logUnparsedResponse(string $response): void {
    $this->logger->warning(
      'AI response could not be parsed into a scheme. Response (first @limit chars): @response',
      [
        '@limit' => self::RAW_RESPONSE_LOG_LIMIT,
        '@response' => mb_substr($response, 0, self::RAW_RESPONSE_LOG_LIMIT),
      ],
    );
  }

}
