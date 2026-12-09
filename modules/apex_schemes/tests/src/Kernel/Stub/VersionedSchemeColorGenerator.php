<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel\Stub;

use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult;

/**
 * The real scheme engine, at a pretend code version.
 *
 * Stands in for "engine code changed": every generated scheme carries the
 * version as one extra page variable, so the output differs between
 * versions while every input (template, data files) stays the same.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class VersionedSchemeColorGenerator implements SchemeColorGeneratorInterface {

  /**
   * Constructs the stub.
   *
   * @param \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface $inner
   *   The real generator.
   * @param string $version
   *   The pretend engine version.
   */
  public function __construct(
    private readonly SchemeColorGeneratorInterface $inner,
    private readonly string $version,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function generate(
    array $template,
    string $mode = 'mixed',
    GroundSet $groundSet = GroundSet::DEFAULT,
  ): SchemeGenerationResult {
    $result = $this->inner->generate($template, $mode, $groundSet);
    if (!$result->success) {
      return $result;
    }
    $scheme = $result->scheme;
    $scheme['apex_page']['engine_version'] = $this->version;

    return new SchemeGenerationResult(
      $result->success,
      $scheme,
      $result->metadata,
      $result->warnings,
      $result->errors,
      $result->constraintWarnings,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function contrastPairs(): array {
    return $this->inner->contrastPairs();
  }

}
