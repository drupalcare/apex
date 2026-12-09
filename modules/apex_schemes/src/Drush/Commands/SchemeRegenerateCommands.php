<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Drush\Commands;

use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollectorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands for the generated APEX scheme style sheets.
 *
 * Only the selections in use have a style sheet
 * (ColorSchemeNegotiatorInterface::usedSelections()). A predefined file's
 * name carries a fingerprint of its template and the engine data, so editing
 * those writes a new file by itself; an engine CODE change does not, and
 * `apex:schemes:regenerate` rewrites the files in use. Unused files are left
 * to the garbage collector, which deletes them only after core's
 * `aggregate_gc_threshold`; `apex:schemes:clear` runs it now.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeRegenerateCommands extends DrushCommands {

  /**
   * Constructs a SchemeRegenerateCommands instance.
   *
   * The services are closures, not the services: Drush builds every command
   * class at boot from the cached container, so a changed constructor anywhere
   * in the chain, or a service a container compiled earlier does not have,
   * would crash `drush cr` itself. Resolving them only when a command runs
   * avoids that.
   *
   * @param \Closure(): \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface $negotiatorFactory
   *   Returns the negotiator, owner of the selections in use.
   * @param \Closure(): \Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface $stylesheetsFactory
   *   Returns the service that writes each selection's style sheet.
   * @param \Closure(): \Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollectorInterface $garbageCollectorFactory
   *   Returns the garbage collector of unused style sheets.
   * @param \Closure(): \Drupal\apex_schemes\Service\ColorScheme\SchemeLibraryInvalidatorInterface $libraryInvalidatorFactory
   *   Returns the scheme library invalidator.
   * @param \Drupal\Core\Cache\CacheTagsInvalidatorInterface $cacheTagsInvalidator
   *   Invalidates the `apex_schemes` cache tag after regeneration.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The current time, for the garbage collection pass.
   */
  public function __construct(
    private readonly \Closure $negotiatorFactory,
    private readonly \Closure $stylesheetsFactory,
    private readonly \Closure $garbageCollectorFactory,
    private readonly \Closure $libraryInvalidatorFactory,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly TimeInterface $time,
  ) {
    parent::__construct();
  }

  /**
   * Creates the command file; Drush calls this instead of the constructor.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command file.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      static fn (): ColorSchemeNegotiatorInterface => $container->get('apex_schemes.negotiator'),
      static fn (): SchemeStylesheetsInterface => $container->get(SchemeStylesheetsInterface::class),
      static fn (): SchemeFileGarbageCollectorInterface => $container->get(SchemeFileGarbageCollectorInterface::class),
      static fn (): SchemeLibraryInvalidatorInterface => $container->get(SchemeLibraryInvalidatorInterface::class),
      $container->get('cache_tags.invalidator'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Rewrites the style sheet of every scheme selection in use.
   *
   * Use after changing PHP under `src/Service/SchemeEngine/`, or theme CSS
   * that depends on the generated variable names. Template and engine-data
   * edits need no command: they change the file name. Reports the count
   * regenerated and any selection that failed.
   */
  #[CLI\Command(name: 'apex:schemes:regenerate', aliases: ['asr'])]
  #[CLI\Usage(
    name: 'drush apex:schemes:regenerate',
    description: 'Rewrite the stylesheet of every scheme selection in use (rules and APEX theme settings).',
  )]
  public function regenerate(): int {
    $this->io()->title('APEX Scheme Regeneration');

    $stylesheets = ($this->stylesheetsFactory)();
    $succeeded = 0;
    $failed = [];
    foreach (($this->negotiatorFactory)()->usedSelections() as $selection) {
      if ($stylesheets->uriFor($selection, TRUE) === NULL) {
        $failed[] = $selection->key();
        continue;
      }
      $succeeded++;
    }

    $this->cacheTagsInvalidator->invalidateTags(['apex_schemes']);
    ($this->libraryInvalidatorFactory)()->invalidate();

    $this->io()->success(sprintf(
      '%d stylesheet(s) in use regenerated.',
      $succeeded,
    ));

    if ($failed !== []) {
      $this->io()->warning(sprintf(
        '%d selection(s) failed to regenerate (scheme|mode|backgrounds):',
        count($failed),
      ));
      $this->io()->listing($failed);
      return DrushCommands::EXIT_FAILURE;
    }

    return DrushCommands::EXIT_SUCCESS;
  }

  /**
   * Runs the unused-stylesheet garbage collection now.
   *
   * The same pass cron runs: an unused generated file is recorded, and
   * deleted only once core's `aggregate_gc_threshold` has passed since it
   * was first seen unused. Nothing in use is ever deleted.
   */
  #[CLI\Command(name: 'apex:schemes:clear', aliases: ['asc'])]
  #[CLI\Usage(
    name: 'drush apex:schemes:clear',
    description: 'Collect unused generated scheme stylesheets now; each is deleted only after the aggregate_gc_threshold grace period.',
  )]
  public function clear(): int {
    $this->io()->title('APEX Scheme Stylesheet Collection');

    $result = ($this->garbageCollectorFactory)()->collect($this->time->getCurrentTime());

    $this->io()->success(sprintf(
      '%d unused stylesheet(s) deleted; %d waiting out the grace period.',
      count($result['deleted']),
      count($result['tombstoned']),
    ));

    return DrushCommands::EXIT_SUCCESS;
  }

}
