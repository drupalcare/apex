<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Component\Utility\Color;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Symfony\Component\Yaml\Yaml;

/**
 * Provides form elements for color scheme selection.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeFormBuilder implements ColorSchemeFormBuilderInterface {

  /**
   * Display order for scheme picker category groups.
   *
   * @var list<string>
   */
  private const CATEGORY_ORDER = [
    'government',
    'enterprise',
    'healthcare',
    'technology',
    'creative',
    'nonprofit',
    'media',
    'ecommerce',
    'higher-education',
    'neutral',
    'events',
    'custom',
    // Last, behind the separator `picker.css` draws: signature schemes are a
    // different kind (finished style sheets that Page mode and Region
    // backgrounds do not touch), so the ordinary case comes first.
    'signature',
  ];

  /**
   * Constructs a ColorSchemeFormBuilder service.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $schemeRegistry
   *   The color scheme registry service.
   * @param \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry
   *   The APEX feature registry (used to check if apex_ai_gateway is enabled).
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Module extension list used to resolve the apex_schemes path for
   *   scanning scheme templates.
   * @param \Drupal\apex_color\Service\Color\ColorUtilityInterface $colorUtility
   *   Color math — used to derive contrast_level per scheme.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiator
   *   Owns rule precedence. Asked here for the enabled rules so the
   *   picker can say when one of them outranks it.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface $modeOptions
   *   The shared page-mode control, also used by the scheme create form.
   * @param \Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface $groundSetOptions
   *   The shared Region backgrounds control, likewise.
   */
  public function __construct(
    private readonly ColorSchemeRegistryInterface $schemeRegistry,
    private readonly ApexFeatureRegistryInterface $registry,
    private readonly TranslationInterface $stringTranslation,
    private readonly ModuleExtensionList $moduleList,
    private readonly ColorUtilityInterface $colorUtility,
    private readonly ColorSchemeNegotiatorInterface $negotiator,
    private readonly SchemeModeOptionsInterface $modeOptions,
    private readonly GroundSetOptionsInterface $groundSetOptions,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, mixed>
   *   A Drupal Form API details element for the predefined schemes.
   */
  public function buildColorSchemesSection(
    ?string $currentScheme,
    ?string $currentSchemeMode = 'light',
    ?string $currentGroundSet = '',
  ): array {
    $section = [
      '#type' => 'details',
      '#title' => $this->stringTranslation->translate('Predefined Color Schemes'),
      '#description' => $this->stringTranslation->translate('Select a predefined color scheme to apply to your site. Color schemes provide a cohesive set of colors for all theme regions.'),
      '#open' => !empty($currentScheme),
      '#attributes' => [
        'class' => ['apex-color-schemes-section'],
      ],
    ];

    $section['admin_links'] = $this->buildAdminLinks();

    $rows = $this->buildSchemePickerRows();
    $grouped = $this->groupSchemesForPicker($rows);

    // Page mode is a render choice, not a filter: the same five colors
    // produce all three modes. One select shared with the scheme create form.
    $modeValue = SchemeMode::coerce(
      $currentSchemeMode,
      SchemeMode::Light,
    )->value;

    // Built by the same shared services as the scheme create form. Passed as
    // the picker's `#controls`, rendered under the search and above the list;
    // `#parents` keeps them top-level values.
    $controls = [
      'schemes__mode' => $this->modeOptions->element(
        $modeValue,
        $this->stringTranslation->translate('Page mode'),
      ) + [
        '#parents' => ['schemes__mode'],
        '#attributes' => ['class' => ['apex-scheme-mode-select']],
      ],
      'schemes__ground_set' => $this->groundSetOptions->element(
        $currentGroundSet,
      ) + [
        '#parents' => ['schemes__ground_set'],
      ],
    ];

    // The two controls look global but a custom scheme ignores them (it is
    // one style sheet with its answers fixed at creation), so the note is
    // shown when the site has custom schemes. Tested against the flat rows,
    // since $grouped has no category keys.
    $hasCustom = FALSE;
    foreach ($rows as $row) {
      if (($row['category'] ?? NULL) === 'custom') {
        $hasCustom = TRUE;
        break;
      }
    }

    // A signature scheme is a finished style sheet, so the two controls do not
    // apply to it. Disabled server-side, not with '#states' (client-only, so
    // inputs would still POST): Drupal restores a disabled element's
    // '#default_value' on submit, so the stored answers pause and return
    // untouched. Derived from $rows to agree with the list on screen.
    $activeIsSignature = FALSE;
    if (is_string($currentScheme) && $currentScheme !== '') {
      foreach ($rows as $row) {
        if (($row['id'] ?? NULL) === $currentScheme) {
          $activeIsSignature = ($row['kind'] ?? NULL) === 'signature';
          break;
        }
      }
    }

    if ($activeIsSignature) {
      foreach (['schemes__mode', 'schemes__ground_set'] as $key) {
        $controls[$key]['#disabled'] = TRUE;
      }

      $controls['signature_note'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['apex-message', 'apex-message--info'],
        ],
        '#weight' => 19,
        'text' => [
          '#markup' => $this->stringTranslation->translate('A signature scheme is a finished design, not a generated one, so Page mode and Region backgrounds do not apply and are switched off. Your saved answers to both are kept and return the moment you choose a generated scheme again.'),
        ],
      ];
    }

    if ($hasCustom) {
      $controls['custom_note'] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['apex-message', 'apex-message--info'],
        ],
        '#weight' => 20,
        'text' => [
          '#markup' => $this->stringTranslation->translate('Page mode and Region backgrounds apply to the predefined schemes only. A custom scheme carries its own answers to both, chosen when it was created, and these two controls will not change it — edit it on its own page instead.'),
        ],
      ];
    }

    $section['schemes__active'] = [
      '#type' => 'apex_scheme_picker',
      '#title' => $this->stringTranslation->translate('Color scheme'),
      '#default_value' => $currentScheme ?? ApexSchemesDefaults::ACTIVE,
      '#parents' => ['schemes__active'],
      '#grouped_schemes' => $grouped,
      '#controls' => $controls,
      // A signature scheme grays the two selects as the visitor picks it;
      // the server-side '#disabled' above is the enforcement.
      '#kind_gated_controls' => ['schemes__mode', 'schemes__ground_set'],
      '#gated_kinds' => ['signature'],
      '#gated_effect' => 'disable',
      '#attributes' => [
        'class' => ['apex-scheme-picker-element'],
      ],
    ];

    $section['scheme_info'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-scheme-info', 'apex-message', 'apex-message--info'],
      ],
      'text' => [
        '#markup' => $this->stringTranslation->translate('Individual region colors override the color scheme values. To use only the color scheme, clear any custom region colors.'),
      ],
    ];

    $override = $this->buildRuleOverrideWarning();
    if ($override !== []) {
      $section['scheme_rule_override'] = $override;
    }

    return $section;
  }

  /**
   * {@inheritdoc}
   */
  public function schemePickerGroups(): array {
    return $this->groupSchemesForPicker($this->buildSchemePickerRows());
  }

  /**
   * Warns that a color scheme rule outranks this picker.
   *
   * A rule wins over `schemes__active` on every page it matches, which
   * otherwise looks like a save that did nothing.
   *
   * Shown whenever an enabled rule exists, not only when one matches the
   * current request: this is an admin page, so a conditional front-end rule
   * would not match here.
   *
   * @return array<string, mixed>
   *   A render array, or an empty array when no rule can override.
   */
  private function buildRuleOverrideWarning(): array {
    $rules = $this->negotiator->getOverridingRules();
    if ($rules === []) {
      return [];
    }

    $items = [];
    foreach ($rules as $rule) {
      $schemeId = $rule->getSchemeId();
      if ($schemeId === NULL || $schemeId === '') {
        continue;
      }

      // No conditions: matches every request, so the picker can never win.
      $items[] = count($rule->getVisibilityConditions()) === 0
        ? $this->stringTranslation->translate(
          '@rule forces @scheme on every page.',
          [
            '@rule' => $this->ruleLabel($rule),
            '@scheme' => $this->schemeLabel($schemeId),
          ],
        )
        : $this->stringTranslation->translate(
          '@rule forces @scheme on pages matching its conditions.',
          [
            '@rule' => $this->ruleLabel($rule),
            '@scheme' => $this->schemeLabel($schemeId),
          ],
        );
    }

    if ($items === []) {
      return [];
    }

    return [
      '#type' => 'container',
      '#weight' => -100,
      '#attributes' => [
        'class' => [
          'apex-scheme-info',
          'apex-message',
          'apex-message--warning',
        ],
      ],
      'text' => [
        '#markup' => $this->stringTranslation->translate(
          'A color scheme rule overrides the selection below. Saving a different scheme here will not change those pages.',
        ),
      ],
      'rules' => [
        '#theme' => 'item_list',
        '#items' => $items,
      ],
      'manage' => [
        '#type' => 'link',
        '#title' => $this->stringTranslation->translate(
          'Manage color scheme rules',
        ),
        '#url' => Url::fromRoute('entity.color_scheme_rule.collection'),
      ],
    ];
  }

  /**
   * A rule's human label, falling back to its id.
   *
   * @param \Drupal\apex_schemes\ColorSchemeRuleInterface $rule
   *   The rule.
   *
   * @return string
   *   The label.
   */
  private function ruleLabel(ColorSchemeRuleInterface $rule): string {
    $label = $rule->label();

    return is_string($label) && $label !== ''
      ? $label
      : (string) $rule->id();
  }

  /**
   * A scheme's human label, falling back to the raw id.
   *
   * Rules store a custom scheme with a `custom:` prefix while the
   * registry keys it bare, so the prefix is stripped before lookup.
   *
   * @param string $schemeId
   *   The scheme id as the rule stores it.
   *
   * @return string
   *   The label to show.
   */
  private function schemeLabel(string $schemeId): string {
    $bareId = str_starts_with($schemeId, 'custom:')
      ? substr($schemeId, 7)
      : $schemeId;

    $scheme = $this->schemeRegistry->getScheme($bareId);
    $label = $scheme['label'] ?? NULL;

    return is_string($label) && $label !== '' ? $label : $bareId;
  }

  /**
   * Builds flat scheme rows for the picker (merged registry + palette stub).
   *
   * @return list<array<string, mixed>>
   *   One row per scheme: id, name, category, palette, description_line,
   *   search_text, swatches, kind. Color, contrast and tag words are folded
   *   into search_text, the only field the client searches.
   */
  private function buildSchemePickerRows(): array {
    $templateById = $this->loadSchemePalettes();

    $rows = [];
    foreach ($this->schemeRegistry->getAllSchemesByCategory() as $category => $schemes) {
      if (!is_string($category) || !is_array($schemes)) {
        continue;
      }
      foreach ($schemes as $id => $meta) {
        if (!is_string($id) || !is_array($meta)) {
          continue;
        }
        $tmpl = $templateById[$id] ?? [];
        // A provider that knows its own colors wins over the template scan;
        // custom schemes have no template and would render the gray fallback.
        $palette = self::isPalette($meta['palette'] ?? NULL)
          ? $meta['palette']
          : ($tmpl['palette'] ?? PaletteRole::NEUTRAL_FALLBACK);
        $name = isset($tmpl['name']) && is_string($tmpl['name'])
          ? $tmpl['name']
          : (string) ($meta['label'] ?? $id);
        // Same precedence for the description: a signature scheme ships no
        // template YAML and would render a blank line.
        $descOwn = is_string($meta['description'] ?? NULL)
          ? trim(preg_replace('/\s+/', ' ', $meta['description']) ?? '')
          : '';
        $descRaw = isset($tmpl['description']) && is_string($tmpl['description'])
          ? trim(preg_replace('/\s+/', ' ', $tmpl['description']) ?? '')
          : '';
        $descriptionLine = $descOwn !== '' ? $descOwn : $descRaw;
        $colorTags = $this->deriveColorTags($palette);
        $swatches = $this->buildSwatches($palette);
        $contrastLevel = is_string($tmpl['contrast_level'] ?? NULL)
          ? $tmpl['contrast_level']
          : 'AA';
        $curatorTags = is_array($tmpl['tags'] ?? NULL) ? $tmpl['tags'] : [];

        // Color family and contrast level must be searchable by typing.
        // deriveColorTags() returns a space-separated string, used as one part.
        $searchParts = [
          $name,
          $category,
          $descriptionLine,
          $contrastLevel,
          $colorTags,
        ];
        // The Solo category a signature scheme came from; search is the only
        // way to reach it, as all sit in one `signature` group.
        if (is_string($meta['solo_category'] ?? NULL)) {
          $searchParts[] = str_replace('-', ' ', $meta['solo_category']);
        }
        foreach ($curatorTags as $list) {
          if (is_array($list)) {
            foreach ($list as $t) {
              if (is_string($t)) {
                $searchParts[] = $t;
              }
            }
          }
        }
        $searchBlob = mb_strtolower(implode(' ', $searchParts));

        $rows[] = [
          'id' => $id,
          'name' => $name,
          'category' => $category,
          'palette' => $palette,
          'description_line' => $descriptionLine,
          'search_text' => $searchBlob,
          'swatches' => $swatches,
          // Lets picker.js gray the generator selects for a `signature` row;
          // enforcement stays server-side.
          'kind' => is_string($meta['type'] ?? NULL) ? $meta['type'] : 'predefined',
        ];
      }
    }

    return $rows;
  }

  /**
   * Loads curated palette metadata from scheme_templates YAML files.
   *
   * Walks `{apex_schemes}/scheme_templates/*\/*.yml` and extracts the v3
   * palette, name, description, and category for every shipped scheme.
   *
   * @return array<string, array<string, mixed>>
   *   Map keyed by scheme id; each value has keys `name`, `category`,
   *   `description`, `palette`.
   */
  private function loadSchemePalettes(): array {
    $modulePath = $this->moduleList->getPath('apex_schemes');
    $templatesDir = $modulePath . '/scheme_templates';
    if (!is_dir($templatesDir)) {
      return [];
    }

    $map = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $templatesDir,
        \FilesystemIterator::SKIP_DOTS,
      ),
    );
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo) {
        continue;
      }
      if ($file->getExtension() !== 'yml') {
        continue;
      }
      try {
        $parsed = Yaml::parseFile($file->getPathname());
      }
      catch (\Throwable) {
        continue;
      }
      if (!is_array($parsed)) {
        continue;
      }
      if (!isset($parsed['id']) || !is_string($parsed['id'])) {
        continue;
      }
      $curator = is_array($parsed['curator'] ?? NULL)
        ? $parsed['curator']
        : [];
      $rawPalette = is_array($curator['palette'] ?? NULL)
        ? $curator['palette']
        : NULL;
      if ($rawPalette === NULL) {
        continue;
      }
      $palette = [];
      foreach (PaletteRole::NEUTRAL_FALLBACK as $role => $_) {
        if (
          isset($rawPalette[$role])
          && is_string($rawPalette[$role])
        ) {
          $palette[$role] = $rawPalette[$role];
        }
      }
      $palette = $palette !== [] ? $palette : PaletteRole::NEUTRAL_FALLBACK;
      $regions = is_array($curator['regions'] ?? NULL)
        ? $curator['regions']
        : [];
      $tags = $this->extractCuratorTags(
        is_array($curator['tags'] ?? NULL) ? $curator['tags'] : [],
      );
      $map[$parsed['id']] = [
        'name' => is_string($parsed['name'] ?? NULL)
          ? $parsed['name']
          : $parsed['id'],
        'category' => is_string($parsed['category'] ?? NULL)
          ? $parsed['category']
          : '',
        'description' => is_string($parsed['description'] ?? NULL)
          ? $parsed['description']
          : '',
        'palette' => $palette,
        'contrast_level' => $this->deriveContrastLevel($palette),
        'polarity' => $this->derivePolarity($regions),
        'tags' => $tags,
      ];
    }
    return $map;
  }

  /**
   * Normalizes the curator.tags raw YAML data for picker consumption.
   *
   * Returns `dimension => list<string>` with blanks and duplicates dropped;
   * dimensions outside the allowlist are ignored.
   *
   * @param array<string, mixed> $raw
   *   The raw `curator.tags` block.
   *
   * @return array<string, array<int, string>>
   *   Dimension => list of tag values.
   */
  private function extractCuratorTags(array $raw): array {
    $dimensions = ['mood', 'style', 'saturation', 'use_case'];
    $out = [];
    foreach ($dimensions as $dim) {
      if (!isset($raw[$dim])) {
        continue;
      }
      $value = $raw[$dim];
      $values = is_array($value) ? $value : [$value];
      $clean = [];
      foreach ($values as $tag) {
        if (is_string($tag) && $tag !== '') {
          $clean[] = $tag;
        }
      }
      if ($clean !== []) {
        $out[$dim] = array_values(array_unique($clean));
      }
    }
    return $out;
  }

  /**
   * Derives the WCAG contrast level reached by a palette.
   *
   * AAA when primary, accent and the ink_dark/ink_light pair all reach 7:1;
   * otherwise AA (the parser and generator already enforce AA).
   *
   * @param array<string, string> $palette
   *   Role => hex.
   *
   * @return string
   *   Either 'AAA' or 'AA'.
   */
  private function deriveContrastLevel(array $palette): string {
    $primary = $palette['primary'] ?? NULL;
    $accent = $palette['accent'] ?? NULL;
    $nl = $palette['ink_light'] ?? NULL;
    $nd = $palette['ink_dark'] ?? NULL;
    if (
      !is_string($primary)
      || !is_string($accent)
      || !is_string($nl)
      || !is_string($nd)
    ) {
      return 'AA';
    }
    $ratios = [
      $this->colorUtility->calculateContrastRatio($primary, $nl),
      $this->colorUtility->calculateContrastRatio($accent, $nl),
      $this->colorUtility->calculateContrastRatio($nd, $nl),
    ];
    foreach ($ratios as $ratio) {
      if ($ratio < 7.0) {
        return 'AA';
      }
    }
    return 'AAA';
  }

  /**
   * Derives the scheme's polarity strictly from the apex_page tag.
   *
   * The curator's `apex_page` mode tag is the single source of truth:
   * `[light]`, `[dark]`, `[mixed]` (or equivalently `[light, dark]`). An
   * untagged scheme defaults to `light`.
   *
   * @param array<string, mixed> $regions
   *   The raw `curator.regions` block from the YAML.
   *
   * @return string
   *   'light', 'dark', or 'mixed'.
   */
  private function derivePolarity(array $regions): string {
    $pageEntries = $regions['apex_page'] ?? NULL;
    if (!is_array($pageEntries) || !isset($pageEntries[0]['modes'])) {
      return 'light';
    }
    $modes = $pageEntries[0]['modes'];
    if (!is_array($modes)) {
      return 'light';
    }
    if (in_array('mixed', $modes, TRUE)) {
      return 'mixed';
    }
    $hasLight = in_array('light', $modes, TRUE);
    $hasDark = in_array('dark', $modes, TRUE);
    if ($hasLight && $hasDark) {
      return 'mixed';
    }
    if ($hasDark) {
      return 'dark';
    }
    return 'light';
  }

  /**
   * Groups scheme rows for the picker template.
   *
   * @param list<array<string, mixed>> $rows
   *   Rows from buildSchemePickerRows().
   *
   * @return list<array<string, mixed>>
   *   Groups with keys: label, schemes.
   */
  private function groupSchemesForPicker(array $rows): array {
    $byCat = [];
    foreach ($rows as $row) {
      $cat = $row['category'];
      if (!isset($byCat[$cat])) {
        $byCat[$cat] = [];
      }
      $byCat[$cat][] = $row;
    }

    $ordered = [];
    foreach (self::CATEGORY_ORDER as $cat) {
      if (!empty($byCat[$cat])) {
        $ordered[] = [
          'label' => $this->categoryLabel($cat),
          'schemes' => $byCat[$cat],
          'is_signature' => $cat === 'signature',
        ];
        unset($byCat[$cat]);
      }
    }
    foreach ($byCat as $cat => $list) {
      if (!is_string($cat)) {
        continue;
      }
      $ordered[] = [
        'label' => $this->categoryLabel($cat),
        'schemes' => $list,
        'is_signature' => $cat === 'signature',
      ];
    }

    return $ordered;
  }

  /**
   * Human label for a category machine name.
   */
  private function categoryLabel(string $category): string {
    return match ($category) {
      'higher-education' => (string) $this->stringTranslation->translate('Higher Ed'),
      'ecommerce' => (string) $this->stringTranslation->translate('Ecommerce'),
      default => ucwords(str_replace('-', ' ', $category)),
    };
  }

  /**
   * Checks a provider-supplied palette before it is trusted over a template.
   *
   * Requires all five roles; a half-filled palette would show
   * buildSwatches()'s '#808080' default, which looks like a rendering bug.
   *
   * @param mixed $palette
   *   The candidate value from the scheme registry row.
   *
   * @return bool
   *   TRUE when every swatch role is present as a non-empty string.
   */
  private static function isPalette(mixed $palette): bool {
    if (!is_array($palette)) {
      return FALSE;
    }
    foreach (array_keys(PaletteRole::NEUTRAL_FALLBACK) as $role) {
      $value = $palette[$role] ?? NULL;
      if (!is_string($value) || $value === '') {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Builds swatch metadata for aria labels.
   *
   * @param array<string, string> $palette
   *   Role => hex.
   *
   * @return list<array{hex: string, label: string}>
   *   Ordered swatches.
   */
  private function buildSwatches(array $palette): array {
    $order = PaletteRole::keys();
    $out = [];
    foreach ($order as $role) {
      $hex = $palette[$role] ?? '#808080';
      $out[] = [
        'hex' => $hex,
        'label' => (string) $this->stringTranslation->translate(
          '@role color @hex',
          ['@role' => $role, '@hex' => $hex],
        ),
      ];
    }
    return $out;
  }

  /**
   * Derives space-separated color tags (hue buckets + warm/cool/mono).
   *
   * @param array<string, string> $palette
   *   Role => hex.
   */
  private function deriveColorTags(array $palette): string {
    $tags = [];
    foreach ($palette as $hex) {
      $tags[] = $this->bucketHex($hex);
    }
    $tags = array_unique($tags);

    $chromatic = array_values(array_filter(
      $tags,
      static fn(string $t): bool => !in_array($t, ['gray', 'neutral'], TRUE),
    ));

    if ($chromatic === []) {
      $tags[] = 'mono';
    }
    else {
      $hues = [];
      foreach (PaletteRole::chromaticKeys() as $role) {
        if (!isset($palette[$role])) {
          continue;
        }
        $hsl = $this->hexToHsl($palette[$role]);
        if ($hsl !== NULL && $hsl[1] >= 0.12) {
          $hues[] = $hsl[0];
        }
      }
      if ($hues !== []) {
        $avg = array_sum($hues) / count($hues);
        if ($avg < 0) {
          $avg += 360;
        }
        if (($avg >= 0 && $avg <= 95) || $avg >= 330) {
          $tags[] = 'warm';
        }
        else {
          $tags[] = 'cool';
        }
      }
    }

    sort($tags);
    return implode(' ', array_unique($tags));
  }

  /**
   * Buckets a hex color into a coarse hue family.
   */
  private function bucketHex(string $hex): string {
    $hsl = $this->hexToHsl($hex);
    if ($hsl === NULL) {
      return 'neutral';
    }
    [$h, $s, $l] = $hsl;
    if ($s < 0.08 || $l < 0.04 || $l > 0.96) {
      return $l > 0.55 ? 'neutral' : 'gray';
    }
    if ($l < 0.38 && $h >= 15 && $h <= 55 && $s < 0.45) {
      return 'brown';
    }
    if ($h < 12 || $h >= 348) {
      return 'red';
    }
    if ($h < 38) {
      return 'orange';
    }
    if ($h < 58) {
      return 'yellow';
    }
    if ($h < 165) {
      return 'green';
    }
    if ($h < 200) {
      return 'green';
    }
    if ($h < 265) {
      return 'blue';
    }
    if ($h < 310) {
      return 'purple';
    }
    return 'pink';
  }

  /**
   * Converts #RRGGBB to HSL; H in degrees 0–360, S and L 0–1.
   *
   * @return array{0: float, 1: float, 2: float}|null
   *   Tuple of H, S, L, or NULL when the hex value is invalid.
   */
  private function hexToHsl(string $hex): ?array {
    // trim() first: core's regex accepts a trailing newline that hexToRgb()
    // then mis-parses.
    $hex = ltrim(trim($hex), '#');
    if (!Color::validateHex($hex)) {
      return NULL;
    }
    $rgb = Color::hexToRgb($hex);
    $r = $rgb['red'] / 255;
    $g = $rgb['green'] / 255;
    $b = $rgb['blue'] / 255;
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $l = ($max + $min) / 2;
    $d = $max - $min;
    if ($d < 1.0E-10) {
      return [0.0, 0.0, $l];
    }
    $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
    if (abs($max - $r) < 1.0E-10) {
      $h = fmod((($g - $b) / $d) + ($g < $b ? 6.0 : 0.0), 6.0) * 60.0;
    }
    elseif (abs($max - $g) < 1.0E-10) {
      $h = ((($b - $r) / $d) + 2.0) * 60.0;
    }
    else {
      $h = ((($r - $g) / $d) + 4.0) * 60.0;
    }
    if ($h < 0) {
      $h += 360.0;
    }
    return [$h, $s, $l];
  }

  /**
   * Builds the admin links container.
   *
   * @return array<string, mixed>
   *   A render array with admin links.
   */
  private function buildAdminLinks(): array {
    $links = [];

    $links['rules'] = [
      '#type' => 'link',
      '#title' => $this->stringTranslation->translate('Manage Rules'),
      '#url' => Url::fromRoute('entity.color_scheme_rule.collection'),
      '#attributes' => [
        'class' => ['button', 'button--small'],
        'target' => '_blank',
      ],
    ];

    if ($this->registry->has('apex_ai_gateway')) {
      $links['custom_schemes'] = [
        '#type' => 'link',
        '#title' => $this->stringTranslation->translate('Custom Schemes'),
        '#url' => Url::fromRoute('entity.color_scheme.collection'),
        '#attributes' => [
          'class' => ['button', 'button--small'],
          'target' => '_blank',
        ],
      ];

      $links['ai_settings'] = [
        '#type' => 'link',
        '#title' => $this->stringTranslation->translate('AI Settings'),
        '#url' => Url::fromRoute('apex_ai_gateway.settings'),
        '#attributes' => [
          'class' => ['button', 'button--small'],
          'target' => '_blank',
        ],
      ];
    }

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-scheme-admin-links'],
      ],
      '#weight' => -10,
      'links' => $links,
    ];
  }

}
