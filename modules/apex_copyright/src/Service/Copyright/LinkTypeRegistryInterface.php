<?php

declare(strict_types=1);

namespace Drupal\apex_copyright\Service\Copyright;

/**
 * Interface for legal link type registry service.
 *
 * Provides access to predefined legal link types (Privacy Policy, Terms, etc.)
 * with their labels, default URLs, and icons.
 *
 * @package Drupal\apex_copyright\Service\Copyright
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface LinkTypeRegistryInterface {

  /**
   * Default link types provided by the module.
   */
  public const DEFAULT_TYPES = [
    'privacy' => [
      'label' => 'Privacy Policy',
      'default_url' => '/privacy-policy',
      'icon' => 'privacy',
    ],
    'terms' => [
      'label' => 'Terms of Service',
      'default_url' => '/terms-of-service',
      'icon' => 'terms',
    ],
    'cookie' => [
      'label' => 'Cookie Policy',
      'default_url' => '/cookie-policy',
      'icon' => 'cookie',
    ],
    'accessibility' => [
      'label' => 'Accessibility',
      'default_url' => '/accessibility',
      'icon' => 'accessibility',
    ],
    'sitemap' => [
      'label' => 'Sitemap',
      'default_url' => '/sitemap',
      'icon' => 'sitemap',
    ],
    'contact' => [
      'label' => 'Contact',
      'default_url' => '/contact',
      'icon' => 'contact',
    ],
    'custom' => [
      'label' => 'Custom Link',
      'default_url' => '',
      'icon' => 'link',
    ],
  ];

  /**
   * Gets all available link types.
   *
   * @return array<string, array{label: string, default_url: string, icon: string}>
   *   Array of link types keyed by type ID.
   */
  public function getLinkTypes(): array;

  /**
   * Gets a specific link type by ID.
   *
   * @param string $typeId
   *   The link type ID.
   *
   * @return array{label: string, default_url: string, icon: string}|null
   *   The link type data, or NULL if not found.
   */
  public function getLinkType(string $typeId): ?array;

  /**
   * Gets link type options for form select elements.
   *
   * @return array<string, string>
   *   Array of type ID => label.
   */
  public function getLinkTypeOptions(): array;

  /**
   * Gets the SVG icon markup for a link type.
   *
   * @param string $typeId
   *   The link type ID.
   *
   * @return string
   *   The SVG markup, or empty string if not found.
   */
  public function getIcon(string $typeId): string;

}
