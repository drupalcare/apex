<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Template\Attribute;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface;
use Drupal\apex_menu\Service\Menu\MenuIconProviderInterface;
use Drupal\apex_menu\Service\Menu\MenuItemProcessorInterface;
use Drupal\apex_menu\Service\Menu\MenuItemPropsBuilderInterface;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;

/**
 * Hook implementations for apex_menu module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 */
final class ApexMenuHooks {

  /**
   * Constructs ApexMenuHooks.
   *
   * @param \Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface $menuTypeManager
   *   The menu type manager service.
   * @param \Drupal\apex_menu\Service\Menu\MenuItemProcessorInterface $menuItemProcessor
   *   The menu item processor service.
   * @param \Drupal\apex_menu\Service\Menu\MenuItemPropsBuilderInterface $itemPropsBuilder
   *   The menu item props builder.
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   The current path stack.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface|null $badgeProvider
   *   The module that owns badge data, or NULL when none is installed.
   *   Injected here for its cacheability only — the payload is built inside
   *   MenuItemProcessor.
   * @param \Drupal\apex_menu\Service\Menu\MenuIconProviderInterface|null $iconProvider
   *   The module that owns icon data, or NULL when none is installed. Injected
   *   here for its cacheability only — the payload is built inside
   *   MenuItemProcessor.
   */
  public function __construct(
    private readonly MenuTypeManagerInterface $menuTypeManager,
    private readonly MenuItemProcessorInterface $menuItemProcessor,
    private readonly MenuItemPropsBuilderInterface $itemPropsBuilder,
    private readonly CurrentPathStack $currentPath,
    private readonly TranslationInterface $stringTranslation,
    private readonly ?MenuBadgeProviderInterface $badgeProvider = NULL,
    private readonly ?MenuIconProviderInterface $iconProvider = NULL,
  ) {}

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
    if ($route_name !== 'help.page.apex_menu') {
      return '';
    }

    $t = $this->stringTranslation;

    // A render array, so no markup is concatenated onto translated strings.
    // The colon is a child of the strong, not its #suffix: HtmlTag appends
    // #suffix after the closing tag (HtmlTag.php:113). The leading space is
    // #prefix because concatenating onto a TranslatableMarkup flattens it. The
    // colon stays untranslated: punctuation between two whole catalog entries.
    $items = [
      'types' => [
        $t->translate('Menu Types'),
        $t->translate('Basic, Standard (with hamburger), Sidebar (slide-out), and Mega Menu (grid-based).'),
      ],
      'interaction' => [
        $t->translate('Interaction Modes'),
        $t->translate('Click or Hover to open submenus.'),
      ],
      'responsive' => [
        $t->translate('Responsive'),
        $t->translate('Configurable breakpoints for mobile behavior.'),
      ],
      'keyboard' => [
        $t->translate('Keyboard Navigation'),
        $t->translate('Follows the W3C disclosure navigation pattern on every menu: Tab, Enter, Space and Escape, plus arrow keys, Home and End.'),
      ],
    ];

    $features = [
      '#type' => 'html_tag',
      '#tag' => 'ul',
    ];
    foreach ($items as $key => [$label, $description]) {
      $features[$key] = [
        '#type' => 'html_tag',
        '#tag' => 'li',
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          '#value' => $label,
          'colon' => [
            '#plain_text' => ':',
          ],
        ],
        'description' => [
          '#markup' => $description,
          '#prefix' => ' ',
        ],
      ];
    }

    return [
      'about_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $t->translate('About'),
      ],
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('The APEX Menu module provides configurable menu blocks for the APEX theme with the following features:'),
      ],
      'features' => $features,
    ];
  }

  /**
   * Implements hook_theme().
   *
   * The four menu-type entries declare `base hook` because every rendered
   * menu is a suggestion (::themeSuggestionsApexMenu()) and core inherits a
   * base hook's preprocess list only into a suggestion that names one
   * (Registry::completeSuggestion()); otherwise other modules'
   * `hook_preprocess_apex_menu()` never run.
   *
   * Only `preprocess_apex_menu` is implemented; adding the `__{type}` variants
   * would run ::preprocessApexMenu() twice per render.
   *
   * @return array<string, array<string, mixed>>
   *   An associative array of theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(): array {
    $base = [
      'variables' => [
        'items' => [],
        'menu_name' => NULL,
        'menu_type' => 'standard',
        'interaction_mode' => 'click',
        'breakpoint' => '992',
        'hide_arrows' => FALSE,
        'sidebar_fold' => FALSE,
        'fold_label' => '',
        'alignment' => 'center',
        'expand_direction' => 'right',
        'mega_layout' => 'mega-1-1',
        'mega_level2_headers' => FALSE,
        'first_link_image_on' => FALSE,
        'first_link_svg' => '',
        'first_link_label' => '',
        'first_link_width' => 32,
        'first_link_height' => 32,
        'first_link_external_on' => FALSE,
        'menu_style' => '',
        'attributes' => [],
      ],
    ];

    return [
      'apex_menu' => $base + [
        'template' => 'apex-menu',
      ],
      'apex_menu__basic' => $base + [
        'template' => 'apex-menu--basic',
        'base hook' => 'apex_menu',
      ],
      'apex_menu__standard' => $base + [
        'template' => 'apex-menu--standard',
        'base hook' => 'apex_menu',
      ],
      'apex_menu__sidebar' => $base + [
        'template' => 'apex-menu--sidebar',
        'base hook' => 'apex_menu',
      ],
      'apex_menu__mega' => $base + [
        'template' => 'apex-menu--mega',
        'base hook' => 'apex_menu',
      ],
      // Block template with nav wrapper (like Drupal's system-menu-block).
      'block__apex_menu_block' => [
        'template' => 'block--apex-menu-block',
        'base hook' => 'block',
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for block templates.
   *
   * @param array<int|string, string|array<string, string>> $suggestions
   *   An array of theme suggestions, passed by reference. Core has not yet
   *   stripped the '__DEPRECATED' key at this point (ThemeManager.php:224
   *   runs after the alter hooks), so this is not a plain list of strings.
   * @param array<string, mixed> $variables
   *   An array of variables passed to the theme hook.
   *
   * @param-out array<mixed> $suggestions
   */
  #[Hook('theme_suggestions_block_alter')]
  public function themeSuggestionsBlockAlter(array &$suggestions, array $variables): void {
    // Add block template suggestion for apex_menu_block.
    if (isset($variables['elements']['#plugin_id']) && str_starts_with($variables['elements']['#plugin_id'], 'apex_menu_block:')) {
      $suggestions[] = 'block__apex_menu_block';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK().
   *
   * @param array<string, mixed> $variables
   *   An array of variables passed to the theme hook.
   *
   * @return list<string>
   *   An array of theme suggestions.
   */
  #[Hook('theme_suggestions_apex_menu')]
  public function themeSuggestionsApexMenu(array $variables): array {
    $suggestions = [];

    if (!empty($variables['menu_type'])) {
      $suggestions[] = 'apex_menu__' . $variables['menu_type'];
    }

    if (!empty($variables['menu_name'])) {
      $menuName = str_replace('-', '_', $variables['menu_name']);
      $suggestions[] = 'apex_menu__' . $menuName;

      if (!empty($variables['menu_type'])) {
        $suggestions[] = 'apex_menu__' . $variables['menu_type'] . '__' . $menuName;
      }
    }

    return $suggestions;
  }

  /**
   * Implements hook_preprocess_apex_menu().
   *
   * Provides variables needed by inner menu templates.
   * Note: Config classes (breakpoint, alignment, etc.) are now on the block
   * wrapper via preprocessBlockApexMenuBlock().
   *
   * @param array<string, mixed> $variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_apex_menu')]
  public function preprocessApexMenu(array &$variables): void {
    $menuType = $variables['menu_type'] ?? 'standard';

    // Mega menu classes - used by mega template for internal UL structure.
    $isMega = $menuType === 'mega';
    $variables['megamenu'] = $isMega ? 'apex-menu__megamenu' : '';
    $variables['sub_mega'] = $isMega ? 'apex-menu__submenu--mega' : '';

    // Mega menu layout class and inline CSS variable value.
    $megaLayout = $variables['mega_layout'] ?? 'mega-1-1';
    $variables['megamenu_layout'] = $isMega ? $megaLayout : '';
    $variables['megamenu_grid_columns'] = $isMega
      ? $this->menuTypeManager->classToMegaGridColumns($megaLayout)
      : '';

    // Level-2 headers for mega menu.
    $variables['sub_menu_header'] = !empty($variables['mega_level2_headers'])
      ? 'apex-menu__submenu--header'
      : '';

    // One collector for this menu's render. The providers' own cacheability
    // goes in unconditionally, before any early exit, so a menu cached with a
    // feature off is invalidated when it is switched on. A NULL provider is
    // the stock install (sub-module absent). The badge owner then adds what
    // each badge depends on (expiry, "New" window) while the items are built,
    // and the result is applied after, because a max-age is not known before.
    $cacheability = CacheableMetadata::createFromRenderArray($variables);
    if ($this->badgeProvider !== NULL) {
      $cacheability->addCacheableDependency($this->badgeProvider);
    }
    if ($this->iconProvider !== NULL) {
      $cacheability->addCacheableDependency($this->iconProvider);
    }

    // Inject badge & icon data into each menu item (used by APEX templates).
    $hasBadges = FALSE;
    $hasIcons = FALSE;

    if (!empty($variables['items']) && is_array($variables['items'])) {
      $stats = $this->menuItemProcessor->processItems($variables['items'], $cacheability);
      $hasBadges = $stats['has_badges'];
      $hasIcons = $stats['has_icons'];

      // Second pass: flat props per item so templates can embed
      // 'apex_menu:item' with item.props.
      $this->buildItemPropsTree(
        $variables['items'],
        [
          'menu_name' => (string) ($variables['menu_name'] ?? ''),
          'menu_type' => $menuType,
          'current_path_string' => $this->currentPath->getPath(),
        ],
        1,
      );
    }

    $cacheability->applyTo($variables);

    // Set flags for nav wrapper classes.
    $variables['has_badges'] = $hasBadges;
    $variables['has_icons'] = $hasIcons;
  }

  /**
   * Recursively attaches `$item['props']` for every item in the tree.
   *
   * Walks $items in order, assigning each a per-level loop index and a
   * unique submenu id (HTML::getUniqueId), then calls
   * MenuItemPropsBuilder::fromLink() to produce the flat prop bag the
   * apex_menu:item SDC expects. Recurses into $item['below'] with
   * menu_level incremented.
   *
   * @param array<string, array<string, mixed>> $items
   *   Menu items, passed by reference.
   * @param array<string, mixed> $rootContext
   *   Shared context (menu_name, menu_type, current_path_string).
   * @param int $menuLevel
   *   Current depth (1-based).
   */
  private function buildItemPropsTree(
    array &$items,
    array $rootContext,
    int $menuLevel,
  ): void {
    $menuType = (string) ($rootContext['menu_type'] ?? 'standard');
    $menuName = (string) ($rootContext['menu_name'] ?? '');
    [$prefix, $hasDataParent] = match ($menuType) {
      'basic' => ['separate', TRUE],
      'sidebar' => ['combined', TRUE],
      default => ['combined', FALSE],
    };

    $loopIndex = 0;
    foreach ($items as &$item) {
      $loopIndex++;
      $ariaId = Html::getUniqueId($menuName . '-apex-menu__submenu--' . $loopIndex);

      // Sidebar uses a level-scoped toggler selector; the others reuse the
      // aria_id.
      $togglerSelectorValue = $menuType === 'sidebar'
        ? $menuName . '__level-' . ($menuLevel + 1)
        : $ariaId;

      $itemContext = $rootContext + [
        'menu_level' => $menuLevel,
        'loop_index' => $loopIndex,
        'item_classes_prefix' => $prefix,
        'has_data_parent' => $hasDataParent,
        'toggler_selector_value' => $togglerSelectorValue,
        'aria_id' => $ariaId,
        // svg_icon_markup is menu-type-specific and rendered in Twig;
        // templates merge it at the embed call site.
        'svg_icon_markup' => '',
      ];

      $item['props'] = $this->itemPropsBuilder->fromLink($item, $itemContext);

      if (!empty($item['below']) && is_array($item['below'])) {
        $this->buildItemPropsTree(
          $item['below'],
          $rootContext,
          $menuLevel + 1,
        );
      }
    }
  }

  /**
   * Implements hook_preprocess_block() for apex_menu_block.
   *
   * Consolidates all configuration classes onto the block wrapper (nav element)
   * to enable clean CSS scoping with breakpoint classes.
   *
   * @param array<string, mixed> $variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_block__apex_menu_block')]
  public function preprocessBlockApexMenuBlock(array &$variables): void {
    // Get content from the block.
    $content = $variables['content'] ?? [];

    // Extract configuration from the rendered content.
    $menuType = $content['#menu_type'] ?? 'standard';
    $menuName = $content['#menu_name'] ?? '';
    $interactionMode = $content['#interaction_mode'] ?? 'click';
    $breakpoint = $content['#breakpoint'] ?? '992';
    $alignment = $content['#alignment'] ?? 'start';
    $expandDirection = $content['#expand_direction'] ?? 'right';
    $hideArrows = $content['#hide_arrows'] ?? FALSE;
    $sidebarFold = $content['#sidebar_fold'] ?? FALSE;

    // Build wrapper classes array.
    $wrapperClasses = ['apex-menu'];

    // BEM type modifier class (primary CSS scoping hook).
    $wrapperClasses[] = 'apex-menu--type-' . $menuType;

    // Add breakpoint scoping class (BEM pattern for CSS isolation).
    $wrapperClasses[] = 'apex-menu--bp-' . $breakpoint;

    // Add BEM mode modifier class (not for basic type).
    if ($menuType !== 'basic') {
      $wrapperClasses[] = 'apex-menu--mode-' . $interactionMode;
    }

    // Add alignment class.
    if ($menuType !== 'sidebar') {
      $alignmentClass = match ($alignment) {
        'center' => 'apex-menu--align-center',
        'end' => 'apex-menu--align-end',
        'space-between' => 'apex-menu--align-justify',
        default => '',
      };
      if ($alignmentClass) {
        $wrapperClasses[] = $alignmentClass;
      }
    }

    // Add expand direction class (only for basic and standard).
    if (in_array($menuType, ['basic', 'standard'], TRUE)) {
      $wrapperClasses[] = $expandDirection === 'left' ? 'apex-menu--expand-left' : 'apex-menu--expand-right';
    }

    // Add hide arrows class (hover mode + desktop only, for standard and mega
    // types).
    if ($hideArrows && $interactionMode === 'hover' && in_array($menuType, ['standard', 'mega'], TRUE)) {
      $wrapperClasses[] = 'apex-menu--hide-arrows';
    }

    // Folded on small screens: the breakpoint CSS hides the list until the
    // fold button opens it.
    if ($sidebarFold) {
      $wrapperClasses[] = 'apex-menu--sidebar-fold';
    }

    // Scan menu items for badge/icon features and add wrapper classes.
    $items = $content['#items'] ?? [];
    if (!empty($items)) {
      // The wrapper class is a function of the badges' time-dependent answer,
      // so the block's own render carries the same bounds.
      $cacheability = CacheableMetadata::createFromRenderArray($variables);
      $features = $this->menuItemProcessor->scanForFeatures($items, $cacheability);
      $cacheability->applyTo($variables);
      if ($features['has_badges']) {
        $wrapperClasses[] = 'apex-menu--has-badges';
      }
      if ($features['has_icons']) {
        $wrapperClasses[] = 'apex-menu--has-icons';
      }
    }

    // Get menu style from block configuration.
    $menuStyle = $content['#menu_style'] ?? '';

    // Classes go on the wrapper's Attribute object.
    // BlockHooks::preprocessBlock() has already set $variables['attributes'] as
    // a plain array, and another module's preprocess_block hook could run
    // either side, so cast defensively.
    if (!isset($variables['attributes']) || !($variables['attributes'] instanceof Attribute)) {
      $variables['attributes'] = new Attribute((array) ($variables['attributes'] ?? []));
    }
    // @phpstan-ignore arrayFilter.same
    $variables['attributes']->addClass(array_filter($wrapperClasses));
    $variables['apex_menu_name'] = $menuName;
    $variables['apex_menu_type'] = $menuType;
    $variables['apex_interaction_type'] = $interactionMode;
    $variables['apex_breakpoint'] = $breakpoint;
    $variables['apex_menu_style'] = $menuStyle;
    // Per-instance animation values; see ApexMenuBlock::build() for why they
    // are not in drupalSettings.
    $variables['apex_animation_speed_large']
      = $content['#animation_speed_large'] ?? NULL;
    $variables['apex_animation_speed_small']
      = $content['#animation_speed_small'] ?? NULL;
    $variables['apex_animation_max_duration']
      = $content['#animation_max_duration'] ?? NULL;
  }

  /**
   * Implements hook_apex_block_import_equivalents_alter().
   *
   * @param array<string, list<string>> $equivalents
   *   Core block plugin ID => plugins that do the same job.
   */
  #[Hook('apex_block_import_equivalents_alter')]
  public function apexBlockImportEquivalentsAlter(array &$equivalents): void {
    foreach (['main', 'account', 'footer'] as $menu) {
      $equivalents['system_menu_block:' . $menu][] = 'apex_menu_block:' . $menu;
    }
  }

  /**
   * Implements hook_apex_block_import_values_alter().
   *
   * A core menu block copied into an APEX theme becomes the APEX menu block
   * for the same menu. Its type follows the region: sidebars and off-canvas
   * use the sidebar menu, primary navigation the standard menu, any other
   * region the basic menu. Title, level, depth and expand-all carry over.
   *
   * @param array<string, mixed> $values
   *   The new block's config values.
   */
  #[Hook('apex_block_import_values_alter')]
  public function apexBlockImportValuesAlter(array &$values): void {
    $plugin = is_string($values['plugin'] ?? NULL) ? $values['plugin'] : '';
    if (!str_starts_with($plugin, 'system_menu_block:')) {
      return;
    }
    $old = is_array($values['settings'] ?? NULL) ? $values['settings'] : [];
    $id = 'apex_menu_block:' . substr($plugin, strlen('system_menu_block:'));
    $type = match ($values['region'] ?? '') {
      'sidebar_first', 'sidebar_second', 'nav_offcanvas' => 'sidebar',
      'nav_primary' => 'standard',
      default => 'basic',
    };

    $values['plugin'] = $id;
    $values['settings'] = [
      'id' => $id,
      'label' => (string) ($old['label'] ?? ''),
      'label_display' => (string) ($old['label_display'] ?? 'visible'),
      'provider' => 'apex_menu',
      'menu__type' => $type,
      'menu__level' => (int) ($old['level'] ?? 1),
      'menu__depth' => (int) ($old['depth'] ?? 0),
      'menu__expand_all_items_on' => (bool) ($old['expand_all_items'] ?? FALSE),
      'menu__active_trail_class_on' => empty($old['ignore_active_trail']),
    ];
  }

}
