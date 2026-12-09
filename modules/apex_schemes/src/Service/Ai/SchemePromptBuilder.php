<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\Ai;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_schemes\SchemeMode;

/**
 * Builds AI prompts for the v3 engine-intent JSON format.
 *
 * The model proposes a 5-color palette (primary, secondary, accent,
 * ink_light, ink_dark) plus a page mode; the APEX Scheme Engine
 * in apex_schemes expands each color into a 22-step OKLCH ramp and
 * resolves all 32 region backgrounds with WCAG correction.
 *
 * The prompt states how APEX schemes work (five roles, a mode, 32 regions)
 * and is not provider-specific.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemePromptBuilder implements SchemePromptBuilderInterface {

  /**
   * Constructs a SchemePromptBuilder service.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Used for region count in prompts.
   */
  public function __construct(
    private readonly RegionsProviderInterface $regionsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getSystemPrompt(): string {
    $regionCount = count($this->regionsProvider->getRegions());
    $modeList = $this->modeList();

    return <<<EOT
You are an expert web color consultant for the APEX design system.

You do NOT output per-region or per-field hex colors. The APEX Scheme
Engine generates a complete, WCAG-aware palette from your 5-color
intent.

## REQUIRED OUTPUT

Return ONLY valid JSON (no markdown fences, no explanation) with exactly:
- "palette": object with these 5 hex keys
  - "primary": brand anchor color
  - "secondary": supporting brand color (different hue from primary)
  - "accent": call-to-action / highlight color (high chroma)
  - "ink_light": the BODY TEXT color used on dark backgrounds
  - "ink_dark": the BODY TEXT color used on light backgrounds
- "mode": one of {$modeList}

## RULES

1. Every palette value must be a 6-digit hex with leading "#".
2. All 5 hex values must be distinct.
3. The two inks contribute HUE AND CHROMA ONLY - their lightness is
   solved by the engine against whichever background each region
   ended up with, so do not try to make one light and one dark.
   Name them for the band they serve: ink_light is the text on dark
   grounds, ink_dark is the text on light grounds. Keep both at low
   chroma (OKLCH C 0.005-0.03) and give them hues that belong with
   primary - this is what makes body text look like part of the
   scheme instead of generic near-black.
4. accent should be the most saturated color (drives buttons + CTAs).
5. mode: "light" = every region light; "dark" = every region dark;
   "mixed" = a light page, header and reading column with the primary
   navigation, the bottom bands and the footer dark. Note the header
   stays LIGHT in mixed - it is the navigation beneath it that goes
   dark.

The engine expands these 5 colors to {$regionCount} regions x 15 color
roles per region.
EOT;
  }

  /**
   * {@inheritdoc}
   */
  public function buildUserPrompt(
    string $userInput,
    string $mode = 'mixed',
  ): string {
    $requested = SchemeMode::coerce($mode, SchemeMode::Mixed);
    $guidance = $this->modeGuidance($requested);

    return <<<EOT
## USER REQUEST

{$userInput}

## PAGE MODE

{$guidance}

The JSON "mode" field MUST be exactly: {$requested->value}

From this request, choose the 5-color palette and the page mode.
Return ONLY the JSON object with "palette" and "mode" keys.
EOT;
  }

  /**
   * {@inheritdoc}
   */
  public function buildImagePrompt(string $style = 'mixed'): string {
    $requested = SchemeMode::coerce($style, SchemeMode::Mixed);
    $guidance = $this->modeGuidance($requested);
    $modeList = $this->modeList();

    return <<<EOT
Analyze this image for brand and mood. Pick a 5-color palette that
best represents the image and choose a page mode.

Prefer mode "{$requested->value}" unless the image strongly suggests
otherwise. {$guidance}

Return ONLY JSON with:
- "palette": object with 5 hex keys: primary, secondary, accent,
  ink_light, ink_dark
- "mode": one of {$modeList}

Do not list regions or individual UI colors.
EOT;
  }

  /**
   * What one page mode means, as instruction text for a model.
   *
   * Not translated: this is instruction text for an AI provider, not UI, and
   * the rest of the system prompt stays English. In mixed mode the header is
   * light and the primary navigation beneath it goes dark (see
   * SchemeColorGenerator).
   *
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The mode to describe.
   *
   * @return string
   *   One sentence of guidance.
   */
  private function modeGuidance(SchemeMode $mode): string {
    return match ($mode) {
      SchemeMode::Light => 'LIGHT WEBSITE: every region has a light background (whites, creams, light grays). Best for corporate, medical, educational sites.',
      SchemeMode::Dark => 'DARK WEBSITE: every region has a dark background (blacks, dark grays, deep colors). Best for gaming, entertainment, luxury brands.',
      SchemeMode::Mixed => 'MIXED/SPLIT WEBSITE: light header and content area for readability, with the primary navigation, bottom bands and footer dark for visual hierarchy. The most common style.',
    };
  }

  /**
   * The page modes, spelled for a prompt.
   *
   * Derived rather than typed out: a stale copy in a prompt cannot fail
   * loudly.
   *
   * @return string
   *   The mode values, double-quoted and comma-separated. Not spelled out
   *   here because SchemeModeOwnershipTest treats a written-out copy of the
   *   list as drift, docblocks included.
   */
  private function modeList(): string {
    return implode(', ', array_map(
      static fn (string $mode): string => '"' . $mode . '"',
      SchemeMode::values(),
    ));
  }

}
