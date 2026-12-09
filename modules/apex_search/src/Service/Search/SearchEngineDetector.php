<?php

declare(strict_types=1);

namespace Drupal\apex_search\Service\Search;

use Drupal\apex_search\ApexSearchDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Detects a usable Search API setup without depending on Search API.
 *
 * No Search API class is touched: type-hinting a class from an absent module
 * is a fatal when the container autowires it, before any stand-down runs.
 *
 * It reads config rather than loading entities
 * (`getStorage('search_api_index')->loadByProperties()`), because during
 * install or an unusual Kernel module order `search_api` can be installed
 * while its entity types are unregistered (`PluginNotFoundException`), and
 * PHPStan cannot see `SearchApiConfigEntityStorage` without the dependency.
 * `ConfigFactory::listAll()` needs no entity type and stays true whether or
 * not Search API's plugin system has booted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SearchEngineDetector implements SearchEngineDetectorInterface {

  /**
   * Config name prefix every Search API index shares.
   */
  private const INDEX_PREFIX = 'search_api.index.';

  /**
   * Constructs a SearchEngineDetector.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Answers whether the optional companion modules are installed.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Reads Search API index config without loading a Search API entity.
   * @param object|null $searchPageRepository
   *   Core Search's `search.search_page_repository`, or NULL when core Search
   *   is not installed. Untyped, as the class may not exist.
   */
  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ?object $searchPageRepository = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isEngineInstalled(): bool {
    return $this->moduleHandler->moduleExists('search_api');
  }

  /**
   * {@inheritdoc}
   */
  public function isFacetsInstalled(): bool {
    return $this->moduleHandler->moduleExists('facets');
  }

  /**
   * {@inheritdoc}
   */
  public function hasUsableIndex(): bool {
    if (!$this->isEngineInstalled()) {
      return FALSE;
    }

    foreach ($this->configFactory->listAll(self::INDEX_PREFIX) as $name) {
      if ($this->configFactory->get($name)->get('status') === TRUE) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function isActive(): bool {
    return $this->hasUsableIndex();
  }

  /**
   * {@inheritdoc}
   */
  public function searchPath(): ?string {
    $view = $this->configFactory->get(
      'views.view.' . ApexSearchDefaults::SEARCH_VIEW_ID,
    );
    if ($view->isNew()) {
      return NULL;
    }

    $displays = $view->get('display');
    if (!is_array($displays)) {
      return NULL;
    }

    // The display id is not assumed: a page display is found by having a
    // path, so renaming `page_1` does not silently break the search box.
    foreach ($displays as $display) {
      if (!is_array($display)) {
        continue;
      }
      $path = $display['display_options']['path'] ?? NULL;
      if (is_string($path) && $path !== '') {
        return $path;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resultsPath(): ?string {
    if ($this->isActive()) {
      $path = $this->searchPath();
      if ($path !== NULL) {
        return $path;
      }
    }

    return $this->coreSearchPath();
  }

  /**
   * {@inheritdoc}
   */
  public function usesCoreSearch(): bool {
    return !($this->isActive() && $this->searchPath() !== NULL)
      && $this->coreSearchPath() !== NULL;
  }

  /**
   * The path of core Search's default page, or NULL.
   *
   * Asks core's own repository, which knows the "default" rule (the
   * configured default page when active, else the first active page).
   *
   * @return string|null
   *   `search/<page path>`, or NULL when core Search is absent or has no
   *   active page.
   */
  private function coreSearchPath(): ?string {
    $repository = $this->searchPageRepository;
    if ($repository === NULL || !$this->moduleHandler->moduleExists('search')) {
      return NULL;
    }

    $default = $repository->getDefaultSearchPage();
    $pages = $repository->getActiveSearchPages();
    if (!is_string($default) || !isset($pages[$default])) {
      return NULL;
    }

    return 'search/' . $pages[$default]->getPath();
  }

}
