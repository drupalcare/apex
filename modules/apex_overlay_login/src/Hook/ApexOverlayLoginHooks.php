<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_login\Hook;

use Drupal\block\BlockInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for apex_overlay_login module.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexOverlayLoginHooks {

  use StringTranslationTrait;

  /**
   * Static cache for block configuration, keyed by theme name.
   *
   * @var array<string, array<string, mixed>>
   */
  private static array $blockConfig = [];

  /**
   * The id of the enabled placement that renders, keyed by theme name.
   *
   * A key holding NULL means "computed, none exists in that theme".
   *
   * @var array<string, string|null>
   */
  private static array $firstPlacedId = [];

  /**
   * Constructs ApexOverlayLoginHooks.
   *
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Keeps the link decoration off non-APEX themes.
   */
  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeDetectionServiceInterface $themeDetection,
  ) {}

  /**
   * Implements hook_link_alter().
   *
   * Modifies the login link to open the overlay instead of navigating
   * to the login page. This works regardless of which template renders the
   * link.
   *
   * @param array<string, mixed> &$variables
   *   The link variables array containing 'text', 'url', and 'options'.
   */
  #[Hook('link_alter')]
  public function linkAlter(array &$variables): void {
    // Only where the overlay exists: `#overlay-login` comes from apex_theme's
    // partial, so elsewhere aria-controls would dangle and announce a dialog
    // that cannot open. isApexTheme() covers sub-themes at any depth.
    if (!$this->themeDetection->isApexTheme()) {
      return;
    }

    if ($this->currentUser->isAuthenticated()) {
      return;
    }

    $url = $variables['url'] ?? NULL;
    if (!$url instanceof Url || !$url->isRouted()) {
      return;
    }

    if ($url->getRouteName() !== 'user.login') {
      return;
    }

    $config = $this->getBlockConfig();
    if (empty($config) || empty($config['use_menu_login_link'])) {
      return;
    }

    $triggerText = $config['trigger_text'] ?? '';
    if (!empty($triggerText)) {
      $variables['text'] = $triggerText;
    }

    // The URL stays for graceful degradation; JS prevents the navigation.
    $variables['options']['attributes']['data-apex-overlay-login-trigger'] = 'true';
    $variables['options']['attributes']['class'][] = 'apex-overlay-login-trigger';
    $variables['options']['attributes']['aria-haspopup'] = 'dialog';
    $variables['options']['attributes']['aria-controls'] = 'overlay-login';
  }

  /**
   * Gets the login overlay block configuration.
   *
   * @return array<string, mixed>
   *   The block configuration or empty array if not found.
   */
  private function getBlockConfig(): array {
    $theme = $this->themeDetection->getActiveThemeName();
    if (isset(self::$blockConfig[$theme])) {
      return self::$blockConfig[$theme];
    }

    // Only the active theme's placements: another theme's placement (a
    // sub-theme next to its base theme) must not decide this theme's link.
    $blocks = $this->entityTypeManager
      ->getStorage('block')
      ->loadByProperties(['plugin' => 'apex_overlay_login', 'theme' => $theme]);

    foreach ($blocks as $block) {
      if ($block->status()) {
        return self::$blockConfig[$theme] = $block->get('settings') ?? [];
      }
    }

    return self::$blockConfig[$theme] = [];
  }

  /**
   * Implements hook_block_build_alter().
   *
   * Two enabled placements would render into the theme's single
   * `#overlay-login` wrapper (duplicate field ids, two dialogs), so only the
   * first placed one renders. It must live here, not in the plugin: core never
   * tells a block plugin its placement id
   * (core/lib/Drupal/Core/Plugin/DefaultLazyPluginCollection.php:76).
   *
   * This is hook_block_build_alter(), not hook_block_view_alter(): the
   * renderer reads `#access` on the outer element before the lazy builder
   * runs (core/lib/Drupal/Core/Render/Renderer.php:287), and the placement id
   * is only in `#cache.keys`.
   *
   * Only anonymous, route-eligible placements reach this hook, because
   * BlockRepository::getVisibleBlocksPerRegion() runs blockAccess() first
   * (core/modules/block/src/BlockRepository.php:63-73).
   *
   * First placed wins by weight then id; core's Block::sort() uses the label,
   * which need not be unique.
   *
   * @param array<string, mixed> &$build
   *   The block's outer render array, before the lazy builder runs. Its
   *   `#cache.keys[2]` is the placement's block config entity id.
   * @param \Drupal\Core\Block\BlockPluginInterface $block
   *   The block plugin being built.
   */
  #[Hook('block_build_alter')]
  public function blockBuildAlter(array &$build, BlockPluginInterface $block): void {
    if ($block->getPluginId() !== 'apex_overlay_login') {
      return;
    }

    $id = $build['#cache']['keys'][2] ?? NULL;
    if (!is_string($id) || $id === '') {
      return;
    }

    $winnerId = $this->firstPlacedEnabledInstanceId();
    if ($winnerId === NULL || $winnerId === $id) {
      return;
    }

    // The loser renders nothing. The list cache tag comes from the entity
    // definition so any block change invalidates this decision.
    $build['#access'] = AccessResult::forbidden(
      'A second apex_overlay_login placement stands down; only the first placed instance, ordered by weight then block id, renders.'
    )->addCacheTags(
      $this->entityTypeManager->getDefinition('block')->getListCacheTags()
    );
  }

  /**
   * The id of the `apex_overlay_login` placement that is allowed to render.
   *
   * Enabled placements in the active theme only, sorted by weight then id.
   * Not scoped to a region: the wrapper renders once per page, so any second
   * placement in the same theme collides. Scoped to the theme because a
   * placement in another theme (apex_demo next to apex_theme) never renders
   * on this page; counting it made the login form vanish on every theme but
   * the one whose placement sorted first.
   *
   * @return string|null
   *   The winning placement's id, or NULL if no enabled placement exists.
   */
  private function firstPlacedEnabledInstanceId(): ?string {
    $theme = $this->themeDetection->getActiveThemeName();
    if (array_key_exists($theme, self::$firstPlacedId)) {
      return self::$firstPlacedId[$theme];
    }

    $blocks = $this->entityTypeManager
      ->getStorage('block')
      ->loadByProperties([
        'plugin' => 'apex_overlay_login',
        'status' => TRUE,
        'theme' => $theme,
      ]);

    if (empty($blocks)) {
      return self::$firstPlacedId[$theme] = NULL;
    }

    uasort($blocks, static function (BlockInterface $a, BlockInterface $b): int {
      $weight = $a->getWeight() <=> $b->getWeight();
      return $weight !== 0 ? $weight : $a->id() <=> $b->id();
    });

    // $blocks is non-empty (checked above), so reset() cannot return FALSE.
    return self::$firstPlacedId[$theme] = reset($blocks)->id();
  }

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return string
   *   The help page content, or an empty string.
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name === 'help.page.apex_overlay_login') {
      return '<p>' . $this->t('Provides a login/register overlay for the APEX theme. Place the Login Overlay block in the Overlay Login region (Structure > Block layout) and configure it there.') . '</p>';
    }
    return '';
  }

  /**
   * Implements hook_apex_block_import_equivalents_alter().
   *
   * @param array<string, list<string>> $equivalents
   *   Core block plugin ID => plugins that do the same job.
   */
  #[Hook('apex_block_import_equivalents_alter')]
  public function apexBlockImportEquivalentsAlter(array &$equivalents): void {
    $equivalents['user_login_block'][] = 'apex_overlay_login';
  }

}
