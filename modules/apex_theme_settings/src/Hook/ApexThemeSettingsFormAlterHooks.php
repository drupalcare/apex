<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Hook;

use Drupal\apex\Service\Feature\FeatureFormOrderResolverInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\apex_theme_settings\Service\Settings\ThemeSettingsBuilderInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Hook implementations for theme settings form.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * Section order is event-driven: the builder and subscribers register their
 * sections via ThemeSettingsFormEvent::registerSection(). The submit handlers
 * stay in the .module file because #submit references them by string name.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexThemeSettingsFormAlterHooks {

  use StringTranslationTrait;

  /**
   * Constructs an ApexThemeSettingsFormAlterHooks object.
   *
   * @param \Drupal\apex_theme_settings\Service\Settings\ThemeSettingsBuilderInterface $builder
   *   The theme settings builder service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher service.
   * @param \Drupal\apex\Service\Feature\FeatureFormOrderResolverInterface $formOrderResolver
   *   Resolves provider order for form section weights.
   */
  public function __construct(
    private readonly ThemeSettingsBuilderInterface $builder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly FeatureFormOrderResolverInterface $formOrderResolver,
  ) {}

  /**
   * Implements hook_form_system_theme_settings_alter().
   *
   * Builds the APEX theme settings form structure with regions,
   * containers, and module-specific tabs. Then dispatches an event
   * for sub-modules to add their sections in priority order.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_system_theme_settings_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state): void {
    // Guard against double execution.
    if (isset($form['apex_settings'])) {
      return;
    }

    // Get the theme being configured from build args.
    $buildInfo = $form_state->getBuildInfo();
    $themeName = $buildInfo['args'][0] ?? '';

    // Only apply to APEX theme and sub-themes.
    if ($themeName === '' || !$this->themeDetection->isApexBasedTheme($themeName)) {
      return;
    }

    // Attach admin form library for styling and behavior.
    $form['#attached']['library'][] = 'apex_theme_settings/admin-form';

    // Build the base form structure (creates apex_settings container).
    $this->builder->buildForm($form, $form_state, $themeName);

    // Create event and register coordinator sections so order is event-driven.
    $event = new ThemeSettingsFormEvent($form, $form_state, $themeName);
    foreach ($this->builder->getCoordinatorSectionKeysInOrder($themeName) as $subIndex => $sectionKey) {
      if (isset($form['apex_settings'][$sectionKey])) {
        $event->registerSection($sectionKey, 'apex_theme_settings', $subIndex);
      }
    }

    // Dispatch event for sub-modules to add their sections and register.
    $this->eventDispatcher->dispatch($event, ApexThemeSettingsEvents::FORM_ALTER);

    // Get the modified form back from the event.
    $form = $event->getForm();

    // Apply registry-driven order using section map from event.
    $this->applyRegistryFormOrder($form, $event->getSectionOrderMap());

    // Mark every section for the settings rail (apex-admin-settings-nav.js).
    $this->prepareSections($form);

    // Add submit handler to normalize values BEFORE Drupal saves them.
    array_unshift($form['#submit'], 'apex_theme_settings_normalize_values_submit');
    // Remove settings for disabled modules (e.g. preloader) after save.
    $form['#submit'][] = 'apex_theme_settings_remove_disabled_module_settings_submit';
    // Reset disabled feature settings to schema defaults after orphan cleanup.
    $form['#submit'][] = 'apex_theme_settings_reset_disabled_features_submit';
  }

  /**
   * Applies registry-driven #weight to top-level apex_settings sections.
   *
   * Uses the section order map (from event registration) and form order
   * resolver so section order is determined by the feature registry.
   *
   * @param array<string, mixed> &$form
   *   The form array (modified in place).
   * @param array<string, array{string, int}> $sectionOrderMap
   *   Map of section_key => [module_name, sub_index] from the event.
   */
  private function applyRegistryFormOrder(array &$form, array $sectionOrderMap): void {
    if (!isset($form['apex_settings']) || !is_array($form['apex_settings'])) {
      return;
    }

    $ordered = $this->formOrderResolver->resolveFormOrder();
    $orderIndex = [];
    foreach ($ordered as $i => $provider) {
      $orderIndex[$provider->getModuleName()] = $i;
    }

    $defaultWeight = count($orderIndex) * 100;

    foreach (array_keys($form['apex_settings']) as $sectionKey) {
      if (!is_string($sectionKey) || $sectionKey === '' || $sectionKey[0] === '#') {
        continue;
      }

      $mapped = $sectionOrderMap[$sectionKey] ?? NULL;
      if ($mapped !== NULL) {
        [$moduleName, $subIndex] = $mapped;
        $form['apex_settings'][$sectionKey]['#weight'] = ($orderIndex[$moduleName] ?? $defaultWeight) * 100 + $subIndex;
      }
      else {
        // Section not registered (e.g. added by code that didn't call
        // registerSection).
        $form['apex_settings'][$sectionKey]['#weight'] = $defaultWeight + 50;
      }
    }
  }

  /**
   * Prepares the sections for the settings rail.
   *
   * Every section stays open, so without JavaScript the whole form shows as
   * before; the rail script then shows one section at a time. Each section
   * is tagged with its key and rail group, the icon sprite is added once,
   * and the translated group names travel in drupalSettings. Nothing moves:
   * no key, #parents or handler changes.
   *
   * @param array<string, mixed> $form
   *   The theme settings form.
   */
  private function prepareSections(array &$form): void {
    $mark = static function (array &$section, string $key): void {
      if (($section['#type'] ?? '') !== 'details') {
        return;
      }
      $section['#open'] = TRUE;
      $section['#attributes']['data-apex-section'] = $key;
      $section['#attributes']['data-apex-group'] = AccordionIconRegistry::groupOf($key);
    };

    if (is_array($form['apex_settings'] ?? NULL)) {
      foreach ($form['apex_settings'] as $key => &$section) {
        if (is_string($key) && $key !== '' && $key[0] !== '#' && is_array($section)) {
          $mark($section, $key);
        }
      }
      unset($section);
    }
    // Core's own sections keep their place in the form; core reads
    // $form['logo']['settings']['logo_upload'] by path.
    foreach (['logo', 'favicon', 'theme_settings'] as $key) {
      if (is_array($form[$key] ?? NULL)) {
        $mark($form[$key], $key);
      }
    }

    $sprite = AccordionIconRegistry::buildSprite();
    if ($sprite !== '') {
      $form['apex_icon_sprite'] = [
        '#markup' => Markup::create($sprite),
        '#weight' => -1000,
      ];
    }

    $labels = [
      'start' => $this->t('Start'),
      'site' => $this->t('Site-wide'),
      'top' => $this->t('Top of the page'),
      'content' => $this->t('Page content'),
      'footer' => $this->t('Footer'),
      'features' => $this->t('Features'),
      'core' => $this->t('Drupal core'),
      'other' => $this->t('Other'),
    ];
    $groups = [];
    foreach (AccordionIconRegistry::GROUP_ICONS as $group => $icon) {
      $groups[] = [
        'id' => $group,
        'label' => (string) ($labels[$group] ?? $group),
        'icon' => $icon,
      ];
    }
    $form['#attached']['drupalSettings']['apexSettingsNav'] = [
      'groups' => $groups,
      'symbolPrefix' => AccordionIconRegistry::SYMBOL_PREFIX,
    ];
  }

}
