<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Menu\MenuLinkInterface;
use Drupal\Core\Url;
use Drupal\menu_link_content\Plugin\Menu\MenuLinkContent;

/**
 * Attaches badge, icon, and feature data to menu items.
 *
 * Handles recursive tree traversal and entity option loading. Badge and icon
 * payloads come from their owning modules through MenuBadgeProviderInterface
 * and MenuIconProviderInterface, both optional (`@?`).
 *
 * @package Drupal\apex_menu\Service\Menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuItemProcessor implements MenuItemProcessorInterface {

  /**
   * Constructs a MenuItemProcessor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex_menu\Service\Menu\MenuBadgeProviderInterface|null $badgeProvider
   *   The module that owns badge data, or NULL when none is installed. This
   *   service never derives a badge itself — see MenuBadgeProviderInterface.
   * @param \Drupal\apex_menu\Service\Menu\MenuIconProviderInterface|null $iconProvider
   *   The module that owns icon data, or NULL when none is installed. This
   *   service never derives an icon itself — see MenuIconProviderInterface.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ?MenuBadgeProviderInterface $badgeProvider = NULL,
    private readonly ?MenuIconProviderInterface $iconProvider = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function processItems(array &$items, RefinableCacheableDependencyInterface $cacheability): array {
    $stats = ['has_badges' => FALSE, 'has_icons' => FALSE];

    foreach ($items as &$item) {
      if (
        empty($item['original_link']) ||
        !$item['original_link'] instanceof MenuLinkInterface
      ) {
        // Still process children if they exist.
        if (!empty($item['below']) && is_array($item['below'])) {
          $childStats = $this->processItems($item['below'], $cacheability);
          $stats['has_badges'] = $stats['has_badges'] || $childStats['has_badges'];
          $stats['has_icons'] = $stats['has_icons'] || $childStats['has_icons'];
        }
        continue;
      }

      /** @var \Drupal\Core\Menu\MenuLinkInterface $link */
      $link = $item['original_link'];

      // Load entity options for menu_link_content items.
      $options = [];

      if ($link instanceof MenuLinkContent) {
        $metadata = $link->getMetaData();
        if (!empty($metadata['entity_id'])) {
          $entity = $this->entityTypeManager
            ->getStorage('menu_link_content')
            ->load($metadata['entity_id']);
          if ($entity instanceof FieldableEntityInterface
            && $entity->hasField('link')
          ) {
            $linkField = $entity->get('link')->first();
            if ($linkField) {
              $linkValue = $linkField->getValue();
              $options = $linkValue['options'] ?? [];
            }
          }
        }
      }

      // Process badge (payload supplied by the module that owns badges).
      $this->processBadge($item, $options, $link, $stats, $cacheability);

      // Process icon (payload supplied by the module that owns icons).
      $this->processIcon($item, $options, $link, $stats);

      // Build extra classes for the li element.
      $extraClasses = [];
      if (!empty($item['badge'])) {
        $extraClasses[] = 'apex-menu__item--has-badge';
      }
      if (!empty($item['icon'])) {
        $extraClasses[] = 'apex-menu__item--has-icon';
        $extraClasses[] = 'apex-menu__item--icon-' . ($item['icon']['position'] ?? 'before');
      }
      if (!empty($extraClasses)) {
        $item['extra_classes'] = $extraClasses;
      }

      // Process nested items recursively.
      if (!empty($item['below']) && is_array($item['below'])) {
        $childStats = $this->processItems($item['below'], $cacheability);
        $stats['has_badges'] = $stats['has_badges'] || $childStats['has_badges'];
        $stats['has_icons'] = $stats['has_icons'] || $childStats['has_icons'];
      }
    }

    return $stats;
  }

  /**
   * {@inheritdoc}
   */
  public function scanForFeatures(array $items, RefinableCacheableDependencyInterface $cacheability): array {
    $features = ['has_badges' => FALSE, 'has_icons' => FALSE];

    foreach ($items as $item) {
      if (
        !empty($item['original_link']) &&
        $item['original_link'] instanceof MenuLinkInterface
      ) {
        /** @var \Drupal\Core\Menu\MenuLinkInterface $link */
        $link = $item['original_link'];

        if ($link instanceof MenuLinkContent) {
          $metadata = $link->getMetaData();
          if (!empty($metadata['entity_id'])) {
            $entity = $this->entityTypeManager
              ->getStorage('menu_link_content')
              ->load($metadata['entity_id']);
            if ($entity instanceof FieldableEntityInterface
              && $entity->hasField('link')
            ) {
              $linkField = $entity->get('link')->first();
              if ($linkField) {
                $linkValue = $linkField->getValue();
                $options = $linkValue['options'] ?? [];
                // Ask both owners, as processItems() does, so the wrapper
                // classes (apex-menu--has-badges / --has-icons) agree with the
                // items: stored options are not the same as "will it render".
                $badge = $this->badgeProvider?->buildBadge(
                  $options,
                  $link->getMenuName(),
                  $this->resolveUrl($link),
                  $cacheability,
                );
                if ($badge !== NULL) {
                  $features['has_badges'] = TRUE;
                }
                $icon = $this->iconProvider?->buildIcon(
                  $options,
                  $link->getMenuName(),
                );
                if ($icon !== NULL) {
                  $features['has_icons'] = TRUE;
                }
              }
            }
          }
        }
      }

      // Check children.
      if (!empty($item['below']) && is_array($item['below'])) {
        $childFeatures = $this->scanForFeatures($item['below'], $cacheability);
        $features['has_badges'] = $features['has_badges'] || $childFeatures['has_badges'];
        $features['has_icons'] = $features['has_icons'] || $childFeatures['has_icons'];
      }

      // Early exit if both found.
      if ($features['has_badges'] && $features['has_icons']) {
        return $features;
      }
    }

    return $features;
  }

  /**
   * Attaches the badge payload the owning module supplies for a menu item.
   *
   * Contains no badge logic: the payload (opt-in, expiry, manual versus
   * automatic) comes from MenuBadgeProviderInterface. A NULL provider means no
   * module owns badges, which is not an error.
   *
   * @param array<string, mixed> $item
   *   The menu item, passed by reference.
   * @param array<string, mixed> $options
   *   The link options.
   * @param \Drupal\Core\Menu\MenuLinkInterface $link
   *   The menu link, for the menu machine name the opt-in is keyed by and the
   *   target the owner may derive an automatic badge from.
   * @param array{has_badges: bool, has_icons: bool} $stats
   *   The stats array, passed by reference.
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The menu's cacheability collector, handed to the badge owner.
   */
  private function processBadge(array &$item, array $options, MenuLinkInterface $link, array &$stats, RefinableCacheableDependencyInterface $cacheability): void {
    $badge = $this->badgeProvider?->buildBadge(
      $options,
      $link->getMenuName(),
      $this->resolveUrl($link),
      $cacheability,
    );
    if ($badge === NULL) {
      return;
    }

    $item['badge'] = $badge;
    $stats['has_badges'] = TRUE;
  }

  /**
   * Resolves a menu link's target, or NULL when it cannot be resolved.
   *
   * `getUrlObject()` throws for a link whose route no longer exists, which
   * must not take the menu down; the badge owner treats NULL as "no automatic
   * badge is determinable".
   *
   * @param \Drupal\Core\Menu\MenuLinkInterface $link
   *   The menu link.
   *
   * @return \Drupal\Core\Url|null
   *   The link target, or NULL.
   */
  private function resolveUrl(MenuLinkInterface $link): ?Url {
    try {
      return $link->getUrlObject();
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * Attaches the icon payload the owning module supplies for a menu item.
   *
   * Contains no icon logic: the payload (opt-in, SVG sanitization) comes from
   * MenuIconProviderInterface. A NULL provider means no module owns icons,
   * which is not an error.
   *
   * @param array<string, mixed> $item
   *   The menu item, passed by reference.
   * @param array<string, mixed> $options
   *   The link options.
   * @param \Drupal\Core\Menu\MenuLinkInterface $link
   *   The menu link, for the menu machine name the opt-in is keyed by.
   * @param array{has_badges: bool, has_icons: bool} $stats
   *   The stats array, passed by reference.
   */
  private function processIcon(array &$item, array $options, MenuLinkInterface $link, array &$stats): void {
    $icon = $this->iconProvider?->buildIcon($options, $link->getMenuName());
    if ($icon === NULL) {
      return;
    }

    $item['icon'] = $icon;
    $stats['has_icons'] = TRUE;
  }

}
