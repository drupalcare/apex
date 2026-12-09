<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\SchemeEngine;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;

/**
 * Generates a resolved color scheme from a v3 template + mode.
 *
 * Pipeline:
 *
 * 1. Parse and validate the template (v3 only — palette of 5 hexes).
 * 2. Expand each of the 5 palette colors into a 22-step OKLCH ramp via
 *    {@see OklchTonalRampBuilder}.
 * 3. Resolve mode (light / dark / mixed) into per-`ui_group` area
 *    tones (each region gets a light or dark route).
 * 4. For every canonical region, ask {@see RoleToneMapper} to produce
 *    the 15 color fields by merging the YAML default + role-level
 *    override + per-region override against the 5 ramps.
 * 5. Apply WCAG contrast correction across the 8 known foreground/
 *    background field pairs.
 * 6. Run the style-rules validator and attach any non-fatal
 *    constraint warnings to the result.
 *
 * Mono vs Duo painting is a theme-side concern (handled by the
 * `.apex-page--duo` modifier in `apex-variables-regions.css`); the
 * scheme engine only produces one `background` value per region.
 *
 * Polarity (which YAML block `light:` vs `dark:` applies per region)
 * is documented in `docs/architecture/scheme-layer-application.md`
 * (layer 2) and `docs/architecture/scheme-rules-reference.md` §9.
 *
 * @package Drupal\apex_schemes\Service\SchemeEngine
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeColorGenerator implements SchemeColorGeneratorInterface {

  /**
   * Default role applied when a region has no explicit role.
   */
  private const DEFAULT_ROLE = 'reading_area';

  /**
   * Content-band regions whose background cascades from main_container.
   *
   * The top, main and bottom bands (plus content_above/below and the
   * sidebars) read as one content shell: unless they pin their own
   * background they inherit main_container's, instead of the per-region
   * "every background distinct" ramp in role_tone_mappings.yml. Footer
   * is intentionally excluded — it keeps its own tone (and its mixed-
   * mode dark banding). `content` is excluded because it pins its own
   * white card; `main_container` is the source, not a target.
   *
   * @var array<int, string>
   */
  private const BAND_REGIONS = [
    'top_container',
    'top_first',
    'top_second',
    'top_third',
    'content_above',
    'sidebar_first',
    'sidebar_second',
    'content_below',
    'bottom_container',
    'bottom_first',
    'bottom_second',
    'bottom_third',
    'bottom_fourth',
  ];

  /**
   * Regions rendered DARK in mixed mode (per-region polarity).
   *
   * Mixed mode is not a per-area rule — the header is light while its
   * own nav is dark, in the same area — so polarity is declared per
   * region. Mix = a light reading path + a dark main-nav pair + a dark
   * footer block. Every region NOT listed here is light in mixed mode.
   * See docs/requirements/color-scheme-contract.md § Modes & polarity.
   *
   * @var array<int, string>
   */
  private const MIX_DARK_REGIONS = [
    'nav_primary',
    'nav_offcanvas',
    'bottom_container',
    'bottom_first',
    'bottom_second',
    'bottom_third',
    'bottom_fourth',
    'footer_container',
    'footer_first',
    'footer_second',
    'footer_third',
    'nav_footer',
    'copyright',
  ];

  /**
   * WCAG contrast pairs to validate after generation.
   *
   * Each pair: [foreground_field, background_field, min_ratio].
   *
   * @var array<int, array{string, string, float}>
   */
  private const CONTRAST_PAIRS = [
    ['text', 'background', 4.5],
    ['heading', 'background', 4.5],
    ['link', 'background', 4.5],
    ['link_hover', 'background', 4.5],
    ['menu_link_text', 'menu_link_bg', 4.5],
    ['menu_link_text_hover', 'menu_link_bg_hover', 4.5],
    ['button_text', 'button_bg', 4.5],
    ['button_text_hover', 'button_bg_hover', 4.5],
  ];

  /**
   * Constructs a SchemeColorGenerator.
   *
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParserInterface $parser
   *   Validates and normalizes v3 scheme templates.
   * @param \Drupal\apex\Service\RegionsProviderInterface $regionsProvider
   *   Canonical region metadata (role, ui_group, group).
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   Color math for WCAG validation and auto-correction.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\OklchTonalRampBuilderInterface $rampBuilder
   *   Expands one hex into a 22-step OKLCH lightness ramp.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\RoleToneMapperInterface $roleToneMapper
   *   Maps role + area_tone + region_id to the 15 color fields by
   *   walking the YAML role/tone rules against the 5 ramps.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidatorInterface $styleRulesValidator
   *   Reports violations of the APEX style rules.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\BackgroundFirstFieldDeriverInterface $fieldDeriver
   *   Background-first foreground deriver. Computes the 14 non-bg
   *   fields per region against the region's final background, so
   *   text/heading/link/buttons are always contrast-aware against
   *   what the curator actually pinned.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\GroundSetProviderInterface $groundSets
   *   The one source of the 32 grounds and their borders.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssServiceInterface $gradientCss
   *   Asked one question: will this region be painted as a fade? It owns the
   *   faded-role list, which the deriver cannot work out from a single stop.
   */
  public function __construct(
    private readonly SchemeTemplateParserInterface $parser,
    private readonly RegionsProviderInterface $regionsProvider,
    private readonly ColorUtilityInterface $colorUtility,
    private readonly OklchTonalRampBuilderInterface $rampBuilder,
    private readonly RoleToneMapperInterface $roleToneMapper,
    private readonly SchemeStyleRulesValidatorInterface $styleRulesValidator,
    private readonly BackgroundFirstFieldDeriverInterface $fieldDeriver,
    private readonly GroundSetProviderInterface $groundSets,
    private readonly SchemeGradientCssServiceInterface $gradientCss,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $template
   *   The decoded YAML template data (v3 shape).
   * @param string $mode
   *   Page mode: `light`, `dark`, or `mixed`.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   Which ground set supplies the 32 backgrounds and their borders.
   */
  public function generate(
    array $template,
    string $mode = 'mixed',
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): SchemeGenerationResult {
    // Step 1: parse and validate.
    $parseResult = $this->parser->parse($template);
    if (!$parseResult->valid) {
      return SchemeGenerationResult::failure($parseResult->errors);
    }
    $tmpl = $parseResult->template;
    $curator = is_array($tmpl['curator'] ?? NULL) ? $tmpl['curator'] : [];
    $paletteInput = is_array($curator['palette'] ?? NULL)
      ? $curator['palette']
      : [];
    // Step 2: build 5 ramps from the template's 5 palette colors.
    $palettes = [];
    foreach (PaletteRole::keys() as $key) {
      $hex = $paletteInput[$key] ?? NULL;
      if (!is_string($hex) || $hex === '') {
        return SchemeGenerationResult::failure([
          sprintf('Template palette is missing required key "%s".', $key),
        ]);
      }
      $palettes[$key] = $this->rampBuilder->build($hex);
    }

    // The ground set, resolved once. Empty is a real answer (Random, or an
    // unreadable reference): each region then keeps the ground its ramp
    // derived. The template supplies colors only.
    $primaryHex = $paletteInput[PaletteRole::Primary->value] ?? '';
    $grounds = !is_string($primaryHex)
      ? GroundSurfaces::none()
      : $this->groundSets->groundsFor($groundSet, $mode, $primaryHex);
    $groundBackgrounds = $grounds->backgrounds;
    $groundBorders = $grounds->borders;

    // Step 3: normalize mode and resolve per-ui_group area tones.
    $mode = $this->normalizeMode($mode);
    $areaTones = $this->getAreaTonesForMode($mode);

    // Step 4: walk regions and ask the role tone mapper for each
    // region's 15 color fields, then apply any curator pins.
    $regions = $this->regionsProvider->getRegions();
    $scheme = [];
    $pinned = [];
    $warnings = [];
    // Region ID => role, kept for the post-cascade foreground re-derivation.
    $regionRoles = [];

    // Region IDs are array keys, so PHP int-ifies a numeric-looking one; the
    // values are a mapping by config schema (apex.schema.yml:6-11).
    foreach ($regions as $regionId => $regionData) {
      if (!is_string($regionId)) {
        continue;
      }

      $role = is_string($regionData['role'] ?? NULL)
        ? $regionData['role']
        : self::DEFAULT_ROLE;
      $regionRoles[$regionId] = $role;
      $uiGroup = is_string($regionData['ui_group'] ?? NULL)
        ? $regionData['ui_group']
        : 'content_area';
      $areaTone = $this->resolveAreaToneForRegion(
        $regionId,
        $uiGroup,
        $mode,
        $areaTones,
      );

      // (a) Only `background` is kept from the role/tone mapper; step (c)
      // replaces the 14 foregrounds.
      $mapped = $this->roleToneMapper->mapToFields(
        $role,
        $areaTone,
        $palettes,
        $regionId,
      );

      // (b) The ground set replaces the derived background: one owner.
      $regionPins = [];
      if (isset($groundBackgrounds[$regionId])) {
        $mapped['background'] = $groundBackgrounds[$regionId];
      }

      // (c) Background-first derivation of the 14 foregrounds, from one stop
      // (a region's surface is one color).
      $derivStops = [
        is_string($mapped['background'] ?? NULL)
          ? $mapped['background']
          : '#ffffff',
      ];
      $foregrounds = $this->fieldDeriver->deriveFields(
        $derivStops,
        $paletteInput,
        $role,
        // The deriver cannot detect a gradient from one stop; under
        // `GroundSet::Gradient` some roles are faded and their menu must paint
        // nothing rather than the flat ground beneath.
        $this->gradientCss->fadesRole($role, $groundSet),
      );
      foreach ($foregrounds as $field => $hex) {
        $mapped[$field] = $hex;
      }

      // (c2) Published borders are contrast-targeted (1.40:1 against their
      // surface); the deriver's fixed okL shift cannot hold that ratio, so
      // borders come from the reference along with the grounds.
      if (isset($groundBorders[$regionId])) {
        $mapped['border'] = $groundBorders[$regionId];
      }

      // (d) A published ground is recorded as a pin: step 4b would otherwise
      // overwrite it with main_container's background, and step 5 would
      // nudge it for contrast. Grounds are the only pins now.
      if ($groundBackgrounds !== [] || $groundBorders !== []) {
        foreach (['background' => $groundBackgrounds, 'border' => $groundBorders] as $field => $set) {
          if (isset($set[$regionId])) {
            $regionPins[$field] = $set[$regionId];
          }
        }
      }

      $scheme[$regionId] = $mapped;
      if ($regionPins !== []) {
        $pinned[$regionId] = $regionPins;
      }
    }

    // Step 4b: structural cascades (content bands, off-canvas nav). Ink is
    // not cascaded. A region whose background moved re-derives its
    // foregrounds against the new surface.
    $changedRegions = $this->applyInheritanceCascade($scheme, $pinned, $mode);
    foreach ($changedRegions as $regionId) {
      $bg = is_string($scheme[$regionId]['background'] ?? NULL)
        ? $scheme[$regionId]['background']
        : '#ffffff';
      $foregrounds = $this->fieldDeriver->deriveFields(
        [$bg],
        $paletteInput,
        $regionRoles[$regionId] ?? self::DEFAULT_ROLE,
        // `menu_link_bg` is re-derived too, so the cascade does not undo
        // the gradient menu ground.
        $this->gradientCss->fadesRole(
          $regionRoles[$regionId] ?? self::DEFAULT_ROLE,
          $groundSet,
        ),
      );
      $regionPins = $pinned[$regionId] ?? [];
      foreach ($foregrounds as $field => $hex) {
        if (!isset($regionPins[$field])) {
          $scheme[$regionId][$field] = $hex;
        }
      }
    }

    // Step 5: WCAG validation. Derived foregrounds are nudged; pinned values
    // never; a failure on a pinned background is a warning, not an error.
    $contrastErrors = [];
    $this->validateAndCorrectWcag(
      $scheme,
      $pinned,
      $warnings,
      $contrastErrors,
    );

    if (!empty($contrastErrors)) {
      return SchemeGenerationResult::failure($contrastErrors);
    }

    // Step 6: assemble metadata + run the style-rules validator.
    $metadata = [
      'id' => $tmpl['id'],
      'name' => $tmpl['name'] ?? $tmpl['id'],
      'category' => $tmpl['category'] ?? 'miscellaneous',
      'description' => $tmpl['description'] ?? '',
      'mode' => $mode,
      'palette' => $paletteInput,
    ];

    return $this->finalizeResult($scheme, $metadata, $warnings);
  }

  /**
   * {@inheritdoc}
   */
  public function contrastPairs(): array {
    return array_map(
      static fn(array $pair): array => [
        'text' => $pair[0],
        'ground' => $pair[1],
        'min_ratio' => $pair[2],
      ],
      self::CONTRAST_PAIRS,
    );
  }

  /**
   * Applies the two structural background cascades over the scheme.
   *
   * Ink is not cascaded: each region derives its own from its background.
   * Only two structural relationships are enforced:
   *
   * 1. Each {@see self::BAND_REGIONS} region that pinned no background takes
   *    main_container's background, so the content column reads as one
   *    shell. In mixed mode the dark bottom bands are skipped.
   * 2. `nav_offcanvas` mirrors `nav_primary`'s background unless pinned.
   *
   * Other backgrounds keep their pins or role-tone tone. Step 5 re-validates
   * every shared background for WCAG.
   *
   * @param array<string, array<string, string>> $scheme
   *   The resolved scheme, modified in place.
   * @param array<string, array<string, string>> $pinned
   *   Region ID => (field => hex) for every curator pin. A pinned
   *   field is never overwritten by the cascade.
   * @param string $mode
   *   Normalized mode: light | dark | mixed. In mixed mode the dark
   *   bottom bands are NOT chained off the (light) main_container.
   *
   * @return array<int, string>
   *   Region IDs whose background this changed — the caller must
   *   re-derive their foregrounds against the new surface (the ink was
   *   first derived against the pre-cascade background).
   */
  private function applyInheritanceCascade(
    array &$scheme,
    array $pinned,
    string $mode,
  ): array {
    $changed = [];

    // Edge 1: a region has one surface, so only `background` is copied.
    // Never emit `background_outer`: it is not in the region_colors schema,
    // and apex_theme derives `--r-background-outer` itself in Duo mode.
    $shellSolid = $scheme['main_container']['background'] ?? NULL;
    if ($shellSolid !== NULL) {
      foreach (self::BAND_REGIONS as $regionId) {
        if (!isset($scheme[$regionId])) {
          continue;
        }
        // In mixed mode the bottom bands are dark chrome (see
        // MIX_DARK_REGIONS) while main_container stays light — so they
        // must NOT chain off it. Only same-tone bands inherit the shell.
        if ($mode === 'mixed'
          && in_array($regionId, self::MIX_DARK_REGIONS, TRUE)) {
          continue;
        }
        // A region that pinned its background owns its surface — skip.
        if (isset($pinned[$regionId]['background'])) {
          continue;
        }
        $scheme[$regionId]['background'] = $shellSolid;
        $changed[] = $regionId;
      }
    }

    // Edge 2: the off-canvas nav mirrors the canonical nav_primary.
    if (isset($scheme['nav_primary']['background'], $scheme['nav_offcanvas'])
      && !isset($pinned['nav_offcanvas']['background'])) {
      $scheme['nav_offcanvas']['background']
        = $scheme['nav_primary']['background'];
      $changed[] = 'nav_offcanvas';
    }

    return array_values(array_unique($changed));
  }

  /**
   * Runs the style-rules validator and wraps the result as a success.
   *
   * @param array<string, array<string, string>> $scheme
   *   The resolved 32x15 scheme after WCAG correction.
   * @param array<string, mixed> $metadata
   *   Template identity metadata (id, name, category, description,
   *   mode, palette).
   * @param array<int, string> $warnings
   *   WCAG correction warnings accumulated so far.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult
   *   A successful result with constraint warnings attached.
   */
  private function finalizeResult(
    array $scheme,
    array $metadata,
    array $warnings,
  ): SchemeGenerationResult {
    $constraintWarnings = $this->styleRulesValidator->validate($scheme);

    return SchemeGenerationResult::success(
      $scheme,
      $metadata,
      $warnings,
      $constraintWarnings,
    );
  }

  /**
   * Normalizes the mode string, defaulting to 'mixed'.
   *
   * @param string $mode
   *   Caller-supplied mode (might be untrusted).
   *
   * @return string
   *   One of 'light' | 'dark' | 'mixed'.
   */
  private function normalizeMode(string $mode): string {
    return SchemeMode::coerce($mode)->value;
  }

  /**
   * Resolves light vs dark YAML block for one region.
   *
   * Most regions follow their `ui_group` tone from
   * {@see self::getAreaTonesForMode()}. Exceptions are documented in
   * `scheme-rules-reference.md` §9 (mixed mode banding).
   *
   * @param string $regionId
   *   Canonical region machine name.
   * @param string $uiGroup
   *   Region ui_group from `apex.regions.yml`.
   * @param string $mode
   *   Normalized mode: light | dark | mixed.
   * @param array<string, string> $areaTones
   *   Map from {@see self::getAreaTonesForMode()}.
   *
   * @return string
   *   'light' or 'dark' — selects `light:` vs `dark:` in
   *   `role_tone_mappings.yml`.
   */
  private function resolveAreaToneForRegion(
    string $regionId,
    string $uiGroup,
    string $mode,
    array $areaTones,
  ): string {
    // Mixed mode is per-region, not per-area (header light, its nav
    // dark). apex_page is not in MIX_DARK_REGIONS, so it stays light —
    // the page canvas is always the light reading ground.
    if ($mode === 'mixed') {
      return in_array($regionId, self::MIX_DARK_REGIONS, TRUE)
        ? 'dark'
        : 'light';
    }
    // Light and dark modes are single-tone across every area.
    return $areaTones[$uiGroup] ?? 'light';
  }

  /**
   * Maps a scheme mode to per-`ui_group` area tones.
   *
   * Only **light** and **dark** are single-tone across every area and
   * resolved from this map. **mixed** is per-region (see
   * {@see self::MIX_DARK_REGIONS} and {@see self::resolveAreaToneForRegion()}),
   * so its entry here is the light reading ground that per-region
   * darkening is applied on top of.
   *
   * @param string $mode
   *   One of 'light' | 'dark' | 'mixed' (already normalized).
   *
   * @return array<string, string>
   *   ui_group => 'light' | 'dark'.
   */
  private function getAreaTonesForMode(string $mode): array {
    $tone = $mode === 'dark' ? 'dark' : 'light';
    return [
      'header_area' => $tone,
      'top_area' => $tone,
      'content_area' => $tone,
      'bottom_area' => $tone,
      'footer_area' => $tone,
    ];
  }

  /**
   * Validates WCAG contrast pairs and auto-corrects failures in place.
   *
   * Walks every region and every contrast pair from
   * {@see SchemeColorGenerator::CONTRAST_PAIRS}; when a pair fails the
   * minimum ratio, the foreground value is nudged via
   * `ColorUtility::ensureContrast()` and a warning is recorded.
   *
   * Pinned fields are never mutated:
   *
   * - Derived foreground and background: nudge the foreground; if the
   *   background sits in the WCAG dead zone (around OKLCH L 0.5) record a
   *   hard error.
   * - Derived foreground, pinned background: nudge the foreground; an
   *   unreachable dead zone is a warning.
   * - Pinned foreground: leave it; a failure is a warning.
   *
   * @param array<string, array<string, string>> &$scheme
   *   The full scheme, modified in place.
   * @param array<string, array<string, string>> $pinned
   *   Map of region ID => (field => hex) for every curator pin.
   *   Any field listed here is inviolate.
   * @param array<int, string> &$warnings
   *   Warning list, appended in place — successful corrections AND
   *   unsatisfiable pinned pairs land here.
   * @param array<int, string> &$errors
   *   Error list, appended in place — only populated for derived-
   *   vs-derived dead-zone failures.
   */
  private function validateAndCorrectWcag(
    array &$scheme,
    array $pinned,
    array &$warnings,
    array &$errors,
  ): void {
    foreach ($scheme as $regionId => &$colors) {
      // Domain guard: key types are not provable at runtime.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($regionId)) {
        continue;
      }
      $regionPinned = $pinned[$regionId] ?? [];
      foreach (self::CONTRAST_PAIRS as [$fg, $bgField, $ratio]) {
        if (
          !isset($colors[$fg])
          || !isset($colors[$bgField])
        ) {
          continue;
        }
        if ($colors[$fg] === 'transparent') {
          continue;
        }
        $bgValue = $colors[$bgField];
        if (
          $bgValue === 'transparent'
          && ($bgField === 'menu_link_bg' || $bgField === 'menu_link_bg_hover')
          && isset($colors['background'])
          && $colors['background'] !== 'transparent'
        ) {
          // Menu fields inherit transparent backgrounds; contrast must
          // be checked against the region surface (same as link text).
          $bgValue = $colors['background'];
        }
        if ($bgValue === 'transparent') {
          continue;
        }
        if ($this->colorUtility->meetsContrastRequirement(
          $colors[$fg],
          $bgValue,
          $ratio,
        )) {
          continue;
        }

        $fgPinned = isset($regionPinned[$fg]);
        $bgPinned = isset($regionPinned[$bgField]);

        if ($fgPinned) {
          // Pinned foreground. Respect the curator's choice.
          $warnings[] = sprintf(
            '%s.%s: pinned value %s does not reach %s:1 against %s (%s). Left as-is per curator policy.',
            $regionId,
            $fg,
            $colors[$fg],
            $ratio,
            $bgField,
            $bgValue,
          );
          continue;
        }

        $original = $colors[$fg];
        $corrected = $this->colorUtility->ensureContrast(
          $colors[$fg],
          $bgValue,
          $ratio,
        );

        if (!$this->colorUtility->meetsContrastRequirement(
          $corrected,
          $bgValue,
          $ratio,
        )) {
          $message = sprintf(
            '%s.%s: cannot reach %s:1 against %s (%s). Background sits in the WCAG dead zone — nudge its OKLCH lightness away from L=0.5.',
            $regionId,
            $fg,
            $ratio,
            $bgField,
            $bgValue,
          );
          if ($bgPinned) {
            // Curator owns this background — warn and ship.
            $warnings[] = $message;
          }
          else {
            // Derivation produced the background — hard error.
            $errors[] = $message;
          }
          continue;
        }

        $colors[$fg] = $corrected;
        $warnings[] = sprintf(
          '%s.%s: adjusted %s to %s for %s:1 contrast against %s.',
          $regionId,
          $fg,
          $original,
          $corrected,
          $ratio,
          $bgField,
        );
      }
    }
  }

}
