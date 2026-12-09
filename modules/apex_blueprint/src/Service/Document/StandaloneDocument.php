<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Document;

use Drupal\apex\Service\Document\StandaloneDocumentInterface as ApexStandaloneDocumentInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;

/**
 * The old service apex_blueprint.standalone_document, kept for callers.
 *
 * The code moved to the APEX parent (apex.standalone_document). This class
 * only forwards to it, so a caller typed against the old interface keeps
 * working until the next major version.
 *
 * @deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use the
 *   apex.standalone_document service
 *   (\Drupal\apex\Service\Document\StandaloneDocumentInterface) instead.
 *
 * @see https://www.drupal.org/project/apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class StandaloneDocument implements StandaloneDocumentInterface {

  /**
   * Constructs the forwarding service.
   *
   * @param \Drupal\apex\Service\Document\StandaloneDocumentInterface $inner
   *   The parent's standalone document service.
   */
  public function __construct(
    private readonly ApexStandaloneDocumentInterface $inner,
  ) {
    @trigger_error(__CLASS__ . ' is deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use \Drupal\apex\Service\Document\StandaloneDocumentInterface instead. See https://www.drupal.org/project/apex', E_USER_DEPRECATED);
  }

  /**
   * {@inheritdoc}
   */
  public function assertApexTheme(): void {
    $this->inner->assertApexTheme();
  }

  /**
   * {@inheritdoc}
   */
  public function context(CacheableMetadata $cacheability): array {
    return $this->inner->context($cacheability);
  }

  /**
   * {@inheritdoc}
   */
  public function head(string $routeName, string $name, string $description, string $type = 'WebPage', array $extra = [], ?CacheableMetadata $cacheability = NULL): array {
    return $this->inner->head($routeName, $name, $description, $type, $extra, $cacheability);
  }

  /**
   * {@inheritdoc}
   */
  public function respond(string $themeHook, array $variables, CacheableMetadata $cacheability): CacheableResponse {
    return $this->inner->respond($themeHook, $variables, $cacheability);
  }

}
