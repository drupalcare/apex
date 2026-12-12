<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Paragraph;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexDefinitionItem;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem;
use Drupal\apex_widgets\Service\Entry\EntryPropsBuilderInterface;
use Drupal\apex_widgets\Service\DateTiles\DateTilesBuilderInterface;
use Drupal\apex_widgets\Service\Figure\FigurePropsBuilderInterface;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\paragraphs_bundles\Service\Picture\PbPictureBinderInterface;

/**
 * Builds the multi-field paragraphs' component elements.
 *
 * Spec sheet, compare, link list, steps, price tier, bar chart, search form,
 * product frame, quote and event dates.
 *
 * Field values are read only after the viewer passes each field's own view
 * access, and that access result's cacheability travels with the element,
 * so field-level access modules are respected exactly as a formatter would
 * be. Rule 12b: `styled` is the APEX-theme answer, and every element varies
 * by the `theme` cache context.
 *
 * @package Drupal\apex_widgets\Service\Paragraph
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WidgetElementBuilder implements WidgetElementBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Answers whether the active theme is an APEX theme.
   * @param \Drupal\apex_widgets\Service\Figure\FigurePropsBuilderInterface $figureProps
   *   Shapes each stored figure into render-safe props (URL re-checked).
   * @param \Drupal\apex_widgets\Service\Entry\EntryPropsBuilderInterface $entryProps
   *   Shapes each stored list entry into render-safe props (URL re-checked).
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which destinations a search form may send the visitor to.
   * @param \Drupal\apex_widgets\Service\DateTiles\DateTilesBuilderInterface $dateTiles
   *   Turns a stored date range into day tiles.
   * @param \Drupal\paragraphs_bundles\Service\Picture\PbPictureBinderInterface|null $pictureBinder
   *   paragraphs_bundles' picture binder (the image style a section's Pattern
   *   names), or NULL when paragraphs_bundles is not installed.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly FigurePropsBuilderInterface $figureProps,
    private readonly EntryPropsBuilderInterface $entryProps,
    private readonly UrlPolicyInterface $urlPolicy,
    private readonly DateTilesBuilderInterface $dateTiles,
    private readonly ?PbPictureBinderInterface $pictureBinder = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(ParagraphInterface $paragraph): array {
    $cacheMetadata = (new CacheableMetadata())->addCacheContexts(['theme']);

    $element = match ($paragraph->bundle()) {
      'wg_spec_bundle' => $this->spec($paragraph, $cacheMetadata),
      'wg_compare_bundle' => $this->compare($paragraph, $cacheMetadata),
      'wg_links_bundle' => $this->links($paragraph, $cacheMetadata),
      'wg_steps_bundle' => $this->steps($paragraph, $cacheMetadata),
      'wg_tier_bundle' => $this->tier($paragraph, $cacheMetadata),
      'wg_bars_bundle' => $this->bars($paragraph, $cacheMetadata),
      'wg_search_bundle' => $this->search($paragraph, $cacheMetadata),
      'wg_frame_bundle' => $this->frame($paragraph, $cacheMetadata),
      'wg_quote_bundle' => $this->quote($paragraph, $cacheMetadata),
      'wg_dates_bundle' => $this->dates($paragraph, $cacheMetadata),
      default => [],
    };

    $cacheMetadata->applyTo($element);
    return $element;
  }

  /**
   * The definition-list element for a wg_spec_bundle paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when no row is visible.
   */
  private function spec(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $rows = [];
    if ($this->visible($paragraph, 'wg_content_spec_items', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_spec_items') as $item) {
        if ($item instanceof ApexDefinitionItem && !$item->isEmpty()) {
          $rows[] = $item->toProps();
        }
      }
    }
    if ($rows === []) {
      return [];
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:definition-list',
      '#props' => [
        'title' => $this->text($paragraph, 'wg_content_spec_title', $cacheMetadata),
        'heading_level' => $this->headingLevel($paragraph),
        'items' => $rows,
        'note' => $this->text($paragraph, 'wg_content_spec_note', $cacheMetadata),
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The compare element for a wg_compare_bundle paragraph.
   *
   * Before and after are both required: a comparison missing either side
   * (empty, or not viewable by this user) renders nothing rather than half
   * a comparison. The third value is optional.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when a required side is missing.
   */
  private function compare(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $before = $this->figure($paragraph, 'wg_content_compare_before', $cacheMetadata);
    $after = $this->figure($paragraph, 'wg_content_compare_after', $cacheMetadata);
    if ($before === NULL || $after === NULL) {
      return [];
    }

    $props = [
      'heading' => $this->text($paragraph, 'wg_content_compare_label', $cacheMetadata),
      'heading_level' => $this->headingLevel($paragraph),
      'before' => $before,
      'after' => $after,
      'styled' => $this->themeDetection->isApexTheme(),
    ];
    $third = $this->figure($paragraph, 'wg_content_compare_third', $cacheMetadata);
    if ($third !== NULL) {
      $props['third'] = $third;
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:compare',
      '#props' => $props,
    ];
  }

  /**
   * The link-list element for a wg_links_bundle paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when no entry is visible.
   */
  private function links(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $entries = $this->entries($paragraph, 'wg_content_links_items', $cacheMetadata);
    if ($entries === []) {
      return [];
    }

    $layout = $this->choice($paragraph, 'wg_content_links_layout', ApexWidgetsDefaults::LINKS_LAYOUTS, ApexWidgetsDefaults::LINKS_LAYOUT, $cacheMetadata);
    $props = [
      'title' => $this->text($paragraph, 'wg_content_links_title', $cacheMetadata),
      'title_url' => $this->titleUrl($paragraph, $cacheMetadata),
      'heading_level' => $this->headingLevel($paragraph),
      'lede' => $this->text($paragraph, 'wg_content_links_lede', $cacheMetadata),
      'layout' => $layout,
      'entries' => $entries,
      'caption' => $this->text($paragraph, 'wg_content_links_caption', $cacheMetadata),
      'letters' => [],
      'groups' => [],
      'styled' => $this->themeDetection->isApexTheme(),
    ];
    if ($layout === 'az') {
      $index = $this->entryProps->groups($entries, $paragraph->language()->getId(), 'apex-wg-links-' . $paragraph->uuid());
      $props['letters'] = $index['letters'];
      $props['groups'] = $index['groups'];
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:links',
      '#props' => $props,
    ];
  }

  /**
   * The steps element for a wg_steps_bundle paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when no step is visible.
   */
  private function steps(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $entries = $this->entries($paragraph, 'wg_content_steps_items', $cacheMetadata);
    if ($entries === []) {
      return [];
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:steps',
      '#props' => [
        'title' => $this->text($paragraph, 'wg_content_steps_title', $cacheMetadata),
        'heading_level' => $this->headingLevel($paragraph),
        'layout' => $this->choice($paragraph, 'wg_content_steps_layout', ApexWidgetsDefaults::STEPS_LAYOUTS, ApexWidgetsDefaults::STEPS_LAYOUT, $cacheMetadata),
        'steps' => $entries,
        'caption' => $this->text($paragraph, 'wg_content_steps_caption', $cacheMetadata),
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The price-tier element for a wg_tier_bundle paragraph.
   *
   * Name and price are both required: a tier missing either (empty, or not
   * viewable by this user) renders nothing. The link needs a text and a
   * destination the URL policy allows, otherwise it is left out.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when the name or price is missing.
   */
  private function tier(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $name = $this->text($paragraph, 'wg_content_tier_name', $cacheMetadata);
    $price = $this->text($paragraph, 'wg_content_tier_price', $cacheMetadata);
    if ($name === '' || $price === '') {
      return [];
    }

    $facts = [];
    if ($this->visible($paragraph, 'wg_content_tier_facts', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_tier_facts') as $item) {
        $fact = trim((string) ($item->value ?? ''));
        if ($fact !== '') {
          $facts[] = $fact;
        }
      }
    }

    $linkUrl = '';
    $linkLabel = '';
    if ($this->visible($paragraph, 'wg_content_tier_link', $cacheMetadata)) {
      $link = $paragraph->get('wg_content_tier_link')->first();
      $linkValues = $link === NULL ? [] : $link->getValue();
      $linkLabel = trim((string) ($linkValues['title'] ?? ''));
      if ($linkLabel !== '') {
        $linkUrl = $this->entryProps->url((string) ($linkValues['uri'] ?? ''), $cacheMetadata);
      }
    }

    // The word "Recommended" is translated in the template, so the element
    // varies by interface language when it is printed.
    $featured = $this->visible($paragraph, 'wg_content_tier_featured', $cacheMetadata)
      && (bool) $paragraph->get('wg_content_tier_featured')->value;
    if ($featured) {
      $cacheMetadata->addCacheContexts(['languages:language_interface']);
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:tier',
      '#props' => [
        'name' => $name,
        'heading_level' => $this->headingLevel($paragraph),
        'price' => $price,
        'unit' => $this->text($paragraph, 'wg_content_tier_unit', $cacheMetadata),
        'facts' => $facts,
        'note' => $this->text($paragraph, 'wg_content_tier_note', $cacheMetadata),
        'link_url' => $linkUrl,
        'link_label' => $linkUrl === '' ? '' : $linkLabel,
        'featured' => $featured,
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The bar-chart element for a wg_bars_bundle paragraph.
   *
   * Every row keeps its value as text; the bar is an extra, drawn only for a
   * value that is a plain number, and its length travels as a step class
   * (no style attribute). The source is formatted text, passed as a slot.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when no row is visible.
   */
  private function bars(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $rows = [];
    $numbers = [];
    if ($this->visible($paragraph, 'wg_content_bars_items', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_bars_items') as $item) {
        if ($item instanceof ApexFigureItem && !$item->isEmpty()) {
          $props = $this->figureProps->props($item);
          if ($props['label'] === '' && $props['value'] === '') {
            continue;
          }
          $rows[] = [
            'label' => $props['label'],
            'prefix' => $props['prefix'],
            'value' => $props['value'],
            'unit' => $props['unit'],
            'unit_is_word' => $props['unit_is_word'],
            'step' => NULL,
            'colour' => (count($rows) % 6) + 1,
          ];
          $numbers[] = $this->barNumber($props['value']);
        }
      }
    }
    if ($rows === []) {
      return [];
    }

    $layout = $this->choice($paragraph, 'wg_content_bars_layout', ApexWidgetsDefaults::BARS_LAYOUTS, ApexWidgetsDefaults::BARS_LAYOUT, $cacheMetadata);
    $steps = $layout === 'stacked' ? $this->shareSteps($numbers) : $this->maxSteps($numbers);
    foreach ($rows as $index => $row) {
      $rows[$index]['step'] = $steps[$index];
    }

    // The default column headings are translated in the template.
    $cacheMetadata->addCacheContexts(['languages:language_interface']);
    $element = [
      '#type' => 'component',
      '#component' => 'apex_widgets:bars',
      '#props' => [
        'caption' => $this->text($paragraph, 'wg_content_bars_caption', $cacheMetadata),
        'head_label' => $this->text($paragraph, 'wg_content_bars_head_label', $cacheMetadata),
        'head_value' => $this->text($paragraph, 'wg_content_bars_head_value', $cacheMetadata),
        'layout' => $layout,
        'rows' => $rows,
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];

    if ($this->visible($paragraph, 'wg_content_bars_source', $cacheMetadata)) {
      $source = $paragraph->get('wg_content_bars_source')->first();
      $sourceValues = $source === NULL ? [] : $source->getValue();
      $text = trim((string) ($sourceValues['value'] ?? ''));
      if ($text !== '') {
        $element['#slots'] = [
          'source' => [
            '#type' => 'processed_text',
            '#text' => $text,
            '#format' => $sourceValues['format'] ?? NULL,
          ],
        ];
      }
    }

    return $element;
  }

  /**
   * The search form element for a wg_search_bundle paragraph.
   *
   * A plain GET form printed by a component, not a Form API form: it reads
   * nothing from the request (no prefilled keywords, no form_build_id, no
   * token), so the paragraph stays render-cacheable like any other widget,
   * with no session, no query-argument context and no max-age 0. Nothing is
   * stored, so there is nothing for a CSRF token to protect.
   *
   * The action is required and must be an internal page (checked again
   * here, after the save-time constraint). Every query parameter name is
   * checked against ApexWidgetsDefaults::SEARCH_PARAM_PATTERN; a stored
   * name of the wrong shape drops its control (the keyword box falls back
   * to the default name). Every visible string is passed as plain text and
   * escaped by Twig.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when the action is missing or not allowed.
   */
  private function search(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $action = $this->searchAction($paragraph, $cacheMetadata);
    if ($action === '') {
      return [];
    }

    // One id per paragraph: the uuid is stable, so the ids are cacheable
    // and two search forms on one page never share a label target.
    $formId = 'apex-wg-search-' . $paragraph->uuid();

    $keywordParam = $this->text($paragraph, 'wg_content_search_keyword_param', $cacheMetadata);
    if (!$this->isParam($keywordParam)) {
      $keywordParam = ApexWidgetsDefaults::SEARCH_KEYWORD_PARAM;
    }

    $options = [];
    if ($this->visible($paragraph, 'wg_content_search_select_options', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_search_select_options') as $item) {
        if ($item instanceof ApexDefinitionItem && !$item->isEmpty()) {
          $row = $item->toProps();
          $value = trim($row['term']);
          $label = trim($row['description']);
          if ($value !== '') {
            $options[] = ['value' => $value, 'label' => $label !== '' ? $label : $value];
          }
        }
      }
    }
    $selectParam = $this->text($paragraph, 'wg_content_search_select_param', $cacheMetadata);
    $selectLabel = $this->text($paragraph, 'wg_content_search_select_label', $cacheMetadata);
    $hasSelect = $options !== [] && $selectLabel !== '' && $this->isParam($selectParam) && $selectParam !== $keywordParam;

    $chips = [];
    if ($this->visible($paragraph, 'wg_content_search_chips', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_search_chips') as $item) {
        $chip = trim((string) ($item->value ?? ''));
        if ($chip !== '') {
          $chips[] = $chip;
        }
      }
    }
    $chipParam = $this->text($paragraph, 'wg_content_search_chip_param', $cacheMetadata);
    $chipLegend = $this->text($paragraph, 'wg_content_search_chip_legend', $cacheMetadata);
    $hasChips = $chips !== [] && $chipLegend !== '' && $this->isParam($chipParam) && $chipParam !== $keywordParam;

    // The default label, button text and "Any" option are translated in
    // the template.
    $cacheMetadata->addCacheContexts(['languages:language_interface']);

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:search',
      '#props' => [
        'form_id' => $formId,
        'action' => $action,
        'title' => $this->text($paragraph, 'wg_content_search_title', $cacheMetadata),
        'heading_level' => $this->headingLevel($paragraph),
        'lede' => $this->text($paragraph, 'wg_content_search_lede', $cacheMetadata),
        'keyword_name' => $keywordParam,
        'keyword_label' => $this->text($paragraph, 'wg_content_search_keyword_label', $cacheMetadata),
        'placeholder' => $this->text($paragraph, 'wg_content_search_placeholder', $cacheMetadata),
        'select_name' => $hasSelect ? $selectParam : '',
        'select_label' => $hasSelect ? $selectLabel : '',
        'options' => $hasSelect ? $options : [],
        'button' => mb_substr($this->text($paragraph, 'wg_content_search_button', $cacheMetadata), 0, ApexWidgetsDefaults::SEARCH_BUTTON_MAX),
        'chip_name' => $hasChips ? $chipParam : '',
        'chip_legend' => $hasChips ? $chipLegend : '',
        'chips' => $hasChips ? $chips : [],
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The product-frame element for a wg_frame_bundle paragraph.
   *
   * A picture of a software screen made of text. The record rows are
   * required; without a visible row nothing renders. Chips and buttons are
   * plain text, capped at the field's cardinality again here (a stored value
   * can arrive by import), and carry no link.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when no record row is visible.
   */
  private function frame(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $rows = [];
    if ($this->visible($paragraph, 'wg_content_frame_record', $cacheMetadata)) {
      foreach ($paragraph->get('wg_content_frame_record') as $item) {
        if ($item instanceof ApexDefinitionItem && !$item->isEmpty()) {
          $rows[] = $item->toProps();
        }
      }
    }
    if ($rows === []) {
      return [];
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:frame',
      '#props' => [
        'label' => $this->text($paragraph, 'wg_content_frame_label', $cacheMetadata),
        'query' => $this->text($paragraph, 'wg_content_frame_query', $cacheMetadata),
        'chips' => $this->strings($paragraph, 'wg_content_frame_chips', ApexWidgetsDefaults::FRAME_CHIPS_MAX, $cacheMetadata),
        'actions' => $this->strings($paragraph, 'wg_content_frame_actions', ApexWidgetsDefaults::FRAME_ACTIONS_MAX, $cacheMetadata),
        'record' => $rows,
        'status' => $this->text($paragraph, 'wg_content_frame_status', $cacheMetadata),
        'caption' => $this->text($paragraph, 'wg_content_frame_caption', $cacheMetadata),
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The quote element for a wg_quote_bundle paragraph.
   *
   * The text is required: without it (empty, or not viewable by this user)
   * nothing renders. The picture is the image field's own render (its file
   * cache tags bubble, alt text is required by the field); without one the
   * name's initials stand in as a monogram. The link needs a text and a
   * destination the URL policy allows, otherwise it is left out.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when the text is missing.
   */
  private function quote(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    $text = $this->text($paragraph, 'wg_content_quote_text', $cacheMetadata);
    if ($text === '') {
      return [];
    }
    $name = $this->text($paragraph, 'wg_content_quote_name', $cacheMetadata);

    $linkUrl = '';
    $linkLabel = '';
    if ($this->visible($paragraph, 'wg_content_quote_link', $cacheMetadata)) {
      $link = $paragraph->get('wg_content_quote_link')->first();
      $linkValues = $link === NULL ? [] : $link->getValue();
      $linkLabel = trim((string) ($linkValues['title'] ?? ''));
      if ($linkLabel !== '') {
        $linkUrl = $this->entryProps->url((string) ($linkValues['uri'] ?? ''), $cacheMetadata);
      }
    }

    $image = [];
    if ($this->visible($paragraph, 'wg_content_quote_image', $cacheMetadata)
      && !$paragraph->get('wg_content_quote_image')->isEmpty()) {
      // The image style the section's Pattern names (pbp.widget.quote), read
      // through paragraphs_bundles' picture binder; without a Pattern, or
      // without paragraphs_bundles, the file as uploaded and CSS sizes it.
      $style = $this->pictureBinder?->imageStyle($paragraph, 'wg_content_quote_image', $cacheMetadata) ?? '';
      $image = $paragraph->get('wg_content_quote_image')->view([
        'label' => 'hidden',
        'type' => 'image',
        'settings' => ['image_style' => $style, 'image_link' => ''],
      ]);
    }

    $element = [
      '#type' => 'component',
      '#component' => 'apex_widgets:quote',
      '#props' => [
        'text' => $text,
        'name' => $name,
        'role' => $this->text($paragraph, 'wg_content_quote_role', $cacheMetadata),
        'monogram' => $image === [] ? $this->initials($name) : '',
        'link_url' => $linkUrl,
        'link_label' => $linkUrl === '' ? '' : $linkLabel,
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
    if ($image !== []) {
      $element['#slots'] = ['image' => $image];
    }
    return $element;
  }

  /**
   * The first letters of a name's first and last words, upper-cased.
   *
   * @param string $name
   *   The name as typed.
   *
   * @return string
   *   One or two letters, or '' when the name has none.
   */
  private function initials(string $name): string {
    $words = preg_split('/[^\p{L}\p{N}]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if ($words === []) {
      return '';
    }
    $letters = mb_substr($words[0], 0, 1);
    if (count($words) > 1) {
      $letters .= mb_substr($words[count($words) - 1], 0, 1);
    }
    return mb_strtoupper($letters);
  }

  /**
   * The event-dates element for a wg_dates_bundle paragraph.
   *
   * The date range is required: without a readable one nothing renders. The
   * days are static, so there is no max-age; the dates are calendar days, so
   * no timezone context either. Weekday and month names follow the interface
   * language.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access cacheability.
   *
   * @return array<string, mixed>
   *   The element, or [] when the range is missing or unreadable.
   */
  private function dates(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): array {
    if (!$this->visible($paragraph, 'wg_content_dates_range', $cacheMetadata)) {
      return [];
    }
    $item = $paragraph->get('wg_content_dates_range')->first();
    if ($item === NULL || $item->isEmpty()) {
      return [];
    }
    $values = $item->getValue();
    $end = isset($values['end_value']) ? (string) $values['end_value'] : NULL;
    $dateOnly = $paragraph->get('wg_content_dates_range')->getFieldDefinition()->getSetting('datetime_type') === 'date';
    $built = $this->dateTiles->build((string) ($values['value'] ?? ''), $end, $dateOnly);
    if ($built === NULL) {
      return [];
    }

    // Weekday and month names are in the interface language.
    $cacheMetadata->addCacheContexts(['languages:language_interface']);
    if (!$dateOnly) {
      $cacheMetadata->addCacheContexts(['timezone']);
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_widgets:date-tiles',
      '#props' => [
        'tiles' => $built['tiles'],
        'month' => $built['month'],
        'place' => $this->text($paragraph, 'wg_content_dates_place', $cacheMetadata),
        'styled' => $this->themeDetection->isApexTheme(),
      ],
    ];
  }

  /**
   * The non-empty values of a multi-value string field, up to a limit.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The string field.
   * @param int $max
   *   Most values to return.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access result's cacheability.
   *
   * @return list<string>
   *   The trimmed values; Twig escapes them.
   */
  private function strings(ParagraphInterface $paragraph, string $fieldName, int $max, CacheableMetadata $cacheMetadata): array {
    $values = [];
    if ($this->visible($paragraph, $fieldName, $cacheMetadata)) {
      foreach ($paragraph->get($fieldName) as $item) {
        $value = trim((string) ($item->value ?? ''));
        if ($value !== '') {
          $values[] = $value;
        }
      }
    }
    return array_slice($values, 0, $max);
  }

  /**
   * The search form's action URL, or '' when missing or not internal.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return string
   *   The URL to print, or ''.
   */
  private function searchAction(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): string {
    if (!$this->visible($paragraph, 'wg_content_search_action', $cacheMetadata)) {
      return '';
    }
    $uri = (string) ($paragraph->get('wg_content_search_action')->uri ?? '');
    // The internal-only policy decides; the entry URL builder only turns an
    // already-allowed value into a URL and adds its cacheability.
    if (!$this->urlPolicy->isAllowedFormAction($uri)) {
      return '';
    }
    return $this->entryProps->url($uri, $cacheMetadata);
  }

  /**
   * Whether a stored value is a safe query parameter name.
   *
   * @param string $name
   *   The stored name.
   *
   * @return bool
   *   TRUE when it matches ApexWidgetsDefaults::SEARCH_PARAM_PATTERN.
   */
  private function isParam(string $name): bool {
    return preg_match(ApexWidgetsDefaults::SEARCH_PARAM_PATTERN, $name) === 1;
  }

  /**
   * A figure value as a number to draw, or NULL when it is not a plain one.
   *
   * Accepts 3200, 3.2, 21,400 (thousands) and 3,2 (decimal comma). Anything
   * else (a range, a word, a negative) draws no bar; its text still shows.
   *
   * @param string $value
   *   The value as typed.
   *
   * @return float|null
   *   The number, or NULL.
   */
  private function barNumber(string $value): ?float {
    $value = trim($value);
    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $value) === 1) {
      $value = str_replace(',', '', $value);
    }
    elseif (preg_match('/^\d+,\d+$/', $value) === 1) {
      $value = str_replace(',', '.', $value);
    }
    return preg_match('/^\d+(\.\d+)?$/', $value) === 1 ? (float) $value : NULL;
  }

  /**
   * Bar lengths for the table layout: percent of the largest, in steps.
   *
   * @param list<float|null> $numbers
   *   The parsed values, NULL where there is nothing to draw.
   *
   * @return list<int|null>
   *   A step (0 to 100) for each value, NULL for no bar.
   */
  private function maxSteps(array $numbers): array {
    $max = max(array_map(static fn (?float $n): float => $n ?? 0.0, $numbers));
    $step = ApexWidgetsDefaults::BARS_STEP;
    $steps = [];
    foreach ($numbers as $number) {
      if ($number === NULL || $max <= 0) {
        $steps[] = NULL;
        continue;
      }
      // A positive value never rounds down to an empty bar.
      $rounded = (int) (round($number / $max * 100 / $step) * $step);
      $steps[] = $number > 0 ? max($step, min(100, $rounded)) : 0;
    }
    return $steps;
  }

  /**
   * Bar lengths for the proportion layout: each share of the total.
   *
   * The shares are split by the largest-remainder method, so the steps add
   * up to exactly 100 and the bar has no gap or overflow.
   *
   * @param list<float|null> $numbers
   *   The parsed values, NULL where there is nothing to draw.
   *
   * @return list<int|null>
   *   A step for each value; NULL for no segment.
   */
  private function shareSteps(array $numbers): array {
    $total = array_sum(array_map(static fn (?float $n): float => $n ?? 0.0, $numbers));
    if ($total <= 0) {
      return array_fill(0, count($numbers), NULL);
    }
    $units = intdiv(100, ApexWidgetsDefaults::BARS_STEP);
    $given = [];
    $remainders = [];
    foreach ($numbers as $index => $number) {
      $exact = ($number ?? 0.0) / $total * $units;
      $given[$index] = (int) floor($exact);
      $remainders[$index] = $exact - $given[$index];
    }
    $left = $units - array_sum($given);
    // Largest remainder first; the earlier row wins a tie.
    $order = array_keys($remainders);
    usort($order, static fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);
    foreach (array_slice($order, 0, $left) as $index) {
      $given[$index]++;
    }
    $steps = [];
    foreach ($numbers as $index => $number) {
      $steps[] = $number === NULL || $number <= 0 ? NULL : $given[$index] * ApexWidgetsDefaults::BARS_STEP;
    }
    return $steps;
  }

  /**
   * The visible, labeled entries of a wg_entry field, as component props.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The wg_entry field.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return list<array{label: string, url: string, note: string, tone: string}>
   *   The props; an entry without a label is skipped.
   */
  private function entries(ParagraphInterface $paragraph, string $fieldName, CacheableMetadata $cacheMetadata): array {
    $entries = [];
    if ($this->visible($paragraph, $fieldName, $cacheMetadata)) {
      foreach ($paragraph->get($fieldName) as $item) {
        if ($item instanceof ApexEntryItem && !$item->isEmpty()) {
          $props = $this->entryProps->props($item, $cacheMetadata);
          if ($props['label'] !== '') {
            $entries[] = $props;
          }
        }
      }
    }
    return $entries;
  }

  /**
   * A list_string field's value when it is an allowed choice, else the default.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The list_string field.
   * @param list<string> $allowed
   *   The allowed values.
   * @param string $default
   *   The value used when the stored one is empty or unknown.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access result's cacheability.
   *
   * @return string
   *   The layout name.
   */
  private function choice(ParagraphInterface $paragraph, string $fieldName, array $allowed, string $default, CacheableMetadata $cacheMetadata): string {
    $value = $this->text($paragraph, $fieldName, $cacheMetadata);
    return in_array($value, $allowed, TRUE) ? $value : $default;
  }

  /**
   * The link-list title's destination, or '' when none or not allowed.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access and URL cacheability.
   *
   * @return string
   *   The URL to print, or ''.
   */
  private function titleUrl(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): string {
    if (!$this->visible($paragraph, 'wg_content_links_title_link', $cacheMetadata)) {
      return '';
    }
    $uri = (string) ($paragraph->get('wg_content_links_title_link')->uri ?? '');
    return $this->entryProps->url($uri, $cacheMetadata);
  }

  /**
   * The first figure of a wg_figure field, as component props.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The wg_figure field.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access result's cacheability.
   *
   * @return array{value: string, prefix: string, unit: string, unit_is_word: bool, label: string, source_url: string, source_date: string, source_date_label: string}|null
   *   The props, or NULL when the field is empty or not viewable.
   */
  private function figure(ParagraphInterface $paragraph, string $fieldName, CacheableMetadata $cacheMetadata): ?array {
    if (!$this->visible($paragraph, $fieldName, $cacheMetadata)) {
      return NULL;
    }
    $item = $paragraph->get($fieldName)->first();
    return $item instanceof ApexFigureItem && !$item->isEmpty()
      ? $this->figureProps->props($item)
      : NULL;
  }

  /**
   * The widget heading's level, derived from where the paragraph sits.
   *
   * Derived, not configured (review m3): a paragraph placed directly in the
   * page sits under the page h1, so its heading is h2; one nested inside
   * another paragraph (a paragraphs_bundles section, column or grid, whose
   * own title defaults to h3) is one level further down, h3. The nesting is
   * the one fact about the outline known on the server, and deriving it
   * keeps an editor from having to pick a level per widget. A theme that
   * knows better can override the paragraph template.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The widget paragraph.
   *
   * @return int
   *   2 at the top level, 3 when nested in another paragraph.
   */
  private function headingLevel(ParagraphInterface $paragraph): int {
    return $paragraph->getParentEntity() instanceof ParagraphInterface ? 3 : 2;
  }

  /**
   * Whether the field exists and the current user may view it.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The field.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access result's cacheability.
   *
   * @return bool
   *   TRUE when the field may be shown.
   */
  private function visible(ParagraphInterface $paragraph, string $fieldName, CacheableMetadata $cacheMetadata): bool {
    if (!$paragraph->hasField($fieldName)) {
      return FALSE;
    }
    $access = $paragraph->get($fieldName)->access('view', NULL, TRUE);
    $cacheMetadata->addCacheableDependency($access);
    return $access->isAllowed();
  }

  /**
   * A single-value text field's value, or '' when absent or not viewable.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param string $fieldName
   *   The field.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the access result's cacheability.
   *
   * @return string
   *   The plain value; Twig escapes it.
   */
  private function text(ParagraphInterface $paragraph, string $fieldName, CacheableMetadata $cacheMetadata): string {
    if (!$this->visible($paragraph, $fieldName, $cacheMetadata)) {
      return '';
    }
    return trim((string) ($paragraph->get($fieldName)->value ?? ''));
  }

}
