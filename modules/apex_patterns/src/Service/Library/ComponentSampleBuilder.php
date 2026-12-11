<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Element\ElementSampleBuilderInterface;
use Drupal\apex_patterns\Service\Entity\EntitySampleBuilderInterface;
use Drupal\apex_patterns\Service\Plugin\PluginSampleBuilderInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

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
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped registry (family classes).
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Turns a registry string into the visitor's language.
   * @param \Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface $availability
   *   Whether this site has the modules and paragraph types a component needs.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   Tells whether the module a component names is enabled.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   Tells whether a theme a component names is installed.
   * @param \Drupal\apex_patterns\Service\Element\ElementSampleBuilderInterface $elementSamples
   *   Builds the tag and element samples and the html_tag markup helpers.
   * @param \Drupal\apex_patterns\Service\Plugin\PluginSampleBuilderInterface $pluginSamples
   *   Builds the block, single directory component, layout and pager samples.
   * @param \Drupal\apex_patterns\Service\Entity\EntitySampleBuilderInterface $entitySamples
   *   Builds the bundle and field samples.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly PatternTranslatorInterface $translator,
    private readonly PatternAvailabilityInterface $availability,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly ElementSampleBuilderInterface $elementSamples,
    private readonly PluginSampleBuilderInterface $pluginSamples,
    private readonly EntitySampleBuilderInterface $entitySamples,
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
    if ($result['available'] && !$this->pluginSamples->pluginExists($component)) {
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
    $frame = $this->elementSamples->composite('div', ['class' => $classes], []);
    if ($slug !== NULL) {
      // The registry's readable name for the slug; every slug has one (a data
      // test checks it), the spelled-out slug is only a last resort.
      $label = $this->translator->translate($this->registry->labels()[$slug] ?? ucfirst(str_replace('-', ' ', $slug)));
      $frame['caption'] = $this->elementSamples->leaf('p', ['class' => ['apex-patterns-library-item__caption']], (string) $label);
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
      'bundle' => $this->entitySamples->bundleSample($component, $classes),
      'tag' => $this->elementSamples->tagSample($component, $classes, $variant, $cache),
      // The pager is plugin-backed, so the plugin samples build it, not the
      // element samples.
      'element' => (string) ($component['element'] ?? '') === 'pager'
        ? $this->pluginSamples->pagerSample($variant, $cache)
        : $this->elementSamples->elementSample($component, $classes, $variant, $cache),
      'block' => $this->pluginSamples->blockSample($component, $cache),
      'component' => $this->pluginSamples->componentSample($component, $variant, $cache),
      'layout' => $this->pluginSamples->layoutSample($component, $cache),
      'region' => $this->regionSample($component, $classes),
      'field' => $this->entitySamples->fieldSample($component, $classes, $variant, $cache),
      default => NULL,
    };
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
        $code[] = $this->elementSamples->leaf('code', [], $class);
      }
      $children[] = $this->elementSamples->composite('p', [], $code);
    }
    return $this->elementSamples->composite('div', ['class' => ['apex-patterns-library-item__region-note']], $children);
  }

}
