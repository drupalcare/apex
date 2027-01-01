<?php

declare(strict_types=1);

namespace Drupal\apex\Drush\Commands;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Extension\Dependency;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\Core\Extension\ThemeInstallerInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Enable or uninstall the whole APEX suite in one command.
 *
 * A Drupal recipe (recipes/apex-full) can install the suite but installs
 * modules one at a time — 36 container rebuilds — and cannot uninstall.
 * These commands batch the whole set into a single ModuleInstaller call
 * (the fast path, like `drush en`) and add the teardown recipes lack,
 * handling the APEX theme in the correct order both directions.
 *
 * Membership is derived from each module's info.yml `package`:
 *   - `APEX`             → the suite; installed and removed.
 *   - `APEX Development` → the test kit; never installed, always removed.
 * New APEX modules are picked up automatically — no list to maintain.
 *
 * Install skips, and names, any suite module that cannot install on this
 * site — hidden, incompatible with the running core, or missing a
 * dependency — because core validates the whole batch first and one such
 * module would abort every other install (ModuleInstaller::install()).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexLifecycleCommands extends DrushCommands {

  /**
   * The info.yml package label for the core APEX suite.
   */
  private const PACKAGE = 'APEX';

  /**
   * The info.yml package label for development-only APEX modules.
   */
  private const PACKAGE_DEVELOPMENT = 'APEX Development';

  /**
   * The APEX front-end theme machine name.
   */
  private const THEME = 'apex_theme';

  /**
   * Constructs an ApexLifecycleCommands object.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list (discovers APEX modules by package).
   * @param \Drupal\Core\Extension\ThemeExtensionList $themeList
   *   The theme extension list (installed-theme lookups).
   * @param \Drupal\Core\Extension\ModuleInstallerInterface $moduleInstaller
   *   The module installer (batched install/uninstall).
   * @param \Drupal\Core\Extension\ThemeInstallerInterface $themeInstaller
   *   The theme installer.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory (reads/writes system.theme).
   * @param \Drupal\Core\DrupalKernelInterface $kernel
   *   The kernel; it outlives a container rebuild, so it hands out current
   *   services after a module install.
   * @param \Drupal\Core\Extension\ModuleUninstallValidatorInterface $themeDependencyValidator
   *   Core's check for installed themes that need a module.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly ThemeExtensionList $themeList,
    private readonly ModuleInstallerInterface $moduleInstaller,
    private readonly ThemeInstallerInterface $themeInstaller,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly DrupalKernelInterface $kernel,
    private readonly ModuleUninstallValidatorInterface $themeDependencyValidator,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('extension.list.module'),
      $container->get('extension.list.theme'),
      $container->get('module_installer'),
      $container->get('theme_installer'),
      $container->get('config.factory'),
      $container->get('kernel'),
      $container->get('module_required_by_themes_uninstall_validator'),
    );
  }

  /**
   * Install the full APEX suite and set the APEX theme as default.
   *
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @option theme
   *   Install the APEX theme and set it as the default theme (default on;
   *   pass --no-theme to skip).
   */
  #[CLI\Command(name: 'apex:install', aliases: ['apex-on'])]
  #[CLI\Option(name: 'theme', description: 'Install and default the APEX theme.')]
  #[CLI\Usage(name: 'drush apex:install', description: 'Install the core suite + theme.')]
  public function apexInstall(
    array $options = ['theme' => TRUE],
  ): void {
    $this->io()->title('APEX — install suite');

    $candidates = $this->installableModules(
      $this->apexModules([self::PACKAGE], installedOnly: FALSE),
    );
    $installed = array_keys($this->moduleList->getAllInstalledInfo());
    $toInstall = array_values(array_diff($candidates, $installed));

    if ($toInstall === []) {
      $this->io()->note('All targeted APEX modules are already installed.');
    }
    else {
      // One batched install call — a single container/router rebuild.
      $this->moduleInstaller->install($toInstall);
      $this->io()->success(
        sprintf('Installed %d module(s): %s',
          count($toInstall), implode(', ', $toInstall)),
      );
    }

    if ((bool) $options['theme']) {
      // Installing modules rebuilt the container, so the injected theme
      // services predate it. Installing the theme through them saved the
      // theme's blocks while the theme handler did not know the theme yet, and
      // core's Block::preSave() then moved every one to region '' and disabled
      // it. Drush's own theme:install fetches fresh services for this reason.
      $container = $this->kernel->getContainer();
      $themeList = $container->get('extension.list.theme');
      if (!isset($themeList->getAllInstalledInfo()[self::THEME])) {
        $container->get('theme_installer')->install([self::THEME]);
      }
      $this->configFactory->getEditable('system.theme')
        ->set('default', self::THEME)
        ->save();
      $this->io()->success('Set ' . self::THEME . ' as the default theme.');
    }
  }

  /**
   * Uninstall the full APEX suite, removing the theme first.
   *
   * Core blocks uninstalling a module an installed theme depends on, so the
   * themes go first: this swaps the default (and admin) theme to the
   * fallback when either is the APEX theme or one of its sub-themes,
   * uninstalls the APEX theme together with every installed sub-theme (core
   * refuses a base theme whose sub-theme stays), then uninstalls every
   * installed APEX module, the test kit included, in one call.
   *
   * Core also refuses a module whose fields or content still exist. That is
   * checked before the first change, so a refusal leaves the site as it was
   * instead of without its theme.
   *
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @option fallback-theme
   *   Core theme to make default before removing the APEX theme.
   *
   * @return int
   *   The exit code: a failure when core would refuse the uninstall, or the
   *   fallback theme is an APEX theme or needs a module that goes.
   */
  #[CLI\Command(name: 'apex:uninstall', aliases: ['apex-off'])]
  #[CLI\Option(name: 'fallback-theme', description: 'Core theme to fall back to.')]
  #[CLI\Usage(name: 'drush apex:uninstall', description: 'Tear down the whole suite + theme.')]
  public function apexUninstall(
    array $options = ['fallback-theme' => 'olivero'],
  ): int {
    $this->io()->title('APEX — uninstall suite');

    $modules = $this->apexModules(
      [self::PACKAGE, self::PACKAGE_DEVELOPMENT],
      installedOnly: TRUE,
    );
    $themes = $this->apexThemes();
    if ($modules === [] && $themes === []) {
      $this->io()->note('No APEX modules or theme are installed.');
      return self::EXIT_SUCCESS;
    }

    $fallback = (string) ($options['fallback-theme'] ?: 'olivero');
    // An APEX theme that is not installed yet counts too: it would bring
    // apex_theme back as its base theme.
    $fallbackData = $this->themeList->getList()[$fallback] ?? NULL;
    $fallbackBases = $fallbackData->base_themes ?? [];
    if ($themes !== []
      && (in_array($fallback, $themes, TRUE) || isset($fallbackBases[self::THEME]))) {
      $this->io()->error(sprintf('Nothing was removed. %s is an APEX theme, so it cannot be the fallback. Name another theme with --fallback-theme.', $fallback));
      return self::EXIT_FAILURE;
    }

    // Core would refuse these modules once the fallback is installed.
    $needed = array_intersect(
      array_keys($fallbackData->module_dependencies ?? []),
      $this->withDependents($modules),
    );
    if ($themes !== [] && $needed !== []) {
      $this->io()->error(sprintf('Nothing was removed. The theme %s needs %s, so it cannot be the fallback. Name another theme with --fallback-theme.', $fallback, implode(', ', $needed)));
      return self::EXIT_FAILURE;
    }

    $reasons = $this->uninstallRefusals($modules, $themes);
    if ($reasons !== []) {
      $this->io()->error('Nothing was removed. These modules cannot be uninstalled yet:');
      $this->io()->listing($reasons);
      $this->io()->text('Fix each reason first. Fields and content that use a module have to be deleted; back up anything you want to keep. Then run cron, which clears the deleted field data, and run this command again.');
      return self::EXIT_FAILURE;
    }

    if (!$this->io()->confirm(
      sprintf('Uninstall %d APEX theme(s) and %d module(s)?',
        count($themes), count($modules)),
      FALSE,
    )) {
      $this->io()->warning('Aborted.');
      return self::EXIT_SUCCESS;
    }

    // 1. Themes first — core refuses to uninstall modules they still need.
    if ($themes !== []) {
      if (!isset($this->themeList->getAllInstalledInfo()[$fallback])) {
        $this->themeInstaller->install([$fallback]);
      }
      // Installing a theme rebuilds the container on current core, and a save
      // through the injected factory would then not reach the theme installer,
      // which refuses to remove the default theme it still sees.
      $systemTheme = $this->kernel->getContainer()->get('config.factory')
        ->getEditable('system.theme');
      if (in_array($systemTheme->get('default'), $themes, TRUE)) {
        $systemTheme->set('default', $fallback);
      }
      if (in_array($systemTheme->get('admin'), $themes, TRUE)) {
        $systemTheme->set('admin', $fallback);
      }
      $systemTheme->save();
      $this->themeInstaller->uninstall($themes);
      $this->io()->success(sprintf(
        'Removed %s; default theme is now %s.',
        implode(', ', $themes), $systemTheme->get('default')));
    }

    // 2. Modules — one batched call; core resolves order (parent apex last).
    if ($modules !== []) {
      // Removing the themes may have rebuilt the container as well.
      $this->kernel->getContainer()->get('module_installer')->uninstall($modules);
      $this->io()->success(
        sprintf('Uninstalled %d module(s).', count($modules)));
    }

    return self::EXIT_SUCCESS;
  }

  /**
   * Lists why core would refuse to uninstall the modules.
   *
   * @param list<string> $modules
   *   The modules to uninstall.
   * @param list<string> $themes
   *   The themes that are removed before the modules.
   *
   * @return list<string>
   *   One plain-text line per refused module; empty when core would agree.
   */
  private function uninstallRefusals(array $modules, array $themes): array {
    $data = $this->moduleList->getList();
    $lines = [];
    foreach ($this->moduleInstaller->validateUninstall($this->withDependents($modules)) as $module => $reasons) {
      $reasons = array_map('strval', $reasons);
      // The themes are still installed at this point, so core names them as a
      // reason. It is a real one only when some other theme needs the module.
      if (array_diff($this->themesRequiring($module), $themes) === []) {
        $reasons = array_diff(
          $reasons,
          array_map('strval', $this->themeDependencyValidator->validate($module)),
        );
      }
      if ($reasons !== []) {
        $lines[] = sprintf(
          '%s (%s): %s',
          $data[$module]->info['name'],
          $module,
          Html::decodeEntities(strip_tags(implode('; ', $reasons))),
        );
      }
    }

    return $lines;
  }

  /**
   * Adds the installed modules that need one of the given modules.
   *
   * ModuleInstaller::uninstall() takes those along and validates them too.
   *
   * @param list<string> $modules
   *   The modules to uninstall.
   *
   * @return list<string>
   *   Every module core would uninstall.
   */
  private function withDependents(array $modules): array {
    $data = $this->moduleList->getList();
    $installed = array_keys($this->moduleList->getAllInstalledInfo());
    $all = $modules;
    foreach ($modules as $module) {
      $dependents = array_keys($data[$module]->required_by ?? []);
      $all = array_merge($all, array_intersect($dependents, $installed));
    }

    return array_values(array_unique($all));
  }

  /**
   * Returns the installed themes that declare a module as a dependency.
   *
   * @param string $module
   *   The module machine name.
   *
   * @return list<string>
   *   Theme machine names.
   */
  private function themesRequiring(string $module): array {
    $themes = [];
    foreach ($this->themeList->getAllInstalledInfo() as $name => $info) {
      foreach ($info['dependencies'] ?? [] as $dependency) {
        if (Dependency::createFromString($dependency)->getName() === $module) {
          $themes[] = $name;
          break;
        }
      }
    }

    return $themes;
  }

  /**
   * Returns the installed APEX theme and every installed sub-theme of it.
   *
   * @return list<string>
   *   Theme machine names; empty when apex_theme is not installed.
   */
  private function apexThemes(): array {
    $installed = $this->themeList->getAllInstalledInfo();
    if (!isset($installed[self::THEME])) {
      return [];
    }

    $themes = [self::THEME];
    foreach (array_keys($installed) as $name) {
      // base_themes is the full ancestor chain (ThemeExtensionList::
      // doGetBaseThemes() recurses), so sub-sub-themes are found too.
      $baseThemes = $this->themeList->get($name)->base_themes ?? [];
      if (isset($baseThemes[self::THEME])) {
        $themes[] = $name;
      }
    }

    return $themes;
  }

  /**
   * Drops, and names, the modules core would refuse to install.
   *
   * @param list<string> $candidates
   *   Module machine names.
   *
   * @return list<string>
   *   The candidates that are visible, compatible with the running core and
   *   have every dependency available on disk.
   */
  private function installableModules(array $candidates): array {
    $data = $this->moduleList->getList();
    $installable = [];
    foreach ($candidates as $name) {
      $info = $data[$name]->info;
      // The full transitive dependency set: ModuleExtensionList builds
      // `requires` from the dependency graph.
      $missing = array_diff(
        array_keys($data[$name]->requires ?? []),
        array_keys($data),
      );
      $reason = match (TRUE) {
        !empty($info['hidden']) => 'hidden',
        !empty($info['core_incompatible']) => 'incompatible with this core',
        $missing !== [] => 'missing ' . implode(', ', $missing),
        default => NULL,
      };
      if ($reason === NULL) {
        $installable[] = $name;
      }
      else {
        $this->io()->warning(sprintf('Skipped %s: %s.', $name, $reason));
      }
    }

    return $installable;
  }

  /**
   * Returns APEX module machine names selected by package.
   *
   * @param list<string> $packages
   *   The info.yml package labels to match.
   * @param bool $installedOnly
   *   TRUE to restrict to currently-installed modules, FALSE for all
   *   discovered modules.
   *
   * @return list<string>
   *   The matching module machine names.
   */
  private function apexModules(array $packages, bool $installedOnly): array {
    $source = $installedOnly
      ? $this->moduleList->getAllInstalledInfo()
      : $this->moduleList->getAllAvailableInfo();

    $names = [];
    foreach ($source as $name => $info) {
      if (in_array($info['package'] ?? '', $packages, TRUE)) {
        $names[] = $name;
      }
    }

    return $names;
  }

}
