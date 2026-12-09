<?php

declare(strict_types=1);

namespace Drupal\apex_share\EventSubscriber;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface;
use Drupal\apex_share\ApexShareDefaults;
use Drupal\apex_share\Service\Share\ShareLinkBuilderInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element\Checkboxes;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_share theme settings form integration.
 *
 * Adds share button configuration (platforms, content types, display options)
 * to the theme settings form under a dedicated Share Buttons accordion.
 * Priority 45 ensures it appears after core region settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_share\Service\Share\ShareLinkBuilderInterface $shareLinkBuilder
   *   The share link builder service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $schemaBounds
   *   Derives every bound this form shows from the config schema.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the custom-color field: pattern, picker wrapper, server-side hex
   *   check and the schema-derived `#maxlength`.
   * @param \Drupal\apex\Service\Form\Settings\SettingsDefaultDropperInterface $defaultDropper
   *   Keeps this module's defaults out of THEME.settings on save.
   * @param \Drupal\apex\Service\Config\SchemaDefaultsResolverInterface $schemaDefaults
   *   The merged schema's defaults: the dropper's map, with no new copy.
   */
  public function __construct(
    private readonly ShareLinkBuilderInterface $shareLinkBuilder,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly SchemaBoundResolverInterface $schemaBounds,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly SettingsDefaultDropperInterface $defaultDropper,
    private readonly SchemaDefaultsResolverInterface $schemaDefaults,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 45],
    ];
  }

  /**
   * Adds share settings to the theme settings form.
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

    $this->addShareSettings($form, $themeName);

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
   * any default; ApexShareDefaultsDriftTest pins schema == constant.
   *
   * The two checkboxes lists are first normalized to the sequence of checked
   * ids with core's Checkboxes::getCheckedCheckboxes(): the dropper compares
   * lists only, and the schema declares a sequence, not core's
   * `id => id|0` map. A list absent from the values (not on the form) is not
   * written.
   *
   * Not static, because it needs two services: the subscriber enters the
   * form array, as apex_a11y's and apex_table's handlers already do. The
   * theme settings form carries no `#ajax` today.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state, before core's save.
   */
  public function dropDefaultsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (ApexShareDefaults::LIST_SETTINGS as $key) {
      $value = $form_state->getValue($key);
      if (is_array($value)) {
        $form_state->setValue(
          $key,
          array_map(strval(...), Checkboxes::getCheckedCheckboxes($value)),
        );
      }
    }

    $prefix = SettingsKeyPrefix::forModule('apex_share');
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
   * Restores the defaults behind every share toggle that is switched off.
   *
   * '#states' visibility is client-side only, so a hidden field still posts
   * and would reappear when its toggle is re-checked. Gated values are theme
   * configuration, so they are reset rather than locked.
   *
   * A toggle is skipped when its key is absent from the submitted values.
   * Static because it needs no service; dropDefaultsSubmit() is the handler
   * that does.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function resetGatedSettingsSubmit(array &$form, FormStateInterface $form_state): void {
    foreach (ApexShareDefaults::gatedSettings() as $toggle => $gated) {
      if (!$form_state->hasValue($toggle) || $form_state->getValue($toggle)) {
        continue;
      }

      foreach ($gated as $setting => $default) {
        // Scalar gate required on every keyed traversal; never fires here.
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($setting)) {
          continue;
        }
        $form_state->setValue($setting, $default);
      }
    }
  }

  /**
   * Adds share button settings to the form.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addShareSettings(array &$form, string $themeName): void {
    if (!isset($form['apex_settings'])) {
      return;
    }

    // Create the Share Buttons accordion.
    $form['apex_settings']['share'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle($this->t('Share Buttons'), 'share'),
      '#group' => 'apex_settings',
      '#weight' => 55,
    ];

    // Vertical tabs container inside the accordion.
    $form['apex_settings']['share']['share_tabs'] = [
      '#type' => 'vertical_tabs',
    ];

    // --- Tab: Share Platforms ---
    $this->addPlatformsTab($form, $themeName);

    // --- Tab: Content Types ---
    $this->addContentTypesTab($form, $themeName);

    // --- Tab: Display Settings ---
    $this->addDisplayTab($form, $themeName);

    // --- Tab: Behavior ---
    $this->addBehaviorTab($form, $themeName);

    // --- Tab: Effects ---
    $this->addEffectsTab($form, $themeName);
  }

  /**
   * Adds the Share Platforms vertical tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addPlatformsTab(array &$form, string $themeName): void {
    $form['apex_settings']['share']['platforms'] = [
      '#type' => 'details',
      '#title' => $this->t('Share Platforms'),
      '#group' => 'share_tabs',
      '#id' => ApexFormLocation::SHARE_PLATFORMS->tabId(),
      '#weight' => -40,
    ];

    $tab = &$form['apex_settings']['share']['platforms'];

    $shareablePlatforms = $this->shareLinkBuilder->getShareablePlatforms();
    $enabledPlatforms = $this->setting('share__platforms_list', $themeName);

    $tab['share__platforms_list'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Share Platforms'),
      '#description' => $this->t('Select which social media platforms to show share buttons for.'),
      '#options' => $shareablePlatforms,
      '#default_value' => is_array($enabledPlatforms) ? $enabledPlatforms : [],
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_share'],
    ];
  }

  /**
   * Adds the Content Types vertical tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addContentTypesTab(array &$form, string $themeName): void {
    $form['apex_settings']['share']['content_types'] = [
      '#type' => 'details',
      '#title' => $this->t('Content Types'),
      '#group' => 'share_tabs',
      '#id' => ApexFormLocation::SHARE_CONTENT_TYPES->tabId(),
      '#weight' => -30,
    ];

    $tab = &$form['apex_settings']['share']['content_types'];

    $contentTypes = $this->getContentTypes();
    $enabledTypes = $this->setting('share__content_types_list', $themeName);

    $tab['share__content_types_list'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Content Types'),
      '#description' => $this->t("Select which content types display share buttons. After enabling, go to each content type's Manage Display to position the Share Buttons field."),
      '#options' => $contentTypes,
      '#default_value' => is_array($enabledTypes) ? $enabledTypes : [],
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_share'],
    ];
  }

  /**
   * Adds the Display Settings vertical tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addDisplayTab(array &$form, string $themeName): void {
    $form['apex_settings']['share']['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
      '#group' => 'share_tabs',
      '#id' => ApexFormLocation::SHARE_DISPLAY->tabId(),
      '#weight' => -20,
    ];

    $tab = &$form['apex_settings']['share']['display'];

    // --- Primary settings ---
    // Shape stays with Size / Fill Style / Color Mode, matching apex_social.
    $tab['share__style'] = [
      '#type' => 'select',
      '#title' => $this->t('Button Style'),
      '#description' => $this->t('How share buttons are displayed.'),
      '#options' => [
        'icon_only' => $this->t('Icon Only'),
        'icon_label' => $this->t('Icon + Label'),
        'label_only' => $this->t('Label Only'),
      ],
      '#default_value' => $this->setting('share__style', $themeName) ?? ApexShareDefaults::STYLE,
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__shape'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon Shape'),
      '#options' => [
        'circle' => $this->t('Circle'),
        'rounded' => $this->t('Rounded Square'),
        'square' => $this->t('Square'),
        'pill' => $this->t('Pill'),
      ],
      '#default_value' => $this->setting('share__shape', $themeName) ?? ApexShareDefaults::SHAPE,
      '#weight' => 55,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__heading'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Heading Text'),
      '#description' => $this->t('Optional heading displayed above share buttons (e.g., "Share this page"). Leave empty for no heading.'),
      '#default_value' => $this->setting('share__heading', $themeName) ?? ApexShareDefaults::HEADING,
      '#size' => 40,
      '#weight' => 30,
      '#attributes' => ['data-module' => 'apex_share'],
    ];
    // Derived from the config schema so form bounds never exceed storage.
    $tab['share__heading'] = $this->schemaBounds->applyStringBound(
      $tab['share__heading'],
      'apex_apex_share.theme_settings',
      'share__heading',
    );

    $tab['share__position'] = [
      '#type' => 'select',
      '#title' => $this->t('Position'),
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '<p>{{ intro }}</p><p><strong>{{ note_label }}</strong> {{ note }}</p>',
        '#context' => [
          'intro' => $this->t('Where to display the share buttons on the page.'),
          'note_label' => $this->t('Note:'),
          'note' => $this->t('Float Left, Float Right, and Bottom Bar are fixed-position layouts designed for ONE bar per page. They apply when the share pseudo-field is rendered in the canonical (full) view mode, or when the APEX Share block is placed. When the pseudo-field is enabled in a listing view mode (teaser, rss, search result, or any custom listing mode), the position is automatically switched to %inline so each rendered row carries its own inline bar instead of N fixed bars stacking at the same viewport edge.', ['%inline' => 'Inline']),
        ],
      ],
      '#options' => [
        'inline' => $this->t('Inline'),
        'float_left' => $this->t('Float Left'),
        'float_right' => $this->t('Float Right'),
        'bottom_bar' => $this->t('Bottom Bar'),
      ],
      '#default_value' => $this->setting('share__position', $themeName) ?? ApexShareDefaults::POSITION,
      '#weight' => 40,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    // --- Size & appearance ---
    $tab['share__size'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon Size'),
      '#options' => [
        'small' => $this->t('Small'),
        'medium' => $this->t('Medium'),
        'large' => $this->t('Large'),
      ],
      '#default_value' => $this->setting('share__size', $themeName) ?? ApexShareDefaults::SIZE,
      '#weight' => 50,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__fill'] = [
      '#type' => 'select',
      '#title' => $this->t('Fill Style'),
      '#options' => [
        'none' => $this->t('None (default)'),
        'solid' => $this->t('Solid'),
        'outline' => $this->t('Outline'),
      ],
      '#default_value' => $this->setting('share__fill', $themeName) ?? ApexShareDefaults::FILL,
      '#weight' => 60,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    // --- Color ---
    $tab['share__color_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Color Mode'),
      '#options' => [
        'brand' => $this->t(
          'Brand Colors (each icon uses its platform color)',
        ),
        'custom' => $this->t(
          'Custom Color (all icons use one color)',
        ),
      ],
      '#default_value' => $this->setting('share__color_mode', $themeName) ?? ApexShareDefaults::COLOR_MODE,
      '#weight' => 70,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    // The shared color field owns the pattern, picker, server-side hex check
    // and schema-derived `#maxlength`.
    $tab['share__custom_color'] = $this->colorFieldBuilder->build(
      $this->t('Custom Color'),
      $this->setting('share__custom_color', $themeName)
        ?? ApexShareDefaults::CUSTOM_COLOR,
      'apex_apex_share.theme_settings',
      'share__custom_color',
      properties: [
        '#description' => $this->t('Hex color value (e.g., #1877f2) applied to all share icons when Custom Color mode is selected.'),
        '#weight' => 80,
        '#states' => [
          'visible' => [
            ':input[name="share__color_mode"]' => ['value' => 'custom'],
          ],
        ],
      ],
      attributes: [
        'placeholder' => $this->t('Use brand colors'),
        'data-module' => 'apex_share',
      ],
    );

    $form['#attached']['library'][] = 'apex/admin-color-picker';

    // --- Position options (float positions only) ---
    $tab['share__float_visible_count'] = [
      '#type' => 'number',
      '#title' => $this->t('Visible Button Count'),
      '#description' => $this->t('Maximum number of visible buttons in float positions before showing a "more" toggle. Set higher than your total button count to disable the toggle.'),
      '#default_value' => $this->setting('share__float_visible_count', $themeName) ?? ApexShareDefaults::FLOAT_VISIBLE_COUNT,
      '#step' => 1,
      '#weight' => 90,
      '#attributes' => ['data-module' => 'apex_share'],
      '#states' => [
        'visible' => [
          ':input[name="share__position"]' => [
            ['value' => 'float_left'],
            ['value' => 'float_right'],
          ],
        ],
      ],
    ];
    // Derived from the config schema so form bounds never exceed storage.
    $tab['share__float_visible_count'] = $this->schemaBounds->applyNumericBound(
      $tab['share__float_visible_count'],
      'apex_apex_share.theme_settings',
      'share__float_visible_count',
    );

    $tab['share__float_breakpoint_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Switch to Bottom Bar on Mobile'),
      '#description' => $this->t('When enabled, float positions switch to bottom bar layout on narrow viewports.'),
      '#default_value' => $this->setting('share__float_breakpoint_on', $themeName) ?? ApexShareDefaults::FLOAT_BREAKPOINT_ON,
      '#weight' => 100,
      '#attributes' => ['data-module' => 'apex_share'],
      '#states' => [
        'visible' => [
          ':input[name="share__position"]' => [
            ['value' => 'float_left'],
            ['value' => 'float_right'],
          ],
        ],
      ],
    ];

    $tab['share__float_breakpoint_value'] = [
      '#type' => 'number',
      '#title' => $this->t('Mobile Breakpoint (px)'),
      '#description' => $this->t('Below this viewport width, float left/right positions switch to bottom bar layout.'),
      '#default_value' => $this->setting('share__float_breakpoint_value', $themeName) ?? ApexShareDefaults::FLOAT_BREAKPOINT_VALUE,
      '#step' => 1,
      '#field_suffix' => 'px',
      '#weight' => 110,
      '#attributes' => ['data-module' => 'apex_share'],
      '#states' => [
        'visible' => [
          ':input[name="share__position"]' => [
            ['value' => 'float_left'],
            ['value' => 'float_right'],
          ],
          ':input[name="share__float_breakpoint_on"]' => ['checked' => TRUE],
        ],
      ],
    ];
    // Derived from the config schema so form bounds never exceed storage.
    $tab['share__float_breakpoint_value'] = $this->schemaBounds->applyNumericBound(
      $tab['share__float_breakpoint_value'],
      'apex_apex_share.theme_settings',
      'share__float_breakpoint_value',
    );

    // --- Toggles ---
    $tab['share__tooltip_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Tooltips'),
      '#description' => $this->t('Display platform name tooltips on hover (icon-only mode). Not available in float left/right positions.'),
      '#default_value' => $this->setting('share__tooltip_on', $themeName) ?? ApexShareDefaults::TOOLTIP_ON,
      '#weight' => 120,
      '#attributes' => ['data-module' => 'apex_share'],
      '#states' => [
        'visible' => [
          ':input[name="share__style"]' => ['value' => 'icon_only'],
        ],
      ],
    ];

    $tab['share__separator_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Separator'),
      '#description' => $this->t('Display a visual separator between platform links and utility buttons.'),
      '#default_value' => $this->setting('share__separator_on', $themeName) ?? ApexShareDefaults::SEPARATOR_ON,
      '#weight' => 130,
      '#attributes' => ['data-module' => 'apex_share'],
    ];
  }

  /**
   * Adds the Behavior vertical tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addBehaviorTab(array &$form, string $themeName): void {
    $form['apex_settings']['share']['behavior'] = [
      '#type' => 'details',
      '#title' => $this->t('Behavior'),
      '#group' => 'share_tabs',
      '#id' => ApexFormLocation::SHARE_BEHAVIOR->tabId(),
      '#weight' => -10,
    ];

    $tab = &$form['apex_settings']['share']['behavior'];

    $tab['share__new_window_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Open Share Links in New Window'),
      '#description' => $this->t('When enabled, share links open in a new browser tab. Email links always open in the default mail client.'),
      '#default_value' => $this->setting('share__new_window_on', $themeName) ?? ApexShareDefaults::NEW_WINDOW_ON,
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__copy_link_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Copy Link Button'),
      '#description' => $this->t('Adds a button that copies the page URL to the clipboard.'),
      '#default_value' => $this->setting('share__copy_link_on', $themeName) ?? ApexShareDefaults::COPY_LINK_ON,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__web_share_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Web Share API'),
      '#description' => $this->t('When enabled and supported by the browser (typically mobile), shows a native share button that triggers the operating system share sheet.'),
      '#default_value' => $this->setting('share__web_share_on', $themeName) ?? ApexShareDefaults::WEB_SHARE_ON,
      '#weight' => 30,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__print_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Print Button'),
      '#description' => $this->t('Adds a button that triggers the browser print dialog.'),
      '#default_value' => $this->setting('share__print_on', $themeName) ?? ApexShareDefaults::PRINT_ON,
      '#weight' => 40,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__qrcode_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show QR Code Button'),
      '#description' => $this->t('Adds a button that generates a QR code for the current page URL.'),
      '#default_value' => $this->setting('share__qrcode_on', $themeName) ?? ApexShareDefaults::QRCODE_ON,
      '#weight' => 50,
      '#attributes' => ['data-module' => 'apex_share'],
    ];
  }

  /**
   * Adds the Effects vertical tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addEffectsTab(array &$form, string $themeName): void {
    $form['apex_settings']['share']['effects'] = [
      '#type' => 'details',
      '#title' => $this->t('Effects'),
      '#group' => 'share_tabs',
      '#id' => ApexFormLocation::SHARE_EFFECTS->tabId(),
      '#weight' => 0,
    ];

    $tab = &$form['apex_settings']['share']['effects'];

    $tab['share__entrance'] = [
      '#type' => 'select',
      '#title' => $this->t('Entrance Animation'),
      '#description' => $this->t('Animation when share buttons first appear in the viewport.'),
      '#options' => [
        'none' => $this->t('None'),
        'fade' => $this->t('Fade In'),
        'slide' => $this->t('Slide Up'),
      ],
      '#default_value' => $this->setting('share__entrance', $themeName) ?? ApexShareDefaults::ENTRANCE,
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__hover'] = [
      '#type' => 'select',
      '#title' => $this->t('Hover Effect'),
      '#description' => $this->t('Visual effect when hovering over share buttons.'),
      '#options' => [
        'scale' => $this->t('Scale'),
        'bounce' => $this->t('Bounce'),
        'lift' => $this->t('Lift'),
        'glow' => $this->t('Glow'),
      ],
      '#default_value' => $this->setting('share__hover', $themeName) ?? ApexShareDefaults::HOVER,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_share'],
    ];

    $tab['share__scroll_toggle_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide on Scroll Down'),
      '#description' => $this->t('Automatically hide share buttons when scrolling down and show on scroll up. Only applies to floating and bottom bar positions.'),
      '#default_value' => $this->setting('share__scroll_toggle_on', $themeName) ?? ApexShareDefaults::SCROLL_TOGGLE_ON,
      '#weight' => 30,
      '#attributes' => ['data-module' => 'apex_share'],
      '#states' => [
        'visible' => [
          ':input[name="share__position"]' => [
            ['value' => 'float_left'],
            ['value' => 'float_right'],
            ['value' => 'bottom_bar'],
          ],
        ],
      ],
    ];
  }

  /**
   * Reads a theme setting for the given theme.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return mixed
   *   The stored setting value, or NULL when unset.
   */
  private function setting(string $key, string $themeName): mixed {
    return $this->themeSettingsProvider->getSetting($key, $themeName);
  }

  /**
   * Gets all available content types.
   *
   * @return array<string, string>
   *   An associative array of content type machine names to labels.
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
