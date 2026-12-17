<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Service\MenuBadge;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Builds badge settings form fields for menu link content edit forms.
 *
 * @package Drupal\apex_menu_badge\Service\MenuBadge
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuBadgeFormBuilder implements MenuBadgeFormBuilderInterface {

  /**
   * The `#states` selector for the badge-type select.
   *
   * These fields sit at the top of the `menu_link_content_form` array, so
   * their input names come from `#parents` and begin at `badge_settings`; the
   * form ID is not a prefix. Pinned by
   * MenuBadgeOptInRenderTest::testEveryStatesSelectorNamesFieldTheLinkFormBuilds
   * via StatesSelectorAssertionTrait.
   */
  private const TYPE_SELECTOR = ':input[name="badge_settings[row_1][type]"]';

  /**
   * The `#states` selector for the badge-style select. See ::TYPE_SELECTOR.
   */
  private const STYLE_SELECTOR = ':input[name="badge_settings[row_2][style]"]';

  /**
   * Constructs a MenuBadgeFormBuilder.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   The suite's one color field.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TranslationInterface $stringTranslation,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildBadgeFields(array &$form, FormStateInterface $form_state, string $form_id): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    /** @var \Drupal\menu_link_content\Entity\MenuLinkContent $menuLink */
    $menuLink = $formObject->getEntity();

    // Only offer badge controls on menus the site owner has opted in.
    $enabledMenus = $this->configFactory
      ->get('apex_menu_badge.settings')
      ->get('enabled_menus') ?? [];
    if (!in_array($menuLink->getMenuName(), $enabledMenus, TRUE)) {
      return;
    }

    // Get current values from the link field options.
    $linkItem = $menuLink->get('link')->first();
    $linkValue = $linkItem ? $linkItem->getValue() : [];
    $linkOptions = $linkValue['options'] ?? [];
    $badgeData = $linkOptions['apex_badge'] ?? [];

    $badgeType = $badgeData['type'] ?? '';
    $customText = $badgeData['custom_text'] ?? '';
    $expiresDate = $badgeData['expires_date'] ?? $badgeData['expires'] ?? '';
    $expiresTime = $badgeData['expires_time'] ?? '';
    // A link with no style is "not specified per-item", so the select opens on
    // the site-wide `default_style`.
    $badgeStyle = $badgeData['style'] ?? MenuBadgeDefaults::resolveStyle(
      $this->configFactory->get('apex_menu_badge.settings')->get('default_style'),
    );
    $textSize = $badgeData['text_size'] ?? MenuBadgeDefaults::TEXT_SIZE;
    $bgColor = $badgeData['bg_color'] ?? '';
    $textColor = $badgeData['text_color'] ?? '';

    $hasBadge = !empty($badgeType);

    // Get site timezone for display.
    $siteTimezone = $this->configFactory->get('system.date')->get('timezone.default') ?: date_default_timezone_get();

    // Store original link options in form_state storage to preserve them.
    if (!$form_state->has('apex_original_link_options')) {
      $form_state->set('apex_original_link_options', $linkOptions);
    }

    // Badge settings details container with #tree for nested values.
    $form['badge_settings'] = [
      '#type' => 'details',
      '#title' => $this->stringTranslation->translate('Badge Settings'),
      '#open' => $hasBadge,
      '#weight' => 50,
      '#tree' => TRUE,
      '#attached' => [
        'library' => [
          'apex_menu_badge/badge-admin',
          'apex/admin-color-picker',
        ],
      ],
    ];

    $this->buildRow1($form, $badgeType, $expiresDate, $expiresTime, $siteTimezone);
    $this->buildCustomText($form, $customText);
    $this->buildRow2($form, $badgeStyle, $textSize, $bgColor, $textColor);
    $this->insertSubmitHandler($form);
  }

  /**
   * Builds row 1: badge type, expires date, expires time.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $badgeType
   *   The current badge type value.
   * @param string $expiresDate
   *   The current expiration date value.
   * @param string $expiresTime
   *   The current expiration time value.
   * @param string $siteTimezone
   *   The site timezone name for display.
   */
  private function buildRow1(array &$form, string $badgeType, string $expiresDate, string $expiresTime, string $siteTimezone): void {
    $form['badge_settings']['row_1'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-badge-admin__row', 'apex-badge-admin__row--three-col'],
      ],
    ];

    // Badge type select.
    $form['badge_settings']['row_1']['type'] = [
      '#type' => 'select',
      '#title' => $this->stringTranslation->translate('Badge'),
      '#description' => $this->stringTranslation->translate('Select a badge to display on this menu item.'),
      '#options' => [
        '' => $this->stringTranslation->translate('- None -'),
        'new' => $this->stringTranslation->translate('New'),
        'updated' => $this->stringTranslation->translate('Updated'),
        'sale' => $this->stringTranslation->translate('Sale'),
        'hot' => $this->stringTranslation->translate('Hot'),
        'popular' => $this->stringTranslation->translate('Popular'),
        'beta' => $this->stringTranslation->translate('Beta'),
        'coming_soon' => $this->stringTranslation->translate('Coming Soon'),
        'limited' => $this->stringTranslation->translate('Limited'),
        'featured' => $this->stringTranslation->translate('Featured'),
        'custom' => $this->stringTranslation->translate('Custom'),
      ],
      '#default_value' => $badgeType,
      '#wrapper_attributes' => [
        'class' => ['apex-badge-admin__field', 'apex-badge-admin__field--type'],
      ],
    ];

    // Badge expiration date.
    $form['badge_settings']['row_1']['expires_date'] = [
      '#type' => 'date',
      '#title' => $this->stringTranslation->translate('Expires Date'),
      '#description' => $this->stringTranslation->translate('Badge hides after this date.'),
      '#default_value' => $expiresDate,
      '#wrapper_attributes' => [
        'class' => ['apex-badge-admin__field', 'apex-menu-badge-admin__field--expires-date'],
      ],
    ];

    // Badge expiration time.
    $form['badge_settings']['row_1']['expires_time'] = [
      '#type' => 'textfield',
      '#title' => $this->stringTranslation->translate('Expires Time'),
      '#description' => $this->stringTranslation->translate('Optional. Default: 11:59 PM (@timezone)', ['@timezone' => $siteTimezone]),
      '#default_value' => $expiresTime,
      '#size' => 10,
      '#maxlength' => 8,
      '#placeholder' => '23:59',
      '#attributes' => [
        'pattern' => '^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$',
      ],
      '#wrapper_attributes' => [
        'class' => ['apex-badge-admin__field', 'apex-badge-admin__field--expires-time'],
      ],
    ];
  }

  /**
   * Builds the custom badge text field.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $customText
   *   The current custom text value.
   */
  private function buildCustomText(array &$form, string $customText): void {
    $form['badge_settings']['custom_text'] = [
      '#type' => 'textfield',
      '#title' => $this->stringTranslation->translate('Custom Badge Text'),
      '#description' => $this->stringTranslation->translate('Enter custom text when "Custom" badge type is selected (max 20 characters).'),
      '#maxlength' => 20,
      '#default_value' => $customText,
      '#states' => [
        'visible' => [
          self::TYPE_SELECTOR => ['value' => 'custom'],
        ],
      ],
    ];
  }

  /**
   * Builds row 2: style, text size, bg color, text color.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $badgeStyle
   *   The current badge style value.
   * @param int $textSize
   *   The current text size value.
   * @param string $bgColor
   *   The current background color value.
   * @param string $textColor
   *   The current text color value.
   */
  private function buildRow2(array &$form, string $badgeStyle, int $textSize, string $bgColor, string $textColor): void {
    $form['badge_settings']['row_2'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-badge-admin__row', 'apex-badge-admin__row--four-col'],
      ],
      '#states' => [
        'visible' => [
          self::TYPE_SELECTOR => ['!value' => ''],
        ],
      ],
    ];

    // Badge style select.
    $form['badge_settings']['row_2']['style'] = [
      '#type' => 'select',
      '#title' => $this->stringTranslation->translate('Badge Style'),
      '#options' => [
        'default' => $this->stringTranslation->translate('Default'),
        'pill' => $this->stringTranslation->translate('Pill'),
        'square' => $this->stringTranslation->translate('Square'),
        'outline' => $this->stringTranslation->translate('Outline'),
        'dot' => $this->stringTranslation->translate('Dot Only'),
      ],
      '#default_value' => $badgeStyle,
      '#wrapper_attributes' => [
        'class' => ['apex-badge-admin__field', 'apex-badge-admin__field--style'],
      ],
    ];

    // Badge text size (integer, min 6px).
    $form['badge_settings']['row_2']['text_size'] = [
      '#type' => 'number',
      '#title' => $this->stringTranslation->translate('Text Size'),
      '#description' => $this->stringTranslation->translate('In pixels.'),
      '#field_suffix' => 'px',
      '#min' => 6,
      '#max' => 32,
      '#default_value' => $textSize,
      '#wrapper_attributes' => [
        'class' => ['apex-badge-admin__field', 'apex-badge-admin__field--text-size'],
      ],
      '#states' => [
        'visible' => [
          self::STYLE_SELECTOR => ['!value' => 'dot'],
        ],
      ],
    ];

    // Both colors come from the shared builder, which owns the `pattern`, the
    // `apex-color-input` class, the picker wrapper and the `#element_validate`
    // hex guard. No schema type or key is passed: these are per-link editor
    // content in the `link` field's `options` map, which config schema does
    // not describe, so the builder's no-schema path applies and the
    // server-side guard refuses anything other than `#rrggbb`.
    $form['badge_settings']['row_2']['bg_color'] = $this->colorFieldBuilder->build(
      $this->stringTranslation->translate('Background'),
      $bgColor,
      properties: [
        '#placeholder' => '#6b7280',
      ],
      wrapperAttributes: [
        'class' => [
          'apex-badge-admin__field',
          'apex-badge-admin__field--bg-color',
        ],
      ],
    );

    $form['badge_settings']['row_2']['text_color'] = $this->colorFieldBuilder->build(
      $this->stringTranslation->translate('Text Color'),
      $textColor,
      properties: [
        '#placeholder' => '#ffffff',
        '#states' => [
          'visible' => [
            self::STYLE_SELECTOR => ['!value' => 'dot'],
          ],
        ],
      ],
      wrapperAttributes: [
        'class' => [
          'apex-badge-admin__field',
          'apex-badge-admin__field--text-color',
        ],
      ],
    );
  }

  /**
   * Inserts the badge submit handler before the entity save handler.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   */
  private function insertSubmitHandler(array &$form): void {
    $submitHandlers = $form['actions']['submit']['#submit'] ?? [];

    // Find the save handler.
    $saveIndex = FALSE;
    foreach ($submitHandlers as $index => $handler) {
      if ($handler === '::save' || (is_array($handler) && isset($handler[1]) && $handler[1] === 'save')) {
        $saveIndex = $index;
        break;
      }
    }

    if ($saveIndex !== FALSE) {
      array_splice($submitHandlers, $saveIndex, 0, ['apex_menu_badge_form_submit']);
      $form['actions']['submit']['#submit'] = $submitHandlers;
    }
    else {
      array_unshift($form['actions']['submit']['#submit'], 'apex_menu_badge_form_submit');
    }
  }

}
