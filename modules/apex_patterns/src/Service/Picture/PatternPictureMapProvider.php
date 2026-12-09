<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Picture;

use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\paragraphs_bundles\Service\Picture\PbPictureMapProviderInterface;
use Psr\Log\LoggerInterface;

/**
 * Hands the Paragraphs Bundles picture binder the `pictures` of APEX patterns.
 *
 * The registry (data/patterns.json) is the one source. A pattern is found by
 * a variant class (`pb-sl-<family>--<variant>`) on its root paragraph, the
 * class apex_patterns writes into pb_display_css_classes. Some variant classes
 * are carried by more than one pattern (a pattern may add a second variant to
 * a shared one); such a class answers only when every pattern carrying it has
 * the same pictures, so the binder moves on to the pattern's own class.
 *
 * Every slot with a style goes to the binder: a media slot with its view
 * mode, an `image` field slot with view_mode ''. A slot with style null is
 * left out.
 *
 * WHY A SMALL CACHED INDEX. The binder asks on every paragraph render, so
 * this runs on public pages. Only the derived index (slot keys and maps by
 * class, a few KB) is cached, in the discovery bin under a key carrying the
 * registry file's mtime and size, the same version the registry keys its own
 * cache on. A deployed file is picked up without a cache rebuild, and the
 * front end never loads the whole registry while the file is unchanged.
 *
 * WHY IT FAILS CLOSED. The registry throws when its file is missing or
 * broken; that is right on the pattern admin pages, and wrong on a public
 * page. Here a broken registry means no binding: the binder keeps each
 * bundle's own display. The error is logged once per file version (the empty
 * index is cached under that version), never a 500.
 *
 * @phpstan-import-type PictureSlot from \Drupal\paragraphs_bundles\Service\Picture\PbPictureMapProviderInterface
 */
final class PatternPictureMapProvider implements PbPictureMapProviderInterface {

  /**
   * The cache id prefix; the registry file's version is appended.
   */
  private const CACHE_PREFIX = 'apex_patterns:picture_index:';

  /**
   * Slot keys any pattern binds, or NULL until first read.
   *
   * @var list<string>|null
   */
  private ?array $slotKeys = NULL;

  /**
   * Pictures maps keyed by "<root bundle> <variant class>"; NULL = ambiguous.
   *
   * @var array<string, array<string, PictureSlot>|null>|null
   */
  private ?array $byClass = NULL;

  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly CacheBackendInterface $cache,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function slots(): array {
    $this->load();
    return $this->slotKeys ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function pictures(string $bundle, string $class): ?array {
    if (!str_starts_with($class, 'pb-sl-') || !str_contains($class, '--')) {
      return NULL;
    }
    return $this->index()[$bundle . ' ' . $class] ?? NULL;
  }

  /**
   * Returns the class index.
   *
   * @return array<string, array<string, PictureSlot>|null>
   *   Maps keyed by "<root bundle> <variant class>".
   */
  private function index(): array {
    $this->load();
    return $this->byClass ?? [];
  }

  /**
   * Fills the slot keys and class index once per request.
   *
   * From the discovery cache when the registry file is unchanged; otherwise
   * built from the registry and cached. A registry that throws gives an
   * empty index, logged, and cached for that file version.
   */
  private function load(): void {
    if ($this->byClass !== NULL && $this->slotKeys !== NULL) {
      return;
    }
    $cacheId = self::CACHE_PREFIX . self::registryVersion();
    $cached = $this->cache->get($cacheId);
    if ($cached !== FALSE && is_array($cached->data)
      && is_array($cached->data['slots'] ?? NULL) && is_array($cached->data['byClass'] ?? NULL)) {
      $this->slotKeys = $cached->data['slots'];
      $this->byClass = $cached->data['byClass'];
      return;
    }
    try {
      [$slots, $byClass] = self::build($this->registry->patterns());
    }
    catch (\RuntimeException $e) {
      $this->logger->error('Pattern pictures are off until the pattern registry is fixed: @message', [
        '@message' => $e->getMessage(),
      ]);
      [$slots, $byClass] = [[], []];
    }
    $this->cache->set($cacheId, ['slots' => $slots, 'byClass' => $byClass], CacheBackendInterface::CACHE_PERMANENT, [PatternRegistryInterface::CACHE_TAG]);
    $this->slotKeys = $slots;
    $this->byClass = $byClass;
  }

  /**
   * Builds the slot keys and the class index from the registry's patterns.
   *
   * @param array<string, array<string, mixed>> $patterns
   *   The registry patterns.
   *
   * @return array{0: list<string>, 1: array<string, array<string, PictureSlot>|null>}
   *   The slot keys, and the maps keyed by "<root bundle> <variant class>".
   */
  private static function build(array $patterns): array {
    $slots = [];
    $index = [];
    foreach ($patterns as $pattern) {
      $map = self::mediaSlots($pattern);
      foreach (array_keys($map) as $slot) {
        $slots[$slot] = $slot;
      }
      $bundle = $pattern['tree']['bundle'] ?? NULL;
      if (!is_string($bundle)) {
        continue;
      }
      foreach ($pattern['classes']['variant'] ?? [] as $class) {
        $key = $bundle . ' ' . $class;
        if (!array_key_exists($key, $index)) {
          $index[$key] = $map;
        }
        elseif ($index[$key] !== $map) {
          // Two patterns share the class with different pictures.
          $index[$key] = NULL;
        }
      }
    }
    return [array_values($slots), $index];
  }

  /**
   * Returns the registry file's version: its path hash, mtime and size.
   *
   * The registry keys its own cache on the same three values. The path is
   * data/patterns.json in this module, as PatternRegistry::defaultPath()
   * derives it (Picture -> Service -> src -> the module directory).
   *
   * @return string
   *   The version, or "<hash>:missing" when the file cannot be read.
   */
  private static function registryVersion(): string {
    $path = dirname(__DIR__, 3) . '/data/patterns.json';
    $hash = hash('xxh3', $path);
    $modified = is_file($path) ? filemtime($path) : FALSE;
    $size = $modified === FALSE ? FALSE : filesize($path);
    if ($modified === FALSE || $size === FALSE) {
      return $hash . ':missing';
    }
    return $hash . ':' . $modified . ':' . $size;
  }

  /**
   * Returns a pattern's complete media slots, sorted by key.
   *
   * @param array<string, mixed> $pattern
   *   One registry pattern.
   *
   * @return array<string, PictureSlot>
   *   The slots the binder can apply.
   */
  private static function mediaSlots(array $pattern): array {
    $slots = [];
    $pictures = is_array($pattern['pictures'] ?? NULL) ? $pattern['pictures'] : [];
    foreach ($pictures as $key => $slot) {
      if (!is_string($key) || !is_array($slot)) {
        continue;
      }
      if (!is_string($slot['style'] ?? NULL) || !is_bool($slot['responsive'] ?? NULL)) {
        continue;
      }
      // An `image` field no formatter draws names only its style; its
      // view_mode is ''. The check script requires view_mode on media slots.
      $viewMode = $slot['view_mode'] ?? '';
      if (!is_string($viewMode)) {
        continue;
      }
      $slots[$key] = [
        'style' => $slot['style'],
        'responsive' => $slot['responsive'],
        'view_mode' => $viewMode,
      ];
    }
    ksort($slots);
    return $slots;
  }

}
