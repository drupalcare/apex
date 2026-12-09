<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Editor;

use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\apex_form\Plugin\Filter\ApexIconFilter;
use Drupal\ckeditor5\HTMLRestrictions;
use Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface;
use Drupal\ckeditor5\Plugin\Editor\CKEditor5;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\editor\EditorInterface;
use Drupal\filter\FilterFormatInterface;

/**
 * Appends or removes the APEX content styles and icons on a CKEditor 5 format.
 *
 * Core's Style plugin is the mechanism (rule 26); the styles come from the
 * one owner, ApexContentStyles::ckeditor5Styles(). Core has no API that
 * appends to a format's style list (the only config action,
 * editor:addItemToToolbar, is @internal and experimental), so this does the
 * same three things core's own format form does on submit:
 * - the editor's `ckeditor5_style` list gains the missing APEX entries, after
 *   the site's own (never replaced; a label or element the site already uses
 *   is skipped), and `style` joins the toolbar when it is absent;
 * - filter_html's allowed tags are regenerated from the enabled plugins'
 *   provided elements, as core's
 *   CKEditor5::getEventualEditorWithPrimedFilterFormat() does, because the
 *   format must match the editor
 *   (FundamentalCompatibilityConstraintValidator); mergeAllowedHtml() keeps
 *   the site's own tag order where the meaning is unchanged;
 * - CKEditor5::validatePair() judges the candidate pair, and on ANY violation
 *   nothing is saved.
 * Icons (owner decision 2026-10-07, reviewer item 3): Add also enables the
 * `apex_form_icon` filter, after filter_html, and appends the Icon toolbar
 * button; the regenerated allowed tags then gain exactly `<apex-icon name>`.
 * Add records what it appended (styles, the Style button, the filter and the
 * weight it had, the Icon button) in the editor's
 * `third_party_settings.apex_form`. Remove is the inverse: it
 * deletes only the recorded entries, drops `ckeditor5_style` and the `style`
 * button when the list is then empty, writes back the allowed tags Add
 * recorded when they still mean what the regeneration produces, and unsets
 * the record, so the round trip gives both config objects back byte for
 * byte. A style the site wrote
 * itself, even one identical to an APEX style, is never recorded or removed.
 * Add also refuses when the new allowed tags would allow anything beyond the
 * APEX classes on `<p>` and `<a>` and `<apex-icon name>`. When the editor
 * save fails after the format was saved, the format's previous filter
 * settings are saved back.
 *
 * Known debt, accepted by the owner on 2026-10-07: CKEditor5::validatePair()
 * and HTMLRestrictions are marked @internal by core. There is no public
 * equivalent. ApexStyleInstallerTest runs this against core's own
 * standard-profile formats and goes red when core changes either.
 *
 * Known debt, second item: ::pairedEditor() sets the protected
 * `Editor::$filterFormat` by reflection, as core's own
 * CKEditor5::createEphemeralPairedEditor() does; core has no setter. If core
 * renames or removes that property, every Add and Remove returns a message
 * and saves nothing (the ReflectionException is caught), and these go red:
 * ApexStyleInstallerTest::testAddEnablesIconsAfterFilterHtml,
 * ::testBasicHtmlWithIconsValidatesAndRenders and
 * ::testAddAllowsExactlyTheApexClassesMore (the icon plugin's elements are
 * only provided when the pairing works).
 *
 * The plugin manager is optional (`@?`) because apex_form does not depend on
 * ckeditor5: without it every operation is refused.
 *
 * Plugins are enumerated on a copy of the editor paired with the CANDIDATE
 * format, the way core's CKEditor5::createEphemeralPairedEditor() does, so
 * the icon plugin's `filter: apex_form_icon` condition sees the filter Add is
 * about to enable rather than the stored format.
 *
 * @see \Drupal\ckeditor5\Plugin\Editor\CKEditor5::getEventualEditorWithPrimedFilterFormat()
 * @see \Drupal\Tests\apex_form\Kernel\ApexStyleInstallerTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexStyleInstaller implements ApexStyleInstallerInterface {

  use StringTranslationTrait;

  /**
   * The CKEditor 5 Style plugin's settings key.
   */
  private const STYLE_PLUGIN = 'ckeditor5_style';

  /**
   * The Style plugin's toolbar item.
   */
  private const STYLE_BUTTON = 'style';

  /**
   * The third-party settings provider that records what Add appended.
   */
  private const RECORD_PROVIDER = 'apex_form';

  /**
   * The icon plugin's toolbar item (apex_form.ckeditor5.yml).
   */
  private const ICON_BUTTON = 'apexIcon';

  /**
   * What the icon plugin adds to a format's allowed tags.
   */
  private const ICON_ELEMENT = '<apex-icon name>';

  /**
   * The icon filter's weight when the format has no filter_html.
   */
  private const ICON_FILTER_WEIGHT = 100;

  /**
   * The record keys, in the order they are stored.
   */
  private const RECORD_KEYS = [
    'added_styles',
    'added_style_button',
    'original_allowed_html',
    'added_icon_filter',
    'icon_filter_weight_before',
    'added_icon_button',
  ];

  /**
   * Constructs ApexStyleInstaller.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\ckeditor5\Plugin\CKEditor5PluginManagerInterface|null $pluginManager
   *   The CKEditor 5 plugin manager; NULL when ckeditor5 is not installed.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    TranslationInterface $stringTranslation,
    private readonly ?CKEditor5PluginManagerInterface $pluginManager = NULL,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * {@inheritdoc}
   */
  public function isSupported(string $formatId): bool {
    return $this->loadPair($formatId) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isInstalled(string $formatId): bool {
    $pair = $this->loadPair($formatId);
    if ($pair === NULL) {
      return FALSE;
    }
    $settings = $pair[0]->getSettings();
    return $this->missing($settings) === [] && !$this->iconFilterMissing($pair[1]) && !$this->iconButtonMissing($settings);
  }

  /**
   * {@inheritdoc}
   */
  public function hasAny(string $formatId): bool {
    $pair = $this->loadPair($formatId);
    return $pair !== NULL && $this->record($pair[0]) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function add(string $formatId): array {
    $pair = $this->loadPair($formatId);
    if ($pair === NULL) {
      return [$this->refusal($formatId)];
    }
    [$editor, $format] = $pair;
    $settings = $editor->getSettings();
    $missing = $this->missing($settings);
    $filterMissing = $this->iconFilterMissing($format);
    $buttonMissing = $this->iconButtonMissing($settings);
    if ($missing === [] && !$filterMissing && !$buttonMissing) {
      return [];
    }
    $record = $this->record($editor) ?? [
      'added_styles' => [],
      'added_style_button' => FALSE,
      'original_allowed_html' => NULL,
      'added_icon_filter' => FALSE,
      'icon_filter_weight_before' => NULL,
      'added_icon_button' => FALSE,
    ];
    if ($missing !== []) {
      $settings['plugins'][self::STYLE_PLUGIN]['styles'] = array_merge($this->styles($settings), $missing);
      if (!in_array(self::STYLE_BUTTON, $settings['toolbar']['items'], TRUE)) {
        $settings['toolbar']['items'][] = self::STYLE_BUTTON;
        $record['added_style_button'] = TRUE;
      }
      $record['added_styles'] = array_merge($record['added_styles'], $missing);
    }
    $filterChanges = [];
    if ($filterMissing) {
      $stored = $format->toArray()['filters'][ApexIconFilter::ID] ?? NULL;
      $record['added_icon_filter'] = TRUE;
      $record['icon_filter_weight_before'] = is_array($stored) ? (int) $stored['weight'] : NULL;
      $filterChanges[ApexIconFilter::ID] = [
        'id' => ApexIconFilter::ID,
        'provider' => 'apex_form',
        'status' => TRUE,
        'weight' => $this->iconFilterWeight($format),
        'settings' => is_array($stored) ? $stored['settings'] : [],
      ];
    }
    if ($buttonMissing) {
      $settings['toolbar']['items'][] = self::ICON_BUTTON;
      $record['added_icon_button'] = TRUE;
    }
    return $this->validateAndSave($formatId, $settings, $record, NULL, $filterChanges);
  }

  /**
   * {@inheritdoc}
   */
  public function remove(string $formatId): array {
    $pair = $this->loadPair($formatId);
    if ($pair === NULL) {
      return [$this->refusal($formatId)];
    }
    $record = $this->record($pair[0]);
    if ($record === NULL) {
      return [];
    }
    $settings = $pair[0]->getSettings();
    if ($record['added_styles'] !== []) {
      // Only what Add recorded leaves; an identical entry the site wrote
      // itself was never recorded (Add skips a style already present).
      $kept = $this->styles($settings);
      foreach ($record['added_styles'] as $added) {
        $index = array_search($added, $kept, TRUE);
        if ($index !== FALSE) {
          unset($kept[$index]);
        }
      }
      $kept = array_values($kept);
      if ($kept === []) {
        // Core's Style plugin refuses an empty list, so the plugin settings
        // and its button go together.
        unset($settings['plugins'][self::STYLE_PLUGIN]);
        $settings['toolbar']['items'] = array_values(array_filter(
          $settings['toolbar']['items'],
          static fn (string $item): bool => $item !== self::STYLE_BUTTON,
        ));
      }
      else {
        $settings['plugins'][self::STYLE_PLUGIN]['styles'] = $kept;
      }
    }
    if ($record['added_icon_button']) {
      $settings['toolbar']['items'] = array_values(array_filter(
        $settings['toolbar']['items'],
        static fn (string $item): bool => $item !== self::ICON_BUTTON,
      ));
    }
    $filterChanges = [];
    if ($record['added_icon_filter']) {
      $current = $pair[1]->filters(ApexIconFilter::ID);
      $filterChanges[ApexIconFilter::ID] = $record['icon_filter_weight_before'] === NULL
        // The format stored no entry: the plugin's defaults are not persisted
        // (FilterPluginCollection::getConfiguration()), so the entry goes.
        ? ['id' => ApexIconFilter::ID] + $current->defaultConfiguration()
        : ['status' => FALSE, 'weight' => $record['icon_filter_weight_before']] + $current->getConfiguration();
    }
    return $this->validateAndSave($formatId, $settings, NULL, $record['original_allowed_html'], $filterChanges);
  }

  /**
   * Validates the candidate pair, then saves both, or nothing.
   *
   * @param string $formatId
   *   The text format ID.
   * @param array<string, mixed> $settings
   *   The candidate editor settings.
   * @param array<string, mixed>|null $record
   *   What Add appended (see ::record()), stored on the editor; NULL (Remove)
   *   deletes it.
   * @param string|null $restoreAllowedHtml
   *   On Remove, the allowed tags Add recorded; written back as they were
   *   when the regenerated value means exactly the same.
   * @param array<string, array<string, mixed>> $filterChanges
   *   Filter configurations to set on the format, keyed by filter ID.
   *
   * @return list<string|\Stringable>
   *   Why nothing was saved; empty when saved.
   */
  private function validateAndSave(string $formatId, array $settings, ?array $record, ?string $restoreAllowedHtml, array $filterChanges = []): array {
    assert($this->pluginManager !== NULL);
    $editorStorage = $this->entityTypeManager->getStorage('editor');
    $formatStorage = $this->entityTypeManager->getStorage('filter_format');
    // Fresh objects for the candidate: FilterFormat has no __clone(), so a
    // clone would share its filter collection with the stored copy.
    $candidateEditor = $editorStorage->loadUnchanged($formatId);
    $candidateFormat = $formatStorage->loadUnchanged($formatId);
    assert($candidateEditor instanceof EditorInterface && $candidateFormat instanceof FilterFormatInterface);
    $candidateEditor->setSettings($settings);

    // The stored configuration of every filter this call changes, to put
    // back if the editor save fails.
    $previous = [];
    foreach ($filterChanges as $filterId => $config) {
      // Recursive domain guard (rule 23); the shape says string already.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($filterId)) {
        continue;
      }
      $previous[$filterId] = $candidateFormat->filters($filterId)->getConfiguration();
      $candidateFormat->setFilterConfig($filterId, $config);
    }

    if ($candidateFormat->filters()->has('filter_html') && !empty($candidateFormat->filters('filter_html')->getConfiguration()['status'])) {
      try {
        $paired = $this->pairedEditor($candidateEditor, $candidateFormat);
        $enabled = $this->pluginManager->getEnabledDefinitions($paired);
        $provided = $this->pluginManager->getProvidedElements(array_keys($enabled), $paired);
      }
      catch (\LogicException | \ReflectionException $e) {
        // A core rename (see the class docblock) gives the admin a message,
        // never a 500.
        return [
          $this->t('The CKEditor 5 settings of %format could not be read, so nothing was saved: @message', [
            '%format' => $formatId,
            '@message' => $e->getMessage(),
          ]),
        ];
      }
      $previousFilterHtml = $candidateFormat->filters('filter_html')->getConfiguration();
      $filterHtml = $previousFilterHtml;
      $filterHtml['settings']['allowed_html'] = $this->mergeAllowedHtml(
        (string) ($previousFilterHtml['settings']['allowed_html'] ?? ''),
        (new HTMLRestrictions($provided))->toFilterHtmlAllowedTagsString(),
      );
      if ($record !== NULL && !$this->onlyApexAdded((string) ($previousFilterHtml['settings']['allowed_html'] ?? ''), $filterHtml['settings']['allowed_html'])) {
        return [
          $this->t('Adding the APEX styles and icons would allow more HTML on %format than their own classes and icon element, so nothing was saved. Check the format with the CKEditor 5 settings on its edit form first.', ['%format' => $formatId]),
        ];
      }
      if ($record === NULL && !$this->allowsNothingMore((string) ($previousFilterHtml['settings']['allowed_html'] ?? ''), $filterHtml['settings']['allowed_html'])) {
        // Remove only ever takes away; a regeneration that would allow more
        // means the format had drifted from its editor since Add.
        return [
          $this->t('Removing the APEX styles and icons would allow more HTML on %format than it allows now, so nothing was saved. Check the format with the CKEditor 5 settings on its edit form first.', ['%format' => $formatId]),
        ];
      }
      if ($restoreAllowedHtml !== NULL && $this->sameRestrictions($restoreAllowedHtml, $filterHtml['settings']['allowed_html'])) {
        $filterHtml['settings']['allowed_html'] = $restoreAllowedHtml;
      }
      if ($record !== NULL && $record['original_allowed_html'] === NULL && $filterHtml !== $previousFilterHtml) {
        $record['original_allowed_html'] = (string) ($previousFilterHtml['settings']['allowed_html'] ?? '');
      }
      if ($filterHtml !== $previousFilterHtml) {
        $previous['filter_html'] = $previousFilterHtml;
        $filterChanges['filter_html'] = $filterHtml;
        $candidateFormat->setFilterConfig('filter_html', $filterHtml);
      }
    }

    foreach (self::RECORD_KEYS as $key) {
      if ($record === NULL || $record[$key] === NULL) {
        $candidateEditor->unsetThirdPartySetting(self::RECORD_PROVIDER, $key);
      }
      else {
        $candidateEditor->setThirdPartySetting(self::RECORD_PROVIDER, $key, $record[$key]);
      }
    }

    $problems = [];
    foreach (CKEditor5::validatePair($candidateEditor, $candidateFormat) as $violation) {
      $problems[] = $violation->getMessage();
    }
    if ($problems !== []) {
      return $problems;
    }

    if ($filterChanges !== []) {
      $this->saveFilters($formatId, $filterChanges);
    }
    try {
      $candidateEditor->save();
    }
    catch (\Exception $e) {
      $problems = [
        $this->t('The text editor of %format could not be saved: @message', [
          '%format' => $formatId,
          '@message' => $e->getMessage(),
        ]),
      ];
      if ($filterChanges !== []) {
        try {
          $this->saveFilters($formatId, $previous);
        }
        catch (\Exception $restore) {
          $problems[] = $this->t('The filters of %format could not be put back: @message', [
            '%format' => $formatId,
            '@message' => $restore->getMessage(),
          ]);
        }
      }
      return $problems;
    }
    return [];
  }

  /**
   * Sets filter configurations on the stored format and saves it.
   *
   * @param string $formatId
   *   The text format ID.
   * @param array<string, array<string, mixed>> $filters
   *   Filter configurations keyed by filter ID.
   */
  private function saveFilters(string $formatId, array $filters): void {
    $format = $this->entityTypeManager->getStorage('filter_format')->loadUnchanged($formatId);
    assert($format instanceof FilterFormatInterface);
    foreach ($filters as $filterId => $config) {
      // Recursive domain guard (rule 23); the shape says string already.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($filterId)) {
        continue;
      }
      $format->setFilterConfig($filterId, $config);
    }
    $format->save();
  }

  /**
   * A copy of the editor that reads the candidate format, not the stored one.
   *
   * CKEditor5PluginManager evaluates a plugin's `filter` condition against
   * `$editor->getFilterFormat()`, which loads the STORED format; the icon
   * plugin's condition would then miss the filter Add is enabling. Core
   * pairs an editor with an unsaved format the same way, by setting the
   * protected property (CKEditor5::createEphemeralPairedEditor()).
   *
   * @param \Drupal\editor\EditorInterface $editor
   *   The candidate editor.
   * @param \Drupal\filter\FilterFormatInterface $format
   *   The candidate format.
   *
   * @return \Drupal\editor\EditorInterface
   *   The paired copy.
   *
   * @throws \ReflectionException
   *   When the editor has no `filterFormat` property (core renamed it, or an
   *   EditorInterface that is not core's Editor).
   */
  private function pairedEditor(EditorInterface $editor, FilterFormatInterface $format): EditorInterface {
    $paired = clone $editor;
    $paired->enforceIsNew(TRUE);
    // A clone, as core passes: FilterFormat has no __clone(), so the filter
    // collection is still shared, but nothing here writes to it.
    (new \ReflectionProperty($paired, 'filterFormat'))->setValue($paired, clone $format);
    return $paired;
  }

  /**
   * Whether the format's icon filter is not enabled.
   *
   * @param \Drupal\filter\FilterFormatInterface $format
   *   The stored format.
   *
   * @return bool
   *   TRUE when Add would enable it.
   */
  private function iconFilterMissing(FilterFormatInterface $format): bool {
    return !$format->filters()->has(ApexIconFilter::ID)
      || empty($format->filters()->get(ApexIconFilter::ID)->getConfiguration()['status']);
  }

  /**
   * Whether the toolbar lacks the Icon button.
   *
   * @param array<string, mixed> $settings
   *   The editor settings.
   *
   * @return bool
   *   TRUE when Add would append it.
   */
  private function iconButtonMissing(array $settings): bool {
    return !in_array(self::ICON_BUTTON, $settings['toolbar']['items'] ?? [], TRUE);
  }

  /**
   * The weight that places the icon filter after filter_html.
   *
   * After it, the SVG the filter writes is never checked against the
   * format's allowed tags (ApexIconFilter's docblock).
   *
   * @param \Drupal\filter\FilterFormatInterface $format
   *   The stored format.
   *
   * @return int
   *   The weight.
   */
  private function iconFilterWeight(FilterFormatInterface $format): int {
    if (!$format->filters()->has('filter_html')) {
      return self::ICON_FILTER_WEIGHT;
    }
    $weight = (int) ($format->filters()->get('filter_html')->getConfiguration()['weight'] ?? 0);
    return max(self::ICON_FILTER_WEIGHT, $weight + 1);
  }

  /**
   * Whether the new allowed tags add nothing but the APEX classes and icon.
   *
   * @param string $before
   *   The stored allowed tags.
   * @param string $after
   *   The allowed tags Add would save.
   *
   * @return bool
   *   TRUE when everything `$after` allows beyond `$before` is an APEX style
   *   element (`<p class="...">`, `<a class="...">`) or `<apex-icon name>`.
   */
  private function onlyApexAdded(string $before, string $after): bool {
    $elements = array_column(ApexContentStyles::ckeditor5Styles(), 'element');
    $elements[] = self::ICON_ELEMENT;
    $apex = HTMLRestrictions::fromString(implode(' ', $elements));
    return HTMLRestrictions::fromString($after)
      ->diff(HTMLRestrictions::fromString($before))
      ->diff($apex)
      ->allowsNothing();
  }

  /**
   * What Add recorded on the editor, or NULL when nothing is recorded.
   *
   * @param \Drupal\editor\EditorInterface $editor
   *   The stored editor.
   *
   * @return array{added_styles: list<array{label: string, element: string}>, added_style_button: bool, original_allowed_html: string|null, added_icon_filter: bool, icon_filter_weight_before: int|null, added_icon_button: bool}|null
   *   The record.
   */
  private function record(EditorInterface $editor): ?array {
    $stored = [];
    foreach (self::RECORD_KEYS as $key) {
      $stored[$key] = $editor->getThirdPartySetting(self::RECORD_PROVIDER, $key);
    }
    if ($stored['added_styles'] === NULL && $stored['added_style_button'] === NULL
      && $stored['added_icon_filter'] === NULL && $stored['added_icon_button'] === NULL) {
      return NULL;
    }
    $list = [];
    foreach (is_array($stored['added_styles']) ? $stored['added_styles'] : [] as $style) {
      if (is_array($style) && is_string($style['label'] ?? NULL) && is_string($style['element'] ?? NULL)) {
        $list[] = ['label' => $style['label'], 'element' => $style['element']];
      }
    }
    return [
      'added_styles' => $list,
      'added_style_button' => (bool) $stored['added_style_button'],
      'original_allowed_html' => is_string($stored['original_allowed_html']) ? $stored['original_allowed_html'] : NULL,
      'added_icon_filter' => (bool) $stored['added_icon_filter'],
      'icon_filter_weight_before' => is_int($stored['icon_filter_weight_before']) ? $stored['icon_filter_weight_before'] : NULL,
      'added_icon_button' => (bool) $stored['added_icon_button'],
    ];
  }

  /**
   * Core's generated allowed tags, written in the site's own tag order.
   *
   * Core's generator orders tags and attributes its own way, so writing its
   * string verbatim reorders a format whose stored value differs only in
   * order, and Remove could never give the site back its own bytes. This
   * keeps every stored tag whose meaning core's value does not change, takes
   * core's form of every tag whose meaning it does change, drops tags core
   * no longer allows and appends new ones. The result must mean exactly what
   * core generated; when it does not, core's string is used as it is.
   *
   * @param string $stored
   *   The format's current allowed tags.
   * @param string $generated
   *   The value core generates from the candidate editor.
   *
   * @return string
   *   The allowed tags to save.
   */
  private function mergeAllowedHtml(string $stored, string $generated): string {
    $wanted = [];
    foreach ($this->tagTokens($generated) as $tag => $token) {
      $wanted[$tag] = $token;
    }
    $merged = [];
    foreach ($this->tagTokens($stored) as $tag => $token) {
      if (!isset($wanted[$tag])) {
        continue;
      }
      $merged[$tag] = $this->sameRestrictions($token, $wanted[$tag]) ? $token : $wanted[$tag];
    }
    $merged += $wanted;
    $result = implode(' ', $merged);
    return $this->sameRestrictions($result, $generated) ? $result : $generated;
  }

  /**
   * Splits an allowed-tags string into one token per tag name.
   *
   * @param string $allowedHtml
   *   An allowed-tags string, e.g. `<p class="a b"> <a href>`.
   *
   * @return array<string, string>
   *   Token by tag name; a repeated tag name keeps its first token.
   */
  private function tagTokens(string $allowedHtml): array {
    preg_match_all('/<(\$?[a-z][a-z0-9-]*)\b[^>]*>/i', $allowedHtml, $matches, PREG_SET_ORDER);
    $tokens = [];
    foreach ($matches as $match) {
      $tokens[strtolower($match[1])] ??= $match[0];
    }
    return $tokens;
  }

  /**
   * Whether the new allowed tags allow nothing the stored ones do not.
   *
   * @param string $before
   *   The stored allowed tags.
   * @param string $after
   *   The allowed tags Remove would save.
   *
   * @return bool
   *   TRUE when `$after` is no wider than `$before`.
   */
  private function allowsNothingMore(string $before, string $after): bool {
    return HTMLRestrictions::fromString($after)->diff(HTMLRestrictions::fromString($before))->allowsNothing();
  }

  /**
   * Whether two allowed-tags strings allow exactly the same HTML.
   *
   * @param string $a
   *   One allowed-tags string.
   * @param string $b
   *   The other.
   *
   * @return bool
   *   TRUE when neither allows anything the other does not.
   */
  private function sameRestrictions(string $a, string $b): bool {
    $first = HTMLRestrictions::fromString($a);
    $second = HTMLRestrictions::fromString($b);
    return $first->diff($second)->allowsNothing() && $second->diff($first)->allowsNothing();
  }

  /**
   * Loads the stored editor and format, or NULL when refused.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return array{\Drupal\editor\EditorInterface, \Drupal\filter\FilterFormatInterface}|null
   *   The editor and its format.
   */
  private function loadPair(string $formatId): ?array {
    if ($this->pluginManager === NULL || !in_array($formatId, self::FORMATS, TRUE)) {
      return NULL;
    }
    $format = $this->entityTypeManager->getStorage('filter_format')->load($formatId);
    $editor = $this->entityTypeManager->getStorage('editor')->load($formatId);
    if (!$format instanceof FilterFormatInterface || !$editor instanceof EditorInterface || $editor->getEditor() !== 'ckeditor5') {
      return NULL;
    }
    return [$editor, $format];
  }

  /**
   * The message for a format the action does not apply to.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return \Stringable
   *   The message.
   */
  private function refusal(string $formatId): \Stringable {
    return $this->t('APEX styles and icons can only be added to Basic HTML or Full HTML when CKEditor 5 is its text editor; %format was left unchanged.', ['%format' => $formatId]);
  }

  /**
   * The editor's current style list.
   *
   * @param array<string, mixed> $settings
   *   The editor settings.
   *
   * @return list<array{label: string, element: string}>
   *   The styles.
   */
  private function styles(array $settings): array {
    return array_values($settings['plugins'][self::STYLE_PLUGIN]['styles'] ?? []);
  }

  /**
   * The APEX styles that Add would append.
   *
   * @param array<string, mixed> $settings
   *   The editor settings.
   *
   * @return list<array{label: string, element: string}>
   *   APEX styles whose label and element are both unused.
   */
  private function missing(array $settings): array {
    $styles = $this->styles($settings);
    $labels = array_column($styles, 'label');
    $elements = array_column($styles, 'element');
    $missing = [];
    foreach (ApexContentStyles::ckeditor5Styles() as $style) {
      if (!in_array($style['label'], $labels, TRUE) && !in_array($style['element'], $elements, TRUE)) {
        $missing[] = $style;
      }
    }
    return $missing;
  }

}
