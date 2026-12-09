<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Integration;

/**
 * Builds and attaches the style sheets that fit contributed modules into APEX.
 *
 * The integrations are listed once, in apex.integrations.yml.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface IntegrationLibraryProviderInterface {

  /**
   * The library name prefix, `apex/integration.<id>`.
   */
  public const LIBRARY_PREFIX = 'integration.';

  /**
   * Reads the valid entries of the integration registry.
   *
   * @return array<string, array{module: string, library: string, css: string}>
   *   Integration id => entry. Malformed entries are left out.
   */
  public function integrations(): array;

  /**
   * Builds one library per integration.
   *
   * @return array<string, array<string, mixed>>
   *   Library definitions keyed by library name, for
   *   hook_library_info_build().
   */
  public function buildLibraries(): array;

  /**
   * Makes each integration a dependency of its contributed library.
   *
   * Does nothing outside an APEX theme or when the module is not installed.
   *
   * @param array<string, array<string, mixed>> $libraries
   *   The extension's library definitions, from hook_library_info_alter().
   * @param string $extension
   *   The extension that owns the libraries.
   */
  public function attach(array &$libraries, string $extension): void;

}
