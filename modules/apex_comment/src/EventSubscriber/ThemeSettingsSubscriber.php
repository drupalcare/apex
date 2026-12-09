<?php

declare(strict_types=1);

namespace Drupal\apex_comment\EventSubscriber;

use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_comment theme settings form integration.
 *
 * Adds comment display settings to the APEX theme settings form.
 * Uses ApexFormLocation for type-safe form path access.
 * Priority 30 ensures comment settings are added after region settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, used to tell the site builder when the "new" badge
   *   cannot work — see ApexCommentDefaults::NEW_INDICATOR_MODULE.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 30],
    ];
  }

  /**
   * Adds comment display settings to theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    $themeName = $event->getThemeName();
    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    $form = $event->getForm();
    $location = ApexFormLocation::COMMENTS;

    if (!isset($form['apex_settings']['comments'])) {
      return;
    }

    $element = &$location->getElement($form);
    if ($element === NULL) {
      $event->setForm($form);
      return;
    }

    // Vertical tabs container.
    $element['comments_tabs'] = [
      '#type' => 'vertical_tabs',
      // Without '#tree' each pane's '#parents' is its own key, so the rendered
      // id is 'edit-layout' (FormBuilder.php:1117, :1043). An unmatched
      // '#default_tab' is ignored and the first pane opens
      // (core/misc/vertical-tabs.js:104, 111-119); TabPaneIdCollisionDriftTest
      // guards it.
      '#default_tab' => 'edit-layout',
    ];

    // Layout & Order → Element Visibility → Formatting.
    $element['layout'] = [
      '#type' => 'details',
      '#title' => $this->t('Layout & Order'),
      '#group' => 'comments_tabs',
      '#weight' => -10,
    ];
    $element['visibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Element Visibility'),
      '#group' => 'comments_tabs',
      '#weight' => -8,
    ];
    $element['formatting'] = [
      '#type' => 'details',
      '#title' => $this->t('Formatting'),
      '#group' => 'comments_tabs',
      '#weight' => -6,
    ];

    $locLayout = ApexFormLocation::COMMENTS_LAYOUT;
    $locVisibility = ApexFormLocation::COMMENTS_VISIBILITY;
    $locFormatting = ApexFormLocation::COMMENTS_FORMATTING;

    $provider = $this->themeSettingsProvider;
    $authorFirst = $provider
      ->getSetting('comment__author_first_on', $themeName)
      ?? ApexCommentDefaults::AUTHOR_FIRST_ON;
    $formPosition = $provider
      ->getSetting('comment__form_position', $themeName)
      ?? ApexCommentDefaults::FORM_POSITION;
    $showAuthor = $provider
      ->getSetting('comment__show_author_on', $themeName)
      ?? ApexCommentDefaults::SHOW_AUTHOR_ON;
    $showDate = $provider
      ->getSetting('comment__show_date_on', $themeName)
      ?? ApexCommentDefaults::SHOW_DATE_ON;
    $showPicture = $provider
      ->getSetting('comment__show_picture_on', $themeName)
      ?? ApexCommentDefaults::SHOW_PICTURE_ON;
    $showPermalink = $provider
      ->getSetting('comment__show_permalink_on', $themeName)
      ?? ApexCommentDefaults::SHOW_PERMALINK_ON;
    $showNewIndicator = $provider
      ->getSetting('comment__show_new_indicator_on', $themeName)
      ?? ApexCommentDefaults::SHOW_NEW_INDICATOR_ON;
    $dateFormat = $provider
      ->getSetting('comment__date_format', $themeName)
      ?? ApexCommentDefaults::DATE_FORMAT;
    $titleTag = $provider
      ->getSetting('comment__title_tag', $themeName)
      ?? ApexCommentDefaults::TITLE_TAG;

    // --- 1. Layout & Order ---
    $locLayout->addField($form, 'comment__author_first_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Put author information before subject/heading'),
      '#description' => $this->t('Not recommended. Screen reader users navigate using headings, so placing the subject first improves accessibility.'),
      '#default_value' => $authorFirst,
      '#weight' => 0,
    ]);
    $locLayout->addField($form, 'comment__form_position', [
      '#type' => 'radios',
      '#title' => $this->t('Comment form position'),
      '#description' => $this->t("Choose whether the 'Add new comment' form appears before or after the list of existing comments. Displaying the form after comments is useful when you want visitors to read existing discussion before adding their own comment."),
      '#default_value' => $formPosition,
      '#options' => [
        'before' => $this->t('Before comments (default)'),
        'after' => $this->t('After comments'),
      ],
      '#weight' => 1,
    ]);

    // --- 2. Element Visibility ---
    $locVisibility->addField($form, 'comment__show_author_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Show author name'),
      '#default_value' => $showAuthor,
      '#weight' => 0,
    ]);
    $locVisibility->addField($form, 'comment__show_date_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('comment__show_date_on'),
      '#title' => $this->t('Show comment date'),
      '#default_value' => $showDate,
      '#weight' => 1,
    ]);
    $locVisibility->addField($form, 'comment__show_picture_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Show user picture'),
      '#default_value' => $showPicture,
      '#weight' => 2,
    ]);
    $locVisibility->addField($form, 'comment__show_permalink_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Show permalink'),
      '#default_value' => $showPermalink,
      '#weight' => 3,
    ]);
    // The badge needs core's history module (the only code that reveals it
    // and records a "last visit"); say so on the control.
    $historyModule = ApexCommentDefaults::NEW_INDICATOR_MODULE;
    $historyOn = $this->moduleHandler->moduleExists($historyModule);
    $locVisibility->addField($form, 'comment__show_new_indicator_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Show new comment indicator'),
      '#description' => $historyOn
        ? $this->t("Displays a 'New' badge on comments posted since the reader's last visit. Anonymous visitors never see it — there is no last visit to compare against.")
        : $this->t("Unavailable: this badge needs the core History module, which is not installed. History is what records each reader's last visit, so without it no comment can be known to be new."),
      '#default_value' => $showNewIndicator,
      '#disabled' => !$historyOn,
      '#weight' => 4,
    ]);

    // --- 3. Formatting ---
    // Date format + heading level — same row.
    $fmtElement = &$locFormatting->getElement($form);
    $dateFormatOptions = $this->getDateFormatOptions();

    $fmtElement['format_row'] = [
      '#type' => 'container',
      '#weight' => 0,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $fmtElement['format_row']['comment__date_format'] = [
      '#type' => 'select',
      '#title' => $this->t('Comment date format'),
      '#description' => $this->t('Select the format for displaying comment dates. You can create custom date formats at @link.', [
        '@link' => Link::fromTextAndUrl(
          $this->t('Date and time formats'),
          Url::fromUri('internal:/admin/config/regional/date-time')
        )->toString(),
      ]),
      '#options' => $dateFormatOptions,
      '#default_value' => $dateFormat,
      '#states' => [
        'visible' => [
          $locVisibility->getCheckboxSelector('comment__show_date_on') => ['checked' => TRUE],
        ],
      ],
    ];
    $fmtElement['format_row']['comment__title_tag'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading level'),
      '#description' => $this->t('The HTML heading tag for comment subjects. Choose based on your page structure for proper document outline and accessibility.'),
      '#options' => [
        'h2' => $this->t('H2 - Second level'),
        'h3' => $this->t('H3 - Third level (default)'),
        'h4' => $this->t('H4 - Fourth level'),
        'h5' => $this->t('H5 - Fifth level'),
        'h6' => $this->t('H6 - Sixth level'),
      ],
      '#default_value' => $titleTag,
    ];

    // Both unshifted so they run before core's theme-settings save writes
    // the form values into THEME.settings. The drop is unshifted first so it
    // runs second, and drops the default the reset just wrote (the
    // apex_table order).
    array_unshift($form['#submit'], [$this, 'dropDefaultsSubmit']);
    array_unshift($form['#submit'], [static::class, 'resetGatedSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Keeps this module's schema defaults out of THEME.settings.
   *
   * Core saves every rendered value and each field renders `stored ??
   * default`, so without this an untouched save stores the defaults. Runs
   * after resetGatedSettingsSubmit() and before core's save. The map is the
   * merged schema's defaults for this module's prefix, so it adds no copy of
   * any default; this module has no submission-dependent default to add.
   *
   * Not static like the reset, because it needs two services: the subscriber
   * enters the form array, as apex_a11y's and apex_table's handlers already
   * do. The theme settings form carries no `#ajax` today.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_comment');
    // Fail closed: without a prefix there is no map, and an empty prefix
    // would match every key.
    if ($prefix === NULL || $prefix === '') {
      return;
    }

    $this->defaultDropper->drop(
      $form_state,
      $this->schemaDefaults->getDefaultsForPrefix($prefix),
    );
  }

  /**
   * Restores the default behind every comment toggle that is switched off.
   *
   * Core writes every posted value into THEME.settings and `#states` only
   * hides a field, so a hidden select still posts; without this handler the
   * chosen format would persist behind an off switch and reappear on
   * re-check. The gated values are recoverable theme configuration, so this
   * resets rather than locks.
   *
   * A toggle absent from the submitted values is skipped: the fieldsets are
   * added only where their form location exists.
   *
   * Static because it needs no service; dropDefaultsSubmit() is the handler
   * that does.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetGatedSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (ApexCommentDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate required by the sniff on every keyed traversal; the
        // keys come from a constant map, so it cannot fire.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

  /**
   * Gets available date format options.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   *   Date format machine name => human label, for a select's #options.
   */
  private function getDateFormatOptions(): array {
    $dateFormatOptions = [];

    try {
      $dateFormats = $this->entityTypeManager->getStorage('date_format')->loadMultiple();
      foreach ($dateFormats as $format) {
        $dateFormatOptions[$format->id()] = $format->label();
      }
    }
    catch (\Exception $e) {
      // The same fallback set as the config-schema Choice callback, so a
      // format offered here is never rejected by validation.
      $dateFormatOptions = [];
      foreach (ApexCommentDefaults::DATE_FORMAT_FALLBACKS as $id) {
        $dateFormatOptions[$id] = ucfirst($id);
      }
    }

    $relative = CommentPreprocessorInterface::DATE_FORMAT_RELATIVE;
    $dateFormatOptions[$relative] = $this->t('Relative (e.g., "2 hours ago")');

    return $dateFormatOptions;
  }

}
