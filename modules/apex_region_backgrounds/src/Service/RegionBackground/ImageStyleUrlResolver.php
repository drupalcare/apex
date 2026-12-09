<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\image\ImageStyleInterface;
use Psr\Log\LoggerInterface;

/**
 * Default implementation of the image-style URL resolver.
 *
 * Takes a stream-wrapper URI and returns four responsive image-style
 * URLs — one per breakpoint. No Media entity is involved.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ImageStyleUrlResolver implements ImageStyleUrlResolverInterface {

  /**
   * Image style machine name per breakpoint.
   *
   * @var array<string, string>
   */
  private const STYLES = [
    'mobile' => 'apex_region_bg_mobile',
    'tablet' => 'apex_region_bg_tablet',
    'desktop' => 'apex_region_bg_desktop',
    'hd' => 'apex_region_bg_hd',
  ];

  /**
   * Constructs an ImageStyleUrlResolver.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_region_backgrounds logger channel.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolve(string $fileUri): ?array {
    if ($fileUri === '') {
      return NULL;
    }
    try {
      $styleStorage = $this->entityTypeManager
        ->getStorage('image_style');
    }
    catch (\Exception $e) {
      $this->logger->error(
        'Image style storage unavailable: @msg',
        ['@msg' => $e->getMessage()],
      );
      return NULL;
    }
    $urls = [];
    foreach (self::STYLES as $key => $styleName) {
      $style = $styleStorage->load($styleName);
      if (!$style instanceof ImageStyleInterface) {
        $this->logger->warning(
          'Missing image style @style; run config import.',
          ['@style' => $styleName],
        );
        return NULL;
      }
      $urls[$key] = $style->buildUrl($fileUri);
    }
    return $urls;
  }

}
