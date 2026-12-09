<?php

declare(strict_types=1);

namespace Drupal\apex_width\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_width theme settings form integration.
 *
 * Adds width and spacing settings to Global Settings > Layout & Dimensions.
 * Also adds fullwidth and padding-off settings to region configuration tabs.
 * Uses ApexFormLocation for type-safe form path access.
 * Priority 75 ensures width settings are added early in the form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * The form location for width settings.
   */
  private const LOCATION = ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS;

  /**
   * The three spacing dimensions behind an "Auto" toggle, with their defaults.
   *
   * Each base name owns `{name}_auto_on`, `{name}_value` and `{name}_unit`;
   * every unit defaults to ApexWidthDefaults::SPACING_UNIT.
   *
   * @var array<string, float>
   */
  private const SPACING_DEFAULTS = [
    'width__region_padding_block' => ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE,
    'width__region_padding_inline' => ApexWidthDefaults::REGION_PADDING_INLINE_VALUE,
    'width__container_gap' => ApexWidthDefaults::CONTAINER_GAP_VALUE,
  ];

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $widthCalculator
   *   The width calculator, sole owner of the per-node width store.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
    private readonly WidthCalculatorInterface $widthCalculator,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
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
  private function themeSetting(string $key, string $theme): mixed {
    return $this->themeSettingsProvider->getSetting($key, $theme);
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 75],
    ];
  }

  /**
   * Adds width and spacing settings to theme settings form.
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

    // Unshifted first and unconditionally, so it runs last of this module's
    // handlers and just before core's save: the region checkboxes below
    // render outside the global location, so they need the drop too.
    array_unshift($form['#submit'], [$this, 'dropDefaultsSubmit']);

    // Global width settings (admin assets come from apex_theme_settings).
    if ($event->locationExists(self::LOCATION)) {
      $fields = $this->buildWidthFields($themeName);
      self::LOCATION->addField($form, 'width__site_fieldset', $fields['width__site_fieldset']);
      self::LOCATION->addField($form, 'width__spacing_fieldset', $fields['width__spacing_fieldset']);
      self::LOCATION->addField($form, 'width__per_type_on', $fields['width__per_type_on']);
      self::LOCATION->addField($form, 'width__bundle_widths', $fields['width__bundle_widths']);
      self::LOCATION->addField($form, 'width__per_node_on', $fields['width__per_node_on']);

      // Resets the spacing values hidden behind a checked Auto toggle.
      // Deliberately reset -> drop -> core (the apex_a11y / apex_table
      // order): it is unshifted after the drop so it runs BEFORE it, and the
      // drop then clears the defaults it wrote. Run after the drop, it would
      // store those defaults.
      array_unshift($form['#submit'], [static::class, 'resetAutoSpacingSubmit']);

      // Persists per-type widths into apex_type_width entities and strips
      // the flat keys; unshifted so it runs before core saves the settings.
      // Order: type widths, spacing reset, drop, core.
      array_unshift($form['#submit'], 'apex_width_type_widths_submit');
    }

    // Add fullwidth/padding-off settings to single regions.
    $this->addSingleRegionWidthSettings($form, $themeName);

    // Add container-level (parent wrapper) fullwidth and padding-off
    // for grouped containers.
    $this->addContainerLevelWidthSettings($form, $themeName);

    // Add padding-off per child region in grouped containers
    // (no fullwidth per child).
    $this->addGroupedRegionWidthSettings($form, $themeName);

    $event->setForm($form);
  }

  /**
   * Keeps this module's schema defaults out of THEME.settings.
   *
   * Core saves every rendered value and each field renders `stored ??
   * default`, so without this an untouched save stores the defaults. Runs
   * after apex_width_type_widths_submit() and resetAutoSpacingSubmit(), and
   * before core's save. The map is the merged schema's defaults for this
   * module's prefix, so it adds no copy of any default.
   *
   * No submission-dependent override is needed for the px/rem pairs: each
   * half of a pair falls back to its own default in every reader, so a pair
   * with one half dropped still renders what was stored. The per-type keys
   * are not in the map's reach: apex_width_type_widths_submit() strips them.
   *
   * Not static, because it needs two services: the subscriber enters the
   * form array, as apex_a11y's handler already does.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_width');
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
   * Restores the spacing value and unit behind every checked Auto toggle.
   *
   * CLAUDE.md rule 27a. `#states` hides the dimension field while Auto is
   * checked, but a hidden field still posts, so without this an old custom
   * value is stored and comes back when Auto is unticked. Writing the
   * defaults lets dropDefaultsSubmit(), which runs next, clear them.
   *
   * A toggle absent from the submitted values is skipped, so a form without
   * the spacing fieldset is not rewritten.
   *
   * Static because it needs no service.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetAutoSpacingSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (self::SPACING_DEFAULTS as $name => $default) {
      // Scalar gate; the keys come from a constant map, but the sniff
      // requires it on every keyed traversal.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($name)) {
        continue;
      }
      $autoKey = $name . '_auto_on';
      if (!$form_state->hasValue($autoKey) || !$form_state->getValue($autoKey)) {
        continue;
      }

      $form_state->setValue($name . '_value', $default);
      $form_state->setValue($name . '_unit', ApexWidthDefaults::SPACING_UNIT);
    }
  }

  /**
   * Adds fullwidth and padding-off settings to single-region tabs.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addSingleRegionWidthSettings(array &$form, string $themeName): void {
    foreach (ApexWidthDefaults::SINGLE_REGIONS as $region) {
      // Path: apex_settings.{region}.region_configuration.
      if (!isset($form['apex_settings'][$region]['region_configuration'])) {
        continue;
      }

      // Remove placeholder info message.
      unset($form['apex_settings'][$region]['region_configuration']['width_info']);

      $tab = &$form['apex_settings'][$region]['region_configuration'];
      $label = ucwords(str_replace('_', ' ', $region));

      // Add fullwidth checkbox (weight 990 to be near the end).
      $tab["width__{$region}_fullwidth_on"] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable full width for this region'),
        '#description' => $this->t(
          "When enabled, the @region region will span the full viewport width instead of being constrained to the site's max-width.",
          ['@region' => $label]
        ),
        '#default_value' => $this->themeSetting("width__{$region}_fullwidth_on", $themeName) ?? 0,
        '#weight' => 990,
        '#attributes' => ['data-module' => 'apex_width'],
      ];

      // Padding-off checkboxes, one per axis (weights 991-992 to be last).
      $tab += $this->paddingOffFields($region, $themeName, [
        'inline' => $this->t('Removes the left and right padding of the @region region.', ['@region' => $label]),
        'block' => $this->t('Removes the top and bottom padding of the @region region.', ['@region' => $label]),
      ]);
    }
  }

  /**
   * Adds container-level fullwidth and padding-off to grouped containers.
   *
   * These apply to apex-*__inner (e.g. apex-top__inner).
   * Hero/single regions keep their own fullwidth and padding-off
   * on the region inner.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addContainerLevelWidthSettings(array &$form, string $themeName): void {
    $containers = [
      [ApexFormLocation::TOP_CONTAINER_LAYOUT, 'top_container', 'Top'],
      [ApexFormLocation::MAIN_CONTAINER_LAYOUT, 'main_container', 'Main'],
      [ApexFormLocation::BOTTOM_CONTAINER_LAYOUT, 'bottom_container', 'Bottom'],
      [ApexFormLocation::FOOTER_CONTAINER_LAYOUT, 'footer_container', 'Footer'],
    ];

    foreach ($containers as [$location, $key, $label]) {
      if (!$location->exists($form)) {
        continue;
      }

      $location->addField($form, "width__{$key}_fullwidth_on", [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable full width for this container'),
        '#description' => $this->t('When enabled, the @container container wrapper will span the full viewport width (like the hero region).', ['@container' => $label]),
        '#default_value' => $this->themeSetting("width__{$key}_fullwidth_on", $themeName) ?? 0,
        '#weight' => 990,
        '#attributes' => ['data-module' => 'apex_width'],
      ]);

      $paddingFields = $this->paddingOffFields($key, $themeName, [
        'inline' => $this->t('Removes the left and right padding of the container inner wrapper (apex-*__inner). Use the per-region checkboxes for individual slot inners.'),
        'block' => $this->t('Removes the top and bottom padding of the container inner wrapper (apex-*__inner). Use the per-region checkboxes for individual slot inners.'),
      ]);
      foreach (ApexWidthDefaults::PADDING_AXES as $axis) {
        $name = "width__{$key}_padding_{$axis}_off_on";
        $location->addField($form, $name, $paddingFields[$name]);
      }

      $location->addField($form, "width__{$key}_gap_off_on", [
        '#type' => 'checkbox',
        '#title' => $this->t('Disable gap for container'),
        '#description' => $this->t('When enabled, the gap between regions inside the @container container is removed.', ['@container' => $label]),
        '#default_value' => $this->themeSetting("width__{$key}_gap_off_on", $themeName) ?? 0,
        '#weight' => 993,
        '#attributes' => ['data-module' => 'apex_width'],
      ]);
    }
  }

  /**
   * Adds padding-off only to grouped region (child) tabs.
   *
   * Full width is container-level only; each child only has "Disable padding".
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addGroupedRegionWidthSettings(array &$form, string $themeName): void {
    foreach (ApexWidthDefaults::GROUPED_REGIONS as $container => $regions) {
      foreach ($regions as $region) {
        // Path: apex_settings.{container}.region_{region}.
        if (!isset($form['apex_settings'][$container]['region_' . $region])) {
          continue;
        }

        // Remove placeholder info message.
        unset($form['apex_settings'][$container]['region_' . $region]['width_info']);

        $tab = &$form['apex_settings'][$container]['region_' . $region];
        $label = ucwords(str_replace('_', ' ', $region));

        // Padding-off checkboxes only (full width is on the container,
        // not per child).
        $tab += $this->paddingOffFields($region, $themeName, [
          'inline' => $this->t('Removes the left and right padding of the @region slot inner.', ['@region' => $label]),
          'block' => $this->t('Removes the top and bottom padding of the @region slot inner.', ['@region' => $label]),
        ]);
      }
    }
  }

  /**
   * Builds the two padding-off checkboxes of one region or container.
   *
   * Inline (left and right) and block (top and bottom) are separate choices,
   * so a band can lose its side padding and keep its vertical rhythm.
   *
   * @param string $key
   *   The region or container key, e.g. `header` or `top_container`.
   * @param string $themeName
   *   The theme machine name.
   * @param array{inline: \Drupal\Core\StringTranslation\TranslatableMarkup, block: \Drupal\Core\StringTranslation\TranslatableMarkup} $descriptions
   *   The description of each checkbox.
   *
   * @return array<string, array<string, mixed>>
   *   The two form elements, keyed by setting name.
   */
  private function paddingOffFields(string $key, string $themeName, array $descriptions): array {
    $titles = [
      'inline' => $this->t('Remove side padding (left and right)'),
      'block' => $this->t('Remove top and bottom padding'),
    ];
    $fields = [];
    $weight = 991;
    foreach (ApexWidthDefaults::PADDING_AXES as $axis) {
      $name = "width__{$key}_padding_{$axis}_off_on";
      $fields[$name] = [
        '#type' => 'checkbox',
        '#title' => $titles[$axis],
        '#description' => $descriptions[$axis],
        '#default_value' => $this->themeSetting($name, $themeName) ?? (int) ApexWidthDefaults::paddingOffByDefault($key),
        '#weight' => $weight++,
        '#attributes' => ['data-module' => 'apex_width'],
      ];
    }
    return $fields;
  }

  /**
   * Builds all width setting fields.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, array<string, mixed>>
   *   Array of field definitions.
   */
  private function buildWidthFields(string $themeName): array {
    $fields = [];

    // Site Width fieldset.
    $fields['width__site_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Global Website Width'),
      '#description' => $this->t('Set the maximum width for the website content area.'),
      '#weight' => -10,
      '#attributes' => [
        'class' => ['apex-admin-fieldset'],
        'data-module' => 'apex_width',
      ],
      'width__global' => $this->buildDimensionField(
        'width__global',
        $this->t('Site Width')->render(),
        $themeName,
        ApexWidthDefaults::GLOBAL_VALUE,
        ApexWidthDefaults::GLOBAL_UNIT,
        'width',
        $this->t('Default: @default. Use 0 to remove max-width (uncapped). Other values must stay within the min/max for the selected unit (px or rem).', ['@default' => ApexWidthDefaults::GLOBAL_VALUE . ApexWidthDefaults::GLOBAL_UNIT])->render()
      ),
    ];

    // Region Spacing fieldset: auto derives from the fluid token scale; with
    // auto off, the explicit value is emitted as a fixed length.
    $fields['width__spacing_fieldset'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Region Spacing'),
      '#description' => $this->t('Spacing values are auto-derived from the fluid token scale by default. Uncheck %auto to set a custom value, which applies at that exact size on every screen.', ['%auto' => 'Auto']),
      '#weight' => -5,
      '#attributes' => [
        'class' => ['apex-admin-fieldset'],
        'data-module' => 'apex_width',
      ],
    ];

    $this->addSpacingAutoField(
      $fields['width__spacing_fieldset'],
      'width__region_padding_block',
      $this->t('Region Padding Block'),
      $themeName,
      ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE,
      ApexWidthDefaults::SPACING_UNIT,
      $this->t('Vertical padding (top/bottom). Default: @default', ['@default' => ApexWidthDefaults::REGION_PADDING_BLOCK_VALUE . ApexWidthDefaults::SPACING_UNIT]),
      $this->t('Derived from fluid scale: --apex-region-padding-block'),
    );

    $this->addSpacingAutoField(
      $fields['width__spacing_fieldset'],
      'width__region_padding_inline',
      $this->t('Region Padding Inline'),
      $themeName,
      ApexWidthDefaults::REGION_PADDING_INLINE_VALUE,
      ApexWidthDefaults::SPACING_UNIT,
      $this->t('Horizontal padding (left/right). Default: @default', ['@default' => ApexWidthDefaults::REGION_PADDING_INLINE_VALUE . ApexWidthDefaults::SPACING_UNIT]),
      $this->t('Derived from fluid scale: --apex-region-padding-inline'),
    );

    $this->addSpacingAutoField(
      $fields['width__spacing_fieldset'],
      'width__container_gap',
      $this->t('Container Gap'),
      $themeName,
      ApexWidthDefaults::CONTAINER_GAP_VALUE,
      ApexWidthDefaults::SPACING_UNIT,
      $this->t('Gap between child regions. Default: @default', ['@default' => ApexWidthDefaults::CONTAINER_GAP_VALUE . ApexWidthDefaults::SPACING_UNIT]),
      $this->t('Derived from fluid scale: --apex-container-gap'),
    );

    // Content type specific width settings (third of the three end checkboxes).
    $fields['width__per_type_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('width__per_type_on'),
      '#title' => $this->t('Enable custom widths for each content type'),
      '#default_value' => $this->themeSetting('width__per_type_on', $themeName) ?? 0,
      '#description' => $this->t('Override the global width for specific content types. Turning this off resets every content type back to the global width.'),
      '#weight' => 2,
      '#attributes' => ['data-module' => 'apex_width'],
    ];

    // Get content types and global width for inheritance display.
    $contentTypes = $this->getContentTypes();
    $globalWidthValue = $this->themeSetting('width__global_value', $themeName)
      ?? ApexWidthDefaults::GLOBAL_VALUE;
    $globalWidthUnit = $this->themeSetting('width__global_unit', $themeName)
      ?? ApexWidthDefaults::GLOBAL_UNIT;

    $fields['width__bundle_widths'] = [
      '#type' => 'details',
      '#title' => $this->t('Content Type Widths'),
      '#open' => TRUE,
      '#weight' => 3,
      '#states' => [
        'visible' => [
          self::LOCATION->getCheckboxSelector('width__per_type_on') => ['checked' => TRUE],
        ],
      ],
      '#attributes' => [
        'class' => ['apex-admin-fieldset'],
        'data-module' => 'apex_width',
      ],
    ];

    $inheritDefault = $this->t(
      '0 = inherit global (@global)',
      ['@global' => $globalWidthValue . $globalWidthUnit]
    )->render();
    foreach ($contentTypes as $type => $label) {
      if (!is_string($type)) {
        continue;
      }
      // Per-bundle widths live in apex_type_width; no entity means "inherit
      // global" (0). TRUE makes buildDimensionField use these values directly.
      $typeWidth = $this->loadTypeWidth($type);
      $fields['width__bundle_widths']['width__type_' . $type] = $this->buildDimensionField(
        'width__type_' . $type,
        $label,
        $themeName,
        $typeWidth?->getWidthValue() ?? 0,
        $typeWidth?->getWidthUnit() ?? $globalWidthUnit,
        'content_type_width',
        $inheritDefault,
        TRUE
      );
    }

    // Per-node width settings (second of the three end checkboxes).
    $perNodeOn = (bool) ($this->themeSetting('width__per_node_on', $themeName) ?? 0);
    $fields['width__per_node_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable custom widths for individual content items'),
      '#default_value' => $perNodeOn,
      '#description' => $this->t('Allow setting custom widths for individual content items. Once enabled, width controls appear in the content edit form.'),
      '#weight' => 1,
      '#attributes' => ['data-module' => 'apex_width'],
    ];
    $this->lockPerNodeToggle($fields['width__per_node_on'], $perNodeOn);

    return $fields;
  }

  /**
   * Locks the per-node toggle while nodes still carry a custom width.
   *
   * Per-node widths are editor-entered content, absent from a config export,
   * so the toggle refuses to go off until the widths are cleared from the
   * listing this links to.
   *
   * Only a toggle that is currently ON is disabled; an already-off toggle
   * stays usable so the builder can turn the feature back on.
   *
   * @param array<string, mixed> $checkbox
   *   The per-node checkbox element, by reference.
   * @param bool $perNodeOn
   *   Whether the feature is currently enabled.
   */
  private function lockPerNodeToggle(array &$checkbox, bool $perNodeOn): void {
    $count = $this->widthCalculator->countNodeWidths();
    if ($count === 0) {
      return;
    }

    $link = Link::fromTextAndUrl(
      $this->t('Review content widths'),
      Url::fromRoute('entity.apex_node_width.collection')
    )->toString();

    if ($perNodeOn) {
      $checkbox['#disabled'] = TRUE;
      $message = $this->formatPlural(
        $count,
        'This cannot be turned off while 1 node uses a custom width. Clear it first, then the checkbox unlocks.',
        'This cannot be turned off while @count nodes use custom widths. Clear them first, then the checkbox unlocks.'
      );
    }
    else {
      $message = $this->formatPlural(
        $count,
        '1 node still has a stored custom width from an earlier configuration. It is ignored while this is off.',
        '@count nodes still have stored custom widths from an earlier configuration. They are ignored while this is off.'
      );
    }

    $checkbox['#description'] = [
      '#type' => 'inline_template',
      '#template' => '<p>{{ original }}</p><p>{{ message }} {{ link }}</p>',
      '#context' => [
        'original' => $checkbox['#description'],
        'message' => $message,
        'link' => $link,
      ],
    ];
  }

  /**
   * Adds a spacing field with auto/override toggle to a fieldset.
   *
   * Creates a checkbox for auto mode and a dimension field that is
   * conditionally visible only when auto is unchecked.
   *
   * @param array<string, mixed> $fieldset
   *   The fieldset to add fields to (by reference).
   * @param string $name
   *   The base setting name (e.g., 'width__container_gap').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The human-readable label.
   * @param string $themeName
   *   The theme machine name.
   * @param float|int $defaultValue
   *   The default numeric value.
   * @param string $defaultUnit
   *   The default unit ('px' or 'rem').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   Description for the dimension field.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $autoDescription
   *   Description for the auto checkbox.
   */
  private function addSpacingAutoField(
    array &$fieldset,
    string $name,
    string|TranslatableMarkup $label,
    string $themeName,
    float|int $defaultValue,
    string $defaultUnit,
    string|TranslatableMarkup $description,
    string|TranslatableMarkup $autoDescription,
  ): void {
    $autoKey = $name . '_auto_on';
    $autoValue = $this->themeSetting($autoKey, $themeName);

    // Default to TRUE (auto mode) when not yet set.
    $autoChecked = ($autoValue === NULL || $autoValue === TRUE) ? TRUE : (bool) $autoValue;

    $fieldset[$autoKey] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId($autoKey),
      '#title' => $this->t('@label — Auto', ['@label' => $label]),
      '#description' => $autoDescription,
      '#default_value' => $autoChecked,
      '#attributes' => ['data-module' => 'apex_width'],
    ];

    $fieldset[$name] = $this->buildDimensionField(
      $name,
      $label,
      $themeName,
      $defaultValue,
      $defaultUnit,
      'spacing',
      $description,
    );

    // Show dimension field only when auto is unchecked.
    $fieldset[$name]['#states'] = [
      'visible' => [
        self::LOCATION->getCheckboxSelector($autoKey) => ['checked' => FALSE],
      ],
    ];
  }

  /**
   * Resolves this module's value + ranges and delegates to the shared builder.
   *
   * Owns the value source, per-category range and validate callbacks; the
   * shared builder owns the ".apex-admin-dim" markup.
   *
   * @param string $name
   *   The base name for the field (e.g., 'width__global').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The field label.
   * @param string $themeName
   *   The theme machine name.
   * @param float|int $defaultValue
   *   The default numeric value (supports decimals for rem units).
   * @param string $defaultUnit
   *   The default unit ('px' or 'rem').
   * @param string $category
   *   A key of ApexWidthDefaults::PX_RANGES — this form builds 'width',
   *   'content_type_width' and 'spacing'; 'node_width' is the node form's.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The field description.
   * @param bool $useProvidedValue
   *   When TRUE, use $defaultValue/$defaultUnit as the field value directly and
   *   skip the theme-setting read. Used for per-type widths, which are stored
   *   in the apex_type_width entity rather than in theme settings.
   *
   * @return array<string, mixed>
   *   The form element array.
   */
  private function buildDimensionField(
    string $name,
    string|TranslatableMarkup $label,
    string $themeName,
    float|int $defaultValue,
    string $defaultUnit,
    string $category,
    string|TranslatableMarkup $description,
    bool $useProvidedValue = FALSE,
  ): array {
    // Per-type widths come from the caller; the rest from theme settings. A
    // theme without a settings schema stores the number as a string ("1440"),
    // and build() takes float|int, so a numeric string is converted and
    // anything else falls back to the default.
    $storedValue = $useProvidedValue ? NULL : $this->themeSetting($name . '_value', $themeName);
    $currentValue = is_numeric($storedValue) ? 0 + $storedValue : $defaultValue;
    $storedUnit = $useProvidedValue ? NULL : $this->themeSetting($name . '_unit', $themeName);
    $currentUnit = is_string($storedUnit) && $storedUnit !== '' ? $storedUnit : $defaultUnit;

    // The range (ApexWidthDefaults::PX_RANGES) drives the shared builder's
    // data-* attributes; the rem pair and step derive from the px pair.
    $range = ApexWidthDefaults::dimensionRange($category);

    return $this->dimensionFieldBuilder->build(
      $name,
      $label,
      $description,
      $currentValue,
      $currentUnit,
      $range,
      // Declaring '#element_validate' replaces core's defaults
      // (FormBuilder::doBuildForm() merges with "+="), so both parent
      // callbacks are required to keep '#min'/'#max' enforced server-side.
      [
        '#element_validate' => [
          [DimensionValueValidator::class, 'validateDimensionValue'],
          [DimensionValueValidator::class, 'preserveFloatValue'],
        ],
        // Width categories read 0 as "inherit / no override"; spacing does not.
        DimensionValueValidator::ALLOW_ZERO_PROPERTY => $category !== 'spacing',
      ],
      ['data-apex-width-field' => $name],
    );
  }

  /**
   * Loads the per-bundle width config entity for a bundle, if any.
   *
   * @param string $bundle
   *   The content-type machine name (the entity ID).
   *
   * @return \Drupal\apex_width\Entity\TypeWidthInterface|null
   *   The config entity, or NULL when none is stored for this bundle.
   */
  private function loadTypeWidth(string $bundle): ?TypeWidthInterface {
    try {
      $entity = $this->entityTypeManager
        ->getStorage('apex_type_width')
        ->load($bundle);
    }
    catch (\Exception) {
      return NULL;
    }

    return $entity instanceof TypeWidthInterface ? $entity : NULL;
  }

  /**
   * Gets all content types.
   *
   * @return array<string|int, string|\Stringable>
   *   An array of content types keyed by machine name.
   */
  private function getContentTypes(): array {
    $types = [];
    $nodeTypes = $this->entityTypeManager
      ->getStorage('node_type')
      ->loadMultiple();

    foreach ($nodeTypes as $type) {
      $types[$type->id()] = $type->label();
    }

    return $types;
  }

}
