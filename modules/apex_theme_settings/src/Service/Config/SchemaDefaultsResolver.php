<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Config;

use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface as ParentResolverInterface;

/**
 * This module's published view of the parent's schema-defaults resolver.
 *
 * A delegate, not an implementation: reading `default_value` from the
 * assembled apex_theme.settings mapping happens only in
 * `\Drupal\apex\Service\Config\SchemaDefaultsResolver`, which assembles that
 * mapping and is needed by modules that depend on `apex` alone. The class and
 * interface stay here as this module's published surface, which consumers
 * type-hint and resolve from the container by this name.
 *
 * @package Drupal\apex_theme_settings\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemaDefaultsResolver implements SchemaDefaultsResolverInterface {

  /**
   * Constructs a SchemaDefaultsResolver.
   *
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $resolver
   *   The parent resolver that owns the read.
   */
  public function __construct(
    private readonly ParentResolverInterface $resolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDefaultsForPrefix(string $prefix): array {
    return $this->resolver->getDefaultsForPrefix($prefix);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefault(string $key): mixed {
    return $this->resolver->getDefault($key);
  }

}
