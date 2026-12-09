<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Service for automatically generating badges based on content properties.
 *
 * This service can determine if menu items linking to content should
 * display automatic badges like "New" based on the content's age.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AutoBadgeService implements AutoBadgeServiceInterface {

  use StringTranslationTrait;

  /**
   * Constructs an AutoBadgeService object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly TimeInterface $time,
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAutoBadgeForUrl(Url $url, RefinableCacheableDependencyInterface $cacheability): ?array {
    // Only process internal URLs.
    if ($url->isExternal()) {
      return NULL;
    }

    // Try to get the route parameters.
    try {
      $routeName = $url->getRouteName();
      $routeParams = $url->getRouteParameters();
    }
    catch (\Exception) {
      return NULL;
    }

    // Check if this is a node route.
    if ($routeName === 'entity.node.canonical' && !empty($routeParams['node'])) {
      return $this->getAutoBadgeForNode((int) $routeParams['node'], $cacheability);
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getAutoBadgeForNode(int $nodeId, RefinableCacheableDependencyInterface $cacheability): ?array {
    // The answer is a function of this node whether or not it loads: a node
    // created or deleted later changes it, so the tag goes on first.
    $cacheability->addCacheTags(['node:' . $nodeId]);
    try {
      $node = $this->entityTypeManager->getStorage('node')->load($nodeId);
    }
    catch (\Exception) {
      return NULL;
    }

    if (!$node instanceof NodeInterface) {
      return NULL;
    }

    $cacheability->addCacheTags($node->getCacheTags());
    $now = $this->time->getRequestTime();

    // New wins over Updated: the settings form promises "Updated" only "if not
    // already showing New".
    $newEnd = $this->newWindowEnd($node);
    if ($now < $newEnd) {
      $this->boundMaxAge($cacheability, $newEnd, $now);
      return $this->build('new', (string) $this->t('New'));
    }

    // Check if recently updated (changed date differs from created).
    $updatedEnd = $this->updatedWindowEnd($node);
    if ($updatedEnd !== NULL && $now < $updatedEnd) {
      $this->boundMaxAge($cacheability, $updatedEnd, $now);
      return $this->build('updated', (string) $this->t('Updated'));
    }

    // Neither window is open and neither can reopen with time; only a node
    // edit changes this, and the node tag above covers it.
    return NULL;
  }

  /**
   * Assembles an automatic badge payload in the site-wide style.
   *
   * Nobody picks a style for an automatic badge, so the style comes from the
   * `default_style` setting and the class list is built from it rather than
   * carrying a baked-in `--style-default`.
   *
   * @param string $type
   *   The badge type, 'new' or 'updated'.
   * @param string $text
   *   The translated label.
   *
   * @return array{type: string, text: string, style: string, css_class: string, auto: bool}
   *   The automatic badge payload.
   */
  private function build(string $type, string $text): array {
    $style = MenuBadgeDefaults::resolveStyle(
      $this->configFactory
        ->get('apex_menu_badge.settings')
        ->get('default_style'),
    );

    return [
      'type' => $type,
      'text' => $text,
      'style' => $style,
      'css_class' => implode(' ', [
        'apex-menu__badge',
        'apex-menu__badge--' . $type,
        'apex-menu__badge--style-' . $style,
        'apex-menu__badge--auto',
      ]),
      'auto' => TRUE,
    ];
  }

  /**
   * Bounds the render's max-age to the last second a window stays open.
   *
   * Core serves a cache entry through its expire second (DatabaseBackend:
   * expire >= REQUEST_TIME), so the max-age is the window's end minus the
   * request time minus one, never the bare distance to the end.
   *
   * @param \Drupal\Core\Cache\RefinableCacheableDependencyInterface $cacheability
   *   The collector.
   * @param int $windowEnd
   *   The first second at which the window is closed.
   * @param int $now
   *   The request time, below $windowEnd.
   */
  private function boundMaxAge(RefinableCacheableDependencyInterface $cacheability, int $windowEnd, int $now): void {
    $cacheability->mergeCacheMaxAge($windowEnd - 1 - $now);
  }

  /**
   * The first second at which a node is no longer "new".
   *
   * The one place the "new" comparison lives: ::getAutoBadgeForNode() tests
   * the request time against it and derives the max-age from it.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to check.
   *
   * @return int
   *   The creation time plus the configured window.
   */
  protected function newWindowEnd(NodeInterface $node): int {
    $config = $this->configFactory->get('apex_menu_badge.settings');
    $days = $config->get('new_content_days')
      ?? MenuBadgeDefaults::NEW_CONTENT_DAYS;
    return (int) $node->getCreatedTime() + (int) ($days * 86400);
  }

  /**
   * The first second at which a node is no longer "recently updated".
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to check.
   *
   * @return int|null
   *   The change time plus the configured window, or NULL when the node was
   *   not actually updated (changed within 60 seconds of created, the
   *   same-request tolerance), which no passage of time alters.
   */
  protected function updatedWindowEnd(NodeInterface $node): ?int {
    $config = $this->configFactory->get('apex_menu_badge.settings');
    $days = $config->get('updated_content_days')
      ?? MenuBadgeDefaults::UPDATED_CONTENT_DAYS;
    $created = (int) $node->getCreatedTime();
    $changed = (int) $node->getChangedTime();
    // Must have been actually updated (changed != created).
    // Allow 60 seconds tolerance for same-request edits.
    if (abs($changed - $created) < 60) {
      return NULL;
    }
    return $changed + (int) ($days * 86400);
  }

}
