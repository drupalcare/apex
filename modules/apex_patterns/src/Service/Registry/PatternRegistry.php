<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Registry;

use Drupal\Core\Cache\CacheBackendInterface;

/**
 * Reads data/patterns.json once per file version and serves it from memory.
 *
 * WHY A SHIPPED FILE AND NOT CONFIG ENTITIES. A pattern is a frozen id that
 * recipes and AI prompts name; a site builder editing one would fork an id
 * everything else still points at. Its tree is recursive, and core has no
 * recursive typed-config precedent. Shipped data keeps one owner (the module)
 * and needs no config sync. The cost is that the file changes only with a
 * module update, which is the intent.
 *
 * WHY IT FAILS LOUDLY. A registry that quietly returned "no patterns" would
 * turn a missing or broken file into a page that looks empty but healthy, and
 * into builds that degrade to plain text blocks with nothing to say so.
 *
 * The parsed file is cached in the discovery bin under a key that carries the
 * file's modification time, so a deployed update is read without a cache
 * rebuild and an unchanged file is parsed once.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternRegistry implements PatternRegistryInterface {

  /**
   * The cache id prefix; the file's mtime is appended.
   */
  private const CACHE_PREFIX = 'apex_patterns:registry:';

  /**
   * The parsed registry, or NULL until first read.
   *
   * @var array<string, mixed>|null
   */
  private ?array $registry = NULL;

  /**
   * Components keyed by id, or NULL until first read.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $componentsById = NULL;

  /**
   * Foundations keyed by id, or NULL until first read.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $foundationsById = NULL;

  /**
   * Library groups keyed by id and sorted by order, or NULL until first read.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $groupsById = NULL;

  /**
   * Patterns keyed by id, or NULL until first read.
   *
   * @var array<string, array<string, mixed>>|null
   */
  private ?array $byId = NULL;

  /**
   * Constructs the registry.
   *
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The discovery cache bin, cleared by a cache rebuild.
   * @param string|null $registryPath
   *   Absolute path to the registry file. NULL derives it from this file's
   *   own location, which is what production uses; a test passes a path.
   */
  public function __construct(
    private readonly CacheBackendInterface $cache,
    private readonly ?string $registryPath = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function meta(): array {
    return $this->load()['registry'];
  }

  /**
   * {@inheritdoc}
   */
  public function conventions(): array {
    return $this->load()['conventions'];
  }

  /**
   * {@inheritdoc}
   */
  public function families(): array {
    $families = [];
    foreach ($this->load()['families'] as $family) {
      $families[$family['id']] = $family;
    }
    return $families;
  }

  /**
   * {@inheritdoc}
   */
  public function patterns(): array {
    if ($this->byId === NULL) {
      $this->byId = [];
      foreach ($this->load()['patterns'] as $pattern) {
        $this->byId[$pattern['id']] = $pattern;
      }
    }
    return $this->byId;
  }

  /**
   * {@inheritdoc}
   */
  public function pattern(string $id): ?array {
    return $this->patterns()[$id] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function patternsOfFamily(string $familyId): array {
    return array_filter(
      $this->patterns(),
      static fn (array $pattern): bool => $pattern['family'] === $familyId,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function shapes(): array {
    $shapes = [];
    foreach ($this->load()['shapes'] as $shape) {
      $shapes[$shape['id']] = $shape;
    }
    return $shapes;
  }

  /**
   * {@inheritdoc}
   */
  public function libraryGroups(): array {
    if ($this->groupsById === NULL) {
      $groups = $this->load()['library']['groups'] ?? [];
      usort($groups, static fn (array $a, array $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
      $this->groupsById = [];
      foreach ($groups as $group) {
        $this->groupsById[$group['id']] = $group;
      }
    }
    return $this->groupsById;
  }

  /**
   * {@inheritdoc}
   */
  public function components(): array {
    if ($this->componentsById === NULL) {
      $this->componentsById = [];
      foreach ($this->load()['components'] as $component) {
        $this->componentsById[$component['id']] = $component;
      }
    }
    return $this->componentsById;
  }

  /**
   * {@inheritdoc}
   */
  public function labels(): array {
    return array_map('strval', (array) ($this->load()['labels'] ?? []));
  }

  /**
   * {@inheritdoc}
   */
  public function component(string $id): ?array {
    return $this->components()[$id] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function foundations(): array {
    if ($this->foundationsById === NULL) {
      $this->foundationsById = [];
      foreach ($this->load()['foundations'] as $foundation) {
        $this->foundationsById[$foundation['id']] = $foundation;
      }
    }
    return $this->foundationsById;
  }

  /**
   * {@inheritdoc}
   */
  public function foundation(string $id): ?array {
    return $this->foundations()[$id] ?? NULL;
  }

  /**
   * Reads and parses the registry file, from cache when it is unchanged.
   *
   * @return array<string, mixed>
   *   The registry.
   *
   * @throws \RuntimeException
   *   When the file is missing, unreadable, not JSON, or lacks a section.
   */
  private function load(): array {
    if ($this->registry !== NULL) {
      return $this->registry;
    }
    $path = $this->registryPath ?? self::defaultPath();
    $modified = is_file($path) ? filemtime($path) : FALSE;
    if ($modified === FALSE) {
      throw new \RuntimeException(sprintf('The pattern registry is not readable at %s.', $path));
    }
    $cacheId = self::CACHE_PREFIX . hash('xxh3', $path) . ':' . $modified . ':' . filesize($path);
    $cached = $this->cache->get($cacheId);
    if ($cached !== FALSE && is_array($cached->data)) {
      $this->registry = $cached->data;
      return $this->registry;
    }
    $raw = file_get_contents($path);
    $parsed = $raw === FALSE ? NULL : json_decode($raw, TRUE);
    foreach (['registry', 'conventions', 'families', 'patterns', 'shapes', 'library', 'components', 'foundations'] as $section) {
      if (!is_array($parsed) || !isset($parsed[$section]) || !is_array($parsed[$section])) {
        throw new \RuntimeException(sprintf('The pattern registry at %s has no "%s" section.', $path, $section));
      }
    }
    if (!isset($parsed['library']['groups']) || !is_array($parsed['library']['groups'])) {
      throw new \RuntimeException(sprintf('The pattern registry at %s has no "library" groups.', $path));
    }
    if ($parsed['patterns'] === []) {
      throw new \RuntimeException(sprintf('The pattern registry at %s holds no patterns.', $path));
    }
    $this->cache->set($cacheId, $parsed, CacheBackendInterface::CACHE_PERMANENT, [self::CACHE_TAG]);
    $this->registry = $parsed;
    return $this->registry;
  }

  /**
   * Where the registry sits relative to this file.
   *
   * @return string
   *   The absolute path.
   */
  private static function defaultPath(): string {
    // Registry -> Service -> src -> the module directory.
    return dirname(__DIR__, 3) . '/data/patterns.json';
  }

}
