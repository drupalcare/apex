<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\apex\Service\Block\BlockImporterInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Brings a site's existing blocks into APEX when an APEX theme is installed.
 *
 * Runs only when the site's default theme is a contributed or custom theme:
 * a core default (Olivero, Claro...) or an APEX default keeps APEX's own
 * blocks. Skipped during configuration sync, which brings its own blocks.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexThemeInstallHooks {

  /**
   * Constructs an ApexThemeInstallHooks object.
   *
   * @param \Drupal\apex\Service\Block\BlockImporterInterface $blockImporter
   *   The block importer.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Config\ConfigInstallerInterface $configInstaller
   *   The config installer, for the sync flag.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    private readonly BlockImporterInterface $blockImporter,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ConfigInstallerInterface $configInstaller,
    private readonly MessengerInterface $messenger,
    private readonly TranslationInterface $stringTranslation,
    #[Autowire(service: 'logger.channel.apex')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Implements hook_themes_installed().
   *
   * @param list<string> $themeList
   *   The themes just installed.
   */
  #[Hook('themes_installed')]
  public function themesInstalled(array $themeList): void {
    try {
      if ($this->configInstaller->isSyncing() || !$this->moduleHandler->moduleExists('block')) {
        return;
      }

      $source = (string) $this->configFactory->get('system.theme')->get('default');
      if (!$this->blockImporter->isImportableSource($source)) {
        return;
      }

      foreach ($themeList as $theme) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($theme) || !$this->themeDetection->isApexBasedTheme($theme)) {
          continue;
        }
        if ($this->blockImporter->hasImported($theme)) {
          continue;
        }
        $this->report($theme, $source, $this->blockImporter->import($source, $theme));
      }
    }
    catch (\Throwable $e) {
      // An import problem must never break the theme installation.
      $this->logger->error('APEX block import skipped: @message', ['@message' => $e->getMessage()]);
    }
  }

  /**
   * Implements hook_themes_uninstalled().
   *
   * Core deletes an uninstalled theme's blocks, so a later reinstall must be
   * free to import again.
   *
   * @param list<string> $themes
   *   The themes just uninstalled.
   */
  #[Hook('themes_uninstalled')]
  public function themesUninstalled(array $themes): void {
    foreach ($themes as $theme) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (is_string($theme)) {
        $this->blockImporter->forget($theme);
      }
    }
  }

  /**
   * Tells the site builder what was imported.
   *
   * @param string $theme
   *   The APEX theme that received blocks.
   * @param string $source
   *   The theme the blocks came from.
   * @param array{copied: list<string>, disabled: list<string>, skipped: list<string>, errors: list<string>, translations: int} $report
   *   The import report.
   */
  private function report(string $theme, string $source, array $report): void {
    $this->messenger->addStatus($this->stringTranslation->translate('APEX copied @copied block(s) from @source into @theme; @disabled had no matching region and were added disabled to Content; @skipped skipped. Run "drush apex:import-blocks" to see the details or repeat it.', [
      '@copied' => count($report['copied']),
      '@disabled' => count($report['disabled']),
      '@skipped' => count($report['skipped']),
      '@source' => $source,
      '@theme' => $theme,
    ]));
    if ($report['errors'] !== []) {
      $this->messenger->addWarning($this->stringTranslation->translate('@count block(s) could not be copied; see the log.', ['@count' => count($report['errors'])]));
    }
    $this->logger->info('APEX block import @source -> @theme: @lines', [
      '@source' => $source,
      '@theme' => $theme,
      '@lines' => implode('; ', array_merge($report['copied'], $report['disabled'], $report['skipped'], $report['errors'])),
    ]);
  }

}
