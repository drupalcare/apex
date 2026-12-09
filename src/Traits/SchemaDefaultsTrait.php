<?php

declare(strict_types=1);

namespace Drupal\apex\Traits;

use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;

/**
 * Provides access to the APEX schema-defaults resolver.
 *
 * Mirrors ThemeSettingsProviderTrait, and for the same reason: the resolver can
 * be injected via setSchemaDefaultsResolver() (preferred -- a services.yml
 * `calls` entry), and falls back to the container only when no instance was
 * set. That keeps the resolver reachable from shared traits and base classes
 * without changing any consumer's `@api` constructor.
 *
 * @package Drupal\apex\Traits
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait SchemaDefaultsTrait {

  /**
   * The schema-defaults resolver.
   *
   * Prefixed to never clash with a consumer that injects its own
   * $schemaDefaultsResolver constructor property.
   */
  protected ?SchemaDefaultsResolverInterface $apexSchemaDefaults = NULL;

  /**
   * Sets the schema-defaults resolver.
   *
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $resolver
   *   The schema-defaults resolver.
   *
   * @return $this
   */
  public function setSchemaDefaultsResolver(
    SchemaDefaultsResolverInterface $resolver,
  ): static {
    $this->apexSchemaDefaults = $resolver;
    return $this;
  }

  /**
   * Gets the resolver, resolving it from the container once.
   *
   * Returns NULL when the container cannot supply it. A settings read must
   * still work in a container that never registered APEX's services -- a unit
   * test with a bare container, or an install step running before the module's
   * services are compiled -- and in that case the caller keeps the behavior it
   * had before this trait existed rather than fataling.
   *
   * @return \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface|null
   *   The resolver, or NULL when it is unavailable.
   */
  protected function schemaDefaults(): ?SchemaDefaultsResolverInterface {
    if ($this->apexSchemaDefaults === NULL) {
      try {
        /** @var \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $service */
        // Fallback for a consumer whose services.yml declares no setter
        // call; setSchemaDefaultsResolver() is the injected path.
        // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
        $service = \Drupal::service('apex.config.schema_defaults');
        $this->apexSchemaDefaults = $service;
      }
      catch (\Throwable) {
        return NULL;
      }
    }

    return $this->apexSchemaDefaults;
  }

}
