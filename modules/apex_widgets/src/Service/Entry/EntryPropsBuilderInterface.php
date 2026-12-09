<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Entry;

use Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem;
use Drupal\Core\Cache\CacheableMetadata;

/**
 * Turns stored wg_entry items into render-safe component props.
 *
 * @package Drupal\apex_widgets\Service\Entry
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface EntryPropsBuilderInterface {

  /**
   * The props of one entry, with its link re-checked and resolved.
   *
   * @param \Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem $item
   *   The stored entry.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the cacheability of the generated URL.
   *
   * @return array{label: string, url: string, note: string, tone: string}
   *   The props. `url` is '' when there is no link or the stored link fails
   *   the URL policy; `tone` is '' unless it is a known tone.
   */
  public function props(ApexEntryItem $item, CacheableMetadata $cacheMetadata): array;

  /**
   * A stored destination as a URL safe to print into an href.
   *
   * @param string $uri
   *   The stored value: "entity:node/N", "internal:/path", a site path or an
   *   http(s) URL (the forms a link field and the entry widget store).
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the generated URL's cacheability.
   *
   * @return string
   *   The URL, or '' when there is no destination, the URL policy refuses it
   *   or it no longer resolves.
   */
  public function url(string $uri, CacheableMetadata $cacheMetadata): string;

  /**
   * Groups entries by the first letter of their label, for an A-Z index.
   *
   * @param list<array{label: string, url: string, note: string, tone: string}> $entries
   *   Entry props from props().
   * @param string $langcode
   *   The language the labels are sorted in.
   * @param string $idPrefix
   *   A prefix unique on the page, for the group heading ids.
   *
   * @return array{letters: list<array{letter: string, id: string}>, groups: list<array{letter: string, id: string, entries: list<array{label: string, url: string, note: string, tone: string}>}>}
   *   `groups` in letter order with entries sorted by label; `letters` is
   *   the letter bar, where `id` is '' for a letter with no entry (shown as
   *   plain text, not a link).
   */
  public function groups(array $entries, string $langcode, string $idPrefix): array;

}
