<?php

declare(strict_types=1);

namespace Drupal\apex_share\Hook;

use Drupal\apex_share\Service\Share\ShareLinkBuilderInterface;
use Drupal\apex_share\Service\Share\ShareRendererInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for apex_share module.
 *
 * Registers the share buttons extra field on configured node bundles and
 * renders share links when the field is visible in the entity display.
 *
 * This class uses Drupal 11.1+ OOP hooks with autowired dependency injection.
 * Classes in src/Hook/ are auto-discovered - no service registration needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexShareHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexShareHooks.
   *
   * @param \Drupal\apex_share\Service\Share\ShareRendererInterface $shareRenderer
   *   Generalized share bar renderer.
   * @param \Drupal\apex_share\Service\Share\ShareLinkBuilderInterface $shareLinkBuilder
   *   Share link builder — used here to read the enabled-bundles
   *   allowlist for the pseudo-field path.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly ShareRendererInterface $shareRenderer,
    private readonly ShareLinkBuilderInterface $shareLinkBuilder,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_theme().
   *
   * The bar and buttons are the apex_share:bar and apex_share:button SDCs,
   * so no theme hooks are registered.
   *
   * @return array<string, array<string, mixed>>
   *   An empty array.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [];
  }

  /**
   * Implements hook_views_data_alter().
   *
   * Adds the `apex_share_bar` computed Views field to every content entity
   * base table; each row renders inline (see ApexShareBar::render).
   *
   * @param array<string, mixed> &$data
   *   Views data keyed by table name.
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    foreach ($this->entityTypeManager->getDefinitions() as $entityType) {
      // Config entities have no canonical URL to share.
      if (!$entityType instanceof ContentEntityTypeInterface) {
        continue;
      }
      // Must have a canonical route so toUrl('canonical') works.
      if (!$entityType->hasLinkTemplate('canonical')) {
        continue;
      }
      // Skip entity types without a Views data base table.
      $baseTable = $entityType->getDataTable() ?? $entityType->getBaseTable();
      if (!is_string($baseTable) || !isset($data[$baseTable])) {
        continue;
      }

      $data[$baseTable]['apex_share_bar'] = [
        'title' => $this->t('APEX Share bar'),
        'help' => $this->t('Renders the APEX share bar for this row (inline, per-entity). Forced to inline position because Views rows render N times per page — floating or bottom-bar layouts would stack N fixed bars at one viewport edge.'),
        'field' => [
          'id' => 'apex_share_bar',
          'group' => $this->t('APEX'),
        ],
      ];
    }
  }

  /**
   * Implements hook_entity_extra_field_info().
   *
   * Registers a "Share Buttons" pseudo-field on all node bundles so admins
   * can position it via Manage Display. Rendering is controlled by theme
   * settings (enabled content types) in nodeView().
   *
   * Registered on all bundles because this hook runs under the admin theme
   * where front-end theme settings are not available.
   *
   * @return array<string, array<string, array<string, array<string, mixed>>>>
   *   An array of extra field definitions.
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo(): array {
    $extra = [];
    $nodeTypes = $this->entityTypeManager
      ->getStorage('node_type')
      ->loadMultiple();

    foreach ($nodeTypes as $type) {
      $extra['node'][$type->id()]['display']['apex_share'] = [
        'label' => $this->t('Share Buttons'),
        'description' => $this->t('Social media share buttons provided by APEX Share.'),
        'weight' => 100,
        'visible' => TRUE,
      ];
    }

    return $extra;
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for node entities.
   *
   * Renders share buttons when the apex_share extra field is visible
   * in the current view display.
   *
   * @param array<string, mixed> &$build
   *   The entity render array.
   * @param \Drupal\node\NodeInterface $node
   *   The node entity being viewed.
   * @param \Drupal\Core\Entity\Display\EntityViewDisplayInterface $display
   *   The entity view display.
   * @param string $view_mode
   *   The view mode.
   *
   * @param-out array<mixed> $build
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    // Manage Display decides per view mode; each node shares its own
    // canonical URL. The block path (ApexShareBlock) shares the enclosing
    // page's URL instead.
    if (!$display->getComponent('apex_share')) {
      return;
    }

    // The bundle allowlist applies to the pseudo-field path only; the block
    // path uses block visibility conditions.
    $enabledTypes = $this->shareLinkBuilder->getEnabledContentTypes();
    if (!in_array($node->bundle(), $enabledTypes, TRUE)) {
      return;
    }

    try {
      $pageUrl = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
    }
    catch (\Exception) {
      return;
    }
    $label = $node->label();
    $pageTitle = is_string($label) ? $label : (string) ($label ?? '');

    // Fixed positions suit one bar per page; listing view modes render N
    // nodes, so N fixed bars would stack. Non-full modes are forced inline.
    // The block path honors the theme position.
    $positionOverride = $view_mode !== 'full' ? 'inline' : NULL;

    $renderArray = $this->shareRenderer->build(
      $pageUrl,
      $pageTitle,
      $node->getCacheTags(),
      ['url.path', 'theme'],
      $positionOverride,
    );

    if ($renderArray === NULL) {
      return;
    }

    $build['apex_share'] = $renderArray;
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
    if ($route_name === 'help.page.apex_share') {
      $text = $this->t("Adds social share buttons to content. Enable platforms and content types under Appearance > Settings. Position the Share Buttons field in each content type's Manage Display.");
      // Escaped: the translation is text, never markup.
      return '<p>' . Html::escape((string) $text) . '</p>';
    }

    return '';
  }

}
