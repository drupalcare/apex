<?php

declare(strict_types=1);

namespace Drupal\apex_search\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex_search\ApexSearchDefaults;
use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Builds the Search Presentation accordion on the theme settings form.
 *
 * Builds the form for the six search settings;
 * ApexSearchHooks::preprocessHtml() reads them. `ThemeSettingsBuilder` creates
 * only the shared sections, so this module-specific accordion is created here
 * in full.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   Reads the stored values so the form shows what the site actually uses.
   * @param \Drupal\apex_search\Service\Search\SearchEngineDetectorInterface $engine
   *   Used to explain, in the form, why the controls may do nothing yet.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SearchEngineDetectorInterface $engine,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 0],
    ];
  }

  /**
   * Adds the Search Presentation accordion.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $theme = $event->getThemeName();

    $form['apex_settings']['search_results'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle(
        $this->t('Search Presentation'),
        'search_results',
      ),
      // No description when the engine is absent: isActive() can be FALSE for
      // two reasons, and engineMissingMessage() already tells them apart.
      '#description' => $this->engine->isActive()
        ? $this->t('Style the Search API search page: facets, highlighted matches, the empty state and the result summary.')
        : NULL,
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -70,
    ];
    $event->registerSection('search_results', 'apex_search', 0);

    $section = &$form['apex_settings']['search_results'];

    // With no engine there is no results page, so the six controls would be
    // wired to nothing: say so instead of offering the tabs. The two causes
    // (absent module, unenabled index) need different actions. Plain markup,
    // never an `item`: core's Item element takes input (Item.php `#input`
    // TRUE), so ThemeSettingsForm saved its value into apex_theme.settings.
    if (!$this->engine->isActive()) {
      $section['unavailable'] = [
        '#markup' => $this->engineMissingMessage(),
      ];

      $event->setForm($form);

      return;
    }

    // Vertical tabs inside the accordion, as in every other APEX section.
    // `#default_tab` names an explicit `#id`: core uses `#id` verbatim
    // (FormBuilder.php:1042) but otherwise derives it through
    // HTML::getUniqueId(), in an order that depends on enabled sub-modules,
    // and a pointer to a derived id silently falls back to pane 0.
    $section['search_tabs'] = [
      '#type' => 'vertical_tabs',
      '#default_tab' => 'apex-search-tab-results',
    ];

    // Results, then Empty state, then the optional Facets companion.
    $section['results'] = [
      '#type' => 'details',
      '#title' => $this->t('Results'),
      '#group' => 'search_tabs',
      '#id' => 'apex-search-tab-results',
      '#weight' => -10,
    ];
    $section['empty_state'] = [
      '#type' => 'details',
      '#title' => $this->t('Empty state'),
      '#group' => 'search_tabs',
      '#weight' => -8,
    ];
    $section['facets'] = [
      '#type' => 'details',
      '#title' => $this->t('Facets'),
      '#group' => 'search_tabs',
      '#weight' => -6,
    ];

    // --- 1. Results: the summary line and the highlight mark ---
    $section['results']['search__summary_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the result summary line'),
      '#description' => $this->t('The "Showing 1-10 of 29 results" line above the results.'),
      '#default_value' => $this->bool('search__summary_on', $theme, ApexSearchDefaults::SUMMARY_ON),
    ];
    $section['results']['search__highlight_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Highlight matched terms in results'),
      '#description' => $this->t('Tints the words a visitor searched for where the result excerpt shows them.'),
      '#default_value' => $this->bool('search__highlight_on', $theme, ApexSearchDefaults::HIGHLIGHT_ON),
    ];

    // --- 2. Empty state: what a search that finds nothing offers ---
    $section['empty_state']['search__empty_suggestions'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Offer suggestions when a search finds nothing'),
      '#description' => $this->t('Adds the "check the spelling / try fewer words" list under the no-results message.'),
      '#default_value' => $this->bool('search__empty_suggestions', $theme, ApexSearchDefaults::EMPTY_SUGGESTIONS),
    ];

    // --- 3. Facets: the optional Facets companion ---
    $section['facets']['search__facets_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Style search facets'),
      '#description' => $this->t('Applies APEX styling to the Facets module, when it is installed. Unticked, facet links lose APEX padding, borders and rounding; the layout and count settings below still apply.'),
      '#default_value' => $this->bool('search__facets_on', $theme, ApexSearchDefaults::FACETS_ON),
    ];
    $section['facets']['search__facet_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Facet style'),
      '#options' => [
        'chips' => $this->t('Chips'),
        'list' => $this->t('List'),
        'dropdown' => $this->t('Scrolling list'),
      ],
      '#default_value' => $this->string('search__facet_style', $theme, ApexSearchDefaults::FACET_STYLE),
      '#states' => [
        'visible' => [
          ':input[name="search__facets_on"]' => ['checked' => TRUE],
        ],
      ],
    ];
    $section['facets']['search__facet_counts'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show facet result counts'),
      '#description' => $this->t('The "(12)" after each facet link.'),
      '#default_value' => $this->bool('search__facet_counts', $theme, ApexSearchDefaults::FACET_COUNTS),
      '#states' => [
        'visible' => [
          ':input[name="search__facets_on"]' => ['checked' => TRUE],
        ],
      ],
    ];

    // Restore the defaults behind the facets toggle when it is switched off.
    // Unshifted so it runs before core's theme-settings save writes the
    // values. `#submit` may be absent, and array_unshift() fatals on NULL.
    if (!isset($form['#submit']) || !is_array($form['#submit'])) {
      $form['#submit'] = [];
    }

    array_unshift(
      $form['#submit'],
      [static::class, 'resetGatedSettingsSubmit'],
    );

    $event->setForm($form);
  }

  /**
   * Why the search settings are unavailable, and what to do about it.
   *
   * Each branch names the specific next action.
   *
   * @return string
   *   Markup for a display-only '#markup' element.
   */
  private function engineMissingMessage(): string {
    // No markup inside t(): a translator cannot reorder it.
    $text = $this->engine->isEngineInstalled()
      ? $this->t('These settings style a Search API results page, and no Search API index is enabled yet. Add an index under Configuration > Search and metadata > Search API and enable it, and this section will offer its controls.')
      : $this->t('These settings style a Search API results page, and the Search API module is not installed. Install and enable Search API with a backend such as Database Search, add an index, and this section will offer its controls.');

    return '<div class="apex-admin-notice">' . $text . '</div>';
  }

  /**
   * Reads a stored boolean, falling back to this module's own default.
   *
   * @param string $key
   *   The setting key.
   * @param string $theme
   *   The theme machine name.
   * @param bool $default
   *   The ApexSearchDefaults constant.
   *
   * @return bool
   *   The effective value.
   */
  private function bool(string $key, string $theme, bool $default): bool {
    $value = $this->themeSettingsProvider->getSetting($key, $theme);

    return $value === NULL ? $default : (bool) $value;
  }

  /**
   * Reads a stored string, falling back to this module's own default.
   *
   * @param string $key
   *   The setting key.
   * @param string $theme
   *   The theme machine name.
   * @param string $default
   *   The ApexSearchDefaults constant.
   *
   * @return string
   *   The effective value.
   */
  private function string(string $key, string $theme, string $default): string {
    $value = $this->themeSettingsProvider->getSetting($key, $theme);

    return ($value === NULL || $value === '') ? $default : (string) $value;
  }

  /**
   * Restores the defaults behind the facets toggle when it is switched off.
   *
   * Core writes every posted value into THEME.settings and `#states` only
   * hides a field, so a hidden input still posts; skipping the write would
   * not leave the values alone. A toggle absent from the submitted values is
   * skipped, which keeps this safe when another module's section is saved.
   *
   * Static because '#submit' callbacks are serialized in the form array.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state whose values core is about to save.
   */
  public static function resetGatedSettingsSubmit(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    foreach (ApexSearchDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate on a keyed traversal; the keys come from a constant map.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

}
