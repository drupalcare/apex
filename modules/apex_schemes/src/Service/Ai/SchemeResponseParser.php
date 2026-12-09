<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\SchemeSeed;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidatorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;

/**
 * Provides AI response parsing and validation.
 *
 * @package Drupal\apex_ai_gateway\Service\Response
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeResponseParser implements SchemeResponseParserInterface {

  /**
   * Constructs a ResponseParser service.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidatorInterface $accessibilityValidator
   *   The accessibility validator for contrast checks.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The CSS color value sanitizer.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface $schemeColorGenerator
   *   Expands v3 AI intent (palette + mode) into 32 regions.
   */
  public function __construct(
    private readonly ColorSchemeAccessibilityValidatorInterface $accessibilityValidator,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly SchemeColorGeneratorInterface $schemeColorGenerator,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, string>>|null
   *   The parsed color scheme array with all regions and fields,
   *   or NULL if parsing failed.
   */
  public function parse(
    string $response,
    GroundSet $groundSet,
    SchemeMode $mode,
  ): ?array {
    $seed = $this->seed($response, $mode);

    return $seed === NULL ? NULL : $this->expandEngineIntent($seed, $groundSet);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string>|null
   *   Role => lowercase hex, in canonical role order, or NULL when the reply
   *   is not a usable engine intent.
   */
  public function parsePalette(string $response): ?array {
    // The mode only has to be valid for the seed to build; the five colors
    // do not depend on it, so the engine default stands in.
    return $this->seed($response, SchemeMode::ENGINE_DEFAULT)?->palette;
  }

  /**
   * Reads a reply into a validated seed: the one place a reply is judged.
   *
   * Shared by ::parse() and ::parsePalette(). Each reads the reply itself,
   * but through this one method, so both readings give the same seed and
   * the palette reported is the one the regions were expanded from.
   *
   * @param string $response
   *   The raw AI response text.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode the seed carries. The reply's own `mode` key is required
   *   by ::isEngineIntent() but its value is never used; see
   *   ::expandEngineIntent().
   *
   * @return \Drupal\apex_schemes\SchemeSeed|null
   *   The seed, or NULL when the reply is not a usable engine intent.
   */
  private function seed(string $response, SchemeMode $mode): ?SchemeSeed {
    $json = $this->extractJson($response);

    if ($json === NULL || !$this->isEngineIntent($json)) {
      return NULL;
    }

    return SchemeSeed::tryCreate($json['palette'] ?? NULL, $mode->value);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, array<string, string>> $scheme
   *   The color scheme to validate.
   *
   * @return array{valid: bool, errors: list<string>, warnings: array<int, array{region: string, pair: string, ratio: float, required: float, color1: string, color2: string}>}
   *   The validation result.
   */
  public function validate(array $scheme): array {
    $validation = $this->accessibilityValidator->validateSchemeContrast($scheme);

    return [
      'valid' => empty($validation),
      'errors' => [],
      'warnings' => $validation,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function isValidColor(mixed $color): bool {
    if (!is_string($color)) {
      return FALSE;
    }

    return $this->cssColorSanitizer->isValid(
      $color,
      allowGradients: TRUE,
    );
  }

  /**
   * Recognizes the v3 engine-intent shape (palette + mode keys present).
   *
   * Returns TRUE as soon as the JSON has both top-level keys, even if their
   * inner values are malformed — `expandEngineIntent()` performs the strict
   * validation and returns NULL on invalid data.
   *
   * Anything that is not engine intent is refused outright: a full scheme
   * from the model would bypass the engine and its ground rules. The failure
   * is logged with the model's own words and the editor is told the reply
   * could not be read.
   *
   * @param array<int|string, mixed> $json
   *   Parsed JSON.
   *
   * @return bool
   *   TRUE when the payload should be routed through the engine path.
   */
  private function isEngineIntent(array $json): bool {
    $allowed = ['palette', 'mode'];
    foreach (array_keys($json) as $key) {
      if (!is_string($key) || !in_array($key, $allowed, TRUE)) {
        return FALSE;
      }
    }
    return array_key_exists('palette', $json)
      && array_key_exists('mode', $json);
  }

  /**
   * Runs the v3 APEX scheme engine on AI-proposed palette + mode.
   *
   * @param \Drupal\apex_schemes\SchemeSeed $seed
   *   The seed read from the reply by ::seed(), carrying the editor's page
   *   mode. The reply's own `mode` is still REQUIRED by
   *   ::isEngineIntent() — it is what tells a palette-and-mode reply apart
   *   from a model that ignored the instructions and sent 32 finished
   *   regions — but its VALUE is not used. The model is asked for the mode
   *   in the prompt and echoes it back; that echo is a confirmation, not a
   *   decision, and treating it as one let a disagreeing model overrule the
   *   dropdown while the entity, and therefore the generated filename, kept
   *   saying what the editor chose.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground set the engine applies to the proposed palette.
   *
   * @return array<string, array<string, string>>|null
   *   Region => field => hex, or NULL on validation or generation
   *   failure.
   */
  private function expandEngineIntent(
    SchemeSeed $seed,
    GroundSet $groundSet,
  ): ?array {
    $template = $seed->toTemplate([
      'id' => 'ai-custom-scheme',
      'name' => 'AI custom scheme',
      'category' => 'enterprise',
    ]);

    try {
      $result = $this->schemeColorGenerator->generate(
        $template,
        $seed->mode->value,
        $groundSet,
      );
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    if (!$result->success) {
      return NULL;
    }

    return $result->scheme;
  }

  /**
   * Extracts JSON from an AI response.
   *
   * Tries multiple extraction methods: direct parse, markdown blocks,
   * and regex search.
   *
   * @param string $response
   *   The raw response.
   *
   * @return array<int|string, mixed>|null
   *   The parsed JSON, or NULL if not valid.
   */
  private function extractJson(string $response): ?array {
    // Try to parse directly.
    $json = json_decode($response, TRUE);
    if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
      return $json;
    }

    // Try to extract JSON from markdown code blocks.
    if (preg_match('/```(?:json)?\s*(\{[\s\S]*\})\s*```/', $response, $matches)) {
      $json = json_decode($matches[1], TRUE);
      if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
        return $json;
      }
    }

    // Try to find JSON object in the response.
    if (preg_match('/\{[\s\S]*\}/', $response, $matches)) {
      $json = json_decode($matches[0], TRUE);
      if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
        return $json;
      }
    }

    return NULL;
  }

}
