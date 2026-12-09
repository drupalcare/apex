<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Block\BlockPluginInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Plugin\Context\ContextAwarePluginInterface;
use Drupal\Core\Render\ElementInfoManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\Core\Url;
use Drupal\filter\FilterFormatInterface;

/**
 * Builds the library samples of every component source.
 *
 * Bundle, element and tag samples are built from sample words; block, SDC and
 * layout samples are the real plugin rendered on this site; a region has no
 * standalone render, so it gets a note; view and oembed samples stay "coming".
 *
 * Every word comes from the sample content service. The family's global class
 * (plus a modifier for a three-part id) goes on the sample; no Paragraphs
 * Bundles style field is ever written.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ComponentSampleBuilder implements ComponentSampleBuilderInterface {

  use StringTranslationTrait;

  /**
   * The element id the sample pager uses, one no core pager takes.
   */
  private const PAGER_ELEMENT = 9;

  /**
   * Counter for the unique ids of sample form elements.
   */
  private int $idCounter = 0;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped registry (family classes).
   * @param \Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface $treeBuilder
   *   Registry pattern to unsaved sample paragraph tree.
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   The sample words.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Turns a registry string into the visitor's language.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Gives the paragraph view builder and the text formats.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Lists the fields of a paragraph type.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats today's date.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The request time.
   * @param \Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface $availability
   *   Whether this site has the modules and paragraph types a component needs.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Tells whether the module a component names is enabled.
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   Creates block plugins.
   * @param \Drupal\Core\Layout\LayoutPluginManagerInterface|null $layoutManager
   *   Creates layout plugins; NULL when no module provides layouts (core's
   *   layout_discovery is off), so layout samples are then unavailable.
   * @param \Drupal\Core\Theme\ComponentPluginManager $componentManager
   *   Lists the single directory components.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The viewer, for block access.
   * @param \Drupal\Core\Pager\PagerManagerInterface $pagerManager
   *   Starts the sample pager.
   * @param \Drupal\Core\Render\ElementInfoManagerInterface $elementInfo
   *   Tells which element types exist.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Tells whether a theme a component names is installed.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly SampleTreeBuilderInterface $treeBuilder,
    private readonly SampleContentInterface $sampleContent,
    private readonly PatternTranslatorInterface $translator,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
    private readonly PatternAvailabilityInterface $availability,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly BlockManagerInterface $blockManager,
    private readonly ?LayoutPluginManagerInterface $layoutManager,
    private readonly ComponentPluginManager $componentManager,
    private readonly AccountProxyInterface $currentUser,
    private readonly PagerManagerInterface $pagerManager,
    private readonly ElementInfoManagerInterface $elementInfo,
    private readonly ThemeHandlerInterface $themeHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function availabilityPattern(array $component): array {
    $pattern = ['id' => (string) ($component['id'] ?? '')];
    if (($component['source'] ?? '') === 'bundle' && !empty($component['bundle'])) {
      $pattern['tree'] = ['bundle' => (string) $component['bundle']];
    }
    $modules = array_values(array_filter(array_map('strval', (array) ($component['requires'] ?? []))));
    if ($modules !== []) {
      $pattern['requires'] = ['modules' => $modules];
    }
    return $pattern;
  }

  /**
   * {@inheritdoc}
   */
  public function availability(array $component): array {
    $result = $this->availability->check($this->availabilityPattern($component));
    $source = (string) ($component['source'] ?? '');
    // A region's `module` can be a theme, so only the other sources use it;
    // any other source naming an installed theme (apex_theme) is present too.
    $module = (string) ($component['module'] ?? '');
    if ($module !== '' && $source !== 'region' && !$this->moduleHandler->moduleExists($module) && !$this->themeHandler->themeExists($module) && !in_array($module, $result['missing_modules'], TRUE)) {
      $result['missing_modules'][] = $module;
      $result['available'] = FALSE;
    }
    if ($result['available'] && !$this->pluginExists($component)) {
      // The module may be enabled and still not ship the plugin: say so with
      // no module to enable.
      $result['available'] = FALSE;
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function classes(array $component): array {
    $given = array_values(array_filter(array_map('strval', (array) ($component['classes'] ?? []))));
    if ($given !== []) {
      return $given;
    }
    $global = $this->globalClass($component);
    if ($global === '') {
      return [];
    }
    $classes = [$global];
    $parts = explode('.', (string) ($component['id'] ?? ''));
    if (count($parts) === 3) {
      $classes[] = $global . '--' . Html::cleanCssIdentifier($parts[2]);
    }
    return $classes;
  }

  /**
   * {@inheritdoc}
   */
  public function build(array $component): ?array {
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['languages:language_interface']);
    $base = $this->sampleFor($component, $this->classes($component), NULL, $cache);
    if ($base === NULL) {
      return NULL;
    }
    $contained = ($component['source'] ?? '') === 'component';
    $build = ['base' => $this->frame($base, NULL, $contained)];
    $global = $this->globalClass($component);
    $count = 0;
    // Block, layout, region, field and pager samples are one real thing: their
    // registry variants are not separate class modifiers, so no variant frames.
    $variantSources = ['bundle', 'tag', 'element', 'component'];
    foreach ((array) ($component['variants'] ?? []) as $slug) {
      if (!in_array($component['source'] ?? '', $variantSources, TRUE) || $global === '' || $count >= self::MAX_VARIANTS) {
        break;
      }
      $slug = (string) $slug;
      $classes = array_merge($this->classes($component), [$global . '--' . Html::cleanCssIdentifier($slug)]);
      $sample = $this->sampleFor($component, $classes, $slug, $cache);
      if ($sample !== NULL) {
        $build['variant_' . $count] = $this->frame($sample, $slug, $contained);
        $count++;
      }
    }
    $cache->applyTo($build);
    return $build;
  }

  /**
   * The family global class of a component, or an empty string.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return string
   *   The class.
   */
  private function globalClass(array $component): string {
    $families = $this->registry->families();
    return (string) ($families[$component['family'] ?? '']['global_class'] ?? '');
  }

  /**
   * One sample inside a frame, with a caption for a variant.
   *
   * @param array<string, mixed> $sample
   *   The sample render array.
   * @param string|null $slug
   *   The variant slug, or NULL for the base sample.
   * @param bool $contained
   *   TRUE to make the frame the containing block of fixed-position content
   *   (a single directory component that pins itself to the viewport).
   *
   * @return array<string, mixed>
   *   The framed sample.
   */
  private function frame(array $sample, ?string $slug, bool $contained = FALSE): array {
    $classes = ['apex-patterns-library-item__variant'];
    if ($contained) {
      $classes[] = 'apex-patterns-library-item__variant--contained';
    }
    $frame = $this->composite('div', ['class' => $classes], []);
    if ($slug !== NULL) {
      // The registry's readable name for the slug; every slug has one (a data
      // test checks it), the spelled-out slug is only a last resort.
      $label = $this->translator->translate($this->registry->labels()[$slug] ?? ucfirst(str_replace('-', ' ', $slug)));
      $frame['caption'] = $this->leaf('p', ['class' => ['apex-patterns-library-item__caption']], (string) $label);
    }
    $frame['sample'] = $sample;
    return $frame;
  }

  /**
   * One sample of a component by its source.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL.
   */
  private function sampleFor(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    return match ($component['source'] ?? '') {
      'bundle' => $this->bundleSample($component, $classes),
      'tag' => $this->tagSample($component, $classes, $variant, $cache),
      'element' => $this->elementSample($component, $classes, $variant, $cache),
      'block' => $this->blockSample($component, $cache),
      'component' => $this->componentSample($component, $variant, $cache),
      'layout' => $this->layoutSample($component, $cache),
      'region' => $this->regionSample($component, $classes),
      'field' => $this->fieldSample($component, $classes, $variant, $cache),
      default => NULL,
    };
  }

  /**
   * A bundle component: an unsaved paragraph through the sample tree builder.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `bundle`.
   * @param list<string> $classes
   *   The classes to apply to the paragraph.
   *
   * @return array<string, mixed>
   *   The rendered paragraph.
   */
  private function bundleSample(array $component, array $classes): array {
    $bundle = (string) ($component['bundle'] ?? '');
    $content = [];
    foreach ($this->entityFieldManager->getFieldDefinitions('paragraph', $bundle) as $name => $definition) {
      if ($definition->getFieldStorageDefinition()->isBaseField()
        || in_array($name, SampleTreeBuilderInterface::STYLE_FIELDS, TRUE)
        || $definition->getType() === 'entity_reference_revisions') {
        continue;
      }
      $content[$name] = '';
    }
    $pattern = [
      'id' => (string) $component['id'],
      'classes' => ['global' => $classes[0] ?? '', 'variant' => array_slice($classes, 1)],
      'tree' => ['bundle' => $bundle, 'content' => $content],
    ];
    $root = $this->treeBuilder->build($pattern);
    return $this->entityTypeManager->getViewBuilder('paragraph')->view($root, 'default');
  }

  /**
   * A tag component: html_tag markup with words that fit the tag.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `tag`.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL.
   */
  private function tagSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    $family = (string) ($component['family'] ?? '');
    $tag = (string) ($component['tag'] ?? '');
    $attributes = ['class' => $classes];
    $word = fn (string $kind): string => $this->sampleContent->word($kind);

    if ($family === 'button-group') {
      return $this->composite('div', $attributes, [
        $this->sampleButton($word('link-label'), $this->buttonClasses('primary')),
        $this->sampleButton($word('link-label'), $this->buttonClasses('secondary')),
      ]);
    }
    if ($family === 'footer') {
      $links = [];
      for ($i = 0; $i < 3; $i++) {
        $links[] = $this->composite('li', [], [$this->link($word('link-label'), [])]);
      }
      return $this->composite('div', $attributes, [
        $this->leaf('p', [], $word('body-short')),
        $this->composite('ul', [], $links),
      ]);
    }
    if ($family === 'toast') {
      // The container holds the toast: the outer class is the container's.
      $given = array_values(array_map('strval', (array) ($component['classes'] ?? [])));
      $outer = [(string) end($given)];
      $inner = array_values(array_diff($classes, $outer));
      return $this->composite('div', ['class' => $outer], [
        $this->composite('div', ['class' => $inner], [$this->leaf('p', [], $word('body-short'))]),
      ]);
    }
    if ($family === 'kicker') {
      return $this->leaf('p', $attributes, $word('kicker'));
    }
    if ($family === 'lead') {
      return $this->leaf('p', $attributes, $word('body-short'));
    }

    switch ($tag) {
      case 'h1':
      case 'h2':
      case 'h3':
      case 'h4':
      case 'h5':
      case 'h6':
        $level = ($variant !== NULL && preg_match('/^h[1-6]$/', $variant) === 1) ? $variant : $tag;
        return $this->leaf($level, $attributes, $word('title'));

      case 'p':
        return $this->leaf('p', $attributes, $word('body-short'));

      case 'blockquote':
        return $this->composite('blockquote', $attributes, [
          $this->leaf('p', [], $word('quote')),
          $this->leaf('cite', [], $word('attribution')),
        ]);

      case 'ul':
        $items = [];
        for ($i = 0; $i < 3; $i++) {
          $items[] = $this->leaf('li', [], $word('item-name'));
        }
        return $this->composite($variant === 'numbered' ? 'ol' : 'ul', $attributes, $items);

      case 'code':
        // A fixed code sample: code is not prose, so it is not translated.
        if ($variant === 'block') {
          return $this->composite('pre', $attributes, [$this->leaf('code', [], "\$total = 2 + 2;\necho \$total;")]);
        }
        if ($variant === 'kbd') {
          return $this->leaf('kbd', $attributes, 'Ctrl');
        }
        return $this->leaf('code', $attributes, "\$total = 2 + 2;");

      case 'time':
        $now = $this->time->getRequestTime();
        $cache->addCacheContexts(['timezone']);
        $cache->setCacheMaxAge(3600);
        return $this->leaf('time', $attributes + ['datetime' => $this->dateFormatter->format($now, 'custom', 'Y-m-d')], $this->dateFormatter->format($now, 'medium'));

      case 'span':
        return $this->leaf('span', $attributes, $word('item-name'));

      case 'a':
        return $this->leaf('a', $attributes + ['href' => '#main-content'], $word('link-label'));

      case 'hr':
        return ['#type' => 'html_tag', '#tag' => 'hr', '#attributes' => $attributes];

      case 'progress':
        return $this->leaf('progress', $attributes + ['value' => 60, 'max' => 100], '60%');
    }
    return NULL;
  }

  /**
   * An element component: a render array of that #type with sample words.
   *
   * @param array<string, mixed> $component
   *   A registry component with an `element`.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL when the element needs a real query or view.
   */
  private function elementSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    $element = (string) ($component['element'] ?? '');
    $isField = ($component['family'] ?? '') === 'field';
    $word = fn (string $kind): string => $this->sampleContent->word($kind);
    $classKey = $isField ? '#wrapper_attributes' : '#attributes';

    switch ($element) {
      case 'button':
        return $this->sampleButton($word('link-label'), $classes);

      case 'link':
        return $this->link($word('link-label'), $classes);

      case 'textfield':
      case 'email':
      case 'tel':
      case 'textarea':
      case 'file':
      case 'date':
        return $this->field($element, $word('item-name'), $classes, $classKey);

      case 'select':
        $options = [];
        for ($i = 0; $i < 3; $i++) {
          $name = $word('item-name');
          $options[$name] = $name;
        }
        return $this->field('select', $word('item-name'), $classes, $classKey) + ['#options' => $options];

      case 'checkbox':
        return $this->field('checkbox', $word('item-name'), $classes, $classKey) + ['#return_value' => 1];

      case 'radio':
        $group = $this->composite('div', [], []);
        $name = 'apex-patterns-sample-radio-' . ++$this->idCounter;
        for ($i = 0; $i < 3; $i++) {
          $radio = $this->field('radio', $word('item-name'), $classes, $classKey);
          $radio['#return_value'] = $i;
          $radio['#name'] = $name;
          $radio['#value'] = FALSE;
          $group[] = $radio;
        }
        return $group;

      case 'fieldset':
        return $this->fieldset($classes, $word);

      case 'actions':
        return ['#type' => 'actions', '#attributes' => ['class' => $classes]] + $this->sampleActions($word);

      case 'form':
        // Never a real form: a container that holds a fieldset and actions.
        return $this->composite('div', ['class' => $classes, 'data-apex-patterns-sample' => 'form'], [
          $this->fieldset([], $word),
          ['#type' => 'actions'] + $this->sampleActions($word),
        ]);

      case 'table':
        $header = [$word('item-name'), $word('item-name'), $word('item-name')];
        $rows = [];
        for ($r = 0; $r < 3; $r++) {
          $rows[] = [$word('item-name'), $word('item-name'), $word('item-name')];
        }
        return ['#type' => 'table', '#header' => $header, '#rows' => $rows, '#attributes' => ['class' => $classes]];

      case 'status_messages':
        $types = in_array($variant, ['status', 'warning', 'error'], TRUE) ? [$variant] : ['status', 'warning', 'error'];
        $messages = [];
        foreach ($types as $type) {
          $messages[$type][] = Markup::create(Html::escape($word('body-short')));
        }
        return $this->composite('div', ['class' => $classes], [
          [
            // The element's own theme call: #type status_messages ignores a
            // given list and prints the session's messages.
            '#theme' => 'status_messages',
            '#message_list' => $messages,
            '#status_headings' => [
              'status' => $this->translator->translate('Status'),
              'warning' => $this->translator->translate('Warning'),
              'error' => $this->translator->translate('Error'),
            ],
          ],
        ]);

      case 'processed_text':
        $format = $this->entityTypeManager->getStorage('filter_format')->load('basic_html');
        $build = ['#type' => 'processed_text', '#text' => $word('body-medium'), '#format' => 'plain_text'];
        if ($format instanceof FilterFormatInterface && $format->filters('filter_html')->status) {
          $build['#format'] = $format->id();
          $cache->addCacheableDependency($format);
        }
        return $this->composite('div', ['class' => $classes], [$build]);
    }
    if ($element === 'pager') {
      return $this->pagerSample($variant, $cache);
    }
    return NULL;
  }

  /**
   * Whether the plugin or component a registry component names exists.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return bool
   *   TRUE when it exists or the source names no plugin.
   */
  private function pluginExists(array $component): bool {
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
   * A block component: the real block, built for the viewer.
   *
   * Blocks that describe the current page (task tabs, page title,
   * breadcrumb) render what they show for THIS page. A block the viewer may not
   * see, one that builds nothing, or one that cannot build here gives NULL.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `block`.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   The block's render array, or NULL.
   */
  private function blockSample(array $component, CacheableMetadata $cache): ?array {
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
   * A single directory component, rendered with props from its own schema.
   *
   * Props are the schema defaults of apex_back_to_top/components/button/
   * button.component.yml (position, shape, style, icon are required) and
   * apex_preloader/components/overlay/overlay.component.yml (style is
   * required). A variant slug selects the shape (back to top) or the loader
   * style (preloader).
   *
   * @param array<string, mixed> $component
   *   A registry component with a `component`.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL for a variant this component has no prop for.
   */
  private function componentSample(array $component, ?string $variant, CacheableMetadata $cache): ?array {
    $id = (string) ($component['component'] ?? '');
    switch ($id) {
      case 'apex_back_to_top:button':
        if ($variant !== NULL && !in_array($variant, ['circle', 'square'], TRUE)) {
          return NULL;
        }
        $props = [
          'position' => 'bottom-right',
          'shape' => $variant ?? 'circle',
          'style' => 'solid',
          'icon' => 'arrow-up',
          'progress_on' => FALSE,
          // The button is hidden until the page is scrolled; show it.
          'attributes' => new Attribute(['class' => ['is-visible']]),
        ];
        break;

      case 'apex_preloader:overlay':
        $styles = ['dots' => 'spinner', 'logo' => 'logo', 'text' => 'text'];
        if ($variant !== NULL && !isset($styles[$variant])) {
          return NULL;
        }
        $props = [
          'style' => $styles[$variant ?? 'dots'],
          'animation' => 'spinner',
          'transition' => 'fade',
          'progress' => 'none',
          'text_text' => $this->sampleContent->word('title'),
        ];
        break;

      default:
        // Any other component renders with its schema defaults.
        $props = [];
    }
    $cache->addCacheTags(['library_info']);
    return ['#type' => 'component', '#component' => $id, '#props' => $props];
  }

  /**
   * A layout component: the real layout with a sample paragraph per region.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `layout`.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   The layout's render array, or NULL when it cannot be built.
   */
  private function layoutSample(array $component, CacheableMetadata $cache): ?array {
    if ($this->layoutManager === NULL) {
      return NULL;
    }
    try {
      $layout = $this->layoutManager->createInstance((string) ($component['layout'] ?? ''), []);
      $regions = [];
      foreach (array_keys($layout->getPluginDefinition()->getRegions()) as $region) {
        $regions[$region] = $this->leaf('p', [], $this->sampleContent->word('body-short'));
      }
      return $layout->build($regions);
    }
    catch (\Exception) {
      return NULL;
    }
  }

  /**
   * A region component: a note, since a region has no standalone render.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `region`.
   * @param list<string> $classes
   *   The component's classes.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function regionSample(array $component, array $classes): array {
    $children = [
      [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t("Shown in this page's own @region region.", ['@region' => (string) ($component['region'] ?? '')]),
      ],
    ];
    if ($classes !== []) {
      $code = [];
      foreach ($classes as $class) {
        $code[] = $this->leaf('code', [], $class);
      }
      $children[] = $this->composite('p', [], $code);
    }
    return $this->composite('div', ['class' => ['apex-patterns-library-item__region-note']], $children);
  }

  /**
   * A field component: the sample person picture; oembed has no sample.
   *
   * @param array<string, mixed> $component
   *   A registry component with a `field`.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array or NULL.
   */
  private function fieldSample(array $component, array $classes, ?string $variant, CacheableMetadata $cache): ?array {
    if (($component['field'] ?? '') !== 'image' || $variant !== NULL) {
      // An oembed sample needs a remote video URL.
      return NULL;
    }
    // sample-person-1.jpg is a 1:1 picture; image() rotates among 1:1 ones.
    $picked = NULL;
    $tries = count(array_filter($this->sampleContent->declaredImages(), static fn (array $image): bool => $image['aspect'] === '1:1'));
    for ($i = 0; $i < max(1, $tries); $i++) {
      $image = $this->sampleContent->image('1:1');
      if ($image === NULL) {
        return NULL;
      }
      $picked ??= $image;
      if (basename((string) $image['file']->getFileUri()) === 'sample-person-1.jpg') {
        $picked = $image;
        break;
      }
    }
    $styles = $this->entityTypeManager->getStorage('image_style');
    $style = $styles->load('apex_ri_card_sm') ?? $styles->load('thumbnail');
    if ($style === NULL || $picked === NULL) {
      return NULL;
    }
    $cache->addCacheableDependency($style);
    $cache->addCacheableDependency($picked['file']);
    return [
      '#theme' => 'image_style',
      '#style_name' => $style->id(),
      '#uri' => $picked['file']->getFileUri(),
      '#alt' => $picked['alt'],
      '#attributes' => ['class' => $classes],
    ];
  }

  /**
   * The element pager, over a pretend list of 50 items at element 9.
   *
   * @param string|null $variant
   *   The variant slug, or NULL.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cache metadata.
   *
   * @return array<string, mixed>|null
   *   A render array, or NULL for the mini variant when this site has no
   *   mini_pager element.
   */
  private function pagerSample(?string $variant, CacheableMetadata $cache): ?array {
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

  /**
   * Classes of a sample button of one kind.
   *
   * @param string $kind
   *   The button modifier, for example "primary".
   *
   * @return list<string>
   *   The family class and its modifier.
   */
  private function buttonClasses(string $kind): array {
    $global = (string) ($this->registry->families()['button']['global_class'] ?? '');
    return $global === '' ? [] : [$global, $global . '--' . $kind];
  }

  /**
   * A button element that does not submit anything.
   *
   * @param string $label
   *   The button text.
   * @param list<string> $classes
   *   The classes to apply.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function sampleButton(string $label, array $classes): array {
    // A plain button element, because #type button always renders type="submit".
    return $this->leaf('button', ['type' => 'button', 'class' => $classes], $label);
  }

  /**
   * A link element that goes nowhere.
   *
   * @param string $title
   *   The link text.
   * @param list<string> $classes
   *   The classes to apply.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function link(string $title, array $classes): array {
    return [
      '#type' => 'link',
      '#title' => $title,
      '#url' => Url::fromRoute('<none>'),
      '#attributes' => ['class' => $classes],
    ];
  }

  /**
   * One form element outside any form.
   *
   * @param string $type
   *   The element #type.
   * @param string $title
   *   The label.
   * @param list<string> $classes
   *   The classes to apply.
   * @param string $classKey
   *   Where the classes go: #attributes or #wrapper_attributes.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function field(string $type, string $title, array $classes, string $classKey): array {
    $id = 'apex-patterns-sample-' . ++$this->idCounter;
    $build = [
      '#type' => $type,
      '#title' => $title,
      '#id' => $id,
      '#disabled' => FALSE,
      '#attributes' => ['id' => $id],
      $classKey => ['class' => $classes],
    ];
    if ($type === 'textarea') {
      // The textarea template reads #value, which a form would have set.
      $build['#value'] = '';
    }
    return $build;
  }

  /**
   * A fieldset with two text fields.
   *
   * @param list<string> $classes
   *   The classes to apply.
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function fieldset(array $classes, callable $word): array {
    return [
      '#type' => 'fieldset',
      '#title' => $word('title'),
      '#attributes' => ['class' => $classes],
      'first' => $this->field('textfield', $word('item-name'), [], '#wrapper_attributes'),
      'second' => $this->field('textfield', $word('item-name'), [], '#wrapper_attributes'),
    ];
  }

  /**
   * Two buttons for an actions element.
   *
   * @param callable $word
   *   Gives a sample word of a kind.
   *
   * @return array<string, mixed>
   *   Two child render arrays.
   */
  private function sampleActions(callable $word): array {
    return [
      'primary' => $this->sampleButton($word('link-label'), $this->buttonClasses('primary')),
      'secondary' => $this->sampleButton($word('link-label'), $this->buttonClasses('secondary')),
    ];
  }

  /**
   * A plain tag holding text, as html_tag.
   *
   * @param string $tag
   *   The tag name.
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param string $text
   *   Plain text; it is escaped.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function leaf(string $tag, array $attributes, string $text): array {
    return [
      '#type' => 'html_tag',
      '#tag' => $tag,
      '#value' => Markup::create(Html::escape($text)),
      '#attributes' => $attributes,
    ];
  }

  /**
   * A tag that holds child render arrays.
   *
   * @param string $tag
   *   The tag name (letters and digits only).
   * @param array<string, mixed> $attributes
   *   The attributes.
   * @param list<array<string, mixed>> $children
   *   The children.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function composite(string $tag, array $attributes, array $children): array {
    assert(preg_match('/^[a-z][a-z0-9]*$/', $tag) === 1);
    $build = [
      '#prefix' => Markup::create('<' . $tag . new Attribute($attributes) . '>'),
      '#suffix' => Markup::create('</' . $tag . '>'),
    ];
    foreach ($children as $child) {
      $build[] = $child;
    }
    return $build;
  }

}
