<?php

declare(strict_types=1);

namespace Drupal\apex\Drush\Commands;

use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ExtensionList;
use Drupal\Core\File\FileSystemInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates a sub-theme of apex_theme from the starter that ships inside it.
 *
 * Drush discovers commands in modules only, so the command for the theme's
 * starter lives in its companion module.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSubthemeCommands extends DrushCommands {

  /**
   * The base theme the new sub-theme extends.
   */
  private const BASE_THEME = 'apex_theme';

  /**
   * The starter folder inside the base theme, and its machine name.
   */
  private const STARTER = 'apex_theme_subtheme';

  /**
   * Names core will not discover as an extension directory.
   *
   * Mirrors RecursiveExtensionFilterCallback::$skippedFolders (a protected
   * property, so it cannot be read from here), plus core's own 'drupal'.
   */
  private const RESERVED_NAMES = [
    'src', 'lib', 'vendor', 'assets', 'css', 'files', 'images', 'js', 'misc',
    'templates', 'includes', 'fixtures', 'drupal',
  ];

  /**
   * Files whose contents are rewritten; every other file is copied as is.
   */
  private const TEXT_EXTENSIONS = [
    'yml', 'theme', 'php', 'inc', 'css', 'js', 'twig', 'md', 'txt', 'svg', 'json',
  ];

  /**
   * Any spelling of the starter's name: what must not survive the rename.
   */
  private const LEFTOVER_PATTERN = '/apex[\s_-]?(theme[\s_-]?)?sub[\s_-]?theme/i';

  /**
   * Constructs an ApexSubthemeCommands object.
   *
   * @param \Drupal\Core\Extension\ExtensionList $themeList
   *   The theme extension list.
   * @param \Drupal\Core\Extension\ExtensionList $moduleList
   *   The module extension list.
   * @param \Drupal\Core\Extension\ExtensionList $profileList
   *   The profile extension list.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   * @param string $appRoot
   *   The Drupal root.
   */
  public function __construct(
    private readonly ExtensionList $themeList,
    private readonly ExtensionList $moduleList,
    private readonly ExtensionList $profileList,
    private readonly FileSystemInterface $fileSystem,
    private readonly string $appRoot,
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
      $container->get('extension.list.theme'),
      $container->get('extension.list.module'),
      $container->get('extension.list.profile'),
      $container->get('file_system'),
      (string) $container->getParameter('app.root'),
    );
  }

  /**
   * Create a sub-theme of APEX Theme in themes/custom.
   *
   * @param string $machine_name
   *   The new theme's machine name.
   * @param array $options
   *   The command options.
   *
   * @return int
   *   The exit code.
   */
  #[CLI\Command(name: 'apex:subtheme')]
  #[CLI\Argument(name: 'machine_name', description: 'Machine name of the new theme, e.g. my_site.')]
  #[CLI\Option(name: 'label', description: 'Human name. Defaults to the machine name in Title Case.')]
  #[CLI\Usage(name: 'drush apex:subtheme my_site', description: 'Create themes/custom/my_site.')]
  #[CLI\Usage(name: 'drush apex:subtheme my_site --label="My Site"', description: 'Same, with a label.')]
  public function subtheme(string $machine_name, array $options = ['label' => NULL]): int {
    $label = $options['label'] ?? ucwords(str_replace('_', ' ', $machine_name));
    $destination = $this->appRoot . '/themes/custom/' . $machine_name;

    $error = $this->validateName($machine_name, $destination) ?? $this->validateLabel($label);
    if ($error === NULL) {
      try {
        $starter = $this->starterPath();
      }
      catch (\RuntimeException $e) {
        $error = $e->getMessage();
      }
    }
    if ($error !== NULL) {
      $this->logger()->error($error);
      return self::EXIT_FAILURE;
    }

    try {
      $this->copyStarter($starter, $destination, $this->renameMap($machine_name, $label));
    }
    catch (\Throwable $e) {
      if (file_exists($destination)) {
        $this->fileSystem->deleteRecursive($destination);
      }
      $this->logger()->error(dt('Could not create @name, nothing was kept: @message', [
        '@name' => $machine_name,
        '@message' => $e->getMessage(),
      ]));
      return self::EXIT_FAILURE;
    }

    foreach ($this->leftovers($destination) as $file) {
      $this->logger()->warning(dt('@file still mentions the starter; rename it by hand.', ['@file' => $file]));
    }

    $this->io()->success(dt('Created @label (@name) in @path.', [
      '@label' => $label,
      '@name' => $machine_name,
      '@path' => $destination,
    ]));
    $this->io()->text([
      dt('Next steps:'),
      '  drush apex:install --no-theme   ' . dt('(only if the APEX modules are not installed yet)'),
      '  drush theme:install ' . $machine_name,
      '  drush config:set system.theme default ' . $machine_name . ' -y',
      '  drush cr',
    ]);
    return self::EXIT_SUCCESS;
  }

  /**
   * Checks a machine name against Drupal's rules for extension names.
   *
   * @param string $name
   *   The proposed machine name.
   * @param string $destination
   *   Where the theme would be written.
   *
   * @return string|null
   *   The reason it is refused, or NULL when it is valid.
   */
  private function validateName(string $name, string $destination): ?string {
    if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
      return dt('"@name" is not a valid machine name: start with a lowercase letter, then use only lowercase letters, numbers and underscores.', ['@name' => $name]);
    }
    if (strlen($name) > DRUPAL_EXTENSION_NAME_MAX_LENGTH) {
      return dt('"@name" is @length characters; the limit is @max.', [
        '@name' => $name,
        '@length' => strlen($name),
        '@max' => DRUPAL_EXTENSION_NAME_MAX_LENGTH,
      ]);
    }
    if (in_array($name, self::RESERVED_NAMES, TRUE)) {
      return dt('"@name" is a reserved name in Drupal; choose another.', ['@name' => $name]);
    }
    // Profiles first: the module list includes them too.
    foreach (['theme' => $this->themeList, 'profile' => $this->profileList, 'module' => $this->moduleList] as $type => $list) {
      if ($list->exists($name)) {
        return dt('"@name" is already used by a @type; choose another.', ['@name' => $name, '@type' => $type]);
      }
    }
    if (file_exists($destination)) {
      return dt('@path already exists; it will not be overwritten.', ['@path' => $destination]);
    }
    return NULL;
  }

  /**
   * Checks a label is safe to write into the .info.yml file unquoted.
   *
   * @param string $label
   *   The proposed label.
   *
   * @return string|null
   *   The reason it is refused, or NULL when it is valid.
   */
  private function validateLabel(string $label): ?string {
    if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u', $label)) {
      return dt('"@label" is not a valid label: use only letters, numbers, spaces, hyphens and underscores.', ['@label' => $label]);
    }
    return NULL;
  }

  /**
   * The starter folder's path, relative to the Drupal root.
   *
   * @return string
   *   The starter folder.
   *
   * @throws \RuntimeException
   *   When the base theme or its starter is missing.
   */
  private function starterPath(): string {
    try {
      $base = $this->themeList->getPath(self::BASE_THEME);
    }
    catch (UnknownExtensionException) {
      throw new \RuntimeException(dt('@base was not found. Get it with: composer require drupal/@base', ['@base' => self::BASE_THEME]));
    }
    $starter = $this->appRoot . '/' . $base . '/' . self::STARTER;
    if (!is_dir($starter)) {
      throw new \RuntimeException(dt('The starter folder @path is missing; reinstall @base.', [
        '@path' => $starter,
        '@base' => self::BASE_THEME,
      ]));
    }
    return $starter;
  }

  /**
   * Every spelling of the starter's name, mapped to the new theme's.
   *
   * The starter spells its name six ways; missing one leaves the new theme
   * half-renamed. strtr() tries the longest key first and never re-replaces.
   *
   * @param string $name
   *   The new machine name.
   * @param string $label
   *   The new label.
   *
   * @return array<string, string>
   *   Starter spelling => new spelling.
   */
  private function renameMap(string $name, string $label): array {
    $pascal = str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));
    $kebab = str_replace('_', '-', $name);
    return [
      'Starter sub-theme for APEX Theme' => 'Sub-theme of APEX Theme',
      // The README this points to is not copied.
      ' See README.md for layer-cascade guidance.' => '',
      'APEX Theme Sub-theme' => $label,
      'APEX Sub-theme' => $label,
      'APEX sub-theme' => $label,
      self::STARTER => $name,
      'ApexThemeSubtheme' => $pascal,
      'apexThemeSubtheme' => lcfirst($pascal),
      'apex-theme-subtheme' => $kebab,
      'apex-subtheme' => $kebab,
    ];
  }

  /**
   * Copies the starter, renaming file names and text contents.
   *
   * @param string $starter
   *   The starter folder.
   * @param string $destination
   *   The new theme's folder.
   * @param array<string, string> $map
   *   Starter spelling => new spelling.
   *
   * @throws \RuntimeException
   *   When a directory or file cannot be written.
   */
  private function copyStarter(string $starter, string $destination, array $map): void {
    $this->makeDirectory($destination);
    $files = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($starter, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($files as $file) {
      $relative = substr($file->getPathname(), strlen($starter) + 1);
      // The README tells people to rename the starter by hand, and the
      // CHANGELOG is the starter's own history, not the new theme's.
      if ($relative === 'README.md' || $relative === 'CHANGELOG.md') {
        continue;
      }
      $target = $destination . '/' . strtr($relative, $map);
      if ($file->isDir()) {
        $this->makeDirectory($target);
        continue;
      }
      $contents = file_get_contents($file->getPathname());
      if ($contents === FALSE) {
        throw new \RuntimeException(dt('Cannot read @file.', ['@file' => $file->getPathname()]));
      }
      if (in_array(strtolower($file->getExtension()), self::TEXT_EXTENSIONS, TRUE)) {
        $contents = strtr($contents, $map);
      }
      if (file_put_contents($target, $contents) === FALSE) {
        throw new \RuntimeException(dt('Cannot write @file.', ['@file' => $target]));
      }
    }
  }

  /**
   * Creates a directory, with its parents.
   *
   * @param string $path
   *   The directory.
   *
   * @throws \RuntimeException
   *   When it cannot be created.
   */
  private function makeDirectory(string $path): void {
    if (!is_dir($path) && !$this->fileSystem->mkdir($path, NULL, TRUE)) {
      throw new \RuntimeException(dt('Cannot create @path.', ['@path' => $path]));
    }
  }

  /**
   * Files in the new theme whose name or text still mentions the starter.
   *
   * @param string $destination
   *   The new theme's folder.
   *
   * @return list<string>
   *   Paths relative to the new theme's folder.
   */
  private function leftovers(string $destination): array {
    $found = [];
    $files = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($destination, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($files as $file) {
      $relative = substr($file->getPathname(), strlen($destination) + 1);
      $text = in_array(strtolower($file->getExtension()), self::TEXT_EXTENSIONS, TRUE)
        ? (string) file_get_contents($file->getPathname())
        : '';
      if (preg_match(self::LEFTOVER_PATTERN, $relative . "\n" . $text)) {
        $found[] = $relative;
      }
    }
    return $found;
  }

}
