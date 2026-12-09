<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

use Drupal\apex\Feature\ApexFeature;
use Drupal\apex\Feature\ApexFeatureCategory;
use Drupal\apex\Feature\ApexModuleFeatures;
use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\InfoParserException;
use Drupal\Core\Extension\InfoParserInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Reads every APEX module's info file and features manifest from disk.
 *
 * Only public core APIs are used: ExtensionPathResolver locates the parent,
 * InfoParserInterface reads info files and ModuleHandlerInterface says what is
 * installed. The extension lists that could enumerate uninstalled modules are.
 *
 * @internal, so sub-modules are found by the same filesystem rule the parent's
 * roster tests use: `modules/<name>/<name>.info.yml` with `package: APEX`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FeatureIndex implements FeatureIndexInterface {

  /**
   * The parent module, always listed first.
   */
  private const PARENT = 'apex';

  /**
   * The info `package` that marks a module as part of APEX.
   */
  private const PACKAGE = 'APEX';

  /**
   * Where a module is documented when its manifest names no `docs` URL.
   */
  public const DEFAULT_DOCS_URL = 'https://docs.flashwebcenter.com/apex-theme';

  /**
   * A feature id: lower-case letters, digits and underscores.
   */
  private const ID_PATTERN = '/^[a-z0-9_]+$/';

  /**
   * Constructs a FeatureIndex.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $pathResolver
   *   Locates the parent module.
   * @param \Drupal\Core\Extension\InfoParserInterface $infoParser
   *   Reads info files.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Says which modules are installed.
   * @param string $appRoot
   *   The Drupal root; extension paths are relative to it.
   */
  public function __construct(
    private readonly ExtensionPathResolver $pathResolver,
    private readonly InfoParserInterface $infoParser,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly string $appRoot,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function modules(): array {
    $parentDir = $this->appRoot . '/' . $this->pathResolver->getPath('module', self::PARENT);
    $modules = [$this->module(self::PARENT, $parentDir)];

    $children = [];
    foreach (glob($parentDir . '/modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
      $name = basename($dir);
      if (!is_file($dir . '/' . $name . '.info.yml')) {
        continue;
      }
      $module = $this->module($name, $dir);
      if ($module !== NULL) {
        $children[] = $module;
      }
    }
    usort($children, static fn (ApexModuleFeatures $a, ApexModuleFeatures $b): int => strnatcasecmp($a->name, $b->name) ?: strcmp($a->machineName, $b->machineName));

    return array_values(array_filter([...$modules, ...$children]));
  }

  /**
   * Builds one module's entry, or NULL when it is not an APEX module.
   *
   * @param string $name
   *   The module's machine name.
   * @param string $dir
   *   The module's directory, absolute.
   *
   * @return \Drupal\apex\Feature\ApexModuleFeatures|null
   *   The entry; NULL when the info package is not APEX.
   */
  private function module(string $name, string $dir): ?ApexModuleFeatures {
    $problems = [];
    try {
      $info = $this->infoParser->parse($dir . '/' . $name . '.info.yml');
    }
    catch (InfoParserException) {
      $info = [];
      $problems[] = 'The info file could not be read.';
    }
    if ($name !== self::PARENT && $info !== [] && ($info['package'] ?? '') !== self::PACKAGE) {
      return NULL;
    }

    $manifestFile = $dir . '/' . $name . '.features.yml';
    $hasManifest = is_file($manifestFile);
    $manifest = $hasManifest ? $this->readManifest($manifestFile, $problems) : [];

    $category = NULL;
    if ($hasManifest) {
      $category = is_string($manifest['category'] ?? NULL) ? ApexFeatureCategory::tryFrom($manifest['category']) : NULL;
      if ($category === NULL) {
        $problems[] = 'The manifest names no known category.';
      }
    }

    $docs = self::DEFAULT_DOCS_URL;
    if (isset($manifest['docs'])) {
      if (is_string($manifest['docs']) && str_starts_with($manifest['docs'], 'https://') && UrlHelper::isValid($manifest['docs'], TRUE)) {
        $docs = $manifest['docs'];
      }
      else {
        $problems[] = 'The manifest docs URL is not an https URL.';
      }
    }

    $configure = $info['configure'] ?? NULL;

    return new ApexModuleFeatures(
      machineName: $name,
      name: is_string($info['name'] ?? NULL) && $info['name'] !== '' ? $info['name'] : $name,
      installed: $this->moduleHandler->moduleExists($name),
      hasManifest: $hasManifest,
      category: $category,
      features: $this->features($manifest['features'] ?? [], $problems),
      docsUrl: $docs,
      configureRoute: is_string($configure) && $configure !== '' ? $configure : NULL,
      problems: $problems,
    );
  }

  /**
   * Parses a manifest file.
   *
   * @param string $file
   *   The manifest's absolute path.
   * @param list<string> $problems
   *   Receives a line when the file is not a YAML mapping.
   *
   * @return array<string, mixed>
   *   The manifest, or an empty array when it cannot be read.
   */
  private function readManifest(string $file, array &$problems): array {
    try {
      $data = Yaml::decode((string) file_get_contents($file));
    }
    catch (InvalidDataTypeException) {
      $data = NULL;
    }
    if (!is_array($data)) {
      $problems[] = 'The manifest is not valid YAML.';
      return [];
    }
    return $data;
  }

  /**
   * The manifest's well-formed features, in order.
   *
   * An entry without a valid id, a label, or with an id used before, is left
   * out and named in $problems, so a broken line never shows as a feature.
   *
   * @param mixed $entries
   *   The manifest's `features` value.
   * @param list<string> $problems
   *   Receives a line per entry left out.
   *
   * @return list<\Drupal\apex\Feature\ApexFeature>
   *   The features.
   */
  private function features(mixed $entries, array &$problems): array {
    if (!is_array($entries)) {
      $problems[] = 'The manifest features value is not a list.';
      return [];
    }
    $features = [];
    $seen = [];
    foreach ($entries as $index => $entry) {
      $id = is_array($entry) && is_string($entry['id'] ?? NULL) ? $entry['id'] : '';
      $label = is_array($entry) && is_string($entry['label'] ?? NULL) ? trim($entry['label']) : '';
      if (!preg_match(self::ID_PATTERN, $id) || $label === '' || isset($seen[$id])) {
        $problems[] = sprintf('Feature entry %s is left out: it needs a unique id (a-z, 0-9, _) and a label.', (string) $index);
        continue;
      }
      $seen[$id] = TRUE;
      $settings = array_values(array_filter(
        is_array($entry['settings'] ?? NULL) ? $entry['settings'] : [],
        'is_string',
      ));
      $features[] = new ApexFeature(
        $id,
        $label,
        is_string($entry['description'] ?? NULL) ? trim($entry['description']) : '',
        $settings,
      );
    }
    return $features;
  }

}
