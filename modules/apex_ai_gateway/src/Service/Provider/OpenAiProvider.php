<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Provider;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Provides OpenAI API integration.
 *
 * @package Drupal\apex_ai_gateway\Service\Provider
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class OpenAiProvider implements AiProviderInterface {

  /**
   * The OpenAI API endpoint.
   */
  private const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

  /**
   * Constructs an OpenAiProvider service.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface $apiKeyManager
   *   The API key manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   * @param \Drupal\apex_ai_gateway\Service\Limit\AiCallLimiterInterface $callLimiter
   *   Caps calls per account; enforced here because every consumer reaches
   *   this class.
   */
  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ApiKeyManagerInterface $apiKeyManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LoggerChannelInterface $logger,
    private readonly AiCallLimiterInterface $callLimiter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getProviderId(): string {
    return ApiKeyManagerInterface::PROVIDER_OPENAI;
  }

  /**
   * Pulls the assistant's text out of a decoded Chat Completions response.
   *
   * A bare `??` is not enough: a remote response whose `content` is an array
   * would pass through and raise a TypeError against the `: string` return,
   * uncaught by the GuzzleException catch. Mirrors the guard in
   * `ClaudeProvider::extractText()`.
   *
   * @param array<string, mixed> $body
   *   The decoded JSON response body.
   *
   * @return string
   *   The assistant message content, or an empty string when the response
   *   does not carry one as a string.
   */
  private function extractText(array $body): string {
    $content = $body['choices'][0]['message']['content'] ?? '';

    return is_string($content) ? $content : '';
  }

  /**
   * Returns the request key that caps output length for a model.
   *
   * The GPT-5 reasoning family takes `max_completion_tokens`; `max_tokens` is
   * deprecated and the wrong key is a 400.
   *
   * @param string $model
   *   The configured model id.
   *
   * @return string
   *   Either 'max_completion_tokens' or 'max_tokens'.
   */
  private function tokenLimitKey(string $model): string {
    return str_starts_with($model, 'gpt-5')
      ? 'max_completion_tokens'
      : 'max_tokens';
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->apiKeyManager->isProviderConfigured($this->getProviderId());
  }

  /**
   * {@inheritdoc}
   */
  public function call(string $systemPrompt, string $userPrompt): string {
    $this->callLimiter->enforce();
    $apiKey = $this->getApiKeyOrFail();
    $model = $this->getModel();

    try {
      $response = $this->httpClient->request('POST', self::API_ENDPOINT, [
        'headers' => $this->buildHeaders($apiKey),
        'json' => [
          'model' => $model,
          'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
          ],
          $this->tokenLimitKey($model) => 16000,
        ],
        'timeout' => AiDefaults::requestTimeout(),
        'connect_timeout' => AiDefaults::CONNECT_TIMEOUT,
      ]);

      $body = json_decode($response->getBody()->getContents(), TRUE);

      return $this->extractText(is_array($body) ? $body : []);
    }
    catch (GuzzleException $e) {
      $this->logger->error('OpenAI API request failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new \RuntimeException('OpenAI API request failed: ' . $e->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function callWithImage(string $systemPrompt, string $userPrompt, string $imagePath): string {
    $this->callLimiter->enforce();
    $apiKey = $this->getApiKeyOrFail();
    $model = $this->getModel();

    if (!is_file($imagePath)) {
      throw new \RuntimeException('Image file not found: ' . $imagePath);
    }

    $imageContent = file_get_contents($imagePath);
    if ($imageContent === FALSE) {
      throw new \RuntimeException('Failed to read image file: ' . $imagePath);
    }
    $imageData = base64_encode($imageContent);
    $mimeType = mime_content_type($imagePath) ?: 'image/png';

    try {
      $response = $this->httpClient->request('POST', self::API_ENDPOINT, [
        'headers' => $this->buildHeaders($apiKey),
        'json' => [
          'model' => $model,
          'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            [
              'role' => 'user',
              'content' => [
                [
                  'type' => 'image_url',
                  'image_url' => [
                    'url' => "data:{$mimeType};base64,{$imageData}",
                  ],
                ],
                [
                  'type' => 'text',
                  'text' => $userPrompt,
                ],
              ],
            ],
          ],
          $this->tokenLimitKey($model) => 16000,
        ],
        'timeout' => AiDefaults::requestTimeout(),
        'connect_timeout' => AiDefaults::CONNECT_TIMEOUT,
      ]);

      $body = json_decode($response->getBody()->getContents(), TRUE);

      return $this->extractText(is_array($body) ? $body : []);
    }
    catch (GuzzleException $e) {
      $this->logger->error('OpenAI API image request failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new \RuntimeException('OpenAI API request failed: ' . $e->getMessage());
    }
  }

  /**
   * Gets the API key or throws an exception.
   *
   * @return string
   *   The API key.
   *
   * @throws \RuntimeException
   *   When no API key is available.
   */
  private function getApiKeyOrFail(): string {
    $apiKey = $this->apiKeyManager->getApiKey($this->getProviderId());

    if ($apiKey === NULL) {
      throw new \RuntimeException('No OpenAI API key available.');
    }

    return $apiKey;
  }

  /**
   * Gets the configured model.
   *
   * @return string
   *   The model identifier.
   */
  private function getModel(): string {
    $config = $this->configFactory->get('apex_ai_gateway.settings');
    return $config->get('openai_model') ?? AiDefaults::OPENAI_MODEL;
  }

  /**
   * Builds the HTTP headers for the API request.
   *
   * @param string $apiKey
   *   The API key.
   *
   * @return array<string, string>
   *   The headers array.
   */
  private function buildHeaders(#[\SensitiveParameter] string $apiKey): array {
    return [
      'Authorization' => 'Bearer ' . $apiKey,
      'Content-Type' => 'application/json',
    ];
  }

}
