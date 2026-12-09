<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Interface for Injector Sanitizer service.
 *
 * Provides CSS sanitization and optional compression. The sanitization is
 * hygiene for a user who can already inject JavaScript, not a security
 * boundary.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface InjectorSanitizerInterface {

  /**
   * Sanitizes CSS content: hygiene for a user who can already inject JS.
   *
   * Removes unwanted CSS constructs like:
   * - javascript: URLs
   * - expression() functions (IE)
   * - behavior: properties (IE)
   * - -moz-binding properties
   * - data: URLs with scripts
   * - external @import statements (whole statement, every spelling).
   *
   * @param string $css
   *   The CSS content to sanitize.
   *
   * @return string
   *   The sanitized CSS content.
   */
  public function sanitizeCss(string $css): string;

  /**
   * Compresses CSS content by removing unnecessary whitespace.
   *
   * @param string $css
   *   The CSS content to compress.
   *
   * @return string
   *   The compressed CSS content.
   */
  public function compressCss(string $css): string;

  /**
   * Sanitizes and compresses CSS content.
   *
   * @param string $css
   *   The CSS content to process.
   *
   * @return string
   *   The sanitized and compressed CSS content.
   */
  public function processCss(string $css): string;

}
