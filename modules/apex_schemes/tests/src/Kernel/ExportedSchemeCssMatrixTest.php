<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Service\ColorScheme\SchemeSelection;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Form\ColorSchemeEditForm;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\SchemeEngine\GroundSetProviderInterface;
use Drupal\apex_schemes\Service\SchemeEngine\OklchConverterInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_schemes\Kernel\Stub\FixedReplyAiGateway;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the EXPORTED stylesheet back and grades it against the two dropdowns.
 *
 * Drives each of the three creation paths, opens the stylesheet that landed
 * on disk, parses it back into region => field => hex, and compares the 32
 * backgrounds with what `GroundSetProvider` says the chosen dropdowns mean.
 * Service-level assertions cannot see a stale or deleted file.
 *
 * Matrix: three page modes times four background treatments, on all paths.
 * - Predefined: theme settings; one provider run per treatment.
 * - APEX engine: five typed colors saved as a `color_scheme` entity.
 * - AI: through `AiColorService` with {@see FixedReplyAiGateway} as gateway.
 *
 * Per cell:
 * 1. the file exists and its name carries the mode and treatment (plus the
 *    input fingerprint on the predefined path);
 * 2. the parsed backgrounds match the provider's; Random matches neither
 *    Neutral nor Tinted;
 * 3. the canvas and the six reading regions stay paper at every tint step;
 * 4. text, heading, link and button_text clear WCAG AA on their ground.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ExportedSchemeCssMatrixTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_ai_gateway',
    'apex_schemes',
  ];

  /**
   * The theme whose settings the predefined path reads the treatment from.
   *
   * A fixture rather than `apex_theme`: `ThemeSettingsProvider` merges a
   * theme's settings only when it is installed, and installing apex_theme
   * pulls in dozens of modules. ApexSchemesConfigSchemaTest covers that
   * apex_theme declares the key.
   */
  private const FIXTURE_THEME = 'apex_ground_test_theme';

  /**
   * The predefined scheme this test grades, and the file prefix it writes.
   */
  private const PREDEFINED_ID = 'civic-dark';

  /**
   * The category the predefined scheme is filed under.
   */
  private const PREDEFINED_CATEGORY = 'government';

  /**
   * The four foreground checks, as [foreground field, background field].
   *
   * `button_text` is measured against the button, the surface it is printed
   * on, not against the region.
   *
   * @var list<array{0: string, 1: string}>
   */
  private const FOREGROUND_PAIRS = [
    ['text', 'background'],
    ['heading', 'background'],
    ['link', 'background'],
    ['button_text', 'button_bg'],
  ];

  /**
   * WCAG 2.1 AA for body text.
   */
  private const AA = 4.5;

  /**
   * The most chroma a surface may carry and still read as paper.
   *
   * The tinted sets put the reading regions at C 0.000; this is the OKLCH
   * to hex rounding slack, below the neutral sets' own C 0.004.
   */
  private const PAPER_CHROMA = 0.0025;

  /**
   * The one region the ground model pins rather than computes.
   */
  private const CANVAS = 'apex_page';

  /**
   * The AI gateway standing in for a provider.
   */
  private FixedReplyAiGateway $gateway;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);

    $this->container->get('theme_installer')->install([self::FIXTURE_THEME]);
    $this->config('system.theme')
      ->set('default', self::FIXTURE_THEME)
      ->save();

    // After the theme install, which rebuilds the container and would drop
    // the stub.
    $this->container = \Drupal::getContainer();
    $this->gateway = new FixedReplyAiGateway();
    $this->container->set('apex_ai_gateway.gateway', $this->gateway);
  }

  /**
   * Path 1 of 3 — a predefined scheme, driven from theme settings.
   *
   * Each mode and treatment is requested through `uriFor()`, as a library
   * build does for a selection in use (scheme rules step d: `getSchemes()`
   * returns metadata only and generates nothing).
   */
  public function testPredefinedExportsWhatTheDropdownsChose(): void {
    $primary = $this->predefinedPrimary();

    foreach (GroundSet::cases() as $set) {
      $uris = $this->buildPredefined($set);

      foreach (SchemeMode::values() as $mode) {
        self::assertArrayHasKey(
          $mode,
          $uris,
          sprintf('No predefined file for %s / %s.', $mode, $set->value),
        );
        $this->assertCell(
          $uris[$mode],
          $mode,
          $set,
          $primary,
          fingerprinted: TRUE,
          label: sprintf('predefined %s / %s', $mode, $set->value),
        );
      }
    }
  }

  /**
   * EVERY shipped scheme clears AA, not just the one this test was built on.
   *
   * The rest of this file grades one scheme (`civic-dark`) in depth; this
   * grades every template under `scheme_templates`. The engine solves inks
   * against each region's ground (`BackgroundFirstFieldDeriver`,
   * `GroundSetProvider`); this measures that across every curated palette.
   * It reuses this class's parser and AA assertion so they keep one owner.
   *
   * `GroundSet::Random` is included, so a failure may not reproduce with the
   * same numbers; the message names the scheme, mode and treatment.
   */
  public function testEveryShippedSchemeClearsAa(): void {
    $graded = 0;
    $schemeIds = [];

    foreach (GroundSet::cases() as $set) {
      $this->config(self::FIXTURE_THEME . '.settings')
        ->set('schemes__ground_set', $set->value)
        ->save();
      $this->container->get('cache.memory')->deleteAll();

      $schemes = $this->container
        ->get('apex_schemes.yaml_provider')
        ->getSchemes();

      // Floor control: an empty catalogue would pass by asserting nothing.
      self::assertGreaterThanOrEqual(
        40,
        count($schemes),
        sprintf(
          'Only %d schemes came back from the catalogue. That is this test '
          . 'losing its subject rather than the suite shrinking -- 50 ship.',
          count($schemes),
        ),
      );

      foreach (array_keys($schemes) as $id) {
        $schemeIds[(string) $id] = TRUE;
        $uris = $this->urisFor((string) $id, $set);
        self::assertNotEmpty(
          $uris,
          sprintf('%s exported no CSS at all under %s.', $id, $set->value),
        );

        foreach ($uris as $mode => $uri) {
          $exported = $this->parseExportedCss((string) $uri);

          // Parse control: an empty result would make the AA check a no-op.
          self::assertNotEmpty(
            $exported,
            sprintf(
              '%s/%s/%s parsed to zero regions, so its AA check would have '
              . 'asserted nothing.',
              $id,
              $mode,
              $set->value,
            ),
          );

          $this->assertForegroundsClearAa(
            $exported,
            sprintf('%s [%s, %s]', $id, $mode, $set->value),
          );
          $graded++;
        }
      }
    }

    self::assertGreaterThanOrEqual(
      400,
      $graded,
      sprintf('Only %d scheme/mode cells were graded.', $graded),
    );
    self::assertGreaterThanOrEqual(
      40,
      count($schemeIds),
      'Fewer distinct schemes were graded than the catalogue ships.',
    );
  }

  /**
   * Path 2 of 3 — five colors typed into the APEX engine.
   */
  public function testTheEngineExportsWhatTheDropdownsChose(): void {
    $palette = $this->predefinedPalette();

    foreach (GroundSet::cases() as $set) {
      foreach (SchemeMode::values() as $mode) {
        $template = ColorSchemeEditForm::buildEngineTemplate(
          'engine_cell',
          'Engine cell',
          $palette,
        );
        $result = $this->container
          ->get('apex_schemes.scheme_generator')
          ->generate($template, $mode, $set);

        self::assertTrue(
          $result->success,
          sprintf(
            'Engine refused %s / %s: %s',
            $mode,
            $set->value,
            implode('; ', $result->errors),
          ),
        );

        $this->assertCell(
          $this->saveCustomScheme('engine_cell', $mode, $set, $result->scheme),
          $mode,
          $set,
          $palette['primary'],
          fingerprinted: FALSE,
          label: sprintf('engine %s / %s', $mode, $set->value),
        );
      }
    }
  }

  /**
   * Path 3 of 3 — five colors proposed by a model.
   */
  public function testAiExportsWhatTheDropdownsChose(): void {
    $palette = $this->predefinedPalette();

    foreach (GroundSet::cases() as $set) {
      foreach (SchemeMode::values() as $mode) {
        $this->gateway->setReply((string) json_encode([
          'palette' => $palette,
          'mode' => $mode,
        ]));

        $result = $this->container
          ->get('apex_schemes.ai_color_service')
          ->generateFromPrompt('A civic scheme.', $mode, 'stub', $set);

        self::assertTrue(
          $result->success,
          sprintf(
            'AI path refused %s / %s: %s',
            $mode,
            $set->value,
            (string) $result->error,
          ),
        );

        $this->assertCell(
          $this->saveCustomScheme('ai_cell', $mode, $set, $result->regions),
          $mode,
          $set,
          $palette['primary'],
          fingerprinted: FALSE,
          label: sprintf('ai %s / %s', $mode, $set->value),
        );
      }
    }
  }

  /**
   * The model proposes colors. It does not get a vote on the page mode.
   *
   * The reply carries a `mode` key of its own, but the dropdown decides. The
   * matrix stubs agreeing replies, so the disagreement needs its own test:
   * otherwise a `dark` answer under a `light` dropdown yields a file named
   * light with dark grounds.
   */
  public function testTheModelDoesNotChooseThePageMode(): void {
    $palette = $this->predefinedPalette();
    $this->gateway->setReply((string) json_encode([
      'palette' => $palette,
      'mode' => SchemeMode::Dark->value,
    ]));

    $result = $this->container
      ->get('apex_schemes.ai_color_service')
      ->generateFromPrompt(
        'A civic scheme.',
        SchemeMode::Light->value,
        'stub',
        GroundSet::Neutral,
      );

    self::assertTrue($result->success, (string) $result->error);

    $this->assertCell(
      $this->saveCustomScheme(
        'ai_mode_cell',
        SchemeMode::Light->value,
        GroundSet::Neutral,
        $result->regions,
      ),
      SchemeMode::Light->value,
      GroundSet::Neutral,
      $palette['primary'],
      fingerprinted: FALSE,
      label: 'ai, model answered dark under a light dropdown',
    );
  }

  /**
   * Grades one cell of the matrix against the file that landed on disk.
   *
   * @param string $uri
   *   The stream URI the path says it wrote.
   * @param string $mode
   *   The page mode the cell was generated under.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The background treatment the cell was generated under.
   * @param string $primaryHex
   *   The scheme's `primary` — the hue a tinted ground is computed at.
   * @param bool $fingerprinted
   *   Whether the filename must also carry an input fingerprint. True only
   *   on the predefined path, where the name is the cache key; a custom
   *   scheme is rewritten on every save, so its name decides nothing.
   * @param string $label
   *   Names the cell in every failure message.
   */
  private function assertCell(
    string $uri,
    string $mode,
    GroundSet $set,
    string $primaryHex,
    bool $fingerprinted,
    string $label,
  ): void {
    $name = basename($uri);
    self::assertFileExists(
      (string) $this->container->get('file_system')->realpath($uri),
      sprintf('%s: nothing was written to %s.', $label, $uri),
    );
    self::assertStringContainsString(
      '--' . $mode . '--',
      $name,
      sprintf('%s: the filename does not say which mode it is.', $label),
    );
    self::assertStringContainsString(
      '--' . $set->value,
      $name,
      sprintf('%s: the filename does not say which treatment it is.', $label),
    );
    if ($fingerprinted) {
      self::assertMatchesRegularExpression(
        '/--[0-9a-f]{8}\.css$/',
        $name,
        sprintf('%s: the filename carries no input fingerprint.', $label),
      );
    }

    $exported = $this->parseExportedCss($uri);
    $regions = array_keys($this->regionsProvider()->getRegions());
    self::assertNotEmpty($regions);
    self::assertSame(
      $regions,
      array_keys($exported),
      sprintf('%s: the stylesheet does not paint every region.', $label),
    );

    // Exactly the fields the schema allows, per region: an extra field would
    // fail strict validation and override apex_theme's Duo derivation.
    $declared = array_keys($this->regionColorSchemaFields());
    sort($declared);
    foreach ($exported as $region => $fields) {
      $found = array_keys($fields);
      sort($found);
      self::assertSame(
        $declared,
        $found,
        sprintf('%s: %s does not carry the declared fields.', $label, $region),
      );
    }

    $backgrounds = array_map(
      static fn(array $fields): string => $fields['background'] ?? '',
      $exported,
    );

    $this->assertBackgroundsMatchTheTreatment(
      $backgrounds,
      $mode,
      $set,
      $primaryHex,
      $label,
    );
    $this->assertReadingSurfacesStayPaper($backgrounds, $mode, $set, $label);
    $this->assertForegroundsClearAa($exported, $label);
  }

  /**
   * The 32 exported backgrounds are the ones the treatment resolves to.
   *
   * @param array<string, string> $backgrounds
   *   Region => background hex, as exported.
   * @param string $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The treatment.
   * @param string $primaryHex
   *   The scheme's primary.
   * @param string $label
   *   Names the cell in failure messages.
   */
  private function assertBackgroundsMatchTheTreatment(
    array $backgrounds,
    string $mode,
    GroundSet $set,
    string $primaryHex,
    string $label,
  ): void {
    $provider = $this->groundSetProvider();

    // Compared as maps: the renderer groups regions that share variables.
    ksort($backgrounds);

    if ($set === GroundSet::Random) {
      // Random must not reproduce either locked set.
      foreach ([GroundSet::Neutral, GroundSet::Tinted] as $locked) {
        $figure = $provider->groundsFor($locked, $mode, $primaryHex)->backgrounds;
        ksort($figure);
        self::assertNotSame(
          $figure,
          $backgrounds,
          sprintf('%s: Random reproduced the %s figure.', $label, $locked->value),
        );
      }
      return;
    }

    $expected = $provider->groundsFor($set, $mode, $primaryHex)->backgrounds;
    ksort($expected);
    self::assertSame(
      $expected,
      $backgrounds,
      sprintf('%s: the exported grounds are not the chosen ones.', $label),
    );
  }

  /**
   * The canvas is pinned and the six reading regions carry no tint.
   *
   * Checked on the exported bytes, since a later cascade or contrast
   * correction could repaint a reading surface after grounds are resolved.
   *
   * The canvas is graded differently by design: it is pinned to the neutral
   * canvas (which carries chroma), so the test is that the treatment did not
   * move it.
   *
   * @param array<string, string> $backgrounds
   *   Region => background hex, as exported.
   * @param string $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The treatment.
   * @param string $label
   *   Names the cell in failure messages.
   */
  private function assertReadingSurfacesStayPaper(
    array $backgrounds,
    string $mode,
    GroundSet $set,
    string $label,
  ): void {
    if ($set !== GroundSet::Tinted && $set !== GroundSet::Saturated) {
      // Only the tinted steps withhold the tint.
      return;
    }

    $oklch = $this->container->get('apex_schemes.oklch_converter');
    self::assertInstanceOf(OklchConverterInterface::class, $oklch);

    $neutral = $this->groundSetProvider()
      ->groundsFor(GroundSet::Neutral, $mode, '#000000')
      ->backgrounds;

    foreach ($this->readingSurfaces() as $region) {
      self::assertArrayHasKey($region, $backgrounds);

      if ($region === self::CANVAS) {
        self::assertSame(
          $neutral[$region] ?? '',
          $backgrounds[$region],
          sprintf('%s: the treatment moved the pinned canvas.', $label),
        );
        continue;
      }

      self::assertLessThanOrEqual(
        self::PAPER_CHROMA,
        $oklch->hexToOklch($backgrounds[$region])['c'],
        sprintf('%s: %s took the tint and stopped being paper.', $label, $region),
      );
    }
  }

  /**
   * Every foreground clears AA against the ground it ended up on.
   *
   * @param array<string, array<string, string>> $exported
   *   Region => field => value, as exported.
   * @param string $label
   *   Names the cell in failure messages.
   */
  private function assertForegroundsClearAa(
    array $exported,
    string $label,
  ): void {
    $utility = $this->container->get('apex_color.utility');
    self::assertInstanceOf(ColorUtilityInterface::class, $utility);

    foreach ($exported as $region => $fields) {
      foreach (self::FOREGROUND_PAIRS as [$foreground, $ground]) {
        $ink = $fields[$foreground] ?? '';
        $surface = $fields[$ground] ?? '';
        // `transparent` has no luminance to measure.
        if (!$this->isHex($ink) || !$this->isHex($surface)) {
          continue;
        }

        self::assertGreaterThanOrEqual(
          self::AA,
          $utility->calculateContrastRatio($ink, $surface),
          sprintf(
            '%s: %s.%s on %s is below AA.',
            $label,
            $region,
            $foreground,
            $ground,
          ),
        );
      }
    }
  }

  /**
   * Runs the predefined path once, at one treatment.
   *
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The treatment to store in theme settings first.
   *
   * @return array<string, string>
   *   The graded scheme's generated URIs, keyed by mode.
   */
  private function buildPredefined(GroundSet $set): array {
    $this->config(self::FIXTURE_THEME . '.settings')
      ->set('schemes__ground_set', $set->value)
      ->save();
    // ThemeSettingsProvider memoizes per theme within a request.
    $this->container->get('cache.memory')->deleteAll();

    $schemes = $this->container->get('apex_schemes.yaml_provider')->getSchemes();
    self::assertArrayHasKey(
      self::PREDEFINED_ID,
      $schemes,
      'The graded predefined scheme is no longer in the catalogue.',
    );

    return $this->urisFor(self::PREDEFINED_ID, $set);
  }

  /**
   * Generates one predefined scheme in every mode at one treatment.
   *
   * @param string $schemeId
   *   The predefined scheme.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The treatment.
   *
   * @return array<string, string>
   *   Generated URIs keyed by mode; a mode that failed is absent.
   */
  private function urisFor(string $schemeId, GroundSet $set): array {
    $uris = [];
    foreach (SchemeMode::cases() as $mode) {
      $uri = $this->container->get('apex_schemes.yaml_provider')
        ->uriFor($schemeId, $mode, $set);
      if ($uri !== NULL) {
        $uris[$mode->value] = $uri;
      }
    }

    return $uris;
  }

  /**
   * Saves a custom scheme and returns its stylesheet, generated on request.
   *
   * Deleted and recreated per cell: an update would sweep the previous
   * cell's file as an orphan.
   *
   * @param string $id
   *   The entity id to use.
   * @param string $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $set
   *   The treatment.
   * @param array<string, array<string, string>> $regions
   *   The generated region grid.
   *
   * @return string
   *   The stream URI of the stylesheet that was written.
   */
  private function saveCustomScheme(
    string $id,
    string $mode,
    GroundSet $set,
    array $regions,
  ): string {
    $existing = ColorScheme::load($id);
    if ($existing !== NULL) {
      $existing->delete();
    }

    $scheme = ColorScheme::create([
      'id' => $id,
      'label' => 'Matrix cell',
      'status' => TRUE,
    ]);
    $scheme->setSchemeMode($mode);
    $scheme->setGroundSet($set);
    $scheme->setRegions($regions);
    $scheme->save();

    // A custom scheme's stylesheet is written when a selection in use asks
    // for it (step d), as a library build does, not by the save.
    $this->container->get('apex_schemes.registry')->clearCache();
    $uri = $this->container->get('apex_schemes.stylesheets')
      ->uriFor(new SchemeSelection('custom:' . $id, NULL, NULL));
    self::assertSame($scheme->getCssFileUri(), $uri);

    return $uri;
  }

  /**
   * Reads a generated stylesheet back into region => field => value.
   *
   * The renderer groups regions sharing a variable set into one selector
   * list, so a region is found by its own selector, not by position.
   *
   * @param string $uri
   *   The stream URI to read.
   *
   * @return array<string, array<string, string>>
   *   Region => field => value, in the regions provider's own order.
   */
  private function parseExportedCss(string $uri): array {
    $css = file_get_contents($uri);
    self::assertIsString($css);

    // Strip comments and the layer wrapper, leaving selector blocks.
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    if (preg_match('/@layer\s+[^{]+\{(.*)\}\s*$/s', $css, $wrapper) === 1) {
      $css = $wrapper[1];
    }

    $declarations = [];
    preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $css, $blocks, PREG_SET_ORDER);
    foreach ($blocks as $block) {
      $parsed = [];
      preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/i', $block[2], $pairs, PREG_SET_ORDER);
      foreach ($pairs as $pair) {
        $parsed[$pair[1]] = trim($pair[2]);
      }
      foreach (explode(',', $block[1]) as $selector) {
        // Merged, not assigned: under `gradient` a second rule targets the
        // same region with only image declarations and must not replace the
        // color set.
        $key = trim($selector);
        $declarations[$key] = ($declarations[$key] ?? []) + $parsed;
      }
    }

    $provider = $this->regionsProvider();
    $byField = array_flip($this->colorAttributeVars());

    $out = [];
    foreach (array_keys($provider->getRegions()) as $region) {
      $selector = $provider->buildRegionSelectors($region)[0] ?? '';
      if (!isset($declarations[$selector])) {
        continue;
      }
      $fields = [];
      foreach ($declarations[$selector] as $var => $value) {
        if (isset($byField[$var])) {
          $fields[$byField[$var]] = $value;
        }
      }
      $out[$region] = $fields;
    }

    return $out;
  }

  /**
   * The fields a stored region is allowed to carry.
   *
   * Read from the config schema rather than listed here: the schema is what
   * decides whether a generated scheme can be SAVED, so it is the right
   * authority for what the engine may emit.
   *
   * @return array<string, mixed>
   *   The `apex_schemes.region_colors` mapping, keyed by field id.
   */
  private function regionColorSchemaFields(): array {
    $definition = $this->container
      ->get('config.typed')
      ->getDefinition('apex_schemes.region_colors');
    self::assertIsArray($definition);
    $mapping = $definition['mapping'] ?? [];
    self::assertIsArray($mapping);
    self::assertNotEmpty($mapping);

    return $mapping;
  }

  /**
   * The color-attribute to CSS-variable map, as the provider states it.
   *
   * @return array<string, string>
   *   Field id => CSS custom property name.
   */
  private function colorAttributeVars(): array {
    $provider = $this->regionsProvider();
    $vars = [];
    $attributes = $this->config('apex.regions')->get('color_attributes');
    self::assertIsArray($attributes);
    foreach (array_keys($attributes) as $field) {
      self::assertIsString($field);
      $vars[$field] = $provider->getColorAttributeCssVar($field);
    }

    return $vars;
  }

  /**
   * The surfaces the ground ladder declares as never taking the tint.
   *
   * Read from the ladder rather than listed here, so the rule has one owner.
   *
   * @return list<string>
   *   Region ids.
   */
  private function readingSurfaces(): array {
    $ladder = Yaml::parseFile(
      $this->container->get('extension.path.resolver')
        ->getPath('module', 'apex_schemes') . '/data/ground_ladder.yml',
    );
    self::assertIsArray($ladder);
    $declared = $ladder['neutral_surfaces'] ?? [];
    self::assertIsArray($declared);
    self::assertNotEmpty($declared);

    return array_values(array_filter($declared, 'is_string'));
  }

  /**
   * The graded predefined template's five colors.
   *
   * @return array<string, string>
   *   Role => hex.
   */
  private function predefinedPalette(): array {
    $template = Yaml::parseFile(sprintf(
      '%s/scheme_templates/%s/%s.yml',
      $this->container->get('extension.path.resolver')
        ->getPath('module', 'apex_schemes'),
      self::PREDEFINED_CATEGORY,
      self::PREDEFINED_ID,
    ));
    self::assertIsArray($template);
    $palette = $template['curator']['palette'] ?? [];
    self::assertIsArray($palette);
    self::assertNotEmpty($palette);

    return $palette;
  }

  /**
   * The graded predefined template's primary seed.
   *
   * @return string
   *   The hex.
   */
  private function predefinedPrimary(): string {
    $primary = $this->predefinedPalette()['primary'] ?? '';
    self::assertIsString($primary);
    self::assertNotSame('', $primary);

    return $primary;
  }

  /**
   * Whether a value is a six-digit hex this test can measure contrast on.
   *
   * @param string $value
   *   The exported value.
   *
   * @return bool
   *   TRUE when it is a hex color.
   */
  private function isHex(string $value): bool {
    return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1;
  }

  /**
   * The regions provider.
   *
   * @return \Drupal\apex\Service\RegionsProviderInterface
   *   The provider.
   */
  private function regionsProvider(): RegionsProviderInterface {
    $provider = $this->container->get('apex.regions_provider');
    self::assertInstanceOf(RegionsProviderInterface::class, $provider);

    return $provider;
  }

  /**
   * The ground set provider.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\GroundSetProviderInterface
   *   The provider.
   */
  private function groundSetProvider(): GroundSetProviderInterface {
    $provider = $this->container->get('apex_schemes.ground_set_provider');
    self::assertInstanceOf(GroundSetProviderInterface::class, $provider);

    return $provider;
  }

}
