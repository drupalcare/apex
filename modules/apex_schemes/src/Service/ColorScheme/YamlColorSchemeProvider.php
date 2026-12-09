<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssServiceInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface;
use Drupal\apex_schemes\SchemePaletteRootCss;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Provides predefined color schemes from YAML templates.
 *
 * Scans the scheme_templates/ directory for YAML templates,
 * runs them through the scheme generation engine to produce
 * CSS, and exposes them to the ColorSchemeRegistry.
 *
 * Generated CSS files are cached in public://apex/schemes/.
 *
 * @package Drupal\apex_schemes\Service\ColorScheme
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class YamlColorSchemeProvider implements ColorSchemeProviderInterface, PredefinedSchemeCssInterface, PredefinedSchemeColorsInterface {

  /**
   * Generated CSS output directory.
   */
  private const CSS_OUTPUT_DIR = 'public://apex/schemes';

  /**
   * Constructs a YamlColorSchemeProvider.
   *
   * @param string $appRoot
   *   The application root path.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler for resolving module paths.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface $generator
   *   The scheme color generator.
   * @param \Drupal\apex\Service\Css\RegionVariableCssRendererInterface $cssRenderer
   *   The shared region-variable CSS renderer (parent module).
   * @param \Drupal\apex\Service\Css\ApexCssFileManagerInterface $cssFileManager
   *   Owns each generated scheme file's name, lookup and lifetime.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeGradientCssServiceInterface $gradientCss
   *   Paints each region's ground as a fade under `gradient`; empty for every
   *   other ground set.
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SelectifyBridgeCssServiceInterface $selectifyBridgeCss
   *   Feeds Selectify's color variables from the resolved region variables;
   *   empty unless Selectify is installed. Also folded into the fingerprint;
   *   see ::engineFingerprint().
   */
  public function __construct(
    private readonly string $appRoot,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly SchemeColorGeneratorInterface $generator,
    private readonly RegionVariableCssRendererInterface $cssRenderer,
    private readonly ApexCssFileManagerInterface $cssFileManager,
    private readonly LoggerInterface $logger,
    private readonly SchemeGradientCssServiceInterface $gradientCss,
    private readonly SelectifyBridgeCssServiceInterface $selectifyBridgeCss,
  ) {}

  /**
   * Hash of the engine inputs every scheme's CSS depends on.
   *
   * Computed once per request and folded into every generated filename.
   *
   * @var string|null
   */
  private ?string $engineFingerprint = NULL;

  /**
   * Engine output hashes, keyed `{mode}:{ground set}`, for this request.
   *
   * @var array<string, string>
   */
  private array $engineOutputFingerprints = [];

  /**
   * A short hash of everything a generated style sheet is a function of.
   *
   * Generation is skipped when the file already exists, so the name must
   * carry every input, including the palette; otherwise a re-curated
   * template keeps serving old colors silently. An unchanged template still
   * resolves to the same name and is not regenerated.
   *
   * The engine half (ground ladder and published reference) is hashed
   * because a change to either changes all 32 backgrounds of every scheme.
   * Engine CODE is covered by ::engineOutputFingerprint(), and the region
   * renderer's output over every region by ::schemeFingerprint().
   *
   * @return string
   *   Eight hex characters, or an empty string if the data cannot be read.
   */
  private function engineFingerprint(): string {
    if ($this->engineFingerprint !== NULL) {
      return $this->engineFingerprint;
    }

    $dir = $this->appRoot . '/'
      . $this->moduleHandler->getModule('apex_schemes')->getPath() . '/data';
    $bytes = '';
    foreach (['ground_ladder.yml', 'ground-reference.json'] as $file) {
      $path = $dir . '/' . $file;
      $contents = is_file($path) ? file_get_contents($path) : FALSE;
      if (is_string($contents)) {
        $bytes .= $contents;
      }
    }

    // Selectify's block is part of every generated style sheet, so it belongs
    // in the name: ::ensureCssFile() reuses a file whose name matches, and
    // installing Selectify would otherwise change nothing. The rendered block
    // is hashed, so the name tracks what the bridge actually emits.
    $bytes .= $this->selectifyBridgeCss->render();

    // The `:root` palette block's format is hashed too, so adding or
    // reshaping it renames (and so regenerates) every file instead of reusing
    // the old bytes. Added after the empty check, which is about the data.
    $this->engineFingerprint = $bytes === ''
      ? ''
      : substr(hash('xxh64', $bytes . SchemePaletteRootCss::FORMAT), 0, 8);

    return $this->engineFingerprint;
  }

  /**
   * The fingerprint for one scheme: the engine's inputs plus its own.
   *
   * @param array<string, mixed> $template
   *   The decoded template, hashed whole so category or tag changes also
   *   produce a new name.
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode being generated.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground treatment being generated.
   *
   * @return string
   *   Eight hex characters.
   */
  private function schemeFingerprint(array $template, SchemeMode $mode, GroundSet $groundSet): string {
    // The generator's output is in the name too, so a change to any engine
    // code (generator, renderer, gradient) renames every file and the old
    // bytes are never reused. Folded here rather than into
    // ::engineFingerprint(), whose empty-data answer would drop it.
    return substr(
      hash(
        'xxh64',
        $this->engineFingerprint()
        . $this->cssRenderer->outputFingerprint()
        . $this->engineOutputFingerprint($mode, $groundSet)
        . serialize($template),
      ),
      0,
      8,
    );
  }

  /**
   * A hash of the whole generator's output for one fixed reference scheme.
   *
   * Engine code (SchemeColorGenerator and everything it calls, the region
   * renderer, the gradient painter) is not data, so no file hash sees it.
   * Generating one reference scheme through ::buildCss(), the path every
   * real file takes, and hashing the CSS does: any engine change that alters
   * output alters this hash, and so every file name.
   *
   * Measured per (mode, ground set) pair, because the engine branches on
   * both. Memoized for the request; it runs only where files are named
   * (library discovery rebuild, cron, cache rebuild), never per page view.
   * The reference is the first shipped template in sorted path order.
   *
   * @param \Drupal\apex_schemes\SchemeMode $mode
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground treatment.
   *
   * @return string
   *   A hash, or an empty string when no reference can be generated.
   */
  private function engineOutputFingerprint(SchemeMode $mode, GroundSet $groundSet): string {
    $key = $mode->value . ':' . $groundSet->value;
    if (isset($this->engineOutputFingerprints[$key])) {
      return $this->engineOutputFingerprints[$key];
    }

    $css = NULL;
    $reference = $this->referenceTemplate();
    if ($reference !== NULL) {
      $css = $this->buildCss('reference', $reference, $mode, $groundSet);
    }

    return $this->engineOutputFingerprints[$key] = $css === NULL
      ? ''
      : hash('xxh64', $css);
  }

  /**
   * The engine reference template: the first shipped one, in path order.
   *
   * @return array<string, mixed>|null
   *   The decoded template, or NULL when none parses.
   */
  private function referenceTemplate(): ?array {
    $files = glob($this->getTemplatesPath() . '/*/*.yml');
    $files = $files === FALSE ? [] : $files;
    sort($files);
    foreach ($files as $yamlFile) {
      if (basename($yamlFile)[0] === '_' || basename(dirname($yamlFile))[0] === '_') {
        continue;
      }
      try {
        $template = Yaml::parseFile($yamlFile);
      }
      catch (\Exception) {
        continue;
      }
      if (is_array($template)) {
        return $template;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, mixed>>
   *   Scheme data keyed by scheme ID.
   */
  public function getSchemes(): array {
    $schemes = [];
    $templateDir = $this->getTemplatesPath();

    if (!is_dir($templateDir)) {
      return $schemes;
    }

    $entries = @scandir($templateDir);
    if ($entries === FALSE) {
      return $schemes;
    }

    foreach ($entries as $entry) {
      // Domain guard: key types are not provable at runtime.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($entry) || $entry[0] === '.' || $entry[0] === '_') {
        continue;
      }

      $categoryPath = $templateDir . '/' . $entry;
      if (!is_dir($categoryPath)) {
        continue;
      }

      $yamlFiles = glob($categoryPath . '/*.yml');
      if ($yamlFiles === FALSE) {
        continue;
      }

      foreach ($yamlFiles as $yamlFile) {
        $filename = basename($yamlFile, '.yml');

        if ($filename[0] === '_') {
          continue;
        }

        $schemeData = $this->loadScheme($yamlFile, $filename);
        if ($schemeData !== NULL) {
          $schemes[$schemeData['id']] = $schemeData;
        }
      }
    }

    return $schemes;
  }

  /**
   * {@inheritdoc}
   */
  public function clearCache(): void {
    // Nothing to clear. Style sheets are generated per used selection
    // (::uriFor()) and never deleted here: a theme-settings save used to
    // delete all of them on every save, while pages still linked them. An
    // unused file is removed by SchemeFileGarbageCollector after core's
    // `aggregate_gc_threshold`.
  }

  /**
   * Loads and processes a single scheme YAML template.
   *
   * Metadata only: no style sheet is generated here. A predefined scheme is
   * one file per page mode and ground set, generated when a selection in use
   * asks for it (::uriFor()).
   *
   * @param string $yamlFile
   *   Absolute path to the YAML file.
   * @param string $filename
   *   The filename without extension.
   *
   * @return array{id: string, label: string, category: string, type: string}|null
   *   The scheme registry entry, or NULL on failure.
   */
  private function loadScheme(
    string $yamlFile,
    string $filename,
  ): ?array {
    try {
      $template = Yaml::parseFile($yamlFile);
    }
    catch (\Exception $e) {
      $this->logger->warning(
        'Failed to parse scheme YAML @file: @error',
        [
          '@file' => $filename,
          '@error' => $e->getMessage(),
        ],
      );
      return NULL;
    }

    if (!is_array($template)) {
      return NULL;
    }

    $schemeId = is_string($template['id'] ?? NULL)
      ? $template['id']
      : $filename;
    $category = is_string($template['category'] ?? NULL)
      ? $template['category']
      : 'miscellaneous';

    $label = is_string($template['name'] ?? NULL)
      ? $template['name']
      : (is_string($template['label'] ?? NULL)
        ? $template['label']
        : ucwords(str_replace('-', ' ', $schemeId)));

    return [
      'id' => $schemeId,
      'label' => $label,
      'category' => $category,
      'type' => 'predefined',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function uriFor(
    string $schemeId,
    SchemeMode $mode,
    GroundSet $groundSet,
    bool $regenerate = FALSE,
  ): ?string {
    $found = $this->findTemplate($schemeId);
    if ($found === NULL) {
      return NULL;
    }
    [$template, $category] = $found;
    $fingerprint = $this->schemeFingerprint($template, $mode, $groundSet);

    // Earlier generations of this file (another fingerprint) are left in
    // place: a cached page may still link one. They are no longer in use, so
    // SchemeFileGarbageCollector removes them after the grace period.
    return $this->ensureCssFile($schemeId, $category, $template, $mode, $groundSet, $fingerprint, $regenerate);
  }

  /**
   * {@inheritdoc}
   *
   * The same generate() call ::buildCss() renders, so the values are the ones
   * the style sheet prints. Under GroundSet::Gradient each ground is also
   * painted as a fade; the value here is that fade's solid base.
   */
  public function colorsFor(
    string $schemeId,
    SchemeMode $mode,
    GroundSet $groundSet,
  ): ?array {
    $found = $this->findTemplate($schemeId);
    if ($found === NULL) {
      return NULL;
    }
    $result = $this->generator->generate($found[0], $mode->value, $groundSet);
    if (!$result->success) {
      $this->logger->warning(
        'Scheme @id generation failed for @mode mode: @errors',
        [
          '@id' => $schemeId,
          '@mode' => $mode->value,
          '@errors' => implode(', ', $result->errors),
        ],
      );
      return NULL;
    }

    return $result->scheme;
  }

  /**
   * Finds one predefined scheme's template by id.
   *
   * @param string $schemeId
   *   The scheme id.
   *
   * @return array{0: array<string, mixed>, 1: string}|null
   *   The decoded template and its category, or NULL when no template has
   *   that id.
   */
  private function findTemplate(string $schemeId): ?array {
    $files = glob($this->getTemplatesPath() . '/*/*.yml');
    foreach ($files === FALSE ? [] : $files as $yamlFile) {
      $filename = basename($yamlFile, '.yml');
      if ($filename === '' || $filename[0] === '_' || basename(dirname($yamlFile))[0] === '_') {
        continue;
      }
      try {
        $template = Yaml::parseFile($yamlFile);
      }
      catch (\Exception) {
        continue;
      }
      if (!is_array($template)) {
        continue;
      }
      $id = is_string($template['id'] ?? NULL) ? $template['id'] : $filename;
      if ($id !== $schemeId) {
        continue;
      }
      $category = is_string($template['category'] ?? NULL)
        ? $template['category']
        : 'miscellaneous';

      return [$template, $category];
    }

    return NULL;
  }

  /**
   * Ensures the generated style sheet for one mode exists.
   *
   * @param string $schemeId
   *   The scheme ID.
   * @param string $category
   *   The scheme category, the filename prefix.
   * @param array<string, mixed> $template
   *   The decoded YAML template.
   * @param \Drupal\apex_schemes\SchemeMode $modeCase
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground treatment to generate under.
   * @param string $fingerprint
   *   The scheme's fingerprint (::schemeFingerprint()).
   * @param bool $regenerate
   *   Write the file even when it exists (engine code changed).
   *
   * @return string|null
   *   The file's stream URI, or NULL on failure (logged).
   */
  private function ensureCssFile(
    string $schemeId,
    string $category,
    array $template,
    SchemeMode $modeCase,
    GroundSet $groundSet,
    string $fingerprint,
    bool $regenerate = FALSE,
  ): ?string {
    $mode = $modeCase->value;
    $baseUri = $this->buildCssFileUri(
      $schemeId,
      $category,
      $mode,
      $groundSet,
      $fingerprint,
    );

    // Already generated from these inputs (the fingerprint is in the name).
    $existing = $this->cssFileManager->getUri($baseUri);
    if ($existing !== NULL && !$regenerate) {
      return $existing;
    }

    $css = $this->buildCss($schemeId, $template, $modeCase, $groundSet);
    if ($css === NULL) {
      return NULL;
    }

    $written = $this->cssFileManager->write($baseUri, $css);
    if ($written === NULL) {
      // The manager has already logged why.
      $this->logger->error(
        'Failed to write scheme CSS @id for @mode mode.',
        [
          '@id' => $schemeId,
          '@mode' => $mode,
        ],
      );
      return NULL;
    }

    return $written;
  }

  /**
   * Builds one predefined stylesheet's CSS, the whole generator path.
   *
   * The one place generated scheme CSS is assembled: real files and the
   * engine reference (::engineOutputFingerprint()) both come from here, so
   * the reference cannot measure a different path from the one served.
   *
   * @param string $schemeId
   *   The scheme ID, for log messages.
   * @param array<string, mixed> $template
   *   The decoded YAML template.
   * @param \Drupal\apex_schemes\SchemeMode $modeCase
   *   The page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground treatment.
   *
   * @return string|null
   *   The CSS, or NULL when generation failed (logged).
   */
  private function buildCss(
    string $schemeId,
    array $template,
    SchemeMode $modeCase,
    GroundSet $groundSet,
  ): ?string {
    $mode = $modeCase->value;
    $result = $this->generator->generate($template, $mode, $groundSet);
    if (!$result->success) {
      $this->logger->warning(
        'Scheme @id generation failed for @mode mode: @errors',
        [
          '@id' => $schemeId,
          '@mode' => $mode,
          '@errors' => implode(', ', $result->errors),
        ],
      );
      return NULL;
    }

    // Renderer wraps in apex.schemes layer so region-colors and
    // region-backgrounds can override. Layer order is declared in
    // modules/apex/css/base/apex-layers.css.
    $css = $this->cssRenderer->render($result->scheme, 'apex.schemes');

    if ($css === '') {
      $this->logger->warning(
        'Scheme @id rendered empty CSS for @mode mode.',
        [
          '@id' => $schemeId,
          '@mode' => $mode,
        ],
      );
      return NULL;
    }

    // Under GroundSet::Gradient each ground is painted again as a fade.
    // Appended because the renderer emits only `--var: value` lines. After
    // the empty-CSS guard so that warning can still fire.
    $gradientCss = $this->gradientCss->render($result->scheme, $groundSet);
    if ($gradientCss !== '') {
      $css .= "\n" . $gradientCss;
    }

    // Selectify's variables, fed from the region variables above (empty
    // unless installed). Generated schemes get this because they are
    // derived from five colors; signature schemes ship their own block.
    $selectifyCss = $this->selectifyBridgeCss->render();
    if ($selectifyCss !== '') {
      $css .= "\n" . $selectifyCss;
    }

    // The five palette colors and polarity on :root, for markup outside
    // every region.
    $palette = $template['curator']['palette'] ?? [];
    $css .= "\n" . (new SchemePaletteRootCss(
      is_array($palette) ? $palette : [],
      SchemeMode::coerce($mode),
    ))->render();

    return $css;
  }

  /**
   * Builds the generated CSS file URI for a scheme mode.
   *
   * Filename shape: `{category}-{scheme-id}--{mode}--{ground-set}--{hash}.css`.
   * The category keeps one flat directory self-describing.
   *
   * The ground set is part of the name because existing files are reused;
   * otherwise a treatment switch would silently serve the old grounds.
   *
   * @param string $schemeId
   *   The scheme ID.
   * @param string $category
   *   The scheme category (kebab-case from the YAML).
   * @param string $mode
   *   The generated mode: light, dark, or mixed.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The ground treatment the file was generated under.
   * @param string $fingerprint
   *   Hash of the template and engine data; makes skipping an existing file
   *   safe.
   *
   * @return string
   *   The public file URI.
   */
  private function buildCssFileUri(
    string $schemeId,
    string $category,
    string $mode,
    GroundSet $groundSet,
    string $fingerprint,
  ): string {
    return self::CSS_OUTPUT_DIR
      . '/' . $category
      . '-' . $schemeId
      . '--' . $mode
      . '--' . $groundSet->value
      . '--' . $fingerprint
      . '.css';
  }

  /**
   * Gets the path to the scheme_templates directory.
   *
   * @return string
   *   Absolute path.
   */
  private function getTemplatesPath(): string {
    return $this->appRoot
      . '/' . $this->getModulePath() . '/scheme_templates';
  }

  /**
   * Gets the module path.
   *
   * @return string
   *   The module path relative to the app root.
   */
  private function getModulePath(): string {
    return $this->moduleHandler
      ->getModule('apex_schemes')->getPath();
  }

}
