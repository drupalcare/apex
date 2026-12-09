<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\EventSubscriber;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\EventSubscriber\ApexThemeSettingsSubscriberBase;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundFormBuilderInterface;
use Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundSettingsLoader;
use Drupal\Core\Form\FormStateInterface;

/**
 * Appends the "Backgrounds" vertical tab to each region accordion.
 *
 * @package Drupal\apex_region_backgrounds\EventSubscriber
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber extends ApexThemeSettingsSubscriberBase {

  /**
   * The properties the gradient checkbox gates, per region.
   *
   * The second color row of RegionBackgroundFormBuilder::buildFields(), which
   * `#states` shows only while `gradient_on` is checked.
   *
   * @var list<string>
   */
  private const GRADIENT_PROPERTIES = [
    'gradient_color_2',
    'gradient_opacity_2',
    'gradient_angle',
  ];

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundFormBuilderInterface $formBuilder
   *   The per-region form builder.
   */
  public function __construct(
    private readonly RegionBackgroundFormBuilderInterface $formBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  protected static function getPriority(): int {
    return 40;
  }

  /**
   * {@inheritdoc}
   */
  public function onThemeSettingsFormAlter(
    ThemeSettingsFormEvent $event,
  ): void {
    if (!$event->hasApexSettings()) {
      return;
    }
    $form = $event->getForm();
    $this->buildFormFields($form, $event->getThemeName());
    $form['#attached']['library'][] = 'apex/admin-settings';
    $form['#attached']['library'][] = 'apex/admin-color-picker';
    // Uploads are processed during validation, as core does for logo/favicon
    // in ThemeSettingsForm::validateForm(), so the URI is in form state when
    // submitForm() saves config.
    $form['#validate'][] = [static::class, 'validateUploads'];
    // Unshifted so it runs before core's save: a reset appended after it
    // would change nothing that is stored.
    array_unshift($form['#submit'], [static::class, 'resetGradientSubmit']);
    $form['#submit'][] = [static::class, 'handleSubmit'];
    $event->setForm($form);
  }

  /**
   * {@inheritdoc}
   */
  protected function buildFormFields(
    array &$form,
    string $themeName,
  ): void {
    // apex_theme_settings builds an empty Backgrounds placeholder for every
    // region; a region this module does not serve would render an empty tab,
    // so remove it here. Which regions get backgrounds is this module's
    // feature behavior, not the parent's structure.
    foreach (RegionBackgroundSettingsLoader::EXCLUDED_REGIONS as $regionId) {
      unset($form['apex_settings'][$regionId]['backgrounds']);
    }

    foreach (RegionBackgroundSettingsLoader::SUPPORTED_REGIONS as $regionId) {
      if (!isset($form['apex_settings'][$regionId])) {
        continue;
      }
      $tabGroup = $regionId . '_tabs';
      $imageUriKey = RegionBackgroundSettingsLoader::settingKey(
        $regionId,
        'image_file_uri',
      );
      $hasImage = $this->getString($imageUriKey, $themeName) !== '';
      $tabTitle = $hasImage
        ? $this->t('Backgrounds ●')
        : $this->t('Backgrounds');
      $form['apex_settings'][$regionId]['backgrounds'] = [
        '#type' => 'details',
        '#title' => $tabTitle,
        '#group' => $tabGroup,
        '#id' => ApexFormLocation::paneId($regionId, 'backgrounds'),
        '#weight' => 100,
        '#tree' => FALSE,
        // Three features can paint the same region; this tab generates the
        // last cascade layer, so anything set here replaces the region color
        // and the scheme color rather than layering over them.
        '#description' => $this->t("Anything you set here wins. A background on this tab replaces the region color set on the Colors tab, which in turn overrides the active color scheme — so the order is background settings, then region colors, then color scheme. Leave every field on this tab empty to fall back to the region color or the scheme."),
      ];
      $this->formBuilder->buildFields(
        $form['apex_settings'][$regionId]['backgrounds'],
        $regionId,
        $themeName,
      );
    }
  }

  /**
   * Validation handler — processes file uploads and removals.
   *
   * Runs during validation (before ThemeSettingsForm::submitForm saves
   * config) so the file URI is in form state when config is written, as with
   * core's logo/favicon processing.
   *
   * Static service access via \Drupal::service() is intentional: form
   * #validate handlers must be `callable`, and injected dependencies cannot
   * be passed through the form pipeline (core's ThemeSettingsForm does the
   * same).
   *
   * @param array<string, mixed> $form
   *   The submitted form.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   */
  public static function validateUploads(
    array &$form,
    FormStateInterface $formState,
  ): void {
    $buildInfo = $formState->getBuildInfo();
    $themeName = $buildInfo['args'][0] ?? '';
    if (!is_string($themeName) || $themeName === '') {
      return;
    }
    // phpcs:disable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    /** @var \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundFormBuilderInterface $builder */
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $builder = \Drupal::service('apex_region_backgrounds.form_builder');
    // phpcs:enable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    $builder->processImageUploads($form, $formState, $themeName);
  }

  /**
   * Submit handler — deletes the gradient values behind an unchecked toggle.
   *
   * CLAUDE.md rule 27a. `#states` hides the second color, its opacity and
   * the angle while a region's `gradient_on` is unchecked, but a hidden field
   * still posts, so without this the old gradient is stored and comes back
   * when the box is ticked again. Reset, then drop: each value is written as
   * NULL and the shared SettingsDefaultDropper, which treats NULL as every
   * key's default, removes it from the submission and clears what an earlier
   * save stored. Runs before core's save (registered with array_unshift()).
   *
   * A region whose toggle is absent from the submitted values (no accordion,
   * so no Backgrounds tab) is skipped, so its stored values are untouched.
   *
   * Static service access is intentional; see validateUploads().
   *
   * @param array<string, mixed> $form
   *   The submitted form.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   */
  public static function resetGradientSubmit(
    array &$form,
    FormStateInterface $formState,
  ): void {
    $keys = [];
    foreach (RegionBackgroundSettingsLoader::SUPPORTED_REGIONS as $regionId) {
      $toggleKey = RegionBackgroundSettingsLoader::settingKey(
        $regionId,
        'gradient_on',
      );
      if (!$formState->hasValue($toggleKey) || $formState->getValue($toggleKey)) {
        continue;
      }
      foreach (self::GRADIENT_PROPERTIES as $property) {
        $key = RegionBackgroundSettingsLoader::settingKey($regionId, $property);
        $formState->setValue($key, NULL);
        $keys[] = $key;
      }
    }
    if ($keys === []) {
      return;
    }

    // phpcs:disable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    /** @var \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $dropper */
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $dropper = \Drupal::service('apex.form.settings_default_dropper');
    // phpcs:enable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    $dropper->drop($formState, array_fill_keys($keys, NULL));
  }

  /**
   * Submit handler — regenerates the region backgrounds CSS file.
   *
   * Static service access is intentional; see validateUploads().
   *
   * @param array<string, mixed> $form
   *   The submitted form.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   */
  public static function handleSubmit(
    array &$form,
    FormStateInterface $formState,
  ): void {
    // The theme settings provider caches per theme, tagged with
    // config:{theme}.settings; ThemeSettingsForm::submitForm() has already
    // saved and invalidated it, so no manual cache reset is needed.
    // phpcs:disable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    /** @var \Drupal\apex_region_backgrounds\Service\RegionBackground\RegionBackgroundCssServiceInterface $css */
    // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
    $css = \Drupal::service('apex_region_backgrounds.css_generator');
    // phpcs:enable DrupalPractice.Objects.GlobalDrupal.GlobalDrupal
    $buildInfo = $formState->getBuildInfo();
    $themeName = $buildInfo['args'][0] ?? NULL;
    if (!is_string($themeName) || $themeName === '') {
      $themeName = NULL;
    }
    $css->regenerate(TRUE, $themeName);
  }

}
