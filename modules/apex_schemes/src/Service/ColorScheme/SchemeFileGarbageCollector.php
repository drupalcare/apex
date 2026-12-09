<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Service\ColorScheme;

use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;

/**
 * Garbage-collects unused generated scheme style sheets after a grace period.
 *
 * Owner ruling Q1: deleted by cron only, after the same grace core gives its
 * own CSS aggregates (`aggregate_gc_threshold`, default 45 days,
 * CssCollectionOptimizerLazy::deleteAll()). The used set has one owner,
 * SchemeStylesheetsInterface::usedUris(); the tombstones are a different
 * fact (when a file was first seen unused), kept in State.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeFileGarbageCollector implements SchemeFileGarbageCollectorInterface {

  /**
   * State key: generated file URI => when it was first seen unused.
   */
  public const STATE_KEY = 'apex_schemes.unused_stylesheets';

  /**
   * Core's default grace for CSS aggregates, in seconds.
   */
  private const DEFAULT_THRESHOLD = 86400 * 45;

  /**
   * Constructs a SchemeFileGarbageCollector.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface $stylesheets
   *   Owns the style sheets in use.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   Lists the generated files.
   * @param \Drupal\Core\State\StateInterface $state
   *   Holds the tombstones.
   */
  public function __construct(
    private readonly SchemeStylesheetsInterface $stylesheets,
    private readonly FileSystemInterface $fileSystem,
    private readonly StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function collect(int $now): array {
    // Asked first: if working out the used set fails, nothing is deleted.
    $used = array_flip(array_values($this->stylesheets->usedUris()));
    $threshold = (int) Settings::get('aggregate_gc_threshold', self::DEFAULT_THRESHOLD);

    $tombstones = $this->state->get(self::STATE_KEY, []);
    $tombstones = is_array($tombstones) ? $tombstones : [];

    $kept = [];
    $expired = [];
    foreach ($this->candidates() as $uri) {
      if (isset($used[$uri])) {
        // In use (again): no tombstone.
        continue;
      }

      $since = $tombstones[$uri] ?? NULL;
      $since = is_int($since) ? $since : $now;

      if ($now - $since > $threshold) {
        $expired[] = $uri;
        continue;
      }

      $kept[$uri] = $since;
    }

    // Asked again right before deleting: a rule saved while this pass ran
    // may have put an expired file back in use.
    $deleted = [];
    if ($expired !== []) {
      $usedNow = array_flip(array_values($this->stylesheets->usedUris()));
      foreach ($expired as $uri) {
        if (isset($usedNow[$uri])) {
          continue;
        }
        // Deleted without resetting core's asset query string: nothing
        // links a file that has been unused past the threshold, so busting
        // every asset URL once per file would only flush browser caches.
        try {
          $this->fileSystem->delete($uri);
        }
        catch (FileException) {
          // Still on disk: keep its record and try again on the next pass.
          $kept[$uri] = is_int($tombstones[$uri] ?? NULL) ? $tombstones[$uri] : $now;
          continue;
        }
        $deleted[] = $uri;
      }
    }

    // Rewritten whole: records of used, deleted or vanished files go.
    $this->state->set(self::STATE_KEY, $kept);

    return ['deleted' => $deleted, 'tombstoned' => array_keys($kept)];
  }

  /**
   * Every generated scheme style sheet on disk.
   *
   * Only the two places the generators write: predefined files under
   * `public://apex/schemes/` and custom files named `custom-*.css` in
   * `public://apex/`, which other modules share. Signature style sheets live
   * in the module and are never listed.
   *
   * @return list<string>
   *   Stream URIs.
   */
  private function candidates(): array {
    $uris = [];
    $places = [
      'public://apex/schemes' => '/\.css$/',
      'public://apex' => '/^custom-.+\.css$/',
    ];
    foreach ($places as $dir => $mask) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($dir)) {
        continue;
      }
      $real = $this->fileSystem->realpath($dir);
      if (!is_string($real) || !is_dir($real)) {
        continue;
      }
      foreach (array_keys($this->fileSystem->scanDirectory($dir, $mask, ['recurse' => FALSE])) as $uri) {
        if (is_string($uri)) {
          $uris[] = $uri;
        }
      }
    }

    return $uris;
  }

}
