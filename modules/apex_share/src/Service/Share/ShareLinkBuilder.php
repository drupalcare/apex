<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\apex_social\Service\Platform\PlatformRegistryInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Component\Serialization\Yaml;

/**
 * Builds social media share URLs for a given page.
 *
 * Loads share URL patterns from config/share_urls.yml, retrieves platform
 * icons and colors from apex_social's PlatformRegistry, and reads enabled
 * platforms from theme settings.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ShareLinkBuilder implements ShareLinkBuilderInterface {

  /**
   * Cached share URL patterns.
   *
   * @var array<string, array{url: string}>|null
   */
  private ?array $shareUrls = NULL;

  /**
   * Constructs a ShareLinkBuilder service.
   *
   * @param \Drupal\apex_social\Service\Platform\PlatformRegistryInterface $platformRegistry
   *   The social platform registry service.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $extensionPathResolver
   *   The extension path resolver service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly PlatformRegistryInterface $platformRegistry,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ExtensionPathResolver $extensionPathResolver,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildShareLinks(string $pageUrl, string $pageTitle): array {
    $enabledPlatforms = $this->getEnabledPlatforms();
    $shareUrls = $this->getShareUrls();
    $links = [];

    $encodedUrl = rawurlencode($pageUrl);
    $encodedTitle = rawurlencode($pageTitle);
    // An unset key is the owner default (rule 34): the verticals seed none.
    $newWindow = (bool) ($this->getThemeSetting('share__new_window_on')
      ?? ApexShareDefaults::NEW_WINDOW_ON);
    // The fill picks the icon artwork, as in apex_social.
    $fill = (string) ($this->getThemeSetting('share__fill') ?? ApexShareDefaults::FILL);

    foreach ($enabledPlatforms as $platformId) {
      if (!isset($shareUrls[$platformId])) {
        continue;
      }

      $platform = $this->platformRegistry->getPlatform($platformId);
      if ($platform === NULL) {
        continue;
      }

      $shareUrl = str_replace(
        ['{url}', '{title}'],
        [$encodedUrl, $encodedTitle],
        $shareUrls[$platformId]['url'],
      );

      $isEmail = $platformId === 'email';

      $links[] = [
        'platform' => $platformId,
        'url' => $shareUrl,
        'label' => $platform['label'],
        'svg' => $this->platformRegistry->getIcon($platformId, $fill),
        // No brand hex: the color is owned by the apex_social:icons
        // style sheet, and the button falls back to it when `color` is NULL.
        'color' => NULL,
        'is_email' => $isEmail,
        'new_tab' => $isEmail ? FALSE : $newWindow,
      ];
    }

    return $links;
  }

  /**
   * {@inheritdoc}
   */
  public function getShareablePlatforms(): array {
    $shareUrls = $this->getShareUrls();
    $options = [];

    foreach (array_keys($shareUrls) as $platformId) {
      $platform = $this->platformRegistry->getPlatform($platformId);
      if ($platform !== NULL) {
        $options[$platformId] = $platform['label'];
      }
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function hasShareUrl(string $platformId): bool {
    $shareUrls = $this->getShareUrls();

    return isset($shareUrls[$platformId]);
  }

  /**
   * {@inheritdoc}
   */
  public function getEnabledPlatforms(): array {
    $setting = $this->getThemeSetting('share__platforms_list');

    if (!is_array($setting)) {
      return [];
    }

    return array_values(array_filter($setting, 'is_string'));
  }

  /**
   * {@inheritdoc}
   */
  public function getEnabledContentTypes(): array {
    $setting = $this->getThemeSetting('share__content_types_list');

    if (!is_array($setting)) {
      return [];
    }

    return array_values(array_filter($setting, 'is_string'));
  }

  /**
   * Loads share URL patterns from the YAML config file.
   *
   * @return array<string, array{url: string}>
   *   An associative array of platform IDs to share URL patterns.
   */
  private function getShareUrls(): array {
    if ($this->shareUrls !== NULL) {
      return $this->shareUrls;
    }

    $modulePath = $this->extensionPathResolver->getPath('module', 'apex_share');
    $filePath = $modulePath . '/config/share_urls.yml';

    if (is_file($filePath)) {
      try {
        $content = file_get_contents($filePath);
        if ($content !== FALSE) {
          $this->shareUrls = Yaml::decode($content) ?? [];
          return $this->shareUrls;
        }
      }
      catch (\Exception) {
        // Fall through to return empty array.
      }
    }

    $this->shareUrls = [];
    return $this->shareUrls;
  }

  /**
   * Gets a theme setting value from the active theme.
   *
   * @param string $settingName
   *   The setting name.
   *
   * @return mixed
   *   The setting value, or NULL if not set.
   */
  private function getThemeSetting(string $settingName): mixed {
    $activeTheme = $this->themeManager->getActiveTheme();

    return $this->themeSettingsProvider
      ->getSetting($settingName, $activeTheme->getName());
  }

}
