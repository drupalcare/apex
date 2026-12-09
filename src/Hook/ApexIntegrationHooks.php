<?php

declare(strict_types=1);

namespace Drupal\apex\Hook;

use Drupal\apex\Service\Integration\IntegrationLibraryProviderInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hooks for the style sheets that fit contributed modules into APEX.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexIntegrationHooks {

  /**
   * Constructs ApexIntegrationHooks.
   *
   * @param \Drupal\apex\Service\Integration\IntegrationLibraryProviderInterface $integrations
   *   Builds and attaches the integration libraries.
   */
  public function __construct(
    private readonly IntegrationLibraryProviderInterface $integrations,
  ) {}

  /**
   * Implements hook_library_info_build().
   *
   * @return array<string, array<string, mixed>>
   *   One library per entry of apex.integrations.yml.
   */
  #[Hook('library_info_build')]
  public function libraryInfoBuild(): array {
    return $this->integrations->buildLibraries();
  }

  /**
   * Implements hook_library_info_alter().
   *
   * @param array<string, array<string, mixed>> $libraries
   *   The extension's library definitions.
   * @param string $extension
   *   The extension that owns the libraries.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    $this->integrations->attach($libraries, $extension);
  }

}
