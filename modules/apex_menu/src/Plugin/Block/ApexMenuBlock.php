<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Plugin\Block;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_menu\ApexMenuDefaults;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\system\Plugin\Derivative\SystemMenuBlock;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a configurable APEX Menu block.
 *
 * Displays menus with configurable type (basic, standard, sidebar, mega),
 * interaction mode (click, hover) and responsive breakpoints. Every menu is a
 * W3C APG disclosure navigation with its keyboard support built in.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
#[Block(
  id: 'apex_menu_block',
  admin_label: new TranslatableMarkup('APEX Menu'),
  category: new TranslatableMarkup('APEX'),
  deriver: SystemMenuBlock::class,
)]
final class ApexMenuBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The style dimension settings, as [config key, form element key] pairs.
   *
   * The form builds one dimension field per entry and blockSubmit() reads (or
   * resets) the same set, so the two sides cannot cover different fields. A
   * test asserts the emitted form matches this list.
   *
   * @var list<array{0: string, 1: string}>
   */
  private const DIMENSION_FIELDS = [
    ['menu__style_font_size', 'font_size_dimension', '--apex-menu-font-size'],
    [
      'menu__style_padding_block',
      'padding_block_dimension',
      '--apex-menu-padding-block',
    ],
    [
      'menu__style_padding_block_nested',
      'padding_nested_dimension',
      '--apex-menu-padding-block-nested',
    ],
  ];

  /**
   * The style color settings, as [config key, CSS custom property] pairs.
   *
   * Each property is a region variable the menu style sheets already read, so
   * an instance override is a narrower declaration of the same variable.
   *
   * @var list<array{0: string, 1: string}>
   */
  private const COLOR_FIELDS = [
    ['menu__style_text_color', '--r-menu-text'],
    ['menu__style_bg_color', '--r-menu-background'],
    ['menu__style_hover_color', '--r-menu-background-hover'],
    ['menu__style_hover_text_color', '--r-menu-text-hover'],
  ];

  /**
   * Constructs a ApexMenuBlock instance.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Menu\MenuLinkTreeInterface $menuLinkTree
   *   The menu link tree service.
   * @param \Drupal\Core\Menu\MenuActiveTrailInterface $menuActiveTrail
   *   The active menu trail service.
   * @param \Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface $menuTypeManager
   *   The menu type manager service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The SVG sanitizer service.
   * @param \Drupal\apex\Service\Security\CssColorSanitizerInterface $cssColorSanitizer
   *   The CSS color sanitizer service.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer, used to clamp the emitted style lengths.
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the four menu color fields, including the server-side hex check
   *   this block form never had.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly MenuLinkTreeInterface $menuLinkTree,
    private readonly MenuActiveTrailInterface $menuActiveTrail,
    private readonly MenuTypeManagerInterface $menuTypeManager,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly CssColorSanitizerInterface $cssColorSanitizer,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('menu.link_tree'),
      $container->get('menu.active_trail'),
      $container->get('apex_menu.type_manager'),
      $container->get('apex.security.svg_sanitizer'),
      $container->get('apex.security.css_color_sanitizer'),
      $container->get('apex.security.css_dimension_sanitizer'),
      $container->get('apex.form.dimension_field_builder'),
      $container->get('apex.form.color_field_builder'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default block configuration values, keyed by setting name.
   */
  public function defaultConfiguration(): array {
    $speeds = ApexMenuDefaults::ANIMATION_SPEED_MS;
    $largeDefault = $speeds['menu__animation_speed_large']['default'];
    $smallDefault = $speeds['menu__animation_speed_small']['default'];

    return [
      // Defaults for the clamped enumerations come from ApexMenuDefaults so
      // the form fallback and the clamp agree.
      'menu__type' => ApexMenuDefaults::MENU_TYPE,
      'menu__interaction_mode' => 'click',
      'menu__breakpoint' => ApexMenuDefaults::BREAKPOINT,
      'menu__animation_speed_large' => $largeDefault,
      'menu__animation_speed_small' => $smallDefault,
      'menu__alignment' => 'center',
      'menu__expand_direction' => 'right',
      'menu__mega_layout' => 'mega-1-1',
      'menu__mega_level2_headers_on' => FALSE,
      'menu__hide_arrows_on' => FALSE,
      'menu__sidebar_fold_on' => FALSE,
      'menu__first_link_image_on' => FALSE,
      'menu__first_link_svg' => '',
      'menu__first_link_label' => '',
      'menu__first_link_width' => 32,
      'menu__first_link_height' => 32,
      'menu__first_link_external_on' => FALSE,
      'menu__debug_enabled_on' => FALSE,
      'menu__level' => 1,
      'menu__depth' => 0,
      'menu__expand_all_items_on' => TRUE,
      'menu__active_trail_class_on' => TRUE,
      // Menu style settings (dimension fields with unit). The value/unit pair
      // and the px bounds share one owner — see ApexMenuDefaults.
      'menu__style_font_size' => ApexMenuDefaults::STYLE_DIMENSION_VALUE,
      'menu__style_font_size_unit' => ApexMenuDefaults::STYLE_DIMENSION_UNIT,
      'menu__style_padding_block' => ApexMenuDefaults::STYLE_DIMENSION_VALUE,
      'menu__style_padding_block_unit' => ApexMenuDefaults::STYLE_DIMENSION_UNIT,
      'menu__style_padding_block_nested' => ApexMenuDefaults::STYLE_DIMENSION_VALUE,
      'menu__style_padding_block_nested_unit' => ApexMenuDefaults::STYLE_DIMENSION_UNIT,
      'menu__style_text_color' => '',
      'menu__style_bg_color' => '',
      'menu__style_hover_color' => '',
      'menu__style_hover_text_color' => '',
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array<string, mixed>
   *   The block configuration form array.
   */
  public function blockForm(
    $form,
    FormStateInterface $form_state,
  ): array {
    $form = parent::blockForm($form, $form_state);
    $config = $this->configuration;

    // Block intro text.
    $form['intro'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('Configure this APEX Menu block. Choose the menu type, interaction mode, responsive behavior, and other options.') . '</p>',
      '#weight' => -100,
    ];

    // Vertical tabs container.
    $form['settings_tabs'] = [
      '#type' => 'vertical_tabs',
      '#parents' => ['settings_tabs'],
      '#attached' => [
        'library' => [
          'core/drupal.vertical-tabs',
          'apex_menu/admin',
          'apex/admin-color-picker',
          // The shared px/rem dimension field: its CSS color-codes the unit
          // and its one generic behavior does the toggle/convert/clamp.
          'apex/admin-dimension',
        ],
        // Type capabilities: the admin behavior hides elements whose
        // capability the selected type lacks.
        'drupalSettings' => [
          'apexMenu' => [
            'typeCapabilities' => $this->menuTypeManager->getTypeCapabilities(),
          ],
        ],
      ],
    ];

    $this->buildFormTabMenuDisplay($form, $config);
    $this->buildFormTabMenuStyle($form, $config);
    $this->buildFormTabResponsive($form, $config);
    $this->buildFormTabLayout($form, $config);
    $this->buildFormTabMegaMenu($form, $config);
    $this->buildFormTabExtraFeatures($form, $config);
    $this->buildFormTabDeveloper($form, $config);
    $this->buildFormTabMenuLevels($form, $config);

    return $form;
  }

  /**
   * Builds the Menu Display tab form elements.
   *
   * Adds menu type selector (basic, standard, sidebar,
   * mega) and interaction mode (click, hover) fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabMenuDisplay(
    array &$form,
    array $config,
  ): void {
    $form['menu_display'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu Display'),
      '#group' => 'settings_tabs',
      '#open' => TRUE,
    ];

    $form['menu_display']['menu__type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Menu Type'),
      '#options' => $this->menuTypeManager->getMenuTypes(),
      '#default_value' => $config['menu__type'],
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '{% for item in items %}<strong>{{ item.label }}:</strong> {{ item.text }}{% if not loop.last %}<br>{% endif %}{% endfor %}',
        '#context' => [
          'items' => [
            [
              'label' => $this->t('Basic'),
              'text' => $this->t('Simple CSS-only hover dropdowns, no JavaScript required.'),
            ],
            [
              'label' => $this->t('Standard'),
              'text' => $this->t('Responsive horizontal menu with hamburger toggle on mobile and flyout dropdowns on desktop.'),
            ],
            [
              'label' => $this->t('Sidebar'),
              'text' => $this->t('Slide-out vertical navigation panel, ideal for off-canvas menus.'),
            ],
            [
              'label' => $this->t('Mega Menu'),
              'text' => $this->t('Full-width grid-based dropdown panels with multi-column layouts.'),
            ],
          ],
        ],
      ],
      '#required' => TRUE,
    ];

    $form['menu_display']['menu__interaction_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Interaction Mode'),
      '#options' => $this->menuTypeManager->getInteractionModes(),
      '#default_value' => $config['menu__interaction_mode'],
      '#description' => [
        '#type' => 'inline_template',
        '#template' => '{% for item in items %}<strong>{{ item.label }}:</strong> {{ item.text }}{% if not loop.last %}<br>{% endif %}{% endfor %}',
        '#context' => [
          'items' => [
            [
              'label' => $this->t('Click to Open'),
              'text' => $this->t('Submenus open when clicked/tapped. Better for touch devices and accessibility.'),
            ],
            [
              'label' => $this->t('Hover to Open'),
              'text' => $this->t('Submenus open on mouse hover (desktop only). On mobile, falls back to click behavior.'),
            ],
          ],
        ],
      ],
      '#states' => $this->visibleForCapability(
        MenuTypeManagerInterface::CAP_INTERACTION,
      ),
    ];
  }

  /**
   * Builds the Menu Style tab form elements.
   *
   * Adds dimension fields (font size, padding) and color
   * fields (text, background, hover) with toggle.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabMenuStyle(
    array &$form,
    array $config,
  ): void {
    $form['menu_style'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu Style'),
      '#group' => 'settings_tabs',
    ];

    // -- Dimensions details wrapper --
    // The toggle is derived from the stored values; unchecking deletes them
    // (see blockSubmit).
    $hasCustomDimensions = !empty($config['menu__style_font_size'])
      || !empty($config['menu__style_padding_block'])
      || !empty($config['menu__style_padding_block_nested']);

    $form['menu_style']['dimensions'] = [
      '#type' => 'details',
      '#title' => $this->t('Dimensions'),
      '#open' => TRUE,
      '#description' => $this->t('Customize font size and padding. Set to 0 for theme defaults.'),
    ];

    $form['menu_style']['dimensions']['custom_dimensions_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Apply custom dimensions to this menu'),
      '#default_value' => $hasCustomDimensions,
      '#description' => $this->t('Check this box to override the theme font size and padding for this menu instance. Unchecking it clears the values below and restores the theme defaults.'),
    ];

    $form['menu_style']['dimensions']['dimensions_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-grid apex-admin-grid--3col'],
      ],
      '#states' => [
        'visible' => [
          ':input[name="settings[menu_style][dimensions][custom_dimensions_on]"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $dimRow = &$form['menu_style']['dimensions']['dimensions_row'];
    $dimRow['font_size_dimension'] = $this->buildDimensionField(
      'menu__style_font_size',
      $this->t('Font Size'),
      $this->t('Set to 0 for theme default (fluid scale).'),
      $config,
    );

    $dimRow['padding_block_dimension'] = $this->buildDimensionField(
      'menu__style_padding_block',
      $this->t('Item Padding'),
      $this->t('Vertical padding for top-level items. 0 = default.'),
      $config,
    );

    $dimRow['padding_nested_dimension'] = $this->buildDimensionField(
      'menu__style_padding_block_nested',
      $this->t('Nested Padding'),
      $this->t('Vertical padding for dropdown items. 0 = default.'),
      $config,
    );

    // -- Colors details wrapper (collapsed by default) --
    // Derived from the stored values of every color field.
    $hasCustomColors = FALSE;
    foreach (self::COLOR_FIELDS as [$colorKey]) {
      $hasCustomColors = $hasCustomColors || !empty($config[$colorKey]);
    }

    $form['menu_style']['colors'] = [
      '#type' => 'details',
      '#title' => $this->t('Colors'),
      '#open' => TRUE,
    ];

    $form['menu_style']['colors']['custom_colors_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Apply custom colors to this menu'),
      '#default_value' => $hasCustomColors,
      '#description' => $this->t('Check this box to override the theme color defaults for this menu instance.'),
    ];

    $form['menu_style']['colors']['colors_row'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-color__fields-grid', 'apex-menu-colors-row'],
        'data-apex-menu-colors' => 'wrapper',
      ],
      '#states' => [
        'visible' => [
          ':input[name="settings[menu_style][colors][custom_colors_on]"]' => ['checked' => TRUE],
        ],
      ],
    ];

    // The shared color field: pattern, picker wrapper, `#maxlength` from this
    // block's schema, and a server-side hex check.
    $colorsRow = &$form['menu_style']['colors']['colors_row'];
    $colorsRow['menu__style_text_color'] = $this->colorFieldBuilder->build(
      $this->t('Text Color'),
      $config['menu__style_text_color'],
      'block.settings.apex_menu_block:*',
      'menu__style_text_color',
      properties: ['#description' => $this->t('Color for links, buttons, and SVG icons.')],
      wrapperAttributes: ['class' => ['apex-color-field__wrapper--menu']],
    );

    $colorsRow['menu__style_bg_color'] = $this->colorFieldBuilder->build(
      $this->t('Background'),
      $config['menu__style_bg_color'],
      'block.settings.apex_menu_block:*',
      'menu__style_bg_color',
      properties: ['#description' => $this->t('Background color for menu bar and submenus.')],
      wrapperAttributes: ['class' => ['apex-color-field__wrapper--menu']],
    );

    $colorsRow['menu__style_hover_color'] = $this->colorFieldBuilder->build(
      $this->t('Hover Background'),
      $config['menu__style_hover_color'],
      'block.settings.apex_menu_block:*',
      'menu__style_hover_color',
      properties: ['#description' => $this->t('Background color on hover for links and buttons.')],
      wrapperAttributes: ['class' => ['apex-color-field__wrapper--menu']],
    );

    $colorsRow['menu__style_hover_text_color']
      = $this->colorFieldBuilder->build(
      $this->t('Hover Text'),
      $config['menu__style_hover_text_color'],
      'block.settings.apex_menu_block:*',
      'menu__style_hover_text_color',
      properties: ['#description' => $this->t('Text and icon color on hover. Without it a hovered item changes background only.')],
      wrapperAttributes: ['class' => ['apex-color-field__wrapper--menu']],
    );
  }

  /**
   * Builds the Responsive Behavior tab form elements.
   *
   * Adds mobile breakpoint selector and animation speed
   * fields for large and small screens.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabResponsive(
    array &$form,
    array $config,
  ): void {
    $form['responsive'] = [
      '#type' => 'details',
      '#title' => $this->t('Responsive Behavior'),
      '#group' => 'settings_tabs',
      // #states cannot hide a vertical tab's link; the admin behavior does,
      // from this attribute.
      '#attributes' => [
        'data-apex-menu-requires' => MenuTypeManagerInterface::CAP_RESPONSIVE,
      ],
    ];

    $form['responsive']['menu__breakpoint'] = [
      '#type' => 'select',
      '#title' => $this->t('Mobile Breakpoint'),
      '#options' => $this->menuTypeManager->getBreakpointOptions(),
      '#default_value' => $config['menu__breakpoint'],
      '#description' => $this->t('Screen width at which the menu switches between mobile and desktop layouts. Below this width: hamburger menu with vertical accordion. Above this width: horizontal menubar with dropdowns.'),
    ];

    // Both speed fields render against ApexMenuDefaults::ANIMATION_SPEED_MS,
    // which build() also clamps by.
    $speeds = ApexMenuDefaults::ANIMATION_SPEED_MS;
    $largeBounds = $speeds['menu__animation_speed_large'];
    $smallBounds = $speeds['menu__animation_speed_small'];

    // The large-screen speed is not offered in hover mode: above the
    // breakpoint CSS alone reveals a hover menu (`!important` display/height
    // in breakpoints/*/*.css), so calculateDuration() never runs. The small
    // field stays, since below the breakpoint hover falls back to click
    // handlers (smallScreenActions in apex-menu.js). Hidden, not reset: a
    // mode has no off position and the value stays valid for the other mode.
    $notHover = [
      ':input[name="settings[menu_display][menu__interaction_mode]"]' => [
        '!value' => 'hover',
      ],
    ];

    $largeDesc = $this->t('Animation speed in milliseconds per submenu item for desktop/large screens. Recommended: 30-80ms. Users with reduced motion preferences will see instant transitions.');
    $form['responsive']['menu__animation_speed_large'] = [
      '#type' => 'number',
      '#title' => $this->t('Animation Speed - Large Screen (ms per item)'),
      '#default_value' => $config['menu__animation_speed_large'],
      '#min' => $largeBounds['min'],
      '#max' => $largeBounds['max'],
      '#step' => 5,
      '#description' => $largeDesc,
      '#field_suffix' => $this->t('ms'),
      '#states' => ['visible' => $notHover],
    ];

    // Mega note: carries the field above's hover condition as well as its own.
    $form['responsive']['animation_speed_large_mega_note'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['description', 'form-item__description']],
      '#states' => [
        'visible' => $notHover + [
          ':input[name="settings[menu_display][menu__type]"]' => ['value' => 'mega'],
        ],
      ],
      'note' => [
        '#markup' => '<em>' . $this->t('For Mega Menu: This animates the panel reveal, not individual items. Max: @max ms.', ['@max' => $largeBounds['max']]) . '</em>',
      ],
    ];

    // Animation speed - small screen.
    $form['responsive']['menu__animation_speed_small'] = [
      '#type' => 'number',
      '#title' => $this->t('Animation Speed - Small Screen (ms per item)'),
      '#default_value' => $config['menu__animation_speed_small'],
      '#min' => $smallBounds['min'],
      '#max' => $smallBounds['max'],
      '#step' => 5,
      '#description' => $this->t('Animation speed in milliseconds per submenu item for mobile/small screens. Recommended: 30-80ms. Users with reduced motion preferences will see instant transitions.'),
      '#field_suffix' => $this->t('ms'),
    ];
  }

  /**
   * Builds the Layout Options tab form elements.
   *
   * Adds menu alignment and submenu expand direction
   * selectors with type-dependent visibility.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabLayout(
    array &$form,
    array $config,
  ): void {
    $form['layout'] = [
      '#type' => 'details',
      '#title' => $this->t('Layout Options'),
      '#group' => 'settings_tabs',
    ];

    $form['layout']['menu__alignment'] = [
      '#type' => 'select',
      '#title' => $this->t('Menu Alignment'),
      '#options' => $this->menuTypeManager->getAlignmentOptions(),
      '#default_value' => $config['menu__alignment'],
      '#description' => $this->t('Horizontal alignment of top-level menu items on desktop. %start Align to the left (or right in RTL). %center Center the menu items. %end Align to the right (or left in RTL). %space_between Distribute items evenly across the full width. Does not apply to Sidebar type.', [
        '%start' => 'Start:',
        '%center' => 'Center:',
        '%end' => 'End:',
        '%space_between' => 'Space Between:',
      ]),
      '#states' => $this->visibleForCapability(
        MenuTypeManagerInterface::CAP_ALIGNMENT,
      ),
    ];

    $form['layout']['menu__expand_direction'] = [
      '#type' => 'select',
      '#title' => $this->t('Submenu Expand Direction'),
      '#options' => $this->menuTypeManager->getExpandDirections(),
      '#default_value' => $config['menu__expand_direction'],
      '#description' => $this->t('Direction flyout submenus open on desktop. %expand_right Nested submenus fly out to the right. %expand_left Nested submenus fly out to the left. Useful when menu is positioned on the right side of the page. Applies to Basic and Standard types only (Mega uses full-width panels).', [
        '%expand_right' => 'Expand Right:',
        '%expand_left' => 'Expand Left:',
      ]),
      '#states' => $this->visibleForCapability(
        MenuTypeManagerInterface::CAP_EXPAND_DIRECTION,
      ),
    ];

    // Every field in this tab is capability-gated, so for a type that has
    // neither the tab itself is empty and must go too.
    $form['layout']['#attributes']['data-apex-menu-requires'] = implode(' ', [
      MenuTypeManagerInterface::CAP_ALIGNMENT,
      MenuTypeManagerInterface::CAP_EXPAND_DIRECTION,
    ]);
  }

  /**
   * Builds a "#states" rule showing an element only where it means something.
   *
   * The list of menu types is derived from the capability map rather than
   * typed out, so the form and the applicable-to rules cannot drift: adding a
   * capability to a type in MenuTypeManager immediately reveals its settings.
   *
   * @param string $capability
   *   The capability the element needs (a MenuTypeManagerInterface::CAP_*).
   *
   * @return array<string, mixed>
   *   A "#states" array making the element visible for the types that have it.
   */
  private function visibleForCapability(string $capability): array {
    $values = [];
    foreach ($this->menuTypeManager->getTypeCapabilities() as $type => $caps) {
      if (in_array($capability, $caps, TRUE)) {
        $values[] = ['value' => $type];
      }
    }

    return [
      'visible' => [
        ':input[name="settings[menu_display][menu__type]"]' => $values,
      ],
    ];
  }

  /**
   * Builds the Mega Menu Options tab form elements.
   *
   * Adds mega menu layout selector and level 2 headers
   * toggle. Tab visibility controlled by admin JS.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabMegaMenu(
    array &$form,
    array $config,
  ): void {
    $form['mega_menu'] = [
      '#type' => 'details',
      '#title' => $this->t('Mega Menu Options'),
      '#group' => 'settings_tabs',
      '#attributes' => [
        'data-apex-menu-requires' => MenuTypeManagerInterface::CAP_MEGA_LAYOUT,
      ],
    ];

    $form['mega_menu']['menu__mega_layout'] = [
      '#type' => 'select',
      '#title' => $this->t('Mega Menu Layout'),
      '#options' => $this->menuTypeManager->getMegaMenuLayouts(),
      '#default_value' => $config['menu__mega_layout'],
      '#description' => $this->t('Grid column layout for mega panel content on desktop. Numbers represent relative column widths. Example: "2 Columns - 67%, 33%" creates two columns where the first takes 2/3 width. Level 2 menu items become column headers, with their children displayed below.'),
    ];

    $form['mega_menu']['menu__mega_level2_headers_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Style Level 2 as Headers'),
      '#default_value' => $config['menu__mega_level2_headers_on'],
      '#description' => $this->t('When enabled, level 2 items inside mega panels display with a bottom border separator, visually distinguishing them as column headers from their child items below.'),
    ];
  }

  /**
   * Builds the Extra Features tab form elements.
   *
   * Adds hide arrows toggle and first-link-as-image
   * settings including SVG, label, dimensions, and
   * external link options.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabExtraFeatures(
    array &$form,
    array $config,
  ): void {
    $form['extras'] = [
      '#type' => 'details',
      '#title' => $this->t('Extra Features'),
      '#group' => 'settings_tabs',
    ];

    $form['extras']['menu__hide_arrows_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Hide Dropdown Arrows'),
      '#default_value' => $config['menu__hide_arrows_on'],
      '#description' => $this->t('Hides the dropdown arrow icons (▼) on top-level menu items that have children. %scope Only applies when using "Hover to Open" interaction mode on screens above the mobile breakpoint. In hover mode, users discover dropdowns by hovering, so arrows are optional. On mobile or in click mode, arrows remain visible to indicate expandable items.', ['%scope' => 'Hover mode + Desktop only:']),
      '#states' => [
        'visible' => [
          ':input[name="settings[menu_display][menu__type]"]' => [
            ['value' => 'standard'],
            ['value' => 'mega'],
          ],
          ':input[name="settings[menu_display][menu__interaction_mode]"]' => ['value' => 'hover'],
        ],
      ],
    ];

    $form['extras']['menu__sidebar_fold_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Fold on small screens'),
      '#default_value' => $config['menu__sidebar_fold_on'] ?? FALSE,
      '#description' => $this->t('Below the breakpoint, the menu is closed behind a button with the block title (or "Section menu"), so the page content is not pushed down. Above the breakpoint the menu shows as usual.'),
      '#states' => [
        'visible' => [
          ':input[name="settings[menu_display][menu__type]"]' => ['value' => 'sidebar'],
        ],
      ],
    ];

    $this->buildFormTabExtraFeaturesFirstLink(
      $form,
      $config,
    );
  }

  /**
   * Builds first-link-as-image fields in extras tab.
   *
   * Adds SVG icon textarea, accessibility label,
   * width/height dimensions, and open-in-new-tab toggle.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabExtraFeaturesFirstLink(
    array &$form,
    array $config,
  ): void {
    // First Link as Image settings.
    $form['extras']['menu__first_link_image_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Display First Link as Image'),
      '#default_value' => $config['menu__first_link_image_on'],
      '#description' => $this->t('Replaces the visual display of the first menu item with a custom SVG icon. The link URL and behavior come from the first menu item itself. Useful for adding a home icon, logo, or brand mark as the first menu item.'),
    ];

    // Group all first-link-as-image sub-fields.
    $imageOn = ':input[name="settings[extras][menu__first_link_image_on]"]';
    $form['extras']['first_link_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('First Link Image Settings'),
      '#open' => TRUE,
      '#states' => [
        'visible' => [
          $imageOn => ['checked' => TRUE],
        ],
      ],
    ];

    $fls = &$form['extras']['first_link_settings'];
    $fls['menu__first_link_svg'] = [
      '#type' => 'textarea',
      '#title' => $this->t('SVG Icon'),
      '#default_value' => $config['menu__first_link_svg'],
      '#description' => $this->t('Paste the SVG code for this icon. The SVG should use %fill for color inheritance. Recommended size: 24x24 or 32x32 pixels.', ['%fill' => 'fill="currentColor"']),
      '#rows' => 4,
    ];

    // Container for label and dimensions on same row.
    $fls['first_link_dimensions'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-menu__first-image-dimensions'],
      ],
    ];

    $dims = &$fls['first_link_dimensions'];
    $dims['menu__first_link_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Accessibility Label'),
      '#default_value' => $config['menu__first_link_label'],
      '#description' => $this->t('Screen reader text for the icon link. If empty, uses the original menu item title.'),
      '#maxlength' => 128,
    ];

    $dims['menu__first_link_height'] = [
      '#type' => 'number',
      '#title' => $this->t('Height'),
      '#default_value' => $config['menu__first_link_height'],
      '#min' => ApexMenuDefaults::INTEGER_RANGES['menu__first_link_height']['min'],
      '#max' => ApexMenuDefaults::INTEGER_RANGES['menu__first_link_height']['max'],
      '#field_suffix' => 'px',
    ];

    $dims['menu__first_link_width'] = [
      '#type' => 'number',
      '#title' => $this->t('Width'),
      '#default_value' => $config['menu__first_link_width'],
      '#min' => ApexMenuDefaults::INTEGER_RANGES['menu__first_link_width']['min'],
      '#max' => ApexMenuDefaults::INTEGER_RANGES['menu__first_link_width']['max'],
      '#field_suffix' => 'px',
    ];

    $fls['menu__first_link_external_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Open in New Tab'),
      '#default_value' => $config['menu__first_link_external_on'],
      '#description' => $this->t('Opens the first link in a new browser tab. Adds %target and %rel attributes.', [
        '%target' => 'target="_blank"',
        '%rel' => 'rel="noopener noreferrer"',
      ]),
    ];
  }

  /**
   * Builds the Developer Options tab form elements.
   *
   * Adds debug mode toggle for JavaScript console
   * commands and verbose event logging.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabDeveloper(
    array &$form,
    array $config,
  ): void {
    $form['developer'] = [
      '#type' => 'details',
      '#title' => $this->t('Developer Options'),
      '#group' => 'settings_tabs',
    ];

    $form['developer']['menu__debug_enabled_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Debug Mode'),
      '#default_value' => $config['menu__debug_enabled_on'],
      // The command names restate globals owned by
      // js/debug/apex-menu-debugger.js; ApexMenuDebugCommandDriftTest pins
      // them.
      '#description' => $this->t('Loads the JavaScript debug library for troubleshooting menu behavior. The library records menu events automatically; these console commands read them. @report() prints a state summary, @validate() checks every menu for inconsistent ARIA and tabindex, and @debug exposes the raw log (@debug.logs(), @debug.conflicts(), @debug.components()). Disable in production to reduce page weight.', [
        '@report' => 'apexMenuReport',
        '@validate' => 'apexValidateState',
        '@debug' => 'apexDebug',
      ]),
    ];
  }

  /**
   * Builds the Menu Levels tab form elements.
   *
   * Adds initial menu level, maximum depth, and expand
   * all items toggle.
   *
   * @param array<string, mixed> &$form
   *   The form array to modify.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabMenuLevels(
    array &$form,
    array $config,
  ): void {
    $form['menu_levels'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu Levels'),
      '#group' => 'settings_tabs',
    ];

    $form['menu_levels']['menu__level'] = [
      '#type' => 'number',
      '#title' => $this->t('Initial menu level'),
      '#default_value' => $config['menu__level'],
      '#min' => ApexMenuDefaults::INTEGER_RANGES['menu__level']['min'],
      '#max' => ApexMenuDefaults::INTEGER_RANGES['menu__level']['max'],
      '#description' => $this->t('Which level of the menu hierarchy to start displaying. Level 1 shows the full menu. Level 2 shows only children of the currently active top-level item (useful for secondary navigation).'),
    ];

    $form['menu_levels']['menu__depth'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum depth'),
      '#default_value' => $config['menu__depth'],
      '#min' => ApexMenuDefaults::INTEGER_RANGES['menu__depth']['min'],
      '#max' => ApexMenuDefaults::INTEGER_RANGES['menu__depth']['max'],
      '#description' => $this->t('How many levels deep to display from the initial level. Set to 0 for unlimited depth. Example: Initial level 1 with depth 2 shows top-level items and their immediate children only.'),
    ];

    $form['menu_levels']['menu__expand_all_items_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Expand all menu items'),
      '#default_value' => $config['menu__expand_all_items_on'],
      '#description' => $this->t('When enabled, all menu items with children will be expandable regardless of their individual "Show as expanded" setting in the menu admin. Recommended for most menu types.'),
    ];

    // Mirrors core's SystemMenuBlock option of the same name (stored there
    // inverted, as ignore_active_trail).
    $form['menu_levels']['menu__active_trail_class_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Add a CSS class to ancestors of the current page'),
      '#default_value' => $config['menu__active_trail_class_on'] ?? TRUE,
      '#description' => $this->t('Adds a CSS class to parent menu links when the current page is in the menu. This has a performance cost; it is always on when the menu starts below level 1 or does not expand all items, because those menus need the current page to decide what to show.'),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    // Menu Display settings.
    $this->configuration['menu__type'] = $form_state->getValue(['menu_display', 'menu__type']);
    $this->configuration['menu__interaction_mode'] = $form_state->getValue(['menu_display', 'menu__interaction_mode']);

    // Menu Style — dimension fields (checked = custom dimensions enabled).
    // Unchecking deletes the stored values: #states is client-side only, so
    // hidden inputs still post and would reappear on re-check.
    $customDimensionsOn = (bool) $form_state->getValue([
      'menu_style', 'dimensions', 'custom_dimensions_on',
    ]);

    foreach (self::DIMENSION_FIELDS as [$name, $element]) {
      if ($customDimensionsOn) {
        $this->configuration[$name] = (float) $form_state->getValue([
          'menu_style', 'dimensions', 'dimensions_row', $element, 'inputs',
          $name,
        ]);
        $this->configuration[$name . '_unit'] = $form_state->getValue([
          'menu_style', 'dimensions', 'dimensions_row', $element, 'inputs',
          $name . '_unit',
        ]) ?? ApexMenuDefaults::STYLE_DIMENSION_UNIT;
      }
      else {
        $this->configuration[$name] = ApexMenuDefaults::STYLE_DIMENSION_VALUE;
        $this->configuration[$name . '_unit'] = ApexMenuDefaults::STYLE_DIMENSION_UNIT;
      }
    }

    // Menu Style — color fields (flipped: checked = custom colors enabled).
    $customColorsOn = (bool) $form_state->getValue(['menu_style', 'colors', 'custom_colors_on']);

    foreach (self::COLOR_FIELDS as [$colorKey]) {
      $this->configuration[$colorKey] = $customColorsOn
        ? ($form_state->getValue([
          'menu_style', 'colors', 'colors_row', $colorKey,
        ]) ?? '')
        : '';
    }

    // Responsive settings.
    $this->configuration['menu__breakpoint'] = $form_state->getValue(['responsive', 'menu__breakpoint']);
    $this->configuration['menu__animation_speed_large'] = (int) ($form_state->getValue([
      'responsive', 'menu__animation_speed_large',
    ]) ?? 50);
    $this->configuration['menu__animation_speed_small'] = (int) ($form_state->getValue([
      'responsive', 'menu__animation_speed_small',
    ]) ?? 50);

    // Layout settings.
    $this->configuration['menu__alignment'] = $form_state->getValue(['layout', 'menu__alignment']);
    $this->configuration['menu__expand_direction'] = $form_state->getValue(['layout', 'menu__expand_direction']);

    // Mega menu settings.
    $this->configuration['menu__mega_layout'] = $form_state->getValue(['mega_menu', 'menu__mega_layout']);
    $this->configuration['menu__mega_level2_headers_on'] = (bool) $form_state->getValue([
      'mega_menu', 'menu__mega_level2_headers_on',
    ]);

    // Extras settings.
    $this->configuration['menu__hide_arrows_on'] = (bool) $form_state->getValue([
      'extras', 'menu__hide_arrows_on',
    ]);
    $this->configuration['menu__sidebar_fold_on'] = (bool) $form_state->getValue([
      'extras', 'menu__sidebar_fold_on',
    ]);
    $this->configuration['menu__first_link_image_on'] = (bool) $form_state->getValue([
      'extras', 'menu__first_link_image_on',
    ]);

    // When first-link-as-image is unchecked, revert sub-fields to defaults.
    if ($this->configuration['menu__first_link_image_on']) {
      $rawSvg = $form_state->getValue([
        'extras', 'first_link_settings', 'menu__first_link_svg',
      ]) ?? '';
      // Sanitize user-entered SVG to prevent XSS (defense in depth).
      $this->configuration['menu__first_link_svg'] = !empty($rawSvg)
        ? $this->svgSanitizer->sanitize($rawSvg)
        : '';
      $this->configuration['menu__first_link_label'] = $form_state->getValue([
        'extras', 'first_link_settings', 'first_link_dimensions', 'menu__first_link_label',
      ]) ?? '';
      $this->configuration['menu__first_link_width'] = ApexMenuDefaults::clampInteger('menu__first_link_width', $form_state->getValue([
        'extras', 'first_link_settings', 'first_link_dimensions', 'menu__first_link_width',
      ]));
      $this->configuration['menu__first_link_height'] = ApexMenuDefaults::clampInteger('menu__first_link_height', $form_state->getValue([
        'extras', 'first_link_settings', 'first_link_dimensions', 'menu__first_link_height',
      ]));
      $this->configuration['menu__first_link_external_on'] = (bool) $form_state->getValue([
        'extras', 'first_link_settings', 'menu__first_link_external_on',
      ]);
    }
    else {
      $this->configuration['menu__first_link_svg'] = '';
      $this->configuration['menu__first_link_label'] = '';
      $this->configuration['menu__first_link_width'] = ApexMenuDefaults::INTEGER_RANGES['menu__first_link_width']['default'];
      $this->configuration['menu__first_link_height'] = ApexMenuDefaults::INTEGER_RANGES['menu__first_link_height']['default'];
      $this->configuration['menu__first_link_external_on'] = FALSE;
    }

    // Developer settings.
    $this->configuration['menu__debug_enabled_on'] = (bool) $form_state->getValue([
      'developer', 'menu__debug_enabled_on',
    ]);

    // Menu levels settings.
    foreach (['menu__level', 'menu__depth'] as $key) {
      $this->configuration[$key] = ApexMenuDefaults::clampInteger(
        $key,
        $form_state->getValue(['menu_levels', $key]),
      );
    }
    $this->configuration['menu__expand_all_items_on'] = (bool) $form_state->getValue([
      'menu_levels', 'menu__expand_all_items_on',
    ]);
    $this->configuration['menu__active_trail_class_on'] = (bool) $form_state->getValue([
      'menu_levels', 'menu__active_trail_class_on',
    ]);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The menu render array.
   */
  public function build(): array {
    $menuName = $this->getDerivativeId();
    $config = $this->configuration;

    // Follows core's SystemMenuBlock.php:151-158. A bare MenuTreeParameters
    // has `expandedParents = []`, which builds the whole tree
    // (MenuTreeParameters.php:46,50; MenuTreeStorage.php:917), so limiting to
    // links marked expanded needs getCurrentRouteMenuTreeParameters().
    $level = ApexMenuDefaults::clampInteger('menu__level', $config['menu__level']);
    $depth = ApexMenuDefaults::clampInteger('menu__depth', $config['menu__depth']);

    if ($config['menu__expand_all_items_on']) {
      $parameters = new MenuTreeParameters();
      // As core's SystemMenuBlock::shouldSetActiveTrail(): the trail can only
      // be skipped when it changes nothing but the ancestor class.
      if (($config['menu__active_trail_class_on'] ?? TRUE) || $level !== 1) {
        $parameters->setActiveTrail(
          $this->menuActiveTrail->getActiveTrailIds($menuName),
        );
      }
    }
    else {
      // Already carries the active trail.
      $parameters = $this->menuLinkTree
        ->getCurrentRouteMenuTreeParameters($menuName);
    }

    // Level and depth are clamped above as well as on submit: a config import
    // reaches these settings with no form involved.
    $parameters->setMinDepth($level);

    if ($depth > 0) {
      $maxFromConfig = $level + $depth - 1;
      $parameters->setMaxDepth(min($maxFromConfig, $this->menuLinkTree->maxDepth()));
    }

    // As core's SystemMenuBlock::build(): a menu starting below level 1 shows
    // only the current page's branch, and nothing when the page is not in it.
    if ($level > 1) {
      if (count($parameters->activeTrail) < $level) {
        return [];
      }
      $trail = array_reverse(array_values($parameters->activeTrail));
      $parameters->setRoot($trail[$level - 1])->setMinDepth(1);
      if ($depth > 0) {
        // With a root, MenuTreeStorage::loadTreeData() adds the root's depth
        // (level - 1) to both limits, so the maximum is relative: $depth.
        // Core's SystemMenuBlock uses "level - 1 + depth - 1", which is only
        // right at level 2; from level 3 it showed extra levels (measured: a
        // level 4, depth 1 bar opened the current item's children).
        $parameters->setMaxDepth(min($depth, $this->menuLinkTree->maxDepth() - $level + 1));
      }
    }

    $tree = $this->menuLinkTree->load($menuName, $parameters);

    // Apply manipulators.
    $manipulators = [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ];

    $tree = $this->menuLinkTree->transform($tree, $manipulators);

    // Build the menu.
    $build = $this->menuLinkTree->build($tree);

    if (empty($build['#items'])) {
      return [];
    }

    // Type and breakpoint are clamped to the shipped sets before anything
    // derives from them (see MenuTypeManagerInterface::normalizeType()); every
    // consumer below reads these locals, so the clamp cannot be bypassed.
    $menuType = $this->menuTypeManager
      ->normalizeType((string) $config['menu__type']);
    $interactionMode = $config['menu__interaction_mode'];
    $breakpoint = $this->menuTypeManager
      ->normalizeBreakpoint((string) $config['menu__breakpoint']);

    $build['#theme'] = 'apex_menu';
    $build['#menu_type'] = $menuType;
    $build['#menu_name'] = $menuName;
    $build['#interaction_mode'] = $interactionMode;
    $build['#breakpoint'] = $breakpoint;
    $build['#hide_arrows'] = $config['menu__hide_arrows_on'];
    // Only the sidebar type folds; the others have their own small-screen
    // toggle.
    $build['#sidebar_fold'] = $menuType === 'sidebar' && !empty($config['menu__sidebar_fold_on']);
    $build['#fold_label'] = trim((string) ($this->configuration['label_display'] ?? '')) !== ''
      ? (string) ($this->configuration['label'] ?? '')
      : '';
    $build['#alignment'] = $config['menu__alignment'];
    $build['#expand_direction'] = $config['menu__expand_direction'];
    $build['#mega_layout'] = $config['menu__mega_layout'];
    $build['#mega_level2_headers'] = $config['menu__mega_level2_headers_on'];
    $build['#first_link_image_on'] = $config['menu__first_link_image_on'];
    // Re-sanitize user-entered SVG on output (defense in depth).
    $firstLinkSvg = $config['menu__first_link_svg'];
    $build['#first_link_svg'] = !empty($firstLinkSvg)
      ? $this->svgSanitizer->sanitize($firstLinkSvg)
      : '';
    $build['#first_link_label'] = $config['menu__first_link_label'];
    $build['#first_link_width'] = ApexMenuDefaults::clampInteger('menu__first_link_width', $config['menu__first_link_width']);
    $build['#first_link_height'] = ApexMenuDefaults::clampInteger('menu__first_link_height', $config['menu__first_link_height']);
    $build['#first_link_external_on'] = $config['menu__first_link_external_on'];

    // Build inline style from menu style settings (value + unit). A zero (the
    // default) means "inherit the theme's own size", so the declaration is
    // omitted entirely rather than emitted as 0. Every length is allowlisted
    // and clamped against the same bounds the settings form renders.
    $styleParts = [];
    foreach (self::DIMENSION_FIELDS as [$name, , $property]) {
      if (empty($config[$name])) {
        continue;
      }
      $length = $this->buildStyleLength($name, $config);
      if ($length !== '') {
        $styleParts[] = $property . ': ' . $length;
      }
    }
    // Color values are stored raw (client-side pattern validation only), so
    // sanitize each through the canonical CSS color guard before it reaches an
    // inline custom property. Invalid values are dropped, not emitted.
    foreach (self::COLOR_FIELDS as [$colorKey, $property]) {
      if (empty($config[$colorKey])) {
        continue;
      }
      $color = $this->cssColorSanitizer
        ->sanitize((string) $config[$colorKey]);
      if ($color !== NULL) {
        $styleParts[] = $property . ': ' . $color;
      }
    }
    $build['#menu_style'] = !empty($styleParts) ? implode('; ', $styleParts) : '';

    // Attach appropriate library.
    $library = $this->menuTypeManager->getLibraryName($menuType, $interactionMode);
    $build['#attached']['library'][] = $library;

    // Attach breakpoint library (not needed for basic menu type).
    if ($menuType !== 'basic') {
      $build['#attached']['library'][] = 'apex_menu/type-' . $menuType . '-bp-' . $breakpoint;
    }

    // The optional navigation keys of the W3C APG disclosure navigation
    // (arrows, Home, End) are part of every menu.
    $build['#attached']['library'][] = 'apex_menu/keyboard';

    if ($build['#sidebar_fold']) {
      $build['#attached']['library'][] = 'apex_menu/sidebar-fold';
    }

    // Attach debug library if enabled.
    if (!empty($config['menu__debug_enabled_on'])) {
      $build['#attached']['library'][] = 'apex_menu/debug';
      $build['#attached']['drupalSettings']['apexMenu']['debug'] = TRUE;
    }

    // Animation values ride on the <nav>, not drupalSettings: they are per
    // block, and two blocks can share a menu name (apex_theme ships two on
    // `main`), so menu-keyed settings would let the last one rendered win. The
    // JS resolves the owner with closest('[data-menu-name]').
    $build['#animation_speed_large'] = ApexMenuDefaults::animationSpeed(
      'menu__animation_speed_large',
      $config['menu__animation_speed_large'] ?? NULL,
    );
    $build['#animation_speed_small'] = ApexMenuDefaults::animationSpeed(
      'menu__animation_speed_small',
      $config['menu__animation_speed_small'] ?? NULL,
    );
    $build['#animation_max_duration'] = ApexMenuDefaults::maxDuration($menuType);

    // Add cache metadata.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheContexts(['url.path']);
    $cacheMetadata->addCacheTags(['config:system.menu.' . $menuName]);
    CacheableMetadata::createFromRenderArray($build)
      ->merge($cacheMetadata)
      ->applyTo($build);

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    $menuName = $this->getDerivativeId();
    return Cache::mergeTags(parent::getCacheTags(), ['config:system.menu.' . $menuName]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['url.path', 'url.query_args']);
  }

  /**
   * Builds one px/rem style dimension field through the shared builder.
   *
   * The shared builder owns the markup and range attributes; this module owns
   * only the numbers (ApexMenuDefaults). buildGroup() is used because the
   * value input keeps the bare config key, not the "{name}_value" convention.
   *
   * @param string $name
   *   The value config key (e.g. 'menu__style_font_size'); the unit lives at
   *   the same key suffixed '_unit'.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The field label.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The field description.
   * @param array<string, mixed> $config
   *   The block configuration values.
   *
   * @return array<string, mixed>
   *   The dimension field render array.
   */
  private function buildDimensionField(
    string $name,
    string|TranslatableMarkup $label,
    string|TranslatableMarkup $description,
    array $config,
  ): array {
    $value = $config[$name] ?? ApexMenuDefaults::STYLE_DIMENSION_VALUE;
    $unit = $config[$name . '_unit'] ?? ApexMenuDefaults::STYLE_DIMENSION_UNIT;

    return $this->dimensionFieldBuilder->buildGroup(
      $label,
      $description,
      [
        $name => [
          'label' => $this->t('Value'),
          'value' => is_numeric($value)
            ? (float) $value
            : ApexMenuDefaults::STYLE_DIMENSION_VALUE,
          'properties' => ['#title_display' => 'invisible'],
        ],
      ],
      $name . '_unit',
      is_string($unit) ? $unit : ApexMenuDefaults::STYLE_DIMENSION_UNIT,
      ApexMenuDefaults::dimensionRange($name),
    );
  }

  /**
   * Clamps a stored style dimension into a CSS length, or drops it.
   *
   * The stored pair is untrusted (config import can bypass the form) and goes
   * into an inline custom property, so the unit is allowlisted to px/rem and
   * the value clamped to the bounds the form renders (ApexMenuDefaults).
   *
   * @param string $name
   *   The value config key (e.g. 'menu__style_font_size').
   * @param array<string, mixed> $config
   *   The block configuration values.
   *
   * @return string
   *   A canonical "<number><unit>" length, or an empty string when the stored
   *   pair is unusable and the declaration must be dropped.
   */
  private function buildStyleLength(string $name, array $config): string {
    $value = $config[$name] ?? NULL;
    $unit = $config[$name . '_unit'] ?? NULL;

    if (!is_numeric($value)) {
      return '';
    }

    $cssUnit = is_string($unit) && $unit !== ''
      ? $unit
      : ApexMenuDefaults::STYLE_DIMENSION_UNIT;
    $range = ApexMenuDefaults::dimensionRange($name);

    return $this->cssDimensionSanitizer->sanitizeLength(
      $value . $cssUnit,
      ['px', 'rem'],
      $range->minFor($cssUnit),
      $range->maxFor($cssUnit),
      '',
    );
  }

}
