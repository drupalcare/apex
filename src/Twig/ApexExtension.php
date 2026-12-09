<?php

declare(strict_types=1);

namespace Drupal\apex\Twig;

use Drupal\apex\Service\RegionValidatorServiceInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig extension to expose apex services to templates.
 *
 * Provides Twig functions for checking region content availability
 * in APEX theme templates.
 *
 * @package Drupal\apex\Twig
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexExtension extends AbstractExtension {

  /**
   * Constructs an ApexExtension object.
   *
   * @param \Drupal\apex\Service\RegionValidatorServiceInterface $regionValidator
   *   The region validator service.
   */
  public function __construct(
    private readonly RegionValidatorServiceInterface $regionValidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('apex_region_has_content', [$this->regionValidator, 'hasContent']),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getName(): string {
    return 'apex';
  }

}
