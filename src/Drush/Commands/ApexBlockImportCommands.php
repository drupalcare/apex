<?php

declare(strict_types=1);

namespace Drupal\apex\Drush\Commands;

use Drupal\apex\Service\Block\BlockImporterInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Copies another theme's blocks into an APEX theme on demand.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBlockImportCommands extends DrushCommands {

  /**
   * Constructs an ApexBlockImportCommands object.
   *
   * @param \Drupal\apex\Service\Block\BlockImporterInterface $blockImporter
   *   The block importer.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   */
  public function __construct(
    private readonly BlockImporterInterface $blockImporter,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct();
  }

  /**
   * Creates the command file.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   *
   * @return self
   *   The command file.
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('apex.block_importer'),
      $container->get('module_handler'),
    );
  }

  /**
   * Copy a theme's blocks into an APEX theme, mapping regions.
   *
   * @param string $source
   *   The theme to copy blocks from.
   * @param string $target
   *   The APEX theme to copy blocks into.
   */
  #[CLI\Command(name: 'apex:import-blocks')]
  #[CLI\Argument(name: 'source', description: 'Theme to copy blocks from.')]
  #[CLI\Argument(name: 'target', description: 'APEX theme to copy blocks into.')]
  #[CLI\Usage(name: 'drush apex:import-blocks my_theme', description: 'Copy my_theme blocks into apex_theme.')]
  public function importBlocks(string $source, string $target = 'apex_theme'): void {
    if (!$this->moduleHandler->moduleExists('block')) {
      $this->logger()->error(dt('The Block module is not installed.'));
      return;
    }

    $report = $this->blockImporter->import($source, $target);
    foreach ($report['copied'] as $line) {
      $this->output()->writeln(' copied    ' . $line);
    }
    foreach ($report['disabled'] as $line) {
      $this->output()->writeln(' disabled  ' . $line);
    }
    foreach ($report['skipped'] as $line) {
      $this->output()->writeln(' skipped   ' . $line);
    }
    foreach ($report['errors'] as $line) {
      $this->logger()->error($line);
    }
    $summary = $report['errors'] === [] ? 'success' : 'warning';
    $this->logger()->{$summary}(dt('@copied copied, @disabled disabled, @skipped skipped, @errors errors, @translations translations.', [
      '@copied' => count($report['copied']),
      '@disabled' => count($report['disabled']),
      '@skipped' => count($report['skipped']),
      '@errors' => count($report['errors']),
      '@translations' => $report['translations'],
    ]));
  }

}
