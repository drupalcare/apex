<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Says which pictures an inserted section has and the size each one needs.
 *
 * The size is read from the site's own display of each picture (the image
 * style, responsive image style or APEX responsive mode that draws it), so a
 * slideshow slide and a carousel card each report their own size, and a site
 * that changes a display gets the new size with no change here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PictureSizesInterface {

  /**
   * The pictures in a section and the largest size each one is drawn at.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $paragraph
   *   The section's top paragraph, saved or not.
   *
   * @return list<array{label: string, width: int, height: int|null, count: int}>
   *   One row per kind of picture (paragraph type and size), in the order
   *   they first appear. Height is NULL when the display sets only a width.
   */
  public function forParagraph(ContentEntityInterface $paragraph): array;

}
