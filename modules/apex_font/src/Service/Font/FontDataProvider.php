<?php

declare(strict_types=1);

namespace Drupal\apex_font\Service\Font;

use Drupal\Component\Serialization\Yaml;
use Psr\Log\LoggerInterface;

/**
 * Provides font definitions and metadata for APEX theme.
 *
 * Loads font data from individual YAML files organized by category
 * in the module's data/fonts/ directory. Each font has its own file
 * containing label, metrics, classification, and override values.
 *
 * Non-font data (Font Awesome versions, CDN libraries) remains as
 * PHP constants since it is library configuration, not font metadata.
 *
 * @package Drupal\apex_font\Service\Font
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FontDataProvider implements FontDataProviderInterface {

  /**
   * The characters a font label or CSS family name may contain.
   *
   * FontTypographyBuilder writes the `family` value into a CSS string
   * (`--apex-font-*:'<family>'`) without escaping, so a quote, brace or
   * semicolon would end the string or the rule. Labels come from the shipped
   * YAML only, so this is hygiene at load time rather than a defense against
   * a user. FontLabelAllowlistDriftTest grades every shipped label against
   * it.
   */
  public const LABEL_PATTERN = '/^[A-Za-z0-9 \-]+\z/';

  /**
   * A letter-spacing value: `normal` or a signed decimal in `em`.
   *
   * Written as a custom property value by FontTypographyBuilder. Every
   * shipped value is `normal` or `<number>em`, so a bare number would be
   * narrower than the data and reject 133 fonts.
   */
  public const LETTER_SPACING_PATTERN = '/^(?:normal|-?\d+(?:\.\d+)?em)\z/';

  /**
   * The generic families a font may fall back to.
   *
   * Written after the fallback family name by FontMetricOverridesBuilder,
   * and as a font's `fallback` by FontTypographyBuilder.
   */
  public const GENERIC_FAMILIES = [
    'serif',
    'sans-serif',
    'monospace',
    'cursive',
    'fantasy',
    'system-ui',
  ];

  /**
   * The only host a font's `google_url` may point at, over https.
   *
   * FontLibraryBuilder attaches it as an external style sheet.
   */
  public const GOOGLE_FONTS_HOST = 'fonts.googleapis.com';

  /**
   * The metric overrides FontMetricOverridesBuilder writes as percentages.
   */
  private const METRIC_KEYS = ['size_adjust', 'ascent_override', 'descent_override'];

  /**
   * Category directory names matching the YAML folder structure.
   */
  private const CATEGORY_DIRS = [
    self::CATEGORY_GLOBAL => 'global',
    self::CATEGORY_HEADING => 'heading',
    self::CATEGORY_SITE_NAME => 'site-name',
    // Page title reads the site-name definitions on purpose: one shared
    // display-font list, one copy of the YAML. See CATEGORY_PAGE_TITLE.
    self::CATEGORY_PAGE_TITLE => 'site-name',
    self::CATEGORY_SPECIAL => 'special',
  ];

  /**
   * In-memory cache of parsed font data keyed by category.
   *
   * @var array<string, array<string, array<string, mixed>>>|null
   */
  private ?array $fontCache = NULL;

  /**
   * Constructs a FontDataProvider.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_font logger channel; records each font skipped by
   *   invalidField(). Fonts are parsed once per request (the cache below is
   *   in memory only), so a bad file logs once per request for as long as it
   *   ships.
   */
  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Font Awesome definitions.
   *
   * One version, offered local or CDN (`font__awesome_local_on`). CSS only:
   * the local bundle is webfonts + CSS, so the CDN option must not pull the
   * JS implementation too, or the two would behave differently.
   */
  private const FONT_AWESOME_VERSIONS = [
    'fa7' => [
      'label' => 'Font Awesome 7',
      'version' => '7.0.1',
      'cdn_css' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.1/css/all.min.css',
      // Computed from the bytes cdnjs serves.
      'integrity_css' => 'sha384-rWj9FmWWt3OMqd9vBkWRhFavvVUYalYqGPoMdL1brs/qvvqz88gvLShYa4hKNyqb',
      'local_css' => 'font-awesome-7.0.1.css',
      'local_available' => TRUE,
    ],
  ];

  /**
   * Material Symbols definitions - Google's icon set, three styles.
   *
   * A site picks one style; each is a variable font of ~300-360 KB, so only
   * the selected one is downloaded. The local style sheets are Google's css2
   * output with only the font URL substituted (including its `font-size:
   * 24px`), so local and CDN render identically.
   */
  private const MATERIAL_SYMBOLS_STYLES = [
    'outlined' => [
      'label' => 'Material Symbols Outlined',
      'cdn_css' => 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined',
      'local_css' => 'material-symbols-outlined.css',
      'class' => 'material-symbols-outlined',
    ],
    'rounded' => [
      'label' => 'Material Symbols Rounded',
      'cdn_css' => 'https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded',
      'local_css' => 'material-symbols-rounded.css',
      'class' => 'material-symbols-rounded',
    ],
    'sharp' => [
      'label' => 'Material Symbols Sharp',
      'cdn_css' => 'https://fonts.googleapis.com/css2?family=Material+Symbols+Sharp',
      'local_css' => 'material-symbols-sharp.css',
      'class' => 'material-symbols-sharp',
    ],
  ];

  /**
   * CSS weight values for each category.
   *
   * Weight 997 ensures fonts load after base styles but before
   * region-specific overrides.
   */
  private const CSS_WEIGHTS = [
    self::CATEGORY_GLOBAL => 997,
    self::CATEGORY_HEADING => 997,
    self::CATEGORY_SITE_NAME => 997,
    self::CATEGORY_SPECIAL => 997,
  ];

  /**
   * {@inheritdoc}
   */
  public function getGlobalFonts(): array {
    return $this->loadCategory(self::CATEGORY_GLOBAL);
  }

  /**
   * {@inheritdoc}
   */
  public function getHeadingFonts(): array {
    return $this->loadCategory(self::CATEGORY_HEADING);
  }

  /**
   * {@inheritdoc}
   */
  public function getSiteNameFonts(): array {
    return $this->loadCategory(self::CATEGORY_SITE_NAME);
  }

  /**
   * {@inheritdoc}
   */
  public function getSpecialFonts(): array {
    return $this->loadCategory(self::CATEGORY_SPECIAL);
  }

  /**
   * {@inheritdoc}
   */
  public function getFontAwesomeVersions(): array {
    return self::FONT_AWESOME_VERSIONS;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaterialSymbolsStyles(): array {
    return self::MATERIAL_SYMBOLS_STYLES;
  }

  /**
   * {@inheritdoc}
   */
  public function getFontDefinition(string $fontId, string $category): ?array {
    $fonts = $this->loadCategory($category);
    return $fonts[$fontId] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveSlotFont(string $fontId, string $slot): ?array {
    foreach (self::slotLists($slot) as $category) {
      $definition = $this->getFontDefinition($fontId, $category);
      if ($definition !== NULL) {
        return ['category' => $category, 'definition' => $definition];
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getSlotFonts(string $slot): array {
    $fonts = [];
    foreach (self::slotLists($slot) as $category) {
      $fonts[$category] = $this->loadCategory($category);
    }
    return $fonts;
  }

  /**
   * The slot's own category: its "Load locally" toggle and library prefix.
   *
   * Static so callers that hold a mocked provider still read the one map.
   *
   * @param string $slot
   *   One of the FontDataProviderInterface::SLOT_* constants.
   *
   * @return string
   *   The first category of the slot's lists.
   *
   * @throws \InvalidArgumentException
   *   When $slot is not a key of FontDataProviderInterface::SLOT_LISTS.
   */
  public static function slotCategory(string $slot): string {
    return self::slotLists($slot)[0];
  }

  /**
   * The lists a slot reads, in lookup order.
   *
   * @param string $slot
   *   One of the FontDataProviderInterface::SLOT_* constants.
   *
   * @return list<string>
   *   Category constants.
   *
   * @throws \InvalidArgumentException
   *   When $slot is not a key of FontDataProviderInterface::SLOT_LISTS.
   */
  private static function slotLists(string $slot): array {
    if (!isset(self::SLOT_LISTS[$slot])) {
      throw new \InvalidArgumentException(sprintf('Unknown font slot "%s".', $slot));
    }
    return self::SLOT_LISTS[$slot];
  }

  /**
   * {@inheritdoc}
   */
  public function getAllFonts(): array {
    $all = [];
    foreach (self::CATEGORY_DIRS as $category => $dir) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($category)) {
        continue;
      }
      $all[$category] = $this->loadCategory($category);
    }
    return $all;
  }

  /**
   * {@inheritdoc}
   */
  public function hasLocalSupport(string $fontId, string $category): bool {
    $font = $this->getFontDefinition($fontId, $category);
    return $font['local_available'] ?? FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssWeight(string $category): int {
    return self::CSS_WEIGHTS[$category] ?? -100;
  }

  /**
   * {@inheritdoc}
   */
  public function getMetricOverrides(string $fontId, string $category): ?array {
    $font = $this->getFontDefinition($fontId, $category);
    return $font['metric_overrides'] ?? NULL;
  }

  /**
   * Whether a font label may be written into CSS.
   *
   * @param mixed $label
   *   The `label` value as decoded from a font's YAML.
   *
   * @return bool
   *   TRUE for a non-empty string matching self::LABEL_PATTERN.
   */
  public static function isAllowedLabel(mixed $label): bool {
    return is_string($label) && preg_match(self::LABEL_PATTERN, $label) === 1;
  }

  /**
   * Names the first field of a font definition that may not reach CSS.
   *
   * Each checked value is written unescaped into generated CSS or attached
   * as a style sheet URL:
   * - `label`: FontTypographyBuilder, `--apex-font-*:'<label>'`.
   * - `letter_spacing`: FontTypographyBuilder, `--apex-*-letter-spacing`.
   * - `metric_overrides`: apex_performance FontMetricOverridesBuilder,
   *   `size-adjust`, `ascent-override` and `descent-override` in @font-face.
   * - `generic`: FontMetricOverridesBuilder, after the fallback family.
   * - `family`: FontTypographyBuilder, `--apex-font-<slot>:'<family>'` and
   *   the font's utility class.
   * - `fallback`: FontTypographyBuilder, `--apex-font-<slot>-fallback` and
   *   the font's utility class.
   * - `google_url`: FontLibraryBuilder, an external style sheet.
   * - `x_height_ratio`: FontTypographyBuilder, a divisor (a zero or
   *   non-numeric value would throw DivisionByZeroError).
   * The label is required. The others are optional, because every consumer
   * has a default when they are absent, but checked when present.
   *
   * @param array<mixed> $data
   *   A font definition as decoded from its YAML.
   *
   * @return string|null
   *   The dotted name of the first invalid field, or NULL when all pass.
   */
  public static function invalidField(array $data): ?string {
    if (!self::isAllowedLabel($data['label'] ?? NULL)) {
      return 'label';
    }

    if (array_key_exists('letter_spacing', $data)) {
      if (!is_array($data['letter_spacing'])) {
        return 'letter_spacing';
      }
      foreach ($data['letter_spacing'] as $key => $value) {
        if (!is_string($value) || preg_match(self::LETTER_SPACING_PATTERN, $value) !== 1) {
          return 'letter_spacing.' . $key;
        }
      }
    }

    if (array_key_exists('metric_overrides', $data)) {
      if (!is_array($data['metric_overrides'])) {
        return 'metric_overrides';
      }
      foreach (self::METRIC_KEYS as $key) {
        $value = $data['metric_overrides'][$key] ?? NULL;
        if ($value !== NULL && !((is_int($value) || is_float($value)) && is_finite((float) $value))) {
          return 'metric_overrides.' . $key;
        }
      }
    }

    if (array_key_exists('generic', $data)
      && !in_array($data['generic'], self::GENERIC_FAMILIES, TRUE)) {
      return 'generic';
    }

    if (array_key_exists('family', $data) && !self::isAllowedLabel($data['family'])) {
      return 'family';
    }

    if (array_key_exists('fallback', $data)
      && !in_array($data['fallback'], self::GENERIC_FAMILIES, TRUE)) {
      return 'fallback';
    }

    if (array_key_exists('x_height_ratio', $data)) {
      $ratio = $data['x_height_ratio'];
      if (!(is_int($ratio) || is_float($ratio)) || !is_finite((float) $ratio) || $ratio <= 0) {
        return 'x_height_ratio';
      }
    }

    if (array_key_exists('google_url', $data)) {
      $url = $data['google_url'];
      // parse_url() alone is not enough: for `https://evil.example\@host/`
      // it reports the host after the `@`, while a browser reads `\` as `/`
      // and loads from evil.example. So the prefix is checked literally,
      // which fixes the authority, and backslash, whitespace and control
      // characters are refused. `@` is allowed after the prefix: every
      // shipped URL carries one in its query (`ital,wght@0,400`), and past
      // the fixed `host/` it cannot introduce userinfo.
      if (!is_string($url)
        || !str_starts_with($url, 'https://' . self::GOOGLE_FONTS_HOST . '/')
        || preg_match('/[\\\\\s\x00-\x1F\x7F]/', $url) === 1
        || parse_url($url, PHP_URL_SCHEME) !== 'https'
        || parse_url($url, PHP_URL_HOST) !== self::GOOGLE_FONTS_HOST) {
        return 'google_url';
      }
    }

    return NULL;
  }

  /**
   * Loads all fonts for a given category from YAML files.
   *
   * Reads individual YAML files from data/fonts/{category}/ directory.
   * Results are cached in memory for the duration of the request.
   *
   * @param string $category
   *   The font category constant (e.g., self::CATEGORY_GLOBAL).
   *
   * @return array<string, array<string, mixed>>
   *   Font definitions keyed by font ID.
   */
  private function loadCategory(string $category): array {
    if ($this->fontCache !== NULL && isset($this->fontCache[$category])) {
      return $this->fontCache[$category];
    }

    $dir = self::CATEGORY_DIRS[$category] ?? NULL;
    if ($dir === NULL) {
      return [];
    }

    $dataDir = dirname(__DIR__, 3) . '/data/fonts/' . $dir;
    if (!is_dir($dataDir)) {
      return [];
    }

    $fonts = [];
    $files = scandir($dataDir);
    if ($files === FALSE) {
      return [];
    }

    foreach ($files as $file) {
      if (!str_ends_with($file, '.yml')) {
        continue;
      }

      $fontId = substr($file, 0, -4);
      $filePath = $dataDir . '/' . $file;
      try {
        $contents = file_get_contents($filePath);
        if ($contents === FALSE) {
          continue;
        }
      }
      catch (\Exception) {
        continue;
      }

      $data = Yaml::decode($contents);
      if (!is_array($data)) {
        continue;
      }

      // A font with a value that could break out of the CSS it is written
      // into is skipped whole, not repaired: a guessed repair would name a
      // family or metric the style sheet does not declare.
      $invalid = self::invalidField($data);
      if ($invalid !== NULL) {
        $this->logger->warning('Font @file skipped: its @field value is missing or not allowed.', [
          '@file' => $dir . '/' . $file,
          '@field' => $invalid,
        ]);
        continue;
      }

      $fonts[$fontId] = $data;
    }

    ksort($fonts);

    if ($this->fontCache === NULL) {
      $this->fontCache = [];
    }
    $this->fontCache[$category] = $fonts;

    return $fonts;
  }

}
