<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\file\FileInterface;
use Drupal\media\MediaInterface;

/**
 * Creates and reuses saved media for the shipped sample images.
 *
 * Core has no name-based (v3/v5) UUID generator, so uuid() derives one from
 * an md5 of a fixed namespace string and sets the version and variant bits;
 * the result passes Drupal\Component\Uuid\Uuid::isValid().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleMediaProvider implements SampleMediaProviderInterface {

  /**
   * Prefix of the string each UUID is derived from.
   */
  private const UUID_NAMESPACE = 'apex_patterns:sample-media:';

  /**
   * The caption field of the Paragraphs Bundles image media type.
   */
  private const CAPTION_FIELD = 'pb_image_caption';

  /**
   * Constructs the provider.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads, checks access to and saves media.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function media(string $bundle, string $sourceField, FileInterface $file, string $alt, AccountInterface $account, ?string $captionKey = NULL, ?string $caption = NULL): ?MediaInterface {
    if (!$this->entityTypeManager->getAccessControlHandler('media')->createAccess($bundle, $account)) {
      return NULL;
    }
    $withCaption = $captionKey !== NULL && $caption !== NULL && $caption !== '';
    $uuid = $this->uuid($bundle, basename($file->getFileUri() ?? '') . ($withCaption ? '#' . $captionKey : ''));
    $existing = $this->load($uuid);
    if ($existing !== NULL) {
      // A sample caption edited since first use reaches the shared item.
      if ($withCaption && $existing->hasField(self::CAPTION_FIELD) && $existing->get(self::CAPTION_FIELD)->value !== $caption) {
        $existing->set(self::CAPTION_FIELD, $caption);
        $existing->save();
      }
      return $existing;
    }
    $media = $this->entityTypeManager->getStorage('media')->create([
      'uuid' => $uuid,
      'bundle' => $bundle,
      'name' => $alt,
      'uid' => $account->id(),
      'status' => TRUE,
      $sourceField => [
        'target_id' => $file->id(),
        'alt' => $alt,
      ],
    ]);
    assert($media instanceof MediaInterface);
    if ($withCaption && $media->hasField(self::CAPTION_FIELD)) {
      $media->set(self::CAPTION_FIELD, $caption);
    }
    try {
      $media->save();
    }
    catch (EntityStorageException $e) {
      // Another request created it between the load and the save (the UUID
      // is unique): use that one; anything else is a real failure.
      $media = $this->load($uuid);
      if ($media === NULL) {
        throw $e;
      }
    }
    return $media;
  }

  /**
   * {@inheritdoc}
   */
  public function uuid(string $bundle, string $fileName): string {
    $hash = md5(self::UUID_NAMESPACE . $bundle . ':' . $fileName);
    // Version 3 (name-based, md5) and the RFC 4122 variant.
    $hash[12] = '3';
    $hash[16] = dechex((hexdec($hash[16]) & 0x3) | 0x8);
    return sprintf('%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
  }

  /**
   * The sample media item with this UUID, when it exists.
   *
   * @param string $uuid
   *   The fixed UUID.
   *
   * @return \Drupal\media\MediaInterface|null
   *   The media, or NULL.
   */
  private function load(string $uuid): ?MediaInterface {
    $found = $this->entityTypeManager->getStorage('media')->loadByProperties(['uuid' => $uuid]);
    $media = reset($found);
    return $media instanceof MediaInterface ? $media : NULL;
  }

}
