<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Provides configuration options for file-based CSS and JavaScript injection.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class InjectorOptionsProvider implements InjectorOptionsProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getDirectoryUri(): string {
    return self::DIRECTORY_URI;
  }

  /**
   * {@inheritdoc}
   */
  public function getThemeDirectoryUri(string $themeName): string {
    return self::DIRECTORY_URI . '/' . $themeName;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssInlineFileUri(string $themeName): string {
    return $this->getThemeDirectoryUri($themeName) . '/inline.css';
  }

  /**
   * {@inheritdoc}
   */
  public function getCssDynamicFileUri(string $themeName): string {
    return $this->getThemeDirectoryUri($themeName) . '/dynamic.css';
  }

  /**
   * {@inheritdoc}
   */
  public function getJsDynamicFileUri(string $themeName): string {
    return $this->getThemeDirectoryUri($themeName) . '/dynamic.js';
  }

}
