<?php

declare(strict_types=1);

namespace Drupal\apex_performance\EventSubscriber;

use Drupal\apex_performance\PerformanceDefaults;
use Drupal\apex_performance\Service\Performance\PerformanceFormBuilderInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds Performance fields to the Performance accordion in theme settings.
 *
 * Populates the Performance accordion (created by ThemeSettingsBuilder) with
 * vertical tabs for each feature group, and registers the submit handlers
 * that reset the three toggles that gate sub-settings and then keep this
 * module's defaults out of THEME.settings.
 *
 * The accordion is not `#tree`d, so every value posts flat and core writes
 * `performance__*` as top-level keys in THEME.settings, the shape
 * PerformanceSettingsReader reads.
 *
 * @package Drupal\apex_performance\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  /**
   * Constructs the ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_performance\Service\Performance\PerformanceFormBuilderInterface $formBuilder
   *   The performance form builder service.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly PerformanceFormBuilderInterface $formBuilder,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 39],
    ];
  }

  /**
   * Adds performance form fields grouped in vertical tabs.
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
    $location = ApexFormLocation::PERFORMANCE;

    if (!$event->locationExists($location)) {
      $event->setForm($form);
      return;
    }

    // Admin CSS provided by apex/admin-settings (attached by
    // apex_theme_settings).
    $element = &$location->getElement($form);
    if ($element === NULL) {
      $event->setForm($form);
      return;
    }

    $this->formBuilder->buildTabs($element, $themeName);

    // The one thing written outside this module's accordion: a status line in
    // Loading & Transitions saying whether prefetch is on. The parent builds
    // that pane (ThemeSettingsBuilder::buildPreloaderSettings) before any
    // subscriber runs. The exists() guard is not load-bearing today (the pane
    // is built unconditionally) but it is the parent's decision to change, and
    // writing into a missing pane would fail silently.
    $onClick = ApexFormLocation::LOADING_ON_CLICK;
    if ($onClick->exists($form)) {
      $pane = &$onClick->getElement($form);
      if ($pane !== NULL) {
        $this->formBuilder->buildOnClickStatus($pane, $themeName);
      }
      unset($pane);
    }

    // Both unshifted so they run before core's theme-settings save writes
    // the posted values. The drop is unshifted first so it runs second, and
    // drops the defaults the reset just wrote: reset, drop, core.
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
   * any default; every key is a scalar with no submission-dependent default.
   *
   * Not static like the reset, because it needs two services: the subscriber
   * enters the form array, as apex_a11y's handler already does.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_performance');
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
   * Restores the defaults behind every performance toggle that is switched off.
   *
   * Core writes every posted value into THEME.settings and '#states' is
   * client-side only, so a hidden field still posts; without this reset the
   * values behind an unchecked toggle reappear when it is re-checked.
   *
   * Three gates are reset; the readers ignore these values while their toggle
   * is off:
   * - `performance__speculation_rules_on` gates the mode, the eagerness and
   *   the exclude patterns; SpeculationRulesBuilder::build() returns NULL
   *   before reading any of them.
   * - `performance__resource_hints_on` gates the origins list;
   *   ResourceHintsBuilder::buildHints() returns [] before parsing it.
   * - `performance__embed_facades_on` gates the two provider flags, the custom
   *   selector and both selects; ApexPerformanceHooks only assembles the
   *   drupalSettings payload inside the enabled branch.
   *
   * Unshifted so it runs before dropDefaultsSubmit() and core's write; an
   * append would change nothing.
   *
   * A toggle absent from the submitted values is skipped, so a form without
   * the performance tabs is not rewritten.
   *
   * Static so the subscriber and its form builder stay out of the form array.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetGatedSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (PerformanceDefaults::GATED_SETTINGS as $toggle => $gated) {
      // Scalar gate on both levels; the keys come from a constant map, but
      // the sniff requires it on every keyed traversal.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($toggle)) {
        continue;
      }
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

}
