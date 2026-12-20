<?php

declare(strict_types=1);

namespace Drupal\apex_block\EventSubscriber;

use Drupal\apex_block\BlockTitleOptions;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_block theme settings form integration.
 *
 * Adds block title visibility controls to Global Settings > Block & Visibility
 * tab.
 * Uses ApexFormLocation for type-safe form path access.
 * Priority 55 ensures block settings are added after styling settings.
 *
 * Note: EventSubscribers should only depend on core Drupal services or services
 * from the same module to avoid container build timing issues.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * The form location for block visibility settings.
   */
  private const LOCATION = ApexFormLocation::GLOBAL_BLOCK_VISIBILITY;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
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
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 55],
    ];
  }

  /**
   * Adds block title visibility settings to theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    // Use type-safe location check.
    if (!$event->locationExists(self::LOCATION)) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    // Remove placeholder info message if present.
    $element = &self::LOCATION->getElement($form);
    unset($element['block_info']);

    // Add enable/disable checkbox for block title visibility feature.
    self::LOCATION->addField($form, 'block__title_visibility_on', [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('block__title_visibility_on'),
      '#title' => $this->t('Enable Block Title Visibility Controls'),
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '<p>{{ intro }}</p><ul><li>{{ visible }}</li><li>{{ hidden }}</li><li>{{ omitted }}</li></ul><p>{{ tags }}</p><p><em>{{ next }}</em></p>',
        '#context' => [
          'intro' => $this->t("When enabled, each block's configuration form will include enhanced title visibility options:"),
          'visible' => $this->t('Visible - Title is always rendered and visible'),
          'hidden' => $this->t('Visually Hidden - Title is rendered but only accessible to screen readers (for accessibility)'),
          // Not 'none': Twig reads that name as NULL and prints nothing.
          'omitted' => $this->t('None - Title is not rendered at all in the HTML output'),
          'tags' => $this->t('You can also choose the HTML heading tag (H1-H6 or DIV) for each block title to improve document structure and SEO.'),
          'next' => $this->t('After enabling, configure individual blocks at Structure > Block layout.'),
        ],
      ],
      '#default_value' => $this->themeSetting('block__title_visibility_on', $themeName)
        ?? BlockTitleVisibilityMigratorInterface::TITLE_VISIBILITY_ON,
      '#weight' => -10,
      '#wrapper_attributes' => ['class' => ['apex-admin-field--full-row']],
      '#attributes' => ['data-module' => 'apex_block'],
    ]);

    // Add fieldset for global defaults.
    self::LOCATION->addField($form, 'block_defaults_fieldset', [
      '#type' => 'fieldset',
      '#title' => $this->t('Default Settings for New Blocks'),
      '#description' => $this->t('These settings apply as defaults when creating new blocks. Blocks that already exist keep whatever they are set to; change a block at Structure > Block layout to override the default for that block.'),
      '#weight' => -5,
      '#attributes' => ['data-module' => 'apex_block'],
      '#states' => [
        'visible' => [
          self::LOCATION->getCheckboxSelector('block__title_visibility_on') => ['checked' => TRUE],
        ],
      ],
      'block__default_visibility' => [
        '#type' => 'select',
        '#title' => $this->t('Default Title Visibility'),
        '#options' => BlockTitleOptions::visibility(),
        '#default_value' => $this->themeSetting('block__default_visibility', $themeName)
          ?? BlockTitleVisibilityMigratorInterface::DEFAULT_VISIBILITY,
      ],
      'block__default_tag' => [
        '#type' => 'select',
        '#title' => $this->t('Default Title Tag'),
        '#options' => BlockTitleOptions::tags(),
        '#default_value' => $this->themeSetting('block__default_tag', $themeName)
          ?? BlockTitleVisibilityMigratorInterface::DEFAULT_TAG,
        '#description' => $this->t('Choose the default HTML element for block titles. H2 is recommended for most cases.'),
      ],
    ]);

    // Restore the defaults behind the toggle when it is switched off, then
    // drop every default. Both prepended so they run BEFORE the core
    // theme-settings save, which is what writes $form_state's values into
    // THEME.settings. The drop is prepended first so it runs second, and
    // drops the defaults the reset just wrote (the apex_table order).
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
   * enters the form array, as apex_table's and apex_preloader's handlers
   * already do. The theme settings form carries no `#ajax` today.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    $prefix = SettingsKeyPrefix::forModule('apex_block');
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
   * Restores the defaults behind the block-title toggle when it is off.
   *
   * Core writes every posted value into THEME.settings and '#states' is
   * client-side only, so the hidden "Default Settings for New Blocks"
   * fieldset still posts; without this reset those values reappear when the
   * toggle is re-checked.
   *
   * The gated values are recoverable theme configuration, so this resets
   * rather than locks. The per-block `block__title_visibility` /
   * `block__title_tag` values are left alone;
   * ApexBlockHooks::syncLabelDisplayValidate() keeps `label_display` truthful.
   *
   * A toggle absent from the submitted values is skipped, so a form that
   * never carried it is not rewritten.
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
    foreach (BlockTitleVisibilityMigratorInterface::GATED_SETTINGS as $toggle => $gated) {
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
