<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel\Stub;

use Drupal\apex\Service\Css\RegionVariableCssRendererInterface;

/**
 * The real region renderer, at a pretend generator version.
 *
 * Stands in for "the renderer's code changed": its output carries the
 * version, so a stylesheet written by one version can be told from one
 * written by another.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class VersionedRegionVariableCssRenderer implements RegionVariableCssRendererInterface {

  /**
   * Constructs the stub.
   *
   * @param \Drupal\apex\Service\Css\RegionVariableCssRendererInterface $inner
   *   The real renderer.
   * @param string $version
   *   The pretend generator version.
   */
  public function __construct(
    private readonly RegionVariableCssRendererInterface $inner,
    private readonly string $version,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function render(array $regionVars, ?string $layer = NULL): string {
    $css = $this->inner->render($regionVars, $layer);

    return $css === '' ? '' : $css . '/* generator ' . $this->version . " */\n";
  }

  /**
   * {@inheritdoc}
   */
  public function outputFingerprint(): string {
    return hash('xxh64', $this->inner->outputFingerprint() . $this->version);
  }

}
