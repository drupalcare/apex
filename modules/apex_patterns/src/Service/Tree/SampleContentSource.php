<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\media\MediaTypeInterface;

/**
 * Fills content fields with the neutral samples of data/samples.json.
 *
 * The library's source (moved from SampleTreeBuilder): sample words, the
 * installed sample images, and media WITHOUT an id, because core would then
 * try to load it. InsertContentSource reuses it for every field but media.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleContentSource implements PatternContentSourceInterface {

  /**
   * The content hint prefix that names a pattern's own sample passage.
   */
  public const RICH_PREFIX = 'sample:';

  /**
   * The content hint prefix that names a Google Material icon the module ships.
   *
   * "icon:bolt" fills an image field with images/icons/material/bolt.svg, as
   * installed into SampleContentInterface::ICON_DIRECTORY, and the icon
   * bundle's Material Symbols name field (pb_content_gms_icon_name) with the
   * text "bolt".
   */
  public const ICON_PREFIX = 'icon:';

  /**
   * A content hint that is an icon tab name.
   *
   * For example "material-symbols-outlined:palette".
   */
  private const MATERIAL_SYMBOL_PATTERN = '/^material-symbols-(outlined|rounded|sharp):[a-z0-9_]+$/';

  /**
   * The icon bundle's Material Symbols name field, which "icon:" fills as text.
   */
  private const ICON_NAME_FIELD = 'pb_content_gms_icon_name';

  /**
   * A picture hint's caption: " caption:<key>" at the end of the hint.
   *
   * The key names a passage of data/samples.json "rich", as "sample:" does;
   * it fills the media's caption field. "16:9 lead photograph
   * caption:frontpage-lead-caption".
   */
  public const CAPTION_PATTERN = '/\s*\bcaption:([a-z0-9-]+)\s*$/';

  /**
   * A sample date range: the first and last day, counted from today.
   */
  private const DAYS_PATTERN = '/^days:([+-]?\d{1,4})\.\.([+-]?\d{1,4})$/';

  /**
   * Days between two sample milestones.
   */
  private const MILESTONE_STEP_DAYS = 60;

  /**
   * The caption field of the Paragraphs Bundles image media type.
   */
  private const CAPTION_FIELD = 'pb_image_caption';

  /**
   * The width and height given to a sample icon (the SVG viewBox is square).
   *
   * The image toolkit cannot measure an SVG, so the item carries a size; the
   * size the visitor sees is the pattern's CSS.
   */
  private const ICON_SIZE = 48;

  /**
   * The text format a sample passage is saved in, when the site has it.
   *
   * Basic HTML keeps the passages' paragraphs, lists, emphasis and quotes;
   * a site without it gets the plain text format, which shows the markup
   * escaped rather than dropping the words.
   */
  private const RICH_FORMAT = 'basic_html';

  /**
   * The language words are given in; NULL for the visitor's.
   */
  private ?string $langcode = NULL;

  /**
   * Constructs the source.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Creates unsaved media and finds real published nodes.
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   The sample words and images.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SampleContentInterface $sampleContent,
  ) {}

  /**
   * A copy of this source that gives words in one language.
   *
   * @param string|null $langcode
   *   The langcode, or NULL for the visitor's language.
   *
   * @return static
   *   A new source; the shared service is left as it was.
   */
  public function withLangcode(?string $langcode): static {
    $copy = clone $this;
    $copy->langcode = $langcode;
    return $copy;
  }

  /**
   * {@inheritdoc}
   */
  public function value(FieldDefinitionInterface $definition, string $hint): mixed {
    $type = $definition->getType();
    $target = (string) $definition->getSetting('target_type');
    [$hint, $caption] = self::splitCaption($hint);
    if ($type === 'entity_reference' && $target === 'media') {
      return $this->sampleMedia($definition, $hint, $caption);
    }
    if ($type === 'entity_reference' && $target === 'node') {
      return $this->sampleNode($definition, $hint);
    }
    if ($type === 'string' && $definition->getName() === self::ICON_NAME_FIELD && str_starts_with($hint, self::ICON_PREFIX)) {
      // The icon bundle's Material Symbols name is a text value, not a file:
      // the bundle draws the glyph itself. An unusable name leaves the
      // field's own default.
      $name = substr($hint, strlen(self::ICON_PREFIX));
      return preg_match('/^[a-z0-9_]+$/', $name) === 1 ? $name : NULL;
    }
    if ($type === 'string' && preg_match(self::MATERIAL_SYMBOL_PATTERN, $hint) === 1) {
      // An icon tab's name is "<font class>:<ligature>", which the tabs
      // template draws as a glyph. It is a machine value, so it is given
      // exactly as written and never translated.
      return $hint;
    }
    if ($type === 'image' && str_starts_with($hint, self::ICON_PREFIX)) {
      // An icon slot gets the named icon or nothing; a photograph would be
      // the wrong kind of picture.
      $icon = $this->sampleContent->icon(substr($hint, strlen(self::ICON_PREFIX)));
      return $icon === NULL ? NULL : [
        'target_id' => $icon->id(),
        'alt' => '',
        'width' => self::ICON_SIZE,
        'height' => self::ICON_SIZE,
      ];
    }
    if ($type === 'image') {
      $image = $this->sampleContent->image($hint);
      return $image === NULL ? NULL : ['target_id' => $image['file']->id(), 'alt' => $image['alt']];
    }
    // Event days are a machine value, never a translated passage:
    // "days:+30..+32" is the first and last day counted from today.
    if ($type === 'daterange' && preg_match(self::DAYS_PATTERN, $hint, $days) === 1) {
      return self::dateRange((int) $days[1], (int) $days[2], time());
    }
    // A pattern that needs its own sample text names it: "sample:<key>",
    // a passage in data/samples.json "rich" (simple markup, no attributes).
    if (str_starts_with($hint, self::RICH_PREFIX)) {
      $rich = $this->sampleContent->rich(substr($hint, strlen(self::RICH_PREFIX)), $this->langcode);
      if ($rich !== NULL && in_array($type, ['text', 'text_long', 'text_with_summary'], TRUE)) {
        return ['value' => $rich, 'format' => $this->richFormat()];
      }
      if ($rich !== NULL && in_array($type, ['string', 'string_long'], TRUE)) {
        return trim(strip_tags($rich));
      }
      // A link's own words (its title); the target stays the front page.
      if ($rich !== NULL && $type === 'link') {
        return ['uri' => 'internal:/', 'title' => trim(strip_tags($rich))];
      }
      // A widget's list (apex_widgets): one item per <li>, its <strong>
      // words as the label or term and the rest as the note or description.
      if ($rich !== NULL && in_array($type, ['wg_entry', 'wg_definition'], TRUE)) {
        return self::listItems($rich, $type, str_contains($definition->getName(), '_links_'));
      }
      // A figure list: "<strong>21,400</strong> readers a month" per item.
      // A single-figure field takes the first item.
      if ($rich !== NULL && $type === 'wg_figure') {
        $figures = self::figureItems($rich);
        return $definition->getFieldStorageDefinition()->getCardinality() === 1
          ? array_slice($figures, 0, 1)
          : $figures;
      }
      // A timeline: one milestone per <li>, its words only. The days are
      // spread around today, so the sample never ages and no translated
      // passage has to carry a date.
      if ($rich !== NULL && $type === 'wg_milestone') {
        return self::milestoneItems($rich, time());
      }
    }
    $kind = $this->sampleContent->wordKindFor($definition->getName(), $type, $hint);
    if ($kind === NULL) {
      // Listings (views, webforms) and machine values: left empty, never
      // faked. The library shows the empty state.
      return NULL;
    }
    $word = $this->sampleContent->word($kind, $this->langcode);
    return match ($type) {
      'link' => ['uri' => 'internal:/', 'title' => $word],
      'text', 'text_long', 'text_with_summary' => ['value' => $word, 'format' => 'plain_text'],
      default => $word,
    };
  }

  /**
   * Turns a sample list passage into apex_widgets list items.
   *
   * @param string $rich
   *   A passage holding <li> items, each led by a <strong> phrase.
   * @param string $type
   *   The field type: wg_entry (label, uri, note) or wg_definition (term,
   *   description).
   * @param bool $linked
   *   Whether each entry links (a links list); steps and records do not.
   *
   * @return list<array<string, string>>
   *   One field item per <li>; an empty list when the passage has none.
   */
  public static function listItems(string $rich, string $type, bool $linked = FALSE): array {
    preg_match_all('#<li>(.*?)</li>#s', $rich, $matches);
    $items = [];
    foreach ($matches[1] as $li) {
      $head = preg_match('#<strong>(.*?)</strong>#s', $li, $strong) === 1 ? trim(strip_tags($strong[1])) : '';
      $rest = trim(strip_tags((string) preg_replace('#<strong>.*?</strong>#s', '', $li)));
      if ($head === '') {
        [$head, $rest] = [$rest, ''];
      }
      $head = rtrim($head, '.:');
      $items[] = $type === 'wg_entry'
        ? ['label' => $head, 'uri' => $linked ? 'internal:/' : '', 'note' => $rest]
        : ['term' => $head, 'description' => $rest];
    }
    return $items;
  }

  /**
   * Turns a sample list passage into wg_figure items.
   *
   * @param string $rich
   *   A passage holding <li> items, each led by a <strong> figure such as
   *   "21,400", "$49" or "98%"; the rest of the item is its label.
   *
   * @return list<array<string, string|bool>>
   *   One figure per <li>: prefix, value, unit, unit_is_word and label. An
   *   item whose <strong> holds no number is left out.
   */
  public static function figureItems(string $rich): array {
    preg_match_all('#<li>(.*?)</li>#s', $rich, $matches);
    $items = [];
    foreach ($matches[1] as $li) {
      if (preg_match('#<strong>(.*?)</strong>#s', $li, $strong) !== 1
        || preg_match('/^(\D*?)(\d[\d.,]*)\s*(.*)$/u', trim(strip_tags($strong[1])), $parts) !== 1) {
        continue;
      }
      $unit = trim($parts[3]);
      $items[] = [
        'prefix' => trim($parts[1]),
        'value' => $parts[2],
        'unit' => $unit,
        'unit_is_word' => preg_match('/\p{L}{2,}/u', $unit) === 1,
        'label' => trim(strip_tags((string) preg_replace('#<strong>.*?</strong>#s', '', $li))),
      ];
    }
    return $items;
  }

  /**
   * Turns a sample list passage into wg_milestone items.
   *
   * @param string $rich
   *   A passage holding one <li> per milestone, its words only.
   * @param int $now
   *   The timestamp the days are spread around.
   *
   * @return list<array<string, string>>
   *   One milestone per <li>: date, text and state. The days are
   *   MILESTONE_STEP_DAYS apart with half of them past, so a sample shows
   *   both states; a day before today is done, any other is open.
   */
  public static function milestoneItems(string $rich, int $now): array {
    preg_match_all('#<li>(.*?)</li>#s', $rich, $matches);
    $count = count($matches[1]);
    $today = gmdate('Y-m-d', $now);
    $items = [];
    foreach ($matches[1] as $index => $li) {
      $offset = (int) round(($index - $count / 2) * self::MILESTONE_STEP_DAYS + self::MILESTONE_STEP_DAYS / 2);
      $day = gmdate('Y-m-d', $now + $offset * 86400);
      $items[] = [
        'date' => $day,
        'text' => trim(strip_tags($li)),
        'state' => $day < $today ? 'done' : 'open',
      ];
    }
    return $items;
  }

  /**
   * A sample date range, counted in days from today.
   *
   * @param int $first
   *   Days from today to the first day.
   * @param int $last
   *   Days from today to the last day.
   * @param int $now
   *   The timestamp the days count from.
   *
   * @return array<string, string>
   *   The value and end_value as calendar days; the last is never before
   *   the first.
   */
  public static function dateRange(int $first, int $last, int $now): array {
    return [
      'value' => gmdate('Y-m-d', $now + $first * 86400),
      'end_value' => gmdate('Y-m-d', $now + max($first, $last) * 86400),
    ];
  }

  /**
   * Splits a picture hint's trailing caption key off the hint.
   *
   * @param string $hint
   *   The registry's content hint.
   *
   * @return array{0: string, 1: string|null}
   *   The hint without the caption, and the caption's rich key or NULL.
   */
  public static function splitCaption(string $hint): array {
    if (preg_match(self::CAPTION_PATTERN, $hint, $match) !== 1) {
      return [$hint, NULL];
    }
    return [(string) preg_replace(self::CAPTION_PATTERN, '', $hint), $match[1]];
  }

  /**
   * The format for a sample passage: Basic HTML when the site has it.
   *
   * @return string
   *   A text format id.
   */
  private function richFormat(): string {
    $format = $this->entityTypeManager->getStorage('filter_format')->load(self::RICH_FORMAT);
    return $format !== NULL && $format->status() ? self::RICH_FORMAT : 'plain_text';
  }

  /**
   * {@inheritdoc}
   */
  public function langcode(): ?string {
    return $this->langcode;
  }

  /**
   * {@inheritdoc}
   */
  public function reset(): void {}

  /**
   * {@inheritdoc}
   */
  public function messages(): array {
    return [];
  }

  /**
   * The image media types a media reference field accepts.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The media reference field.
   *
   * @return list<array{bundle: string, label: string, source_field: string}>
   *   Each accepted media type whose source field is an image field.
   */
  public function imageMediaTypes(FieldDefinitionInterface $definition): array {
    $types = [];
    $bundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
    foreach ((array) $bundles as $bundle) {
      $mediaType = $this->entityTypeManager->getStorage('media_type')->load($bundle);
      if (!$mediaType instanceof MediaTypeInterface) {
        continue;
      }
      $source = $mediaType->getSource()->getSourceFieldDefinition($mediaType);
      if ($source === NULL || $source->getType() !== 'image') {
        continue;
      }
      $types[] = [
        'bundle' => (string) $bundle,
        'label' => (string) $mediaType->label(),
        'source_field' => $source->getName(),
      ];
    }
    return $types;
  }

  /**
   * An unsaved media entity wrapping an installed sample image.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The media reference field.
   * @param string $hint
   *   The registry's content hint, without its caption.
   * @param string|null $caption
   *   The rich key of the picture's caption, or NULL for none.
   *
   * @return array{entity: \Drupal\Core\Entity\EntityInterface}|null
   *   The field value, or NULL when no sample image is installed or the field
   *   accepts no image media type.
   */
  private function sampleMedia(FieldDefinitionInterface $definition, string $hint, ?string $caption = NULL): ?array {
    $image = $this->sampleContent->image($hint);
    if ($image === NULL) {
      return NULL;
    }
    foreach ($this->imageMediaTypes($definition) as $type) {
      $media = $this->entityTypeManager->getStorage('media')->create([
        'bundle' => $type['bundle'],
        'name' => $image['alt'],
        $type['source_field'] => [
          'target_id' => $image['file']->id(),
          'alt' => $image['alt'],
        ],
      ]);
      $text = $caption === NULL ? NULL : $this->sampleContent->rich($caption, $this->langcode);
      if ($text !== NULL && $media instanceof FieldableEntityInterface && $media->hasField(self::CAPTION_FIELD)) {
        $media->set(self::CAPTION_FIELD, trim(strip_tags($text)));
      }
      return ['entity' => $media];
    }
    return NULL;
  }

  /**
   * An unsaved node in the sample words and pictures, for the library only.
   *
   * A pattern that shows a page by reference would otherwise show the site's
   * newest real page and its own picture; the library shows the module's
   * samples instead. Never used to insert: an unsaved node in a saved
   * reference would be created on save, so InsertContentSource asks
   * realNode() instead.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The node reference field.
   * @param string $hint
   *   The registry's content hint.
   *
   * @return array{entity: \Drupal\Core\Entity\EntityInterface}|null
   *   The field value, or NULL when the field accepts no node type.
   */
  private function sampleNode(FieldDefinitionInterface $definition, string $hint): ?array {
    if (!$this->entityTypeManager->hasDefinition('node')) {
      return NULL;
    }
    $bundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
    $bundles = is_array($bundles) && $bundles !== []
      ? array_values($bundles)
      : array_keys($this->entityTypeManager->getStorage('node_type')->loadMultiple());
    $bundle = reset($bundles);
    if (!is_string($bundle) || $bundle === '') {
      return NULL;
    }
    $node = $this->entityTypeManager->getStorage('node')->create([
      'type' => $bundle,
      'status' => 1,
      'title' => $this->sampleContent->word('title', $this->langcode),
    ]);
    foreach ($node->getFieldDefinitions() as $name => $field) {
      if ($field->getFieldStorageDefinition()->isBaseField()) {
        continue;
      }
      $type = $field->getType();
      $target = (string) $field->getSetting('target_type');
      $fillable = in_array($type, ['image', 'text', 'text_long', 'text_with_summary', 'string', 'string_long'], TRUE)
        || ($type === 'entity_reference' && $target === 'media');
      if (!$fillable) {
        continue;
      }
      $value = $this->value($field, $type === 'entity_reference' || $type === 'image' ? 'Landscape' : $hint);
      if ($value !== NULL) {
        $node->set($name, $value);
      }
    }
    return ['entity' => $node];
  }

  /**
   * The newest published node the field accepts, through normal access.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The node reference field.
   * @param list<int|string> $skip
   *   Node ids already used in this section, so repeated items point at
   *   different pages while the site has enough; when every one is used the
   *   newest is reused.
   *
   * @return array{target_id: int|string}|null
   *   The field value, or NULL when the site has none the visitor may see.
   */
  public function realNode(FieldDefinitionInterface $definition, array $skip = []): ?array {
    if (!$this->entityTypeManager->hasDefinition('node')) {
      return NULL;
    }
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->range(0, 1);
    $bundles = $definition->getSetting('handler_settings')['target_bundles'] ?? [];
    if (is_array($bundles) && $bundles !== []) {
      $query->condition('type', array_values($bundles), 'IN');
    }
    if ($skip !== []) {
      $fresh = (clone $query)->condition('nid', $skip, 'NOT IN')->execute();
      if ($fresh !== []) {
        return ['target_id' => reset($fresh)];
      }
    }
    $ids = $query->execute();
    return $ids === [] ? NULL : ['target_id' => reset($ids)];
  }

}
