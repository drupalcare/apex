<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Block;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\Pager\MenuPagerSourceInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Previous and next page links, in the order of a menu.
 *
 * WIDGET-CATALOGUE.md W04 (docs pager). The order is the menu's: the
 * current page's siblings, or the whole menu read depth first. Nothing
 * renders when the current page is not in the menu; at either end only the
 * side that exists renders.
 *
 * Rule 12b: the markup renders under every theme; the CSS only under an
 * APEX theme, and the build varies by the `theme` cache context.
 *
 * @package Drupal\apex_widgets\Plugin\Block
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'wg_menu_pager',
  admin_label: new TranslatableMarkup('Previous and next page'),
  category: new TranslatableMarkup('APEX'),
)]
final class MenuPagerBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Finds the neighbouring links.
   *
   * Plugin service properties are protected and writable, never readonly
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected MenuPagerSourceInterface $pagerSource;

  /**
   * Lists the menus for the settings form.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Answers whether the active theme is an APEX theme.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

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
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->pagerSource = $container->get(MenuPagerSourceInterface::class);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{label_display: string, wg_pager_menu: string, wg_pager_scope: string}
   *   The defaults, owned by ApexWidgetsDefaults; keys and types are
   *   block.settings.wg_menu_pager in config/schema/apex_widgets.schema.yml.
   */
  public function defaultConfiguration(): array {
    return [
      'label_display' => ApexWidgetsDefaults::PAGER_LABEL_DISPLAY,
      'wg_pager_menu' => ApexWidgetsDefaults::PAGER_MENU,
      'wg_pager_scope' => ApexWidgetsDefaults::PAGER_SCOPE,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $menus = [];
    foreach ($this->entityTypeManager->getStorage('menu')->loadMultiple() as $id => $menu) {
      $menus[(string) $id] = (string) $menu->label();
    }
    asort($menus);
    $form['wg_pager_menu'] = [
      '#type' => 'select',
      '#title' => $this->t('Menu'),
      '#options' => $menus,
      '#default_value' => $this->configuration['wg_pager_menu'],
      '#required' => TRUE,
    ];
    $form['wg_pager_scope'] = [
      '#type' => 'radios',
      '#title' => $this->t('Step through'),
      '#options' => array_intersect_key([
        'siblings' => $this->t('Pages at the same level as the current page'),
        'tree' => $this->t('The whole menu, in reading order'),
      ], array_flip(ApexWidgetsDefaults::PAGER_SCOPES)),
      '#default_value' => $this->scope(),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['wg_pager_menu'] = (string) $form_state->getValue('wg_pager_menu');
    $this->configuration['wg_pager_scope'] = (string) $form_state->getValue('wg_pager_scope');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The component element, or cache metadata only when there is nothing
   *   to link.
   */
  public function build(): array {
    $cacheMetadata = (new CacheableMetadata())->addCacheContexts(['theme']);
    $neighbours = $this->pagerSource->neighbours(
      (string) $this->configuration['wg_pager_menu'],
      $this->scope(),
      $cacheMetadata,
    );

    $build = [];
    if ($neighbours['previous'] !== NULL || $neighbours['next'] !== NULL) {
      $build = [
        '#type' => 'component',
        '#component' => 'apex_widgets:menu-pager',
        '#props' => [
          'previous' => $neighbours['previous'] ?? [],
          'next' => $neighbours['next'] ?? [],
          'styled' => $this->themeDetection->isApexTheme(),
        ],
      ];
    }
    $cacheMetadata->applyTo($build);
    return $build;
  }

  /**
   * The configured scope, or the default when it is not allowed.
   *
   * @return string
   *   One of ApexWidgetsDefaults::PAGER_SCOPES.
   */
  private function scope(): string {
    $value = (string) ($this->configuration['wg_pager_scope'] ?? '');
    return in_array($value, ApexWidgetsDefaults::PAGER_SCOPES, TRUE)
      ? $value
      : ApexWidgetsDefaults::PAGER_SCOPE;
  }

}
