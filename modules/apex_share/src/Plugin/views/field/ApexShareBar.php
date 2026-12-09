<?php

declare(strict_types=1);

namespace Drupal\apex_share\Plugin\views\field;

use Drupal\apex_share\Service\Share\ShareLinkBuilderInterface;
use Drupal\apex_share\Service\Share\ShareRendererInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the APEX share bar as a Views field.
 *
 * Exposed under the "APEX" field group for any content entity base table
 * (registered in ApexShareHooks::viewsDataAlter()).
 *
 * One bar per row, using that row's URL, title and cache tags. Position is
 * forced to 'inline' because N fixed bars would stack at one viewport edge.
 *
 * @package Drupal\apex_share\Plugin\views\field
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[ViewsField('apex_share_bar')]
final class ApexShareBar extends FieldPluginBase {

  /**
   * Constructs the plugin.
   *
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   Plugin id.
   * @param mixed $plugin_definition
   *   Plugin definition.
   * @param \Drupal\apex_share\Service\Share\ShareRendererInterface $shareRenderer
   *   The share renderer.
   * @param \Drupal\apex_share\Service\Share\ShareLinkBuilderInterface $shareLinkBuilder
   *   Share link builder — used to read the theme-settings content-
   *   types allowlist for node rows.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    private readonly ShareRendererInterface $shareRenderer,
    private readonly ShareLinkBuilderInterface $shareLinkBuilder,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The views field plugin configuration.
   * @param string $plugin_id
   *   The views field plugin ID.
   * @param mixed $plugin_definition
   *   The views field plugin definition.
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
      $container->get('apex_share.renderer'),
      $container->get('apex_share.share.link_builder'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * The field is computed, so query() is a no-op (no SQL column).
   */
  public function query(): void {
    $this->addAdditionalFields();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|string
   *   The share bar render array, or an empty string when this row must
   *   not render one.
   */
  public function render(ResultRow $values): array|string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof ContentEntityInterface) {
      return '';
    }

    // Node rows honor the enabled-content-types allowlist, like the
    // pseudo-field path; other entity types always render.
    if ($entity->getEntityTypeId() === 'node') {
      $enabledTypes = $this->shareLinkBuilder->getEnabledContentTypes();
      if (!in_array($entity->bundle(), $enabledTypes, TRUE)) {
        return '';
      }
    }

    try {
      $pageUrl = $entity->toUrl('canonical', ['absolute' => TRUE])->toString();
    }
    catch (\Exception) {
      return '';
    }
    $label = $entity->label();
    $pageTitle = is_string($label) ? $label : (string) ($label ?? '');

    // Always inline: N rows would stack N fixed bars.
    $render = $this->shareRenderer->build(
      $pageUrl,
      $pageTitle,
      $entity->getCacheTags(),
      ['url.path', 'theme'],
      'inline',
    );
    return $render ?? '';
  }

}
