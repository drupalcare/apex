<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Catalog;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use GuzzleHttp\ClientInterface;

/**
 * Builds the model select list from each vendor's own models endpoint.
 *
 * Fetched rather than hand-listed, so a retired id is never offered and a new
 * release appears without a code change. Both vendors publish
 * `GET /v1/models`; responses are cached for a day.
 *
 * Neither vendor exposes pricing, so labels carry a tier band derived from
 * the id (see ModelTier) and the form links to each vendor's pricing page.
 *
 * Every failure path (no key, vendor down, network blocked, malformed
 * payload, unreadable stream) returns the shipped fallback list instead of an
 * empty select, so a model can always be configured. A fallback is held for
 * minutes, not a day, and every entry carries
 * `config:apex_ai_gateway.settings`, so saving a key invalidates the list.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ModelCatalog implements ModelCatalogInterface {

  use StringTranslationTrait;

  /**
   * How long a fetched list stays fresh, in seconds.
   *
   * Model line-ups change a few times a year.
   */
  private const CACHE_MAX_AGE = 86400;

  /**
   * How long a *fallback* list is held, in seconds.
   *
   * Short, because every reason for falling back (no key yet, vendor down,
   * network blocked) is temporary.
   */
  private const FALLBACK_MAX_AGE = 300;

  /**
   * Per-provider endpoint and auth shape.
   *
   * @var array<string, array{url: string, headers: array<string, string>}>
   */
  private const ENDPOINTS = [
    ApiKeyManagerInterface::PROVIDER_CLAUDE => [
      'url' => 'https://api.anthropic.com/v1/models',
      'headers' => ['anthropic-version' => '2023-06-01'],
    ],
    ApiKeyManagerInterface::PROVIDER_OPENAI => [
      'url' => 'https://api.openai.com/v1/models',
      'headers' => [],
    ],
  ];

  /**
   * OpenAI id fragments that are not chat-completion models.
   *
   * OpenAI's endpoint returns the whole account catalog (embeddings, speech,
   * transcription, images), not only text models.
   *
   * @var list<string>
   */
  private const OPENAI_EXCLUDE = [
    'audio',
    'realtime',
    'transcribe',
    'tts',
    'image',
    'instruct',
    'search',
  ];

  /**
   * Constructs a ModelCatalog service.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   The HTTP client.
   * @param \Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface $apiKeyManager
   *   Supplies the key each endpoint authenticates with.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   Cache backend holding fetched lists.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   Provides request time for the cache expiry.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ApiKeyManagerInterface $apiKeyManager,
    private readonly CacheBackendInterface $cache,
    private readonly TimeInterface $time,
    private readonly LoggerChannelInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getModelOptions(string $provider): array {
    if (!isset(self::ENDPOINTS[$provider])) {
      return [];
    }

    $cid = 'apex_ai_gateway:models:' . $provider;
    $cached = $this->cache->get($cid);

    if ($cached !== FALSE && is_array($cached->data)) {
      /** @var array<string, string> $data */
      $data = $cached->data;
      return $data;
    }

    $fetched = $this->fetch($provider);
    $options = $fetched ?? $this->fallback($provider);

    // The settings config tag makes core invalidate this when the key is saved.
    $this->cache->set(
      $cid,
      $options,
      $this->time->getRequestTime() + (
        $fetched === NULL ? self::FALLBACK_MAX_AGE : self::CACHE_MAX_AGE
      ),
      ['config:apex_ai_gateway.settings', 'apex_ai_gateway:models'],
    );

    return $options;
  }

  /**
   * Fetches and formats the vendor's current model list.
   *
   * @param string $provider
   *   The provider id.
   *
   * @return array<string, string>|null
   *   Form options, or NULL when the list could not be retrieved — which the
   *   caller treats as "use the fallback", never as "offer nothing".
   */
  private function fetch(string $provider): ?array {
    $apiKey = $this->apiKeyManager->getApiKey($provider);
    if ($apiKey === NULL || $apiKey === '') {
      return NULL;
    }

    $endpoint = self::ENDPOINTS[$provider];
    $headers = $endpoint['headers'];
    $headers += $provider === ApiKeyManagerInterface::PROVIDER_CLAUDE
      ? ['x-api-key' => $apiKey]
      : ['Authorization' => 'Bearer ' . $apiKey];

    try {
      $response = $this->httpClient->request('GET', $endpoint['url'], [
        'headers' => $headers,
        'timeout' => 10,
        'connect_timeout' => 5,
      ]);
      $body = json_decode(
        $response->getBody()->getContents(),
        TRUE,
      );
    }
    catch (\Throwable $e) {
      // Caught as \Throwable because getContents() throws a plain
      // \RuntimeException on a stream read failure, which is not a
      // GuzzleException. The class is logged so a swallowed programming error
      // stays diagnosable. A warning: the form still renders from the fallback.
      $this->logger->warning(
        'Could not list @provider models (@class: @message); using the shipped list.',
        [
          '@provider' => $provider,
          '@class' => $e::class,
          '@message' => $e->getMessage(),
        ],
      );
      return NULL;
    }

    if (!is_array($body) || !isset($body['data']) || !is_array($body['data'])) {
      return NULL;
    }

    $models = [];
    foreach ($body['data'] as $model) {
      if (!is_array($model) || !isset($model['id']) || !is_string($model['id'])) {
        continue;
      }
      if (!$this->isSelectable($provider, $model['id'])) {
        continue;
      }
      $models[] = $model;
    }

    return $models === [] ? NULL : $this->toOptions($models);
  }

  /**
   * Whether a returned model belongs in the select list.
   *
   * @param string $provider
   *   The provider id.
   * @param string $modelId
   *   The vendor's model id.
   *
   * @return bool
   *   TRUE when the model can answer a text prompt.
   */
  private function isSelectable(string $provider, string $modelId): bool {
    if ($provider !== ApiKeyManagerInterface::PROVIDER_OPENAI) {
      return TRUE;
    }

    if (!str_starts_with($modelId, 'gpt-')) {
      return FALSE;
    }

    foreach (self::OPENAI_EXCLUDE as $fragment) {
      if (str_contains($modelId, $fragment)) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Formats fetched model records into ordered form options.
   *
   * Ordered by tier, then release date, both descending.
   *
   * @param list<array<string, mixed>> $models
   *   Raw model records from the vendor.
   *
   * @return array<string, string>
   *   Model id => label.
   */
  private function toOptions(array $models): array {
    usort($models, function (array $a, array $b): int {
      $tierA = ModelTier::fromModelId((string) $a['id'])->value;
      $tierB = ModelTier::fromModelId((string) $b['id'])->value;

      return $tierB <=> $tierA
        ?: $this->releasedAt($b) <=> $this->releasedAt($a);
    });

    $options = [];
    foreach ($models as $model) {
      $id = (string) $model['id'];
      $options[$id] = $this->label($id, $model);
    }

    return $options;
  }

  /**
   * A model's release timestamp, however the vendor spells it.
   *
   * Anthropic returns an ISO 8601 `created_at`; OpenAI returns a Unix
   * `created`. Both are optional here — an unparsable date sorts last rather
   * than breaking the list.
   *
   * @param array<string, mixed> $model
   *   A raw model record.
   *
   * @return int
   *   A Unix timestamp, or 0 when unknown.
   */
  private function releasedAt(array $model): int {
    if (isset($model['created']) && is_numeric($model['created'])) {
      return (int) $model['created'];
    }

    if (isset($model['created_at']) && is_string($model['created_at'])) {
      return (int) (strtotime($model['created_at']) ?: 0);
    }

    return 0;
  }

  /**
   * Builds one option label.
   *
   * Vendor display name, tier band, and context window when reported.
   *
   * @param string $id
   *   The model id.
   * @param array<string, mixed> $model
   *   The raw model record.
   *
   * @return string
   *   The label.
   */
  private function label(string $id, array $model): string {
    $name = isset($model['display_name']) && is_string($model['display_name'])
      ? $model['display_name']
      : $id;

    $tier = ModelTier::fromModelId($id)->label();

    $context = isset($model['max_input_tokens'])
      && is_numeric($model['max_input_tokens'])
      ? $this->formatTokens((int) $model['max_input_tokens'])
      : '';

    return $context === ''
      ? sprintf('%s (%s)', $name, $tier)
      : sprintf('%s (%s, %s context)', $name, $tier, $context);
  }

  /**
   * Renders a token count the way the vendors' own docs do.
   *
   * @param int $tokens
   *   A token count.
   *
   * @return string
   *   E.g. '1M' or '200K'.
   */
  private function formatTokens(int $tokens): string {
    if ($tokens >= 1000000) {
      return rtrim(rtrim(number_format($tokens / 1000000, 1), '0'), '.') . 'M';
    }

    return (int) round($tokens / 1000) . 'K';
  }

  /**
   * The shipped list, formatted the same way as a fetched one.
   *
   * The ids come from AiDefaults, the single owner.
   *
   * @param string $provider
   *   The provider id.
   *
   * @return array<string, string>
   *   Model id => label.
   */
  private function fallback(string $provider): array {
    $options = [];
    foreach (AiDefaults::FALLBACK_MODELS[$provider] ?? [] as $id) {
      $options[$id] = $this->label($id, []);
    }

    return $options;
  }

}
