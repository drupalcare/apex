<?php

declare(strict_types=1);

namespace Drupal\apex_table\EventSubscriber;

use Drupal\apex_table\ApexTableDefaults;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\apex_table\Service\Table\TableStyleBuilderInterface;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds table style settings to the theme settings form.
 *
 * Creates a top-level Table Styling accordion with three vertical tabs:
 *   - Global Table Style: applies to all table contexts.
 *   - System Table Style: optional override for system/admin tables.
 *   - Content Table Style: optional override for tables in text fields.
 *
 * @package Drupal\apex_table\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex_table\Service\Table\TableStyleBuilderInterface $styleBuilder
   *   Owns the "context value, else global" rule, so the value this form
   *   shows for an override is the value the site would render.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's own constants out of THEME.settings when nobody
   *   chose them. Shared with apex_tabs.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   The suite's shared color field.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly TableStyleBuilderInterface $styleBuilder,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {}

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $theme
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * Resolves an override field's displayed value through the style builder.
   *
   * Shows the value the site would render, so ticking an override and saving
   * copies the global value. An unset per-context override is stored as '',
   * not NULL, so a `??` chain would never fall through to global; the rule
   * lives in the style builder so form and table agree.
   *
   * @param string $themeName
   *   The theme machine name.
   * @param string $context
   *   Table context: 'system' or 'content'.
   * @param string $suffix
   *   Setting suffix, e.g. 'style_value' or 'bg_odd'.
   * @param string $default
   *   Value to show when neither the context nor global sets one.
   *
   * @return string
   *   The value to display in the field.
   */
  private function resolve(string $themeName, string $context, string $suffix, string $default = ''): string {
    return $this->styleBuilder->resolveSetting($themeName, $context, $suffix, $default);
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 55],
    ];
  }

  /**
   * Adds table settings to the theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    $this->buildTableSection($form, $themeName);
    $event->registerSection('table_styling', 'apex_table', 0);

    // Prepend submit handler to reset override fields before main save.
    array_unshift($form['#submit'], [$this, 'resetOverrideSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Resets override fields to schema defaults when checkbox is unchecked.
   *
   * Runs before the main theme settings submit handler. When an override
   * checkbox is unchecked, all associated fields are cleared so that:
   *   - No stale values persist in config.
   *   - No override library is loaded.
   *   - Re-enabling the override copies fresh values from global.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function resetOverrideSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    $defaults = ApexTableDefaults::submissionDefaults(
      (bool) ($form_state->getValue('table__responsive_on')
        ?? ApexTableDefaults::RESPONSIVE)
    );

    if (!$form_state->getValue('table__system_override_on')) {
      foreach (ApexTableDefaults::overrideFields('system', $defaults) as $field => $default) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($field)) {
          continue;
        }
        $form_state->setValue($field, $default);
      }
    }

    if (!$form_state->getValue('table__content_override_on')) {
      foreach (ApexTableDefaults::overrideFields('content', $defaults) as $field => $default) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($field)) {
          continue;
        }
        $form_state->setValue($field, $default);
      }
    }

    // Runs last, inside this handler, because dropping must see the
    // no-information values the reset above just wrote.
    $this->defaultDropper->drop($form_state, $defaults);
  }

  /**
   * Builds the Table Styling accordion section.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildTableSection(array &$form, string $themeName): void {
    $form['apex_settings']['table_styling'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle($this->t('Table Styling'), 'table_styling'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -75,
    ];

    $form['#attached']['library'][] = 'apex/admin-color-picker';

    $form['apex_settings']['table_styling']['table_tabs'] = [
      '#type' => 'vertical_tabs',
      // Each pane's '#parents' is its own key alone, so the rendered id is
      // 'edit-global-style' (FormBuilder.php:1117, :1043). An unmatched
      // '#default_tab' is ignored (core/misc/vertical-tabs.js:104,111-119);
      // TabPaneIdCollisionDriftTest guards it.
      '#default_tab' => 'edit-global-style',
    ];

    $this->addGlobalTab($form, $themeName);
    $this->addSystemTab($form, $themeName);
    $this->addContentTab($form, $themeName);
  }

  /**
   * Adds the Global Table Style tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addGlobalTab(array &$form, string $themeName): void {
    $form['apex_settings']['table_styling']['global_style'] = [
      '#type' => 'details',
      '#title' => $this->t('Global Table Style'),
      '#group' => 'table_tabs',
      '#weight' => -10,
    ];

    $container = &$form['apex_settings']['table_styling']['global_style'];

    $container['description'] = [
      '#type' => 'inline_template',
      '#template' => '<p>{{ intro }}</p>
<ul>
{% for context in contexts %}  <li><strong>{{ context.label }}</strong> &mdash; {{ context.text }}</li>
{% endfor %}</ul>
<p>{{ colors }}</p>',
      '#context' => [
        'intro' => $this->t('These settings apply to all tables on your site. APEX recognizes three table contexts:'),
        'contexts' => [
          [
            'label' => $this->t('Views tables'),
            'text' => $this->t('Tables generated by the Views module (listings, reports, data displays). Always use global settings.'),
          ],
          [
            'label' => $this->t('System tables'),
            'text' => $this->t('Tables rendered by core and contributed modules (admin pages, status reports, permission tables). Can optionally override global settings via the System Table Style tab.'),
          ],
          [
            'label' => $this->t('Content tables'),
            'text' => $this->t('Tables authored in text fields using CKEditor (articles, pages, documentation). Can optionally override global settings via the Content Table Style tab.'),
          ],
        ],
        'colors' => $this->t('Colors are controlled separately by the four color fields below. Table style and cell padding affect layout and spacing only, never colors.'),
      ],
      '#weight' => 0,
    ];

    // Style + padding — same row.
    $container['style_padding_row'] = [
      '#type' => 'container',
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
    ];
    $container['style_padding_row']['table__style_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Table style'),
      '#description' => $this->t(
        '%default: Clean rows with subtle bottom borders and alternating row backgrounds. %bordered: Full grid with borders on all cell sides. %minimal: No internal borders, only a header underline — ideal for simple data. %separated: Visually spaced rows with gaps between them for a modern, airy look.',
        [
          '%default' => 'Default',
          '%bordered' => 'Bordered',
          '%minimal' => 'Minimal',
          '%separated' => 'Separated',
        ]
      ),
      '#options' => $this->getStyleOptions(),
      '#default_value' => $this->setting('table__style_value', $themeName) ?? ApexTableDefaults::STYLE,
      '#attributes' => ['data-module' => 'apex_table'],
    ];
    $container['style_padding_row']['table__padding_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Cell padding'),
      '#description' => $this->t(
        '%compact: Tight spacing for dense data tables and dashboards. %default: Standard spacing suitable for most tables. %comfortable: Extra breathing room for content-heavy tables. %spacious: Generous padding for marketing pages and feature comparisons.',
        [
          '%compact' => 'Compact',
          '%default' => 'Default',
          '%comfortable' => 'Comfortable',
          '%spacious' => 'Spacious',
        ]
      ),
      '#options' => $this->getPaddingOptions(),
      '#default_value' => $this->setting('table__padding_value', $themeName) ?? ApexTableDefaults::PADDING,
      '#attributes' => ['data-module' => 'apex_table'],
    ];

    // Color fields — grid layout.
    $container['color_grid'] = [
      '#type' => 'container',
      '#weight' => 2,
      '#attributes' => [
        'class' => ['apex-admin-color-grid'],
      ],
    ];
    $container['color_grid']['table__bg_odd'] = $this->buildColorField(
      $this->t('Odd row background'),
      $this->setting('table__bg_odd', $themeName),
      'table__bg_odd',
      0,
    );
    $container['color_grid']['table__bg_even'] = $this->buildColorField(
      $this->t('Even row background'),
      $this->setting('table__bg_even', $themeName),
      'table__bg_even',
      1,
    );
    $container['color_grid']['table__bg_hover'] = $this->buildColorField(
      $this->t('Hover row background'),
      $this->setting('table__bg_hover', $themeName),
      'table__bg_hover',
      2,
    );
    $container['color_grid']['table__header_bg'] = $this->buildColorField(
      $this->t('Header background'),
      $this->setting('table__header_bg', $themeName),
      'table__header_bg',
      3,
    );

    // Responsive checkbox — last.
    $container['table__responsive_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('table__responsive_on'),
      '#title' => $this->t('Responsive horizontal scroll'),
      '#description' => $this->t('Wraps tables in a scrollable container so wide tables can be scrolled horizontally on small screens instead of breaking the page layout. Applies to Views tables, system tables and tables in text fields.'),
      '#default_value' => $this->setting('table__responsive_on', $themeName) ?? ApexTableDefaults::RESPONSIVE,
      '#weight' => 7,
      '#attributes' => ['data-module' => 'apex_table'],
    ];
  }

  /**
   * Adds the System Table Style tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addSystemTab(array &$form, string $themeName): void {
    $form['apex_settings']['table_styling']['system_style'] = [
      '#type' => 'details',
      '#title' => $this->t('System Table Style'),
      '#group' => 'table_tabs',
      '#weight' => -8,
    ];

    $container = &$form['apex_settings']['table_styling']['system_style'];

    $container['table__system_override_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('table__system_override_on'),
      '#title' => $this->t('Override global style for system tables'),
      '#description' => $this->t('When enabled, system tables use their own style, padding, and color settings instead of global. Values are copied from global on first enable. Unchecking and saving resets all overrides.'),
      '#default_value' => $this->setting('table__system_override_on', $themeName) ?? ApexTableDefaults::OVERRIDE,
      '#weight' => 0,
      '#attributes' => ['data-module' => 'apex_table'],
    ];

    $overrideSelector = ApexFormLocation::TABLE_SYSTEM->getCheckboxSelector('table__system_override_on');
    $states = ['visible' => [$overrideSelector => ['checked' => TRUE]]];

    // Style + padding — same row.
    $container['system_style_padding_row'] = [
      '#type' => 'container',
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
      '#states' => $states,
    ];
    $container['system_style_padding_row']['table__system_style_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Table style'),
      '#description' => $this->t('Same four styles as the global Table style, used for system tables only.'),
      '#options' => $this->getStyleOptions(),
      '#default_value' => $this->resolve($themeName, TableStyleBuilderInterface::CONTEXT_SYSTEM, 'style_value', ApexTableDefaults::STYLE),
      '#attributes' => ['data-module' => 'apex_table'],
    ];
    $container['system_style_padding_row']['table__system_padding_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Cell padding'),
      '#description' => $this->t('Same four sizes as the global Cell padding, used for system tables only.'),
      '#options' => $this->getPaddingOptions(),
      '#default_value' => $this->resolve($themeName, TableStyleBuilderInterface::CONTEXT_SYSTEM, 'padding_value', ApexTableDefaults::PADDING),
      '#attributes' => ['data-module' => 'apex_table'],
    ];

    // Color fields — grid layout.
    $container['system_color_grid'] = [
      '#type' => 'container',
      '#weight' => 2,
      '#attributes' => [
        'class' => ['apex-admin-color-grid'],
      ],
      '#states' => $states,
    ];
    $system = TableStyleBuilderInterface::CONTEXT_SYSTEM;
    $container['system_color_grid']['table__system_bg_odd'] = $this->buildColorField(
      $this->t('Odd row background'),
      $this->resolve($themeName, $system, 'bg_odd'),
      'table__system_bg_odd',
      0,
    );
    $container['system_color_grid']['table__system_bg_even'] = $this->buildColorField(
      $this->t('Even row background'),
      $this->resolve($themeName, $system, 'bg_even'),
      'table__system_bg_even',
      1,
    );
    $container['system_color_grid']['table__system_bg_hover'] = $this->buildColorField(
      $this->t('Hover row background'),
      $this->resolve($themeName, $system, 'bg_hover'),
      'table__system_bg_hover',
      2,
    );
    $container['system_color_grid']['table__system_header_bg'] = $this->buildColorField(
      $this->t('Header background'),
      $this->resolve($themeName, $system, 'header_bg'),
      'table__system_header_bg',
      3,
    );

    // Responsive checkbox — last.
    $container['table__system_responsive_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('table__system_responsive_on'),
      '#title' => $this->t('Responsive horizontal scroll'),
      '#description' => $this->t('Wraps system tables in a scrollable container for small screens.'),
      // Through the style builder so form and rendered table agree.
      '#default_value' => $this->styleBuilder->isResponsive(
        $themeName,
        TableStyleBuilderInterface::CONTEXT_SYSTEM,
      ),
      '#weight' => 7,
      '#attributes' => ['data-module' => 'apex_table'],
      '#states' => $states,
    ];
  }

  /**
   * Adds the Content Table Style tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addContentTab(array &$form, string $themeName): void {
    $form['apex_settings']['table_styling']['content_style'] = [
      '#type' => 'details',
      '#title' => $this->t('Content Table Style'),
      '#group' => 'table_tabs',
      '#weight' => -6,
    ];

    $container = &$form['apex_settings']['table_styling']['content_style'];

    $container['table__content_override_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('table__content_override_on'),
      '#title' => $this->t('Override global style for content tables'),
      '#description' => $this->t('When enabled, tables inside text fields (CKEditor content) use their own style, padding, and color settings instead of global. Values are copied from global on first enable. Unchecking and saving resets all overrides.'),
      '#default_value' => $this->setting('table__content_override_on', $themeName) ?? ApexTableDefaults::OVERRIDE,
      '#weight' => 0,
      '#attributes' => ['data-module' => 'apex_table'],
    ];

    $overrideSelector = ApexFormLocation::TABLE_CONTENT->getCheckboxSelector('table__content_override_on');
    $states = ['visible' => [$overrideSelector => ['checked' => TRUE]]];

    // Style + padding — same row.
    $container['content_style_padding_row'] = [
      '#type' => 'container',
      '#weight' => 1,
      '#attributes' => [
        'class' => ['apex-admin-fields-row', 'apex-admin-fields-row--equal'],
      ],
      '#states' => $states,
    ];
    $container['content_style_padding_row']['table__content_style_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Table style'),
      '#description' => $this->t('Same four styles as the global Table style, used for tables in text fields only.'),
      '#options' => $this->getStyleOptions(),
      '#default_value' => $this->resolve($themeName, TableStyleBuilderInterface::CONTEXT_CONTENT, 'style_value', ApexTableDefaults::STYLE),
      '#attributes' => ['data-module' => 'apex_table'],
    ];
    $container['content_style_padding_row']['table__content_padding_value'] = [
      '#type' => 'select',
      '#title' => $this->t('Cell padding'),
      '#description' => $this->t('Same four sizes as the global Cell padding, used for tables in text fields only.'),
      '#options' => $this->getPaddingOptions(),
      '#default_value' => $this->resolve($themeName, TableStyleBuilderInterface::CONTEXT_CONTENT, 'padding_value', ApexTableDefaults::PADDING),
      '#attributes' => ['data-module' => 'apex_table'],
    ];

    // Color fields — grid layout.
    $container['content_color_grid'] = [
      '#type' => 'container',
      '#weight' => 2,
      '#attributes' => [
        'class' => ['apex-admin-color-grid'],
      ],
      '#states' => $states,
    ];
    $content = TableStyleBuilderInterface::CONTEXT_CONTENT;
    $container['content_color_grid']['table__content_bg_odd'] = $this->buildColorField(
      $this->t('Odd row background'),
      $this->resolve($themeName, $content, 'bg_odd'),
      'table__content_bg_odd',
      0,
    );
    $container['content_color_grid']['table__content_bg_even'] = $this->buildColorField(
      $this->t('Even row background'),
      $this->resolve($themeName, $content, 'bg_even'),
      'table__content_bg_even',
      1,
    );
    $container['content_color_grid']['table__content_bg_hover'] = $this->buildColorField(
      $this->t('Hover row background'),
      $this->resolve($themeName, $content, 'bg_hover'),
      'table__content_bg_hover',
      2,
    );
  }

  /**
   * Builds one of this module's eleven color fields.
   *
   * A thin adapter onto `apex.form.color_field_builder`, which owns the
   * textfield, pattern, picker class and wrapper, the server-side guard, and
   * `#maxlength` derived from this module's schema (`Length: 7` beside each
   * hex `Regex`), so a form stricter than its schema cannot lock out saves.
   *
   * The `data-module` stamp, pattern and picker class are pinned by
   * `TableSettingsFormTest::testEveryFieldIsStampedWithTheOwningModule()` and
   * ::testTheColorFieldsCarryTheHexPatternAndPickerClass().
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $title
   *   The field title.
   * @param string|null $defaultValue
   *   The resolved current value, or NULL. Empty means "inherit the region
   *   color" (`ApexTableDefaults::COLOR` is `''`).
   * @param string $schemaKey
   *   The setting key, from which the bound is derived.
   * @param int $weight
   *   The field weight.
   * @param array<string, mixed> $states
   *   Optional #states array for conditional visibility.
   *
   * @return array<string, mixed>
   *   A Form API textfield element with color picker attributes.
   */
  private function buildColorField(
    TranslatableMarkup|string $title,
    ?string $defaultValue,
    string $schemaKey,
    int $weight,
    array $states = [],
  ): array {
    $properties = ['#weight' => $weight];
    if ($states !== []) {
      $properties['#states'] = $states;
    }

    return $this->colorFieldBuilder->build(
      $title,
      $defaultValue ?? ApexTableDefaults::COLOR,
      'apex_apex_table.theme_settings',
      $schemaKey,
      $properties,
      ['data-module' => 'apex_table'],
    );
  }

  /**
   * Returns table style select options.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The style options.
   */
  private function getStyleOptions(): array {
    return [
      'default' => $this->t('Default'),
      'bordered' => $this->t('Bordered'),
      'minimal' => $this->t('Minimal'),
      'separated' => $this->t('Separated rows'),
    ];
  }

  /**
   * Returns cell padding select options.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The padding options.
   */
  private function getPaddingOptions(): array {
    return [
      'compact' => $this->t('Compact'),
      'default' => $this->t('Default'),
      'comfortable' => $this->t('Comfortable'),
      'spacious' => $this->t('Spacious'),
    ];
  }

}
