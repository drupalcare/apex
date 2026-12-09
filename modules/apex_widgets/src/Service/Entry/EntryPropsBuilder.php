<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Entry;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Url;

/**
 * Re-checks each entry's link at render time and groups entries by letter.
 *
 * Defence at the trust boundary that matters, the `href`: the save-time
 * constraint (wg_entry_link) is skipped by any save that does not call
 * validate(), so the URL policy is applied again here and a failing link
 * renders as plain text. Site paths and content references go through
 * core's URL generator, so the base path and language prefix are right.
 *
 * @package Drupal\apex_widgets\Service\Entry
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class EntryPropsBuilder implements EntryPropsBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which destinations may be linked to.
   */
  public function __construct(
    private readonly UrlPolicyInterface $urlPolicy,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function props(ApexEntryItem $item, CacheableMetadata $cacheMetadata): array {
    $props = $item->toProps();
    return [
      'label' => $props['label'],
      'url' => $this->url($props['uri'], $cacheMetadata),
      'note' => $props['note'],
      'tone' => in_array($props['tone'], ApexWidgetsDefaults::ENTRY_TONES, TRUE)
        ? $props['tone']
        : '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function groups(array $entries, string $langcode, string $idPrefix): array {
    $buckets = [];
    foreach ($entries as $entry) {
      $buckets[$this->letter($entry['label'])][] = $entry;
    }

    $letters = array_keys($buckets);
    usort($letters, fn (string $a, string $b): int => $this->compare($a, $b, $langcode));

    $groups = [];
    $ids = [];
    foreach ($letters as $index => $letter) {
      $bucket = $buckets[$letter];
      usort($bucket, fn (array $a, array $b): int => $this->compare($a['label'], $b['label'], $langcode));
      $id = $idPrefix . '-g' . ($index + 1);
      $ids[$letter] = $id;
      $groups[] = ['letter' => (string) $letter, 'id' => $id, 'entries' => $bucket];
    }

    // The bar shows A-Z whenever any entry starts with a Latin letter, so
    // an empty letter reads as "none here"; other scripts show only the
    // letters they have.
    $bar = array_map('strval', $letters);
    if (array_intersect($bar, range('A', 'Z')) !== []) {
      $bar = array_unique(array_merge($bar, range('A', 'Z')));
      usort($bar, fn (string $a, string $b): int => $this->compare($a, $b, $langcode));
    }
    $barItems = [];
    foreach ($bar as $letter) {
      $barItems[] = ['letter' => $letter, 'id' => $ids[$letter] ?? ''];
    }

    return ['letters' => $barItems, 'groups' => $groups];
  }

  /**
   * {@inheritdoc}
   */
  public function url(string $uri, CacheableMetadata $cacheMetadata): string {
    // A link field stores a site path as "internal:/path".
    if (str_starts_with($uri, 'internal:/')) {
      $uri = substr($uri, strlen('internal:'));
    }
    if ($uri === '' || !$this->urlPolicy->isAllowedEntryUri($uri)) {
      return '';
    }
    $target = str_starts_with($uri, '/') ? 'internal:' . $uri : $uri;
    try {
      $generated = Url::fromUri($target)->toString(TRUE);
    }
    catch (\Exception) {
      // A reference that no longer resolves is shown as plain text.
      return '';
    }
    $cacheMetadata->addCacheableDependency($generated);
    return $generated->getGeneratedUrl();
  }

  /**
   * The index letter of a label: its first character, upper-cased.
   *
   * @param string $label
   *   The entry label.
   *
   * @return string
   *   One upper-case letter, or "#" for a label that does not start with a
   *   letter.
   */
  private function letter(string $label): string {
    $first = mb_strtoupper(mb_substr(trim($label), 0, 1));
    return preg_match('/^\p{L}$/u', $first) === 1 ? $first : '#';
  }

  /**
   * Compares two strings in the site language's order.
   *
   * Uses intl's Collator when the extension is present; otherwise a
   * natural, case-insensitive comparison. "#" always sorts last.
   *
   * @param string $a
   *   The first string.
   * @param string $b
   *   The second string.
   * @param string $langcode
   *   The language.
   *
   * @return int
   *   Negative, zero or positive.
   */
  private function compare(string $a, string $b, string $langcode): int {
    if ($a === '#' || $b === '#') {
      return ($a === '#' ? 1 : 0) <=> ($b === '#' ? 1 : 0);
    }
    if (class_exists(\Collator::class)) {
      $collator = new \Collator($langcode);
      $result = $collator->compare($a, $b);
      if ($result !== FALSE) {
        return $result;
      }
    }
    return strnatcasecmp($a, $b);
  }

}
