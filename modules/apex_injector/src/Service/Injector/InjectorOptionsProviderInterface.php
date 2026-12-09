<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Interface for Injector Options Provider service.
 *
 * Provides configuration constants and file path information for
 * file-based CSS and JavaScript injection.
 *
 * Architecture:
 * - Code content stored in files (public://apex_injector/{theme}/)
 * - Only metadata (enable flags) in theme settings
 * - Files written on form submit only
 *
 * Every file lives under a per-theme subdirectory, since the enable flags and
 * the pasted code are both properties of one theme's settings; a shared path
 * would let one theme's save overwrite another's stored code. Every caller
 * passes the theme name.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface InjectorOptionsProviderInterface {

  /*
   * File URIs - Where code content is stored.
   */

  /**
   * Base directory for injector files, shared by every theme.
   *
   * Never the directory a file is actually written to — see
   * ::getThemeDirectoryUri().
   */
  public const DIRECTORY_URI = 'public://apex_injector';

  /*
   * Theme setting keys - Enable/disable flags.
   */

  /**
   * Theme setting key for inline CSS enabled flag.
   */
  public const SETTING_CSS_INLINE_ON = 'injector__css_inline_on';

  /**
   * Theme setting key for dynamic CSS enabled flag.
   */
  public const SETTING_CSS_DYNAMIC_ON = 'injector__css_dynamic_on';

  /**
   * Theme setting key for dynamic JS enabled flag.
   */
  public const SETTING_JS_DYNAMIC_ON = 'injector__js_dynamic_on';

  /*
   * Methods.
   */

  /**
   * Gets the shared base directory URI for injector files.
   *
   * @return string
   *   The URI for the injector directory.
   */
  public function getDirectoryUri(): string;

  /**
   * Gets the per-theme directory URI a theme's injector files live under.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The URI for the theme's injector directory.
   */
  public function getThemeDirectoryUri(string $themeName): string;

  /**
   * Gets the inline CSS file URI for one theme.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The URI for the inline CSS file.
   */
  public function getCssInlineFileUri(string $themeName): string;

  /**
   * Gets the dynamic CSS file URI for one theme.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The URI for the dynamic CSS file.
   */
  public function getCssDynamicFileUri(string $themeName): string;

  /**
   * Gets the dynamic JS file URI for one theme.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The URI for the dynamic JS file.
   */
  public function getJsDynamicFileUri(string $themeName): string;

}
