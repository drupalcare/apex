<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Interface for Injector Attacher service.
 *
 * Handles attaching CSS and JavaScript to pages based on
 * enable flags in theme settings and file existence.
 *
 * File-based architecture:
 * - Code content read from files (public://apex_injector/)
 * - Enable flags stored in theme settings
 * - Files written only on form submit
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface InjectorAttacherInterface {

  /**
   * Attaches all enabled CSS and JavaScript to the page.
   *
   * Checks enable flags before attaching each type.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   * @param string $themeName
   *   The active theme machine name.
   */
  public function attachInjections(array &$attachments, string $themeName): void;

  /**
   * Attaches inline CSS from file if enabled.
   *
   * Reads CSS from public://apex_injector/inline.css,
   * sanitizes and injects into page head.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   * @param string $themeName
   *   The active theme machine name.
   */
  public function attachInlineCss(array &$attachments, string $themeName): void;

  /**
   * Attaches dynamic CSS library if enabled.
   *
   * Attaches the css-dynamic library if file exists and enabled.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   * @param string $themeName
   *   The active theme machine name.
   */
  public function attachDynamicCss(array &$attachments, string $themeName): void;

  /**
   * Attaches dynamic JavaScript library if enabled.
   *
   * Attaches the js-dynamic library if file exists and enabled.
   *
   * @param array<string, mixed> $attachments
   *   The page attachments array to modify.
   * @param string $themeName
   *   The active theme machine name.
   */
  public function attachDynamicJs(array &$attachments, string $themeName): void;

  /**
   * Checks if inline CSS injection is enabled.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if enabled, FALSE otherwise.
   */
  public function isInlineCssEnabled(string $themeName): bool;

  /**
   * Checks if dynamic CSS injection is enabled.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if enabled, FALSE otherwise.
   */
  public function isDynamicCssEnabled(string $themeName): bool;

  /**
   * Checks if dynamic JS injection is enabled.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE if enabled, FALSE otherwise.
   */
  public function isDynamicJsEnabled(string $themeName): bool;

}
