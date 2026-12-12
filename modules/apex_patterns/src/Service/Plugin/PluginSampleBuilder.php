<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Plugin;

use Drupal\apex_patterns\Service\Element\ElementSampleBuilderInterface;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\Core\Render\ElementInfoManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ComponentPluginManager;

/**
 * Builds the library samples that are a real plugin rendered on this site.
 *
 * Every word comes from the sample content service.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PluginSampleBuilder implements PluginSampleBuilderInterface {

  /**
   * The element id the sample pager uses, one no core pager takes.
   */
  private const PAGER_ELEMENT = 9;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   Creates block plugins.
   * @param \Drupal\Core\Theme\ComponentPluginManager $componentManager
   *   Lists the single directory components.
   * @param \Drupal\Core\Layout\LayoutPluginManagerInterface|null $layoutManager
   *   Creates layout plugins; NULL when no module provides layouts (core's
   *   layout_discovery is off), so layout samples are then unavailable.
   * @param \Drupal\Core\Pager\PagerManagerInterface $pagerManager
   *   Starts the sample pager.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The viewer, for block access.
   * @param \Drupal\Core\Render\ElementInfoManagerInterface $elementInfo
   *   Tells which element types exist.
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   The sample words.
   * @param \Drupal\apex_patterns\Service\Element\ElementSampleBuilderInterface $elementSamples
   *   Builds the html_tag markup of a layout region's sample paragraph.
   */
  public function __construct(
    private readonly BlockManagerInterface $blockManager,
    private readonly ComponentPluginManager $componentManager,
    private readonly ?LayoutPluginManagerInterface $layoutManager,
    private readonly PagerManagerInterface $pagerManager,
    private readonly AccountProxyInterface $currentUser,
    private readonly ElementInfoManagerInterface $elementInfo,
    private readonly SampleContentInterface $sampleContent,
    private readonly ElementSampleBuilderInterface $elementSamples,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function pluginExists(array $component): bool {
    return match ($component['source'] ?? '') {
      'block' => $this->blockManager->hasDefinition($this->blockId($component)),
      'component' => array_key_exists((string) ($component['component'] ?? ''), $this->componentManager->getDefinitions()),
      'layout' => $this->layoutManager !== NULL && $this->layoutManager->hasDefinition((string) ($component['layout'] ?? '')),
      default => TRUE,
    };
  }

  /**
   * The block plugin id of a component, with a menu derivative filled in.
   *
   * A bare menu block id is a deriver base; the sample uses the main menu
   * (apex_menu_block derives from SystemMenuBlock:
   * apex_menu/src/Plugin/Block/ApexMenuBlock.php:40).
   *
   * @param array<string, mixed> $component
   *   A registry component with a `block`.
   *
   * @return string
   *   A plugin id.
   */
  private function blockId(array $component): string {
    $id = (string) ($component['block'] ?? '');
    return in_array($id, ['system_menu_block', 'apex_menu_block'], TRUE) ? $id . ':main' : $id;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSample(array $component, CacheableMetadata $cache): ?array {
    try {
      $block = $this->blockManager->createInstance($this->blockId($component), []);
      if (!$block instanceof BlockPluginInterface || $block instanceof ContextAwarePluginInterface && $block->getContextDefinitions() !== []) {
        // A block that needs a context (a node, say) has nothing to show here.
        return NULL;
      }
      $access = $block->access($this->currentUser, TRUE);
      $cache->addCacheableDependency($access);
      $cache->addCacheableDependency($block);
      if (!$access->isAllowed()) {
        return NULL;
      }
      $build = $block->build();
    }
    catch (\Exception) {
      return NULL;
    }
    if ($build === []) {
      return NULL;
    }
    // Through the block template, as BlockViewBuilder renders a placed block,
    // so the theme's block templates and their classes apply (the branding
    // logo is sized by a class its template adds). No label: the item header
    // names the component.
    $configuration = ['label_display' => '0'] + $block->getConfiguration();
    return [
      '#theme' => 'block',
      '#attributes' => [],
      '#configuration' => $configuration,
      '#plugin_id' => $block->getPluginId(),
      '#base_plugin_id' => $block->getBaseId(),
      '#derivative_plugin_id' => $block->getDerivativeId(),
      'content' => $build,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function componentSample(array $component, ?string $variant, CacheableMetadata $cache): ?array {
    $id = (string) ($component['component'] ?? '');
    $props = match ($id) {
      'apex_back_to_top:button' => $this->backToTopProps($variant),
      'apex_preloader:overlay' => $this->preloaderProps($variant),
      // Any other component renders with its schema defaults.
      default => [],
    };
    if ($props === NULL) {
      return NULL;
    }
    $cache->addCacheTags(['library_info']);
    return ['#type' => 'component', '#component' => $id, '#props' => $props];
  }

  /**
   * The props of the back to top button sample.
   *
   * The schema defaults of apex_back_to_top/components/button/
   * button.component.yml (position, shape, style, icon are required).
   *
   * @param string|null $variant
   *   The variant slug (a shape), or NULL.
   *
   * @return array<string, mixed>|null
   *   The props, or NULL for a variant that is not a shape.
   */
  private function backToTopProps(?string $variant): ?array {
    if ($variant !== NULL && !in_array($variant, ['circle', 'square'], TRUE)) {
      return NULL;
    }
    return [
      'position' => 'bottom-right',
      'shape' => $variant ?? 'circle',
      'style' => 'solid',
      'icon' => 'arrow-up',
      'progress_on' => FALSE,
      // The button is hidden until the page is scrolled; show it.
      'attributes' => new Attribute(['class' => ['is-visible']]),
    ];
  }

  /**
   * The props of the preloader overlay sample.
   *
   * The schema defaults of apex_preloader/components/overlay/
   * overlay.component.yml (style is required).
   *
   * @param string|null $variant
   *   The variant slug (a loader style), or NULL.
   *
   * @return array<string, mixed>|null
   *   The props, or NULL for a variant that is not a loader style.
   */
  private function preloaderProps(?string $variant): ?array {
    $styles = ['dots' => 'spinner', 'logo' => 'logo', 'text' => 'text'];
    if ($variant !== NULL && !isset($styles[$variant])) {
      return NULL;
    }
    return [
      'style' => $styles[$variant ?? 'dots'],
      'animation' => 'spinner',
      'transition' => 'fade',
      'progress' => 'none',
      'text_text' => $this->sampleContent->word('title'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function layoutSample(array $component, CacheableMetadata $cache): ?array {
    if ($this->layoutManager === NULL) {
      return NULL;
    }
    try {
      $layout = $this->layoutManager->createInstance((string) ($component['layout'] ?? ''), []);
      $regions = [];
      foreach (array_keys($layout->getPluginDefinition()->getRegions()) as $region) {
        $regions[$region] = $this->elementSamples->leaf('p', [], $this->sampleContent->word('body-short'));
      }
      return $layout->build($regions);
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function pagerSample(?string $variant, CacheableMetadata $cache): ?array {
    if ($variant === 'mini' && !$this->elementInfo->hasDefinition('mini_pager')) {
      return NULL;
    }
    if ($variant === 'full') {
      // The full pager is the base sample.
      return NULL;
    }
    $this->pagerManager->createPager(50, 10, self::PAGER_ELEMENT);
    $cache->addCacheContexts(['url.query_args.pagers:' . self::PAGER_ELEMENT]);
    // The pager's hidden heading is h4 by default, which skips a level under
    // the item's h2 (or h3); an h3 never skips either way.
    return [
      '#type' => $variant === 'mini' ? 'mini_pager' : 'pager',
      '#element' => self::PAGER_ELEMENT,
      '#pagination_heading_level' => 'h3',
    ];
  }

}
