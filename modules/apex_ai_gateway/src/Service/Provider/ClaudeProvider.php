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
 * Provides Claude AI API integration.
 *
 * @package Drupal\apex_ai_gateway\Service\Provider
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ClaudeProvider implements AiProviderInterface {

  /**
   * The Claude API endpoint.
   */
  private const API_ENDPOINT = 'https://api.anthropic.com/v1/messages';

  /**
   * The API version header value.
   */
  private const API_VERSION = '2023-06-01';

  /**
   * Constructs a ClaudeProvider service.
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
    return ApiKeyManagerInterface::PROVIDER_CLAUDE;
  }

  /**
   * Returns the first text block of a Messages API response.
   *
   * Never index `content[0]`: with extended thinking on, block 0 is a
   * `thinking` block and the text follows it.
   *
   * A refusal arrives as HTTP 200 with `stop_reason: "refusal"` and empty or
   * partial content; it is logged, not thrown, so the caller's empty-response
   * handling applies.
   *
   * @param array<string, mixed> $body
   *   The decoded JSON response body.
   *
   * @return string
   *   The first text block's text, or an empty string when there is none.
   */
  private function extractText(array $body): string {
    if (($body['stop_reason'] ?? '') === 'refusal') {
      $this->logger->warning('Claude declined the request (category: @category).', [
        '@category' => $body['stop_details']['category'] ?? 'unknown',
      ]);
    }

    $blocks = $body['content'] ?? [];
    if (!is_array($blocks)) {
      return '';
    }

    foreach ($blocks as $block) {
      if (!is_array($block)) {
        continue;
      }
      // `is_string`, not a cast: a cast turns a non-string `text` into the
      // word "Array", so malformed output would become content.
      if (($block['type'] ?? '') === 'text' && is_string($block['text'] ?? NULL)) {
        return $block['text'];
      }
    }

    return '';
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
          'max_tokens' => 16000,
          'system' => $systemPrompt,
          'messages' => [
            ['role' => 'user', 'content' => $userPrompt],
          ],
        ],
        'timeout' => AiDefaults::requestTimeout(),
        'connect_timeout' => AiDefaults::CONNECT_TIMEOUT,
      ]);

      $body = json_decode($response->getBody()->getContents(), TRUE);

      return $this->extractText(is_array($body) ? $body : []);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Claude API request failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new \RuntimeException('Claude API request failed: ' . $e->getMessage());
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
          'max_tokens' => 16000,
          'system' => $systemPrompt,
          'messages' => [
            [
              'role' => 'user',
              'content' => [
                [
                  'type' => 'image',
                  'source' => [
                    'type' => 'base64',
                    'media_type' => $mimeType,
                    'data' => $imageData,
                  ],
                ],
                [
                  'type' => 'text',
                  'text' => $userPrompt,
                ],
              ],
            ],
          ],
        ],
        'timeout' => AiDefaults::requestTimeout(),
        'connect_timeout' => AiDefaults::CONNECT_TIMEOUT,
      ]);

      $body = json_decode($response->getBody()->getContents(), TRUE);

      return $this->extractText(is_array($body) ? $body : []);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Claude API image request failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      throw new \RuntimeException('Claude API request failed: ' . $e->getMessage());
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
      throw new \RuntimeException('No Claude API key available.');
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
    return $config->get('claude_model') ?? AiDefaults::CLAUDE_MODEL;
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
      'x-api-key' => $apiKey,
      'anthropic-version' => self::API_VERSION,
      'Content-Type' => 'application/json',
    ];
  }

}
