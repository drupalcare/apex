<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Hook;

use Drupal\apex_menu_badge\MenuBadgeManagerInterface;
use Drupal\apex_menu_badge\Service\MenuBadge\MenuBadgeDataNormalizerInterface;
use Drupal\apex_menu_badge\Service\MenuBadge\MenuBadgeFormBuilderInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\menu_link_content\Entity\MenuLinkContent;

/**
 * Hook implementations for apex_menu_badge module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * Note: Form submit handlers and static storage functions remain in the
 * .module file as they are referenced by string name.
 */
final class ApexMenuBadgeHooks {

  /**
   * The config object holding the per-menu opt-in list.
   */
  private const SETTINGS = 'apex_menu_badge.settings';

  /**
   * Constructs ApexMenuBadgeHooks.
   *
   * @param \Drupal\apex_menu_badge\MenuBadgeManagerInterface $badgeManager
   *   The badge manager service.
   * @param \Drupal\apex_menu_badge\Service\MenuBadge\MenuBadgeFormBuilderInterface $formBuilder
   *   The badge form builder service.
   * @param \Drupal\apex_menu_badge\Service\MenuBadge\MenuBadgeDataNormalizerInterface $dataNormalizer
   *   The badge data normalizer service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory (reads the enabled-menus opt-in list).
   */
  public function __construct(
    private readonly MenuBadgeManagerInterface $badgeManager,
    private readonly MenuBadgeFormBuilderInterface $formBuilder,
    private readonly MenuBadgeDataNormalizerInterface $dataNormalizer,
    private readonly TranslationInterface $stringTranslation,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Implements hook_preprocess_apex_menu().
   *
   * Attaches the badge style sheet. It does not write `$item['badge']`: on the
   * APEX render path `apex_menu`'s `MenuItemProcessor` already builds every
   * badge and snapshots each item into `item.props` by value in the same
   * pass, so a second writer would overwrite a value the templates already
   * copied. One writer per render path.
   *
   * This fires because `apex_menu` gives its four menu-type suggestions a
   * `base hook`, which lets core inherit the base preprocess list; it loads
   * `menu-badge.css` (the `.apex-menu__item--has-badge` layout rules). The
   * `apex_menu_badge:badge` SDC carries its own `badge.css`.
   *
   * The opt-in cache tag goes on before the early return (see
   * ::preprocessMenu()).
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   */
  #[Hook('preprocess_apex_menu')]
  public function preprocessApexMenu(array &$variables): void {
    if (empty($variables['items'])) {
      return;
    }

    $variables['#cache']['tags'] = Cache::mergeTags(
      $variables['#cache']['tags'] ?? [],
      $this->configFactory->get(self::SETTINGS)->getCacheTags(),
    );

    $menuName = $variables['menu_name'] ?? NULL;
    if ($menuName !== NULL
      && !in_array($menuName, $this->enabledMenus(), TRUE)
    ) {
      return;
    }

    // Attach the badge front library.
    $variables['#attached']['library'][] = 'apex_menu_badge/badge-front';
  }

  /**
   * Implements hook_preprocess_menu().
   *
   * Injects badge data into menu items for standard Drupal menu templates.
   *
   * The core-menu path (`menu.html.twig` and theme overrides) and the one
   * place this module still writes `$item['badge']`; on the APEX path it must
   * not (see ::preprocessApexMenu()).
   *
   * The opt-in cache tag goes on before the early return: the render varies
   * by `enabled_menus` even when it produces no badge, so opting a menu back
   * in must invalidate it.
   *
   * @param array<string, mixed> &$variables
   *   The template variables array.
   *
   * @param-out array<mixed> $variables
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (empty($variables['items'])) {
      return;
    }

    // One collector per menu render (the pattern of core's
    // LocalTaskManagerInterface::getTasksBuild()): the badge manager adds the
    // tags and max-age each badge depends on, applied once the items are done.
    $cacheability = CacheableMetadata::createFromRenderArray($variables);
    $cacheability->addCacheTags(
      $this->configFactory->get(self::SETTINGS)->getCacheTags(),
    );

    $enabledMenus = $this->enabledMenus();
    $menuName = $variables['menu_name'] ?? NULL;
    if ($menuName !== NULL && !in_array($menuName, $enabledMenus, TRUE)) {
      $cacheability->applyTo($variables);
      return;
    }

    $this->processMenuItemBadges(
      $variables['items'],
      'menu__item',
      $enabledMenus,
      $cacheability,
    );
    $cacheability->applyTo($variables);

    // Attach the badge front library.
    $variables['#attached']['library'][] = 'apex_menu_badge/badge-front';
  }

  /**
   * Implements hook_theme().
   *
   * No theme hook: standalone callers render the apex_menu_badge:badge SDC
   * (`['#type' => 'component', '#component' => 'apex_menu_badge:badge',
   * '#props' => [...]]`), as does apex_menu/partials/_link-content.html.twig
   * via `include()`.
   *
   * @return array<string, mixed>
   *   An empty array.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [];
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for menu_link_content_form.
   *
   * Adds badge settings fields to the menu link edit form.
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
    $this->formBuilder->buildBadgeFields($form, $form_state, $form_id);
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for menu_link_content.
   *
   * Applies badge settings after the link widget has finished processing.
   *
   * @param \Drupal\menu_link_content\Entity\MenuLinkContent $menuLink
   *   The menu link content entity being saved.
   */
  #[Hook('menu_link_content_presave')]
  public function menuLinkContentPresave(MenuLinkContent $menuLink): void {
    // Get entity ID as string (use 'new' for new entities).
    $entityId = $menuLink->id() ? (string) $menuLink->id() : 'new';
    $pending = apex_menu_badge_pending_data($entityId);

    if (!$pending) {
      return;
    }

    $settings = $pending['settings'] ?? [];
    $originalOptions = $pending['original_options'] ?? [];
    $currentOptions = $menuLink->link->options ?? [];

    // Delegate normalization and merging to the data normalizer service.
    $menuLink->link->options = $this->dataNormalizer->normalize(
      $settings,
      $originalOptions,
      $currentOptions,
    );

    // Clear the pending data.
    apex_menu_badge_pending_data($entityId, NULL);
  }

  /**
   * Implements hook_form_FORM_ID_alter() for menu_edit_form.
   *
   * Adds the per-menu opt-in toggle. Badges are edited and rendered only for
   * enabled menus (none on a fresh install). Turning a menu off hides its
   * badges without deleting them.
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

    $form['apex_menu_badge_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->stringTranslation->translate('Enable APEX badges on this menu'),
      '#description' => $this->stringTranslation->translate('Allow badges to be added to the links in this menu. Off by default.'),
      '#default_value' => in_array($menuId, $this->enabledMenus(), TRUE),
      '#weight' => 5,
    ];
    $form['actions']['submit']['#submit'][] = 'apex_menu_badge_menu_form_submit';
  }

  /**
   * Recursively processes menu items to add badge data.
   *
   * @param array<string, mixed> $items
   *   The menu items array.
   * @param string $classPrefix
   *   The CSS class prefix for badge modifiers
   *   (e.g. 'apex-menu__item' or 'menu__item').
   * @param array<int, string> $enabledMenus
   *   Machine names of menus opted in to badges.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The menu's cacheability collector, handed to the badge manager.
   */
  private function processMenuItemBadges(
    array &$items,
    string $classPrefix,
    array $enabledMenus,
    RefinableCacheableDependencyInterface $cacheability,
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
          if (
            $menuLinkContent
            && in_array($menuLinkContent->getMenuName(), $enabledMenus, TRUE)
          ) {
            $badgeData = $this->badgeManager
              ->getBadgeData($menuLinkContent, $cacheability);

            if ($badgeData) {
              $item['badge'] = $badgeData;
              if (isset($item['attributes'])) {
                $item['attributes']->addClass(
                  $classPrefix . '--has-badge',
                );
                $item['attributes']->addClass(
                  $classPrefix . '--badge-'
                  . $badgeData['type'],
                );
              }
            }
          }
        }
      }

      // Process child items recursively.
      if (!empty($item['below'])) {
        $this->processMenuItemBadges(
          $item['below'],
          $classPrefix,
          $enabledMenus,
          $cacheability,
        );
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
    if ($route_name !== 'help.page.apex_menu_badge') {
      return '';
    }

    $t = $this->stringTranslation;

    // A render array, not markup concatenated onto translated strings, which
    // would give translators unorderable fragments.
    return [
      'summary' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $t->translate('Adds customizable badges to menu items with automatic expiration and per-item styling. Edit any menu link to add a badge.'),
      ],
      'features' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        'types' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Built-in badge types: New, Updated, Sale, Hot, Popular, Beta, Coming Soon, Limited, Featured, Custom'),
        ],
        'expiration' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Automatic expiration with configurable date and time'),
        ],
        'styles' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Multiple visual styles: default, pill, square, outline, dot'),
        ],
        'colors' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $t->translate('Per-badge custom background and text colors'),
        ],
      ],
    ];
  }

  /**
   * Returns the machine names of menus opted in to badges.
   *
   * @return array<int, string>
   *   Menu machine names from apex_menu_badge.settings:enabled_menus.
   */
  private function enabledMenus(): array {
    $enabled = $this->configFactory
      ->get(self::SETTINGS)
      ->get('enabled_menus');
    return is_array($enabled) ? array_values($enabled) : [];
  }

}
