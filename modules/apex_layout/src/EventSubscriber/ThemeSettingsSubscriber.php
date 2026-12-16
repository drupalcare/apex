<?php

declare(strict_types=1);

namespace Drupal\apex_layout\EventSubscriber;

use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutFormBuilderInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_layout theme settings form integration.
 *
 * Adds layout settings to Global Settings and container layout tabs.
 * Priority 70 ensures layout settings are added after core structure.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Container regions and their form locations.
   */
  private const CONTAINER_LOCATIONS = [
    'top' => ApexFormLocation::TOP_CONTAINER_LAYOUT,
    'main' => ApexFormLocation::MAIN_CONTAINER_LAYOUT,
    'bottom' => ApexFormLocation::BOTTOM_CONTAINER_LAYOUT,
    'footer' => ApexFormLocation::FOOTER_CONTAINER_LAYOUT,
  ];

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_layout\Service\Layout\LayoutFormBuilderInterface $formBuilder
   *   The layout form builder service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly LayoutFormBuilderInterface $formBuilder,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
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
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 70],
    ];
  }

  /**
   * Adds layout settings to theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    // Only proceed if apex_settings exists (form structure has been built).
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    // Add global layout settings.
    $this->addGlobalLayoutSettings($form, $themeName);

    // Add container-specific layout settings.
    $this->addContainerLayoutSettings($form, $themeName);

    // Add sidebar collapse settings to Main Container.
    $this->addSidebarCollapseSettings($form, $themeName);

    // Add header collapse breakpoint to header layout tab.
    $this->addHeaderBreakpointField($form, $themeName);

    // Both run before core's save, in this order: the reset writes defaults
    // into gated fields, then the drop removes values that carry no
    // information. The drop is unshifted first so the reset lands ahead of it.
    array_unshift($form['#submit'], 'apex_layout_drop_default_settings_submit');
    array_unshift($form['#submit'], [static::class, 'resetGatedSettingsSubmit']);

    $event->setForm($form);
  }

  /**
   * Restores the defaults behind every layout toggle that is switched off.
   *
   * '#states' visibility is client-side only, so a hidden field still posts;
   * without this reset the values behind an unchecked toggle would persist and
   * reappear when it is re-checked.
   *
   * Two gates are reset:
   * - `layout__sidebar_collapse_on` gates `layout__sidebar_scroll_toggle_on`.
   * - `layout__per_type_{region}_on` gates that region's per-content-type
   *   layout overrides.
   *
   * A toggle is skipped when its key is absent from the submitted values, so a
   * form that never carried the layout tabs is not rewritten.
   *
   * Static so registering it as [static::class, ...] keeps this subscriber out
   * of the form array.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetGatedSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (ApexLayoutDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate required on every keyed traversal.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }

    // Per-content-type overrides are gated too, but their keys depend on which
    // content types the site has, so they are matched in the submitted values
    // rather than listed in the map above.
    $submittedKeys = array_keys($form_state->getValues());
    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      $toggle = ApexLayoutDefaults::perTypeToggleKey($region);
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($submittedKeys as $key) {
        // Submitted keys are not guaranteed to be strings.
        if (!is_string($key)) {
          continue;
        }
        $columnCount = ApexLayoutDefaults::perTypeOverrideColumnCount($region, $key);
        if ($columnCount === NULL) {
          continue;
        }
        $form_state->setValue(
          $key,
          ApexLayoutDefaults::layoutFor($region, $columnCount),
        );
      }
    }

  }

  /**
   * Adds global layout settings to Layout & Dimensions tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addGlobalLayoutSettings(array &$form, string $themeName): void {
    $location = ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS;
    if (!$location->exists($form)) {
      return;
    }

    // Collapse Order checkbox (after Region Spacing).
    $location->addField($form, 'layout__collapse_on', [
      '#type' => 'checkbox',
      '#title' => $this->t('Smart collapse on tablets'),
      '#description' => $this->t("Between 576px and each region's collapse breakpoint, a grouped region with three regions shows two columns over one full-width row, and the Bottom region's four show as a 2x2 grid. Above the breakpoint your chosen column split shows; below 576px everything stacks."),
      '#default_value' => $this->themeSetting('layout__collapse_on', $themeName) ?? 0,
      '#weight' => 0,
      '#attributes' => ['data-module' => 'apex_layout'],
    ]);

  }

  /**
   * Adds layout settings to each container's layout tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addContainerLayoutSettings(array &$form, string $themeName): void {
    foreach (self::CONTAINER_LOCATIONS as $region => $location) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }
      if (!$location->exists($form)) {
        continue;
      }

      // Remove placeholder info message if present.
      $element = &$location->getElement($form);
      unset($element['layout_info']);

      // Two-column layout select.
      $twoColField = $this->formBuilder->buildTwoColumnSelect(
        $region,
        $this->themeSetting("layout__{$region}_2col", $themeName)
      );
      $twoColField['#attributes']['data-module'] = 'apex_layout';
      $location->addField($form, "layout__{$region}_2col", $twoColField);

      // Three-column layout select.
      $threeColField = $this->formBuilder->buildThreeColumnSelect(
        $region,
        $this->themeSetting("layout__{$region}_3col", $themeName)
      );
      $threeColField['#attributes']['data-module'] = 'apex_layout';
      $location->addField($form, "layout__{$region}_3col", $threeColField);

      // Four-column layout select (only for bottom container which has 4
      // regions).
      // Other containers: top (3), main (3), footer (3).
      if ($region === 'bottom') {
        $fourColField = $this->formBuilder->buildFourColumnSelect(
          $region,
          $this->themeSetting("layout__{$region}_4col", $themeName)
        );
        $fourColField['#attributes']['data-module'] = 'apex_layout';
        $location->addField($form, "layout__{$region}_4col", $fourColField);
      }

      // Per-region collapse breakpoint (integer).
      // Range and defaults derive from LayoutCssGeneratorInterface.
      $breakpointDefaults = LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS;
      $breakpointKey = "layout__{$region}_collapse_breakpoint";
      $location->addField($form, $breakpointKey, [
        '#type' => 'number',
        '#title' => $this->t('Collapse breakpoint (@region)', ['@region' => ucfirst($region)]),
        '#description' => $this->t('Grid columns collapse to single column below this width.'),
        '#field_suffix' => 'px',
        '#default_value' => (int) ($this->themeSetting($breakpointKey, $themeName) ?? $breakpointDefaults[$region]),
        '#min' => LayoutCssGeneratorInterface::MIN_BREAKPOINT,
        '#max' => LayoutCssGeneratorInterface::MAX_BREAKPOINT,
        '#step' => 1,
        '#attributes' => ['data-module' => 'apex_layout'],
      ]);

      // Mobile Layout Order (only for main container).
      if ($region === 'main') {
        $mobileField = $this->formBuilder->buildMobileLayoutSelect(
          $this->themeSetting('layout__mobile_order', $themeName)
        );
        $mobileField['#attributes']['data-module'] = 'apex_layout';
        $location->addField($form, 'layout__mobile_order', $mobileField);
      }

      // Per-content-type layout overrides (all container regions).
      $perTypeEnableKey = ApexLayoutDefaults::perTypeToggleKey($region);
      $perTypeEnableField = $this->formBuilder->buildPerTypeEnableCheckbox(
        $region,
        $this->themeSetting($perTypeEnableKey, $themeName)
      );
      $perTypeEnableField['#attributes']['data-module'] = 'apex_layout';
      $perTypeEnableField['#weight'] = 995;
      $location->addField($form, $perTypeEnableKey, $perTypeEnableField);

      // Pass combined selector (full path + short name + id) so #states works
      // in vertical tabs.
      $perTypeSelector = ApexFormLocation::getElementSelector(
        $location->getFormElementName($perTypeEnableKey),
        $perTypeEnableKey
      );

      // Build accordion: one collapsible details per content type with all
      // column-count selects inside. Visible only when the enable checkbox
      // is checked.
      $columnCounts = ApexLayoutDefaults::columnCountsFor($region);
      $accordion = $this->formBuilder->buildPerTypeLayoutAccordion($region, $columnCounts, $perTypeSelector);
      $this->applyPerTypeDefaultValues($accordion, $themeName, $region);
      $accordion['#attributes']['data-module'] = 'apex_layout';
      $accordion['#weight'] = 996;
      $location->addField($form, "per_type_overrides_{$region}", $accordion);
    }
  }

  /**
   * Applies saved theme settings to per-type override selects.
   *
   * LayoutFormBuilder builds per-type selects dynamically from content types.
   * In the theme settings form context, we must pass the theme name to
   * the settings provider so saved values display when editing another theme.
   *
   * The accordion returned by buildPerTypeLayoutAccordion() nests selects one
   * level deeper: container > details (per content type) > select. This method
   * handles both that nested structure and the flat (direct children)
   * structure.
   *
   * @param array<array-key, mixed> &$container
   *   The per-type container returned by buildPerTypeLayoutAccordion().
   * @param string $themeName
   *   The theme machine name.
   * @param string $region
   *   The container region the accordion belongs to, needed to resolve an
   *   unset override against that region's global key.
   */
  private function applyPerTypeDefaultValues(array &$container, string $themeName, string $region): void {
    foreach ($container as $key => &$element) {
      // Gate 1: skip non-string keys (Drupal render array integer children).
      if (!is_string($key)) {
        continue;
      }
      // Gate 2: skip Drupal structural transport nodes (#type, #states, etc.).
      if ($key !== '' && $key[0] === '#') {
        continue;
      }
      if (!is_array($element)) {
        continue;
      }

      // Accordion structure: container > details (per_type_{type_id}) > select.
      if (($element['#type'] ?? NULL) === 'details') {
        foreach ($element as $subKey => &$subElement) {
          if (!is_string($subKey) || $subKey === '' || $subKey[0] === '#') {
            continue;
          }
          if (!is_array($subElement) || ($subElement['#type'] ?? NULL) !== 'select') {
            continue;
          }
          $subElement['#default_value'] = $this->perTypeDefaultValue(
            $subKey,
            $themeName,
            $region,
            $subElement['#default_value'] ?? NULL,
          );
          $subElement['#attributes']['data-module'] = 'apex_layout';
        }
        continue;
      }

      // Flat structure: container > select (direct children).
      if (($element['#type'] ?? NULL) === 'select') {
        $element['#default_value'] = $this->perTypeDefaultValue(
          $key,
          $themeName,
          $region,
          $element['#default_value'] ?? NULL,
        );
        $element['#attributes']['data-module'] = 'apex_layout';
      }
    }
  }

  /**
   * Adds sidebar collapse settings to the Main Container layout tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addSidebarCollapseSettings(array &$form, string $themeName): void {
    $location = ApexFormLocation::MAIN_CONTAINER_LAYOUT;
    if (!$location->exists($form)) {
      return;
    }

    $location->addField($form, 'layout__sidebar_collapse_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('layout__sidebar_collapse_on'),
      '#title' => $this->t('Enable sidebar collapse toggle'),
      '#description' => $this->t('Adds toggle buttons that allow users to collapse sidebars for full-width content. Buttons auto-detect which sidebars are present. Hidden below the main region collapse breakpoint.'),
      '#default_value' => $this->themeSetting('layout__sidebar_collapse_on', $themeName) ?? 0,
      '#weight' => 99,
      '#attributes' => ['data-module' => 'apex_layout'],
    ]);

    $location->addField($form, 'layout__sidebar_scroll_toggle_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('layout__sidebar_scroll_toggle_on'),
      '#title' => $this->t('Hide on Scroll Down'),
      '#description' => $this->t('Automatically hide the sidebar toggle bar when scrolling down and show on scroll up. The bar slides in from the bottom instead of using top padding.'),
      '#default_value' => $this->themeSetting('layout__sidebar_scroll_toggle_on', $themeName) ?? 0,
      '#weight' => 100,
      '#attributes' => ['data-module' => 'apex_layout'],
      '#states' => [
        'visible' => [
          $location->getCheckboxSelector('layout__sidebar_collapse_on') => ['checked' => TRUE],
        ],
      ],
    ]);
  }

  /**
   * Adds header collapse breakpoint field to header layout tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   *
   * @param-out array<mixed> $form
   */
  private function addHeaderBreakpointField(array &$form, string $themeName): void {
    $location = ApexFormLocation::HEADER_LAYOUT;
    if (!$location->exists($form)) {
      return;
    }

    $location->addField($form, 'layout__header_collapse_breakpoint', [
      '#type' => 'number',
      '#title' => $this->t('Header collapse breakpoint'),
      '#description' => $this->t('The Default + Center and Default + Stacked header layouts collapse below this width.'),
      '#field_suffix' => 'px',
      '#default_value' => (int) ($this->themeSetting('layout__header_collapse_breakpoint', $themeName) ?? LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS['header']),
      '#min' => LayoutCssGeneratorInterface::MIN_BREAKPOINT,
      '#max' => LayoutCssGeneratorInterface::MAX_BREAKPOINT,
      '#step' => 1,
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_layout'],
    ]);
  }

  /**
   * The value a per-type override select must display.
   *
   * Stored value if there is one; otherwise the global, because that is what
   * the site renders for a content type with no override
   * (`LayoutCalculator::getConfiguredLayout():114-129`).
   *
   * @param string $key
   *   The per-type setting key.
   * @param string $themeName
   *   The theme machine name.
   * @param string $region
   *   The container region the accordion belongs to.
   * @param mixed $builderDefault
   *   The value LayoutFormBuilder put there, used only when the key turns out
   *   not to be a per-type override at all.
   *
   * @return mixed
   *   The value to display.
   */
  private function perTypeDefaultValue(string $key, string $themeName, string $region, mixed $builderDefault): mixed {
    $saved = $this->themeSetting($key, $themeName);
    if ($saved !== NULL && $saved !== '') {
      return $saved;
    }

    $columnCount = ApexLayoutDefaults::perTypeOverrideColumnCount($region, $key);
    if ($columnCount === NULL) {
      return $builderDefault;
    }

    return ApexLayoutDefaults::inheritedPerTypeLayout(
      $region,
      $columnCount,
      $this->themeSetting("layout__{$region}_{$columnCount}col", $themeName),
    );
  }

}
