<?php

declare(strict_types=1);

namespace Drupal\apex_social\Service\Platform;

use Drupal\apex_social\ApexSocialDefaults;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Component\Serialization\Yaml;

/**
 * Provides access to built-in social media platform definitions.
 *
 * This service loads platform definitions from the module's platforms.yml file
 * which contains labels, brand colors, and SVG icons for each platform.
 *
 * @package Drupal\apex_social\Service\Platform
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class PlatformRegistry implements PlatformRegistryInterface {

  /**
   * Cached platform definitions.
   *
   * @var array<string, array{label: string, color: string, icon: string, icon_glyph?: string}>|null
   */
  private ?array $platforms = NULL;

  /**
   * Constructs a PlatformRegistry service.
   *
   * @param \Drupal\Core\Extension\ExtensionPathResolver $extensionPathResolver
   *   The extension path resolver service.
   */
  public function __construct(
    private readonly ExtensionPathResolver $extensionPathResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getPlatforms(): array {
    if ($this->platforms === NULL) {
      $this->loadPlatforms();
    }

    return $this->platforms ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function getPlatform(string $id): ?array {
    $platforms = $this->getPlatforms();

    return $platforms[$id] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getIcon(string $id, string $fill = ApexSocialDefaults::FILL): string {
    $platform = $this->getPlatform($id);
    $artwork = ApexSocialDefaults::FILL_ARTWORK[$fill] ?? 'disc';
    if ($artwork === 'glyph' && !empty($platform['icon_glyph'])) {
      return $platform['icon_glyph'];
    }

    return $platform['icon'] ?? '';
  }

  /**
   * {@inheritdoc}
   */
  public function getPlatformOptions(): array {
    $options = [];
    foreach ($this->getPlatforms() as $id => $platform) {
      $options[$id] = $platform['label'];
    }

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function isBuiltIn(string $id): bool {
    return isset($this->getPlatforms()[$id]);
  }

  /**
   * Loads platform definitions from the YAML file.
   */
  private function loadPlatforms(): void {
    $modulePath = $this->extensionPathResolver->getPath('module', 'apex_social');
    $filePath = $modulePath . '/config/platforms.yml';

    if (file_exists($filePath)) {
      $content = file_get_contents($filePath);
      if ($content !== FALSE) {
        $this->platforms = Yaml::decode($content) ?? [];
        return;
      }
    }

    $this->platforms = [];
  }

}
