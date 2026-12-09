<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\UnitTestCase;

/**
 * Pins how APEX registers a file it generates at runtime.
 *
 * Five modules write a CSS or JS file and hand it to the library system:
 * apex_schemes, apex_color, apex_region_backgrounds, apex_injector and
 * apex_ai_gateway. Building the reference and registering it is owned by
 * `apex.css.file_manager`; these checks keep modules from re-inventing it:
 *
 * - A root-relative URL is resolved against `base_path()` a second time by
 *   core, so it 404s on a sub-directory install.
 * - A `?v=` hash makes `AssetResolver` refuse to aggregate the file.
 * - Content hashing belongs to core's aggregate key.
 *
 * Every check is a grep over shipped source: these are properties of how the
 * code is written, which no runtime test on a site rooted at `/` exercises.
 *
 * @group apex
 */
#[Group('apex')]
final class GeneratedAssetContractTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Modules that generate an asset and register it.
   *
   * @var list<string>
   */
  private const GENERATOR_MODULES = [
    'apex_ai_gateway',
    'apex_color',
    'apex_injector',
    'apex_region_backgrounds',
    'apex_schemes',
  ];

  /**
   * Every generated asset is registered by URI, never by a built URL.
   *
   * `FileUrlGeneratorInterface::generateString()` turns a `public://`
   * URI into a root-relative URL. That is the right call when the caller
   * writes an `href` itself, and the wrong one when the value is going
   * into a library definition: `LibraryDiscoveryParser` strips the
   * leading slash and `CssCollectionRenderer` runs `generateString()`
   * again, prepending `base_path()` a second time.
   *
   * Two callers legitimately write an href and are listed here by name.
   * Anything else calling the generator inside a generated-asset module
   * is the sub-directory 404 coming back.
   */
  public function testGeneratedAssetsAreRegisteredByUriNotUrl(): void {
    $offenders = [];

    foreach (self::GENERATOR_MODULES as $module) {
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        if (!str_contains((string) file_get_contents($file), 'generateString(')) {
          continue;
        }
        $offenders[] = $this->relative($file);
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files build an asset URL inside a module that generates '
      . 'assets. A library definition must receive the public:// URI so '
      . 'core resolves it exactly once; only code writing its own href '
      . 'should call generateString(). Offenders: '
      . implode(', ', $offenders),
    );
  }

  /**
   * No generated asset is registered with a cache-busting query string.
   *
   * `AssetResolver::getCssAssets()` refuses to preprocess any asset
   * whose path contains `?`, so a `?v=` hash silently opts the file out
   * of aggregation — which is why filenames are stable and busting is
   * left entirely to core (the aggregate cache key, and the global
   * asset query string).
   *
   * @param string $module
   *   The module to scan.
   */
  #[DataProvider('generatorModules')]
  public function testNoGeneratedAssetCarriesAQueryString(string $module): void {
    $offenders = [];

    foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
      $source = (string) file_get_contents($file);
      // Strip comments first so the rule's own explanation does not trip it.
      $source = $this->stripComments($source);
      if (preg_match("/'\\?v='|\"\\?v=\"/", $source) === 1) {
        $offenders[] = $this->relative($file);
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files append a ?v= cache-busting query to a generated '
      . 'asset. Core will not aggregate a path containing "?"; write '
      . 'through apex.css.file_manager and let core bust the cache. '
      . 'Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * Only the shared manager hashes a generated asset's content.
   *
   * Busting belongs to core, via the aggregate key and the global query
   * string. Scoped to file-hashing functions: hashing a value in memory
   * (`ColorSchemeRenderer`'s `md5(serialize($colors))` map key) never names
   * anything.
   */
  public function testOnlyTheSharedManagerHashesGeneratedAssets(): void {
    $offenders = [];
    $pattern = '/\b(md5_file|sha1_file|hash_file|crc32_file)\s*\(/';

    foreach (self::GENERATOR_MODULES as $module) {
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        $source = $this->stripComments((string) file_get_contents($file));
        if (preg_match($pattern, $source) === 1) {
          $offenders[] = $this->relative($file);
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files hash a generated asset themselves. Cache busting '
      . 'belongs to core: the aggregate key already folds in the file '
      . "contents, and ApexCssFileManager::write() resets core's global "
      . 'query string. Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * No generated asset is declared `type: external`.
   *
   * `external` is for a URL on another host; registering the stream URI
   * needs no such escape hatch. CDN assets live in `apex_font`, which is not
   * scanned.
   */
  public function testNoGeneratedAssetIsDeclaredExternal(): void {
    $offenders = [];

    foreach (self::GENERATOR_MODULES as $module) {
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        $source = $this->stripComments((string) file_get_contents($file));
        if (str_contains($source, "'external'")) {
          $offenders[] = $this->relative($file);
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      "These files declare a library asset as type: external inside a "
      . 'module that generates local files. A public:// stream URI needs '
      . 'no such escape hatch. Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * The manager is the only thing that names a registered asset.
   *
   * A module calling `saveData()` itself writes a file the manager cannot
   * find, delete, or cache-bust.
   *
   * `InjectorFileManager` is allowed: it stores the inline CSS blob, read
   * back into a `<style>` tag and never linked by URL. The rule covers
   * registered assets only.
   */
  public function testGeneratorModulesDoNotWriteAssetsThemselves(): void {
    $allowed = [
      'modules/apex/modules/apex_injector/src/Service/Injector/InjectorFileManager.php',
    ];
    $offenders = [];

    foreach (self::GENERATOR_MODULES as $module) {
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        $relative = $this->relative($file);
        if (in_array($relative, $allowed, TRUE)) {
          continue;
        }
        $source = $this->stripComments((string) file_get_contents($file));
        if (str_contains($source, '->saveData(')) {
          $offenders[] = $relative;
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files write a file directly. Generated assets go through '
      . 'ApexCssFileManagerInterface::write(), which owns the '
      . 'content-addressed filename and reaps the previous generation. '
      . 'Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * A changed generated file always rebuilds the aggregate that holds it.
   *
   * A stale aggregate would serve old colors from a URL that still returns
   * 200. Core keys each aggregate with
   * `AssetGroupSetHashTrait::generateHash()`:
   *
   * 1. When an item's `version` is `-1`, core replaces it with
   *    `hash('xxh64', file_get_contents($asset['data']))`.
   *    `LibraryDiscoveryParser` (lines 280-282) sets `-1` for any library
   *    that declares no `version`.
   * 2. Un-aggregated, `ApexCssFileManager::write()` resets core's global
   *    asset query string.
   *
   * Filenames are descriptive, never a busting mechanism, so guarantee 1 is
   * load-bearing: no library in a generator module may declare a `version`,
   * which would swap core's content hash for a static string.
   */
  public function testGeneratorLibrariesDeclareNoVersion(): void {
    $offenders = [];

    foreach (self::GENERATOR_MODULES as $module) {
      $file = $this->repoRoot() . '/modules/apex/modules/' . $module
        . '/' . $module . '.libraries.yml';
      if (!is_file($file)) {
        continue;
      }
      $lines = explode("\n", (string) file_get_contents($file));
      foreach ($lines as $number => $line) {
        if (preg_match('/^\s*version\s*:/', $line) === 1) {
          $offenders[] = $this->relative($file) . ':' . ($number + 1);
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These libraries declare a version. That replaces the content hash '
      . 'core would otherwise fold into the aggregate cache key, so a '
      . 'changed generated file could keep being served from a stale '
      . 'aggregate. Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * No module hand-writes the placeholder swap.
   *
   * `ApexCssFileManagerInterface::registerCss()` / ::registerJs() own the
   * swap, so subscripting `$libraries[...]['css'|'js']` in a generator module
   * means someone rebuilt it.
   *
   * `apex_schemes` is exempt: its libraries are built in
   * `hook_library_info_build`, one per scheme, so there is no placeholder to
   * unset.
   *
   * `ApexAiHooks` is allowed one subscript that is not a swap: it displaces
   * a generated stylesheet already on a library it does not own. The branch
   * is currently unreachable (no `color-scheme` library exists in `apex`).
   * The allowance is by exact path so it cannot cover a real swap.
   */
  public function testNoModuleHandWritesThePlaceholderSwap(): void {
    $allowed = [
      'modules/apex/modules/apex_ai_gateway/src/Hook/ApexAiHooks.php',
    ];
    $offenders = [];
    $pattern = '/\$libraries\[[^\]]+\]\[\s*[\'"](?:css|js)[\'"]\s*\]/';

    foreach (self::GENERATOR_MODULES as $module) {
      if ($module === 'apex_schemes') {
        continue;
      }
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        $relative = $this->relative($file);
        if (in_array($relative, $allowed, TRUE)) {
          continue;
        }
        $source = $this->stripComments((string) file_get_contents($file));
        if (preg_match($pattern, $source) === 1) {
          $offenders[] = $relative;
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files reach into a library definition to register a '
      . 'generated asset. Call ApexCssFileManagerInterface::registerCss() '
      . 'or ::registerJs(), which own the placeholder swap and the '
      . 'reasons behind it. Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * No module hand-writes the `hook_css_alter` weight pin.
   *
   * A pin that never matches does not error; the stylesheet keeps its
   * default group and weight. Assigning `CSS_AGGREGATE_THEME` inside a
   * generator module is the marker. `apex_schemes` is exempt: it pins every
   * scheme file under `apex/schemes/` and `apex/custom-` by directory
   * prefix. Static stylesheets pinned by `apex_style` and `apex_animation`
   * are out of scope.
   */
  public function testNoModuleHandWritesTheWeightPin(): void {
    $offenders = [];

    foreach (self::GENERATOR_MODULES as $module) {
      if ($module === 'apex_schemes') {
        continue;
      }
      foreach ($this->phpFilesIn($this->moduleDir($module)) as $file) {
        $source = $this->stripComments((string) file_get_contents($file));
        if (str_contains($source, 'CSS_AGGREGATE_THEME')) {
          $offenders[] = $this->relative($file);
        }
      }
    }
    sort($offenders);

    $this->assertSame(
      [],
      $offenders,
      'These files pin a generated stylesheet themselves. Call '
      . 'ApexCssFileManagerInterface::pin(), which matches by identity — '
      . 'the substring tests these replaced could silently never match. '
      . 'Offenders: ' . implode(', ', $offenders),
    );
  }

  /**
   * Supplies the generator modules one per test case.
   *
   * @return \Generator<string, array{string}>
   *   Module name keyed by itself.
   */
  public static function generatorModules(): \Generator {
    foreach (self::GENERATOR_MODULES as $module) {
      yield $module => [$module];
    }
  }

  /**
   * Absolute path to a sub-module's shipped source.
   *
   * @param string $module
   *   The sub-module machine name.
   *
   * @return string
   *   The absolute directory path.
   */
  private function moduleDir(string $module): string {
    return $this->repoRoot() . '/modules/apex/modules/' . $module . '/src';
  }

  /**
   * The repository root, derived from this file's location.
   *
   * @return string
   *   The absolute path.
   */
  private function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Makes a path readable in a failure message.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The path relative to the repository root.
   */
  private function relative(string $path): string {
    return str_replace($this->repoRoot() . '/', '', $path);
  }

  /**
   * Every PHP file under a directory.
   *
   * @param string $directory
   *   The absolute directory to walk.
   *
   * @return list<string>
   *   Absolute file paths, sorted.
   */
  private function phpFilesIn(string $directory): array {
    if (!is_dir($directory)) {
      return [];
    }

    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $directory,
        \FilesystemIterator::SKIP_DOTS,
      ),
    );
    foreach ($iterator as $file) {
      if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
        $files[] = $file->getPathname();
      }
    }
    sort($files);

    return $files;
  }

  /**
   * Removes comments so a rule is not tripped by its own rationale.
   *
   * @param string $source
   *   PHP source.
   *
   * @return string
   *   The source with comment tokens removed.
   */
  private function stripComments(string $source): string {
    $kept = [];
    foreach (token_get_all($source) as $token) {
      if (is_array($token)) {
        if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
          continue;
        }
        $kept[] = $token[1];
        continue;
      }
      $kept[] = $token;
    }

    return implode('', $kept);
  }

}
