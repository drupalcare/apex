<?php

declare(strict_types=1);

namespace Drupal\apex\Feature;

/**
 * One APEX module on the features page: who it is, what it offers, its state.
 *
 * Built by \Drupal\apex\Service\Feature\FeatureIndexInterface from the
 * module's info file, its features manifest and whether it is installed. The
 * feature count is always count($features); it is never stored or typed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexModuleFeatures {

  /**
   * Constructs an ApexModuleFeatures.
   *
   * @param string $machineName
   *   The module's machine name.
   * @param string $name
   *   The module's human name, from its info file.
   * @param bool $installed
   *   Whether the module is installed on this site.
   * @param bool $hasManifest
   *   Whether the module ships a `<module>.features.yml`.
   * @param \Drupal\apex\Feature\ApexFeatureCategory|null $category
   *   The manifest's category; NULL without a manifest or with an unknown one.
   * @param list<\Drupal\apex\Feature\ApexFeature> $features
   *   The manifest's features, in manifest order.
   * @param string $docsUrl
   *   Where the module is documented.
   * @param string|null $configureRoute
   *   The info file's `configure` route, if it names one.
   * @param list<string> $problems
   *   What is wrong with the manifest, in English, for site builders and
   *   maintainers (an unknown category, an entry without an id or label).
   */
  public function __construct(
    public readonly string $machineName,
    public readonly string $name,
    public readonly bool $installed,
    public readonly bool $hasManifest,
    public readonly ?ApexFeatureCategory $category,
    public readonly array $features,
    public readonly string $docsUrl,
    public readonly ?string $configureRoute = NULL,
    public readonly array $problems = [],
  ) {}

  /**
   * How many features the module declares.
   *
   * @return int
   *   The number of features in its manifest; 0 without a manifest.
   */
  public function featureCount(): int {
    return count($this->features);
  }

}
