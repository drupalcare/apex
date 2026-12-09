<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\Core\Session\AccountInterface;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;

/**
 * Saved media for the module's shipped sample images (owner decision D3).
 *
 * An inserted pattern is saved with its host entity, and a saved reference
 * needs a saved media item. One item per shipped sample file and media type
 * is created on first use and reused after, found by a fixed UUID derived
 * from the media type and file name, so a site never collects copies.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SampleMediaProviderInterface {

  /**
   * The saved sample media item, created on first use.
   *
   * @param string $bundle
   *   The image media type.
   * @param string $sourceField
   *   That media type's image source field.
   * @param \Drupal\file\FileInterface $file
   *   An installed permanent sample file.
   * @param string $alt
   *   The image's alt text.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The editor; must have create access to the media type.
   * @param string|null $captionKey
   *   The sample caption's key (with its language) when the picture carries
   *   one: a captioned picture is its own shared item, so its caption never
   *   shows on the plain sample picture.
   * @param string|null $caption
   *   The caption text, written to the media's caption field on creation.
   *
   * @return \Drupal\media\MediaInterface|null
   *   The saved media, or NULL when the editor may not create that type
   *   (an existing item is not handed out either).
   */
  public function media(string $bundle, string $sourceField, FileInterface $file, string $alt, AccountInterface $account, ?string $captionKey = NULL, ?string $caption = NULL): ?MediaInterface;

  /**
   * The fixed UUID of one sample media item.
   *
   * @param string $bundle
   *   The media type.
   * @param string $fileName
   *   The sample file's name, for example "sample-landscape-1.jpg".
   *
   * @return string
   *   A UUID-shaped string, the same on every site and request.
   */
  public function uuid(string $bundle, string $fileName): string;

}
