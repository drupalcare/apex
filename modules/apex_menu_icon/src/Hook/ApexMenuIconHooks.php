<?php

declare(strict_types=1);

namespace Drupal\apex_menu_icon\Hook;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex_menu_icon\MenuIconManagerInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\menu_link_content\Entity\MenuLinkContent;

/**
 * Hook implementations for apex_menu_icon module.
 *
 * Form submit handlers and static storage functions stay in the .module file
 * because they are referenced by string name.
 */
final class ApexMenuIconHooks {

  /**
   * Constructs ApexMenuIconHooks.
   *
   * @param \Drupal\apex_menu_icon\MenuIconManagerInterface $iconManager
   *   The icon manager service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory (reads the enabled-menus opt-in list).
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The suite's inline CSS injector.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   The suite's shared color field builder.
   */
  public function __construct(
    private readonly MenuIconManagerInterface $iconManager,
    private readonly TranslationInterface $stringTranslation,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {}

  /**
   * Implements hook_preprocess_apex_menu().
   *
   * Attaches the icon style sheet only. It does not write `$item['icon']`:
   * `apex_menu` builds the icon through MenuIconProviderInterface, which calls
   * MenuIconManager, so the opt-in and the sanitizer are on the render path.
   *
   * Runs only because `apex_menu`'s suggestion hooks declare `base hook`
   * (Registry::completeSuggestion()).
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_apex_menu')]
  public function preprocessApexMenu(array &$variables): void {
    if (empty($variables['items'])) {
      return;
    }

    $menuName = $variables['menu_name'] ?? NULL;
    if ($menuName !== NULL
      && !in_array($menuName, $this->enabledMenus(), TRUE)
    ) {
      return;
    }

    // The opt-in cache tag is merged by `apex_menu` from this module's
    // cacheability, not here.
    $variables['#attached']['library'][] = 'apex_menu_icon/icon-front';
  }

  /**
   * Implements hook_preprocess_menu().
   *
   * Injects icon data into menu items for standard Drupal menu templates.
   *
   * Core's `menu.html.twig` family has no `item.props` snapshot and
   * `apex_menu`'s MenuItemProcessor never runs, so this hook is the only
   * writer of `$item['icon']` on this path.
   *
   * The opt-in cache tag is added before the early return so a menu rendered
   * while opted out is invalidated when it is opted back in.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (empty($variables['items'])) {
      return;
    }

    $variables['#cache']['tags'] = Cache::mergeTags(
      $variables['#cache']['tags'] ?? [],
      $this->iconManager->getCacheTags(),
    );

    $menuName = $variables['menu_name'] ?? NULL;
    if ($menuName !== NULL
      && !in_array($menuName, $this->enabledMenus(), TRUE)
    ) {
      return;
    }

    $this->processMenuItemIcons($variables['items'], 'menu__item');

    // Attach the icon front library.
    $variables['#attached']['library'][] = 'apex_menu_icon/icon-front';
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for menu_link_content_form.
   *
   * Adds icon settings fields to the menu link edit form.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_menu_link_content_form_alter')]
  public function formMenuLinkContentFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    /** @var \Drupal\menu_link_content\Entity\MenuLinkContent $menuLink */
    $menuLink = $formObject->getEntity();

    // Only offer icon controls on menus the site owner has opted in.
    if (!in_array($menuLink->getMenuName(), $this->enabledMenus(), TRUE)) {
      return;
    }

    // Get current values from the link field options.
    $linkItem = $menuLink->get('link')->first();
    $linkValue = $linkItem ? $linkItem->getValue() : [];
    $linkOptions = $linkValue['options'] ?? [];
    $iconData = $linkOptions['apex_icon'] ?? [];

    // Site defaults from the settings form; constants are the fallback.
    [$defaultPosition, $defaultSize] = $this->siteDefaults();

    $iconSvg = $iconData['svg'] ?? '';
    $iconPosition = $iconData['position'] ?? $defaultPosition;
    $iconHeight = $iconData['height'] ?? $iconData['size'] ?? $defaultSize;
    $iconWidth = $iconData['width'] ?? $iconData['size'] ?? $defaultSize;
    $iconColor = $iconData['color'] ?? '';

    $hasIcon = !empty($iconSvg);

    // Store original link options in form_state storage to preserve them.
    if (!$form_state->has('apex_original_link_options')) {
      $form_state->set('apex_original_link_options', $linkOptions);
    }

    // Icon settings details container with #tree for nested values.
    $form['icon_settings'] = [
      '#type' => 'details',
      '#title' => $this->stringTranslation->translate('Icon Settings'),
      '#open' => $hasIcon,
      '#weight' => 51,
      '#tree' => TRUE,
      '#attached' => [
        'library' => [
          'apex_menu_icon/icon-admin',
          'apex/admin-color-picker',
        ],
      ],
    ];

    // Icon SVG textarea (standalone row).
    $form['icon_settings']['svg'] = [
      '#type' => 'textarea',
      '#title' => $this->stringTranslation->translate('Icon SVG'),
      '#description' => $this->stringTranslation->translate('Paste SVG code for the icon. Use simple SVG without fixed colors for best results.'),
      '#default_value' => $iconSvg,
      '#rows' => 3,
    ];

    // Row 2: Position, height, width, color (responsive).
    $form['icon_settings']['row_2'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-icon-admin__row', 'apex-icon-admin__row--four-col'],
      ],
      '#states' => [
        'visible' => [
          ':input[name="icon_settings[svg]"]' => ['!value' => ''],
        ],
      ],
    ];

    // Icon position select.
    $form['icon_settings']['row_2']['position'] = [
      '#type' => 'select',
      '#title' => $this->stringTranslation->translate('Position'),
      '#options' => $this->iconManager->getAvailablePositions(),
      '#default_value' => $iconPosition,
      '#wrapper_attributes' => [
        'class' => ['apex-icon-admin__field', 'apex-icon-admin__field--position'],
      ],
    ];

    // Icon height (integer).
    $form['icon_settings']['row_2']['height'] = [
      '#type' => 'number',
      '#title' => $this->stringTranslation->translate('Height'),
      '#description' => $this->stringTranslation->translate('In pixels.'),
      '#field_suffix' => 'px',
      '#min' => MenuIconManagerInterface::MIN_ICON_DIMENSION,
      '#max' => MenuIconManagerInterface::MAX_ICON_DIMENSION,
      '#default_value' => $iconHeight,
      '#wrapper_attributes' => [
        'class' => ['apex-icon-admin__field', 'apex-icon-admin__field--height'],
      ],
    ];

    // Icon width (integer).
    $form['icon_settings']['row_2']['width'] = [
      '#type' => 'number',
      '#title' => $this->stringTranslation->translate('Width'),
      '#description' => $this->stringTranslation->translate('In pixels.'),
      '#field_suffix' => 'px',
      '#min' => MenuIconManagerInterface::MIN_ICON_DIMENSION,
      '#max' => MenuIconManagerInterface::MAX_ICON_DIMENSION,
      '#default_value' => $iconWidth,
      '#wrapper_attributes' => [
        'class' => ['apex-icon-admin__field', 'apex-icon-admin__field--width'],
      ],
    ];

    // No schema type or key: the color lives in the link field's `options`
    // map, which config schema does not describe. The builder's server-side
    // guard refuses anything but `#rrggbb`.
    $form['icon_settings']['row_2']['color'] = $this->colorFieldBuilder->build(
      $this->stringTranslation->translate('Color'),
      is_string($iconColor) ? $iconColor : '',
      properties: [
        '#placeholder' => '#000000',
      ],
      wrapperAttributes: [
        'class' => [
          'apex-icon-admin__field',
          'apex-icon-admin__field--color',
        ],
      ],
    );

    // Add submit handler BEFORE save to capture form values for presave hook.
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
      array_splice($submitHandlers, $saveIndex, 0, ['apex_menu_icon_form_submit']);
      $form['actions']['submit']['#submit'] = $submitHandlers;
    }
    else {
      array_unshift($form['actions']['submit']['#submit'], 'apex_menu_icon_form_submit');
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for menu_link_content.
   *
   * Applies icon settings after the link widget has finished processing.
   *
   * @param \Drupal\menu_link_content\Entity\MenuLinkContent $menuLink
   *   The menu link content entity being saved.
   */
  #[Hook('menu_link_content_presave')]
  public function menuLinkContentPresave(MenuLinkContent $menuLink): void {
    // Get entity ID as string (use 'new' for new entities).
    $entityId = $menuLink->id() ? (string) $menuLink->id() : 'new';
    $pending = apex_menu_icon_pending_data($entityId);

    if (!$pending) {
      return;
    }

    $settings = $pending['settings'] ?? [];
    $originalOptions = $pending['original_options'] ?? [];

    // Get current options using direct property access.
    $currentOptions = $menuLink->link->options ?? [];

    // Merge original options with current (widget may have cleared them).
    $options = array_merge($originalOptions, $currentOptions);

    // Check if icon should be removed (user cleared SVG).
    $removeIcon = $settings['_remove_icon'] ?? FALSE;

    if ($removeIcon) {
      unset($options['apex_icon']);
    }
    else {
      // Sanitize at the trust boundary so raw untrusted SVG never reaches
      // link.options; rendering re-sanitizes as defense in depth. Both use
      // the one shared parent SvgSanitizer (via the icon manager).
      $iconSvg = $this->iconManager->sanitizeSvg($settings['svg'] ?? '');

      if (!empty($iconSvg)) {
        [$defaultPosition, $defaultSize] = $this->siteDefaults();
        $options['apex_icon'] = [
          'svg' => $iconSvg,
          'position' => $settings['position'] ?? $defaultPosition,
          'height' => (int) ($settings['height'] ?? $defaultSize),
          'width' => (int) ($settings['width'] ?? $defaultSize),
          'color' => $this->iconManager->sanitizeColor(
            (string) ($settings['color'] ?? ''),
          ),
        ];
      }
    }

    // Set options using direct property assignment.
    $menuLink->link->options = $options;

    // Clear the pending data.
    apex_menu_icon_pending_data($entityId, NULL);
  }

  /**
   * Implements hook_form_FORM_ID_alter() for menu_edit_form.
   *
   * Adds the per-menu opt-in toggle. Icons are edited and rendered only for
   * menus enabled here; a fresh install enables none, so the module is inert
   * until a menu is opted in. Turning a menu off hides its icons without
   * deleting the stored data (re-enabling restores them).
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $form_id
   *   The form ID.
   */
  #[Hook('form_menu_edit_form_alter')]
  public function formMenuEditFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    $menuId = (string) $formObject->getEntity()->id();

    $form['apex_menu_icon_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->stringTranslation->translate('Enable APEX icons on this menu'),
      '#description' => $this->stringTranslation->translate('Allow SVG icons to be added to the links in this menu. Off by default.'),
      '#default_value' => in_array($menuId, $this->enabledMenus(), TRUE),
      '#weight' => 5,
    ];
    $form['actions']['submit']['#submit'][] = 'apex_menu_icon_menu_form_submit';
  }

  /**
   * Implements hook_page_attachments().
   *
   * Emits the two CSS-shaped display settings (icon gap, transitions).
   *
   * - Nothing is emitted at the default: the stylesheet's `apex.tokens`
   *   declaration owns it.
   * - Scoped to `.apex-menu__icon`, not `:root`, since only the icon span
   *   reads the properties.
   * - Emitted in `apex.components`, one layer above `apex.tokens`, so the
   *   owner's value wins by layer.
   *
   * The gap is clamped because config also arrives by import, which never
   * passes the form's #min/#max.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array.
   *
   * @param-out array<mixed> $attachments
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $config = $this->configFactory->get('apex_menu_icon.settings');

    $declarations = '';

    $gap = $config->get('icon_gap');
    if ($gap !== NULL && (int) $gap !== MenuIconManagerInterface::DEFAULT_ICON_GAP) {
      // Clamping cannot land back on the default, so no second check.
      $gap = max(
        MenuIconManagerInterface::MIN_ICON_GAP,
        min(MenuIconManagerInterface::MAX_ICON_GAP, (int) $gap),
      );
      $declarations .= '--apex-menu-icon-gap:' . $gap . 'px;';
    }

    $transitions = $config->get('enable_transitions');
    if ($transitions !== NULL
      && (bool) $transitions !== MenuIconManagerInterface::DEFAULT_ENABLE_TRANSITIONS
    ) {
      $declarations .= '--apex-menu-icon-transition:none;';
    }

    // The tags go on BEFORE the empty-declarations return: the default
    // state ("nothing to write") is itself a function of this config, and
    // without the tag the cached page would never learn the owner changed it.
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags($this->iconManager->getCacheTags());
    CacheableMetadata::createFromRenderArray($attachments)
      ->merge($cacheMetadata)
      ->applyTo($attachments);

    if ($declarations === '') {
      return;
    }

    $this->inlineCssInjector->inject(
      $attachments,
      '.apex-menu__icon{' . $declarations . '}',
      'apex_menu_icon',
      'display',
      'components',
    );
  }

  /**
   * Recursively processes menu items to add icon data.
   *
   * @param array<string, mixed> $items
   *   The menu items array.
   * @param string $classPrefix
   *   The CSS class prefix for icon modifiers, e.g. 'menu__item'.
   */
  private function processMenuItemIcons(
    array &$items,
    string $classPrefix,
  ): void {
    foreach ($items as &$item) {
      $menuLink = $item['original_link'] ?? NULL;

      if ($menuLink) {
        $metadata = $menuLink->getMetaData();
        $entityId = $metadata['entity_id'] ?? NULL;

        if ($entityId) {
          $menuLinkContent = $this->entityTypeManager
            ->getStorage('menu_link_content')
            ->load($entityId);
          if ($menuLinkContent) {
            // The opt-in lives in the manager, keyed by the entity's own
            // menu name, so it holds even when $variables carried none.
            $iconData = $this->iconManager
              ->getIconData($menuLinkContent);

            if ($iconData) {
              // Inline --apex-menu-icon-* style string is built by the
              // apex_menu_icon:icon SDC from width/height/color props;
              // preprocess passes the raw values only.
              $item['icon'] = $iconData;
              if (isset($item['attributes'])) {
                $item['attributes']->addClass(
                  $classPrefix . '--has-icon',
                );
                $item['attributes']->addClass(
                  $classPrefix . '--icon-'
                  . $iconData['position'],
                );
              }
            }
          }
        }
      }

      // Process child items recursively.
      if (!empty($item['below'])) {
        $this->processMenuItemIcons($item['below'], $classPrefix);
      }
    }
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name of the help page.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    if ($route_name !== 'help.page.apex_menu_icon') {
      return '';
    }

    $t = $this->stringTranslation;

    // A render array, so translators get whole strings, not markup fragments.
    return [
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('Adds customizable SVG icons to menu items with configurable position, size, and color. Edit any menu link to add an icon.'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        'paste' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Paste any SVG code directly onto a menu item'),
        ],
        'position' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Position icons before text, after text, or replace text entirely'),
        ],
        'sizing' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Configurable icon width, height, and color per menu item'),
        ],
      ],
    ];
  }

  /**
   * Returns the site-wide default icon position and size.
   *
   * The interface constants are the fallback for a config object written
   * before those keys existed.
   *
   * @return array{0: string, 1: int}
   *   The default position and the default size in pixels.
   */
  private function siteDefaults(): array {
    $config = $this->configFactory->get('apex_menu_icon.settings');

    $position = $config->get('default_position');
    $size = $config->get('default_size');

    return [
      is_string($position) && $position !== ''
        ? $position
        : MenuIconManagerInterface::DEFAULT_ICON_POSITION,
      $size !== NULL
        ? (int) $size
        : MenuIconManagerInterface::DEFAULT_ICON_SIZE,
    ];
  }

  /**
   * Returns the machine names of menus opted in to icons.
   *
   * @return array<int, string>
   *   Menu machine names from apex_menu_icon.settings:enabled_menus.
   */
  private function enabledMenus(): array {
    $enabled = $this->configFactory
      ->get('apex_menu_icon.settings')
      ->get('enabled_menus');
    return is_array($enabled) ? array_values($enabled) : [];
  }

}
