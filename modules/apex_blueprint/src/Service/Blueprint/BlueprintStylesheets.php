<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\apex\Service\Document\StandaloneStylesheetsInterface;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * The old service apex_blueprint.stylesheets, kept for callers.
 *
 * The code moved to the APEX parent (apex.standalone_stylesheets). This class
 * only forwards to it, so a caller typed against the old interface keeps
 * working until the next major version.
 *
 * @deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use the
 *   apex.standalone_stylesheets service
 *   (\Drupal\apex\Service\Document\StandaloneStylesheetsInterface) instead.
 *
 * @see https://www.drupal.org/project/apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlueprintStylesheets implements BlueprintStylesheetsInterface {

  /**
   * Constructs the forwarding service.
   *
   * @param \Drupal\apex\Service\Document\StandaloneStylesheetsInterface $inner
   *   The parent's standalone style sheets service.
   */
  public function __construct(
    private readonly StandaloneStylesheetsInterface $inner,
  ) {
    @trigger_error(__CLASS__ . ' is deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use \Drupal\apex\Service\Document\StandaloneStylesheetsInterface instead. See https://www.drupal.org/project/apex', E_USER_DEPRECATED);
  }

  /**
   * {@inheritdoc}
   */
  public function urls(CacheableMetadata $cacheability, array $extraPaths = []): array {
    return $this->inner->urls($cacheability, $extraPaths);
  }

}
