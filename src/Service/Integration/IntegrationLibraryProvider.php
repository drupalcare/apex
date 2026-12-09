<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Integration;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Turns apex.integrations.yml into libraries attached to contributed modules.
 *
 * Attached with hook_library_info_alter() as a dependency of the contributed
 * module's own library, rather than with `libraries-extend` in a theme, so
 * adding an integration needs no theme edit and no new code. Core caches
 * library definitions per active theme (LibraryDiscoveryCollector::getCid()),
 * which is what makes the APEX-theme check here hold per theme.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class IntegrationLibraryProvider implements IntegrationLibraryProviderInterface {

  /**
   * The registry, relative to the apex module.
   */
  private const REGISTRY = 'apex.integrations.yml';

  /**
   * The parsed registry, once per request.
   *
   * @var array<string, array{module: string, library: string, css: string}>|null
   */
  private ?array $integrations = NULL;

  /**
   * Constructs an IntegrationLibraryProvider.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   Locates the apex module.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Answers whether a contributed module is installed.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Answers whether an APEX theme is active.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function integrations(): array {
    if ($this->integrations !== NULL) {
      return $this->integrations;
    }

    $path = $this->moduleList->getPath('apex') . '/' . self::REGISTRY;
    $raw = is_file($path) ? Yaml::decode((string) file_get_contents($path)) : [];

    $this->integrations = [];
    foreach (is_array($raw) ? $raw : [] as $id => $entry) {
      if (!is_string($id) || !is_array($entry)) {
        continue;
      }
      $module = $entry['module'] ?? NULL;
      $library = $entry['library'] ?? NULL;
      $css = $entry['css'] ?? NULL;
      if (is_string($module) && $module !== '' && is_string($library) && $library !== '' && is_string($css) && $css !== '') {
        $this->integrations[$id] = [
          'module' => $module,
          'library' => $library,
          'css' => $css,
        ];
      }
    }

    return $this->integrations;
  }

  /**
   * {@inheritdoc}
   */
  public function buildLibraries(): array {
    $libraries = [];
    foreach ($this->integrations() as $id => $entry) {
      $libraries[self::LIBRARY_PREFIX . $id] = [
        'css' => [
          'component' => [
            $entry['css'] => [],
          ],
        ],
      ];
    }

    return $libraries;
  }

  /**
   * {@inheritdoc}
   */
  public function attach(array &$libraries, string $extension): void {
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    foreach ($this->integrations() as $id => $entry) {
      if ($entry['module'] !== $extension || !isset($libraries[$entry['library']]) || !$this->moduleHandler->moduleExists($extension)) {
        continue;
      }
      $libraries[$entry['library']]['dependencies'][] = 'apex/' . self::LIBRARY_PREFIX . $id;
    }
  }

}
