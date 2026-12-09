<?php

declare(strict_types=1);

namespace Drupal\apex_search\Plugin\Block;

use Drupal\apex_search\Form\ApexSearchBlockForm;
use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides the APEX search box.
 *
 * The themes ship the `overlay_search` region, trigger, style sheet and
 * settings but nothing inside it, and `_overlay-search.html.twig` renders only
 * when the region has content, so a fresh install showed no overlay.
 *
 * Checked before building: core's `search_form_block` (core is moving Search
 * out, policy #3476883), Search API (no site-search box), Facets' searchbox
 * (filters a facet list), Views' exposed-filter block (moves the form off the
 * results page) and the suite's capability and feature registers. None
 * supplies a standalone search box.
 *
 * Engine order: Search API first, else core Search, else nothing (on Drupal
 * 12 the core fallback never applies).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'apex_search_form',
  admin_label: new TranslatableMarkup('APEX search box'),
  category: new TranslatableMarkup('APEX'),
)]
final class ApexSearchFormBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the block.
   *
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Form\FormBuilderInterface $formBuilder
   *   Builds the search form.
   * @param \Drupal\apex_search\Service\Search\SearchEngineDetectorInterface $engine
   *   Answers whether a usable Search API setup is present.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly FormBuilderInterface $formBuilder,
    private readonly SearchEngineDetectorInterface $engine,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   *
   * @return static
   *   The block plugin.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('form_builder'),
      $container->get('apex_search.engine_detector'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * The block stands down when there is nothing to search, rather than
   * rendering a box that leads to an empty page: it targets Search API when an
   * index is usable, else core Search's default page, else nothing
   * (SearchEngineDetectorInterface::resultsPath()), leaving the region empty.
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    // Cache tags, not max-age 0, since the access depends on config: whether
    // search_api is installed (core.extension) and whether any index is
    // enabled (the index list).
    //
    // The list tag is core-generated `config:<entity type id>_list`
    // (ConfigEntityType.php:65-66; Search API's Index declares none,
    // search_api/src/Entity/Index.php:36). A misspelled tag is never
    // invalidated, so enabling the first index would not re-evaluate access.
    //
    // Core Search guards its pages with "search content", so the box asks for
    // it too; its two config facts carry their own tags.
    $result = AccessResult::allowedIf($this->engine->resultsPath() !== NULL)
      ->addCacheTags([
        'config:core.extension',
        'config:search_api_index_list',
        'config:search.settings',
        'config:search_page_list',
      ]);
    if ($this->engine->usesCoreSearch()) {
      $result = $result->andIf(
        AccessResult::allowedIfHasPermission($account, 'search content'),
      );
    }

    return $result;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function build(): array {
    return $this->formBuilder->getForm(ApexSearchBlockForm::class);
  }

}
