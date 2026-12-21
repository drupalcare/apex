<?php

declare(strict_types=1);

namespace Drupal\apex_responsive_image\Plugin\Field\FieldFormatter;

use Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface;
use Drupal\apex_responsive_image\Service\Builder\ResponsiveSizesBuilderInterface;
use Drupal\block\BlockInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Drupal\image\ImageStyleInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Plugin implementation of the 'apex_responsive_image' formatter.
 *
 * Renders image fields with a srcset and a two-part sizes attribute: "auto"
 * first, so a supporting browser measures the slot itself, followed by a
 * layout-aware width computed at build time from block placement and the
 * grid for the content region.
 *
 * The computed value is only the fallback: a formatter cannot know which
 * region the image lands in. See AUTO_SIZES_PREFIX.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 * @phpstan-ignore-next-line missingType.generics
 */
#[FieldFormatter(
  id: 'apex_responsive_image',
  label: new TranslatableMarkup(
    'APEX Responsive Image',
  ),
  description: new TranslatableMarkup(
    'Display images with layout-aware responsive sizing.',
  ),
  field_types: ['image'],
)]
final class ApexResponsiveImageFormatter extends FormatterBase {

  /**
   * Leading entry of the sizes attribute: let the browser measure the slot.
   *
   * The computed value that follows is a fallback: a server-side sizes value
   * cannot know which region the image lands in, so it is written for the
   * content region.
   *
   * "auto" makes the browser use the image's own rendered width. It is only
   * valid on a lazy image (every image here ships loading="lazy"); if
   * apex_performance promotes one to eager, or the browser does not support
   * it, the computed entry applies.
   *
   * apex_performance's sizes-auto behavior does the same client side for
   * images without sizes, and skips ours ([srcset]:not([sizes])).
   *
   * @see https://html.spec.whatwg.org/multipage/images.html#sizes-attributes
   */
  private const AUTO_SIZES_PREFIX = 'auto, ';

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The theme manager.
   *
   * @var \Drupal\Core\Theme\ThemeManagerInterface
   */
  protected ThemeManagerInterface $themeManager;

  /**
   * The file URL generator.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected FileUrlGeneratorInterface $fileUrlGenerator;

  /**
   * The responsive sizes builder.
   *
   * @var \Drupal\apex_responsive_image\Service\Builder\ResponsiveSizesBuilderInterface
   */
  protected ResponsiveSizesBuilderInterface $sizesBuilder;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->themeManager = $container->get('theme.manager');
    $instance->fileUrlGenerator = $container->get('file_url_generator');
    $instance->sizesBuilder = $container->get('apex_responsive_image.sizes_builder');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * Depends on the configured mode, so deleting the mode lists and updates the
   * display instead of leaving a formatter that points at nothing. Pattern:
   * core ResponsiveImageFormatter::calculateDependencies(), which solves the
   * same problem (a formatter storing a config entity id).
   *
   * @return array<string, array<int, string>>
   *   The dependencies, keyed by type.
   */
  public function calculateDependencies(): array {
    $dependencies = parent::calculateDependencies();
    $modeId = $this->getSetting('apex_responsive_image_mode');
    if (is_string($modeId) && $modeId !== '') {
      $mode = $this->entityTypeManager
        ->getStorage('apex_responsive_image_mode')
        ->load($modeId);
      if ($mode instanceof ApexResponsiveImageModeInterface) {
        $dependencies[$mode->getConfigDependencyKey()][] = $mode->getConfigDependencyName();
      }
    }
    return $dependencies;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default formatter settings.
   */
  public static function defaultSettings(): array {
    return [
      'apex_responsive_image_mode' => '',
      'image_link' => '',
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The settings form elements.
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $elements = parent::settingsForm($form, $form_state);

    $elements['apex_responsive_image_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('APEX Responsive Mode'),
      '#description' => $this->t('Select a responsive image mode. Each mode defines which image styles to serve at different display widths. The sizes attribute is computed automatically from your layout (region widths, sidebars, padding). The browser selects the best image — on Retina screens it picks a larger source automatically.'),
      '#options' => $this->getResponsiveModeOptions(),
      '#default_value' => $this->getSetting('apex_responsive_image_mode'),
      '#required' => TRUE,
    ];

    $elements['image_link'] = [
      '#type' => 'select',
      '#title' => $this->t('Image link'),
      '#options' => [
        '' => $this->t('Nothing'),
        'content' => $this->t('Content'),
        'file' => $this->t('File'),
      ],
      '#default_value' => $this->getSetting('image_link'),
    ];

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    $summary = [];

    $modeId = $this->getSetting('apex_responsive_image_mode');
    if ($modeId) {
      $mode = $this->entityTypeManager
        ->getStorage('apex_responsive_image_mode')
        ->load($modeId);
      $summary[] = $this->t('Mode: @mode', [
        '@mode' => $mode ? $mode->label() : $modeId,
      ]);
    }
    else {
      $summary[] = $this->t('No mode selected');
    }

    $link = $this->getSetting('image_link');
    if ($link) {
      $summary[] = $this->t('Linked to: @link', ['@link' => $link]);
    }

    return $summary;
  }

  /**
   * {@inheritdoc}
   *
   * Builds the srcset and sizes render array. The sizes attribute is
   * computed at build time by determining the populated regions from
   * block placement, then calculating the slot width for the content
   * region based on the actual grid layout and theme settings.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   The field items to render.
   * @param string $langcode
   *   The language code of the rendered items.
   */
  public function viewElements(
    FieldItemListInterface $items,
    $langcode,
  ): array {
    $elements = [];
    $modeId = $this->getSetting('apex_responsive_image_mode');

    if (!$modeId) {
      return $elements;
    }

    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface|null $mode */
    $mode = $this->entityTypeManager
      ->getStorage('apex_responsive_image_mode')
      ->load($modeId);

    if (!$mode instanceof ApexResponsiveImageModeInterface) {
      return $elements;
    }

    // Load image styles for srcset generation.
    $mappings = $mode->getMappings();
    $imageStyles = $this->loadImageStyles($mappings);
    $fallbackStyle = $this->loadFallbackStyle($mode);

    // Build cache metadata.
    $themeName = $this->themeManager->getActiveTheme()->getName();
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme', 'route']);
    $cacheMetadata->addCacheableDependency($mode);

    // Compute the fallback sizes value from block placement. 'content' is
    // the only region this formatter can reason about, not necessarily where
    // the image lands (hence AUTO_SIZES_PREFIX). The builder adds the
    // resolved site width's cacheability.
    $populatedRegions = $this->getPopulatedRegions($themeName);
    $sizes = $this->sizesBuilder->buildSizesAttribute(
      'content',
      $populatedRegions,
      $cacheMetadata,
    );

    // Add cache tags for block config so sizes recalculate when
    // blocks are added/removed from sidebar regions.
    $cacheMetadata->addCacheTags(['config:block_list']);

    // ImageItem is the true type (image fields only). Removing the tag
    // gives `property.notFound` on `$item->entity`; PHPStan cannot see the
    // image module's namespace (suppressed in modules/apex/phpstan.neon).
    /** @var \Drupal\image\Plugin\Field\FieldType\ImageItem $item */
    foreach ($items as $delta => $item) {
      // Recursive domain guard. @phpstan-ignore-next-line
      if (!is_string($delta) && !is_int($delta)) {
        continue;
      }
      /** @var \Drupal\file\FileInterface|null $file */
      $file = $item->entity;
      if (!$file) {
        continue;
      }

      $fileUri = $file->getFileUri();
      $alt = $item->alt ?? '';
      $title = $item->title ?? '';
      $width = $item->width
        ? (int) $item->width : NULL;
      $height = $item->height
        ? (int) $item->height : NULL;

      // Build srcset from image styles. The largest style's transformed
      // dimensions become the img width/height, so the aspect ratio matches
      // the (possibly cropped) sources and the intrinsic size does not cap
      // the rendered width.
      $srcsetParts = [];
      $displayWidth = NULL;
      $displayHeight = NULL;
      foreach ($imageStyles as $style) {
        $dimensions = ['width' => $width, 'height' => $height];
        $style->transformDimensions($dimensions, $fileUri);
        $url = $this->fileUrlGenerator->transformRelative(
          $style->buildUrl($fileUri),
        );
        $w = $dimensions['width'] ?? 0;

        // A style that does not upscale returns the source width for every
        // target above it, and a srcset may not list one width twice.
        if ($w > 0 && !isset($srcsetParts[$w])) {
          $srcsetParts[$w] = $url . ' ' . $w . 'w';
          if ($displayWidth === NULL || $w > $displayWidth) {
            $displayWidth = (int) $dimensions['width'];
            $displayHeight = (int) $dimensions['height'];
          }
        }
      }
      // Fall back to original dimensions if no styles produced output.
      $displayWidth = $displayWidth ?? $width;
      $displayHeight = $displayHeight ?? $height;

      // Fallback src: relative URL for multisite compatibility.
      $srcUrl = $fallbackStyle
        ? $this->fileUrlGenerator->transformRelative(
            $fallbackStyle->buildUrl($fileUri),
          )
        : $this->fileUrlGenerator->generateString($fileUri);

      // Build the image render element.
      //
      // Every image ships loading="lazy", as core does
      // (core/lib/Drupal/Core/Theme/ImagePreprocess.php:85-86). LCP
      // candidates are apex_performance's job
      // (ApexPerformanceHooks::preprocessImage() replaces this attribute);
      // render order is not document order, so this formatter cannot pick one.
      $image = [
        '#theme' => 'image',
        '#uri' => $srcUrl,
        '#alt' => $alt,
        '#title' => $title ?: NULL,
        '#width' => $displayWidth,
        '#height' => $displayHeight,
        '#attributes' => ['loading' => 'lazy', 'decoding' => 'async'],
      ];

      if ($srcsetParts !== []) {
        $image['#attributes']['srcset'] = implode(', ', $srcsetParts);
        $image['#attributes']['sizes'] = self::AUTO_SIZES_PREFIX . $sizes;
      }

      // Resolve link URL if configured.
      $url = NULL;
      $linkSetting = $this->getSetting('image_link');
      if ($linkSetting === 'content') {
        $entity = $items->getEntity();
        if ($entity->hasLinkTemplate('canonical')) {
          $url = $entity->toUrl();
        }
      }
      elseif ($linkSetting === 'file') {
        $url = Url::fromUri($this->fileUrlGenerator->generateAbsoluteString($fileUri));
      }

      // Wrap image in formatter template which handles optional link.
      $elements[$delta] = [
        '#theme' => 'apex_responsive_image_formatter',
        '#image' => $image,
        '#url' => $url,
      ];

      $cacheMetadata->applyTo($elements[$delta]);
    }

    return $elements;
  }

  /**
   * Gets populated regions by checking block placement for the theme.
   *
   * Queries the block storage to determine which regions have active
   * blocks placed. The 'content' region is always included since
   * the formatter is rendering content within it.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string[]
   *   List of populated region machine names.
   */
  private function getPopulatedRegions(string $themeName): array {
    $populated = ['content'];

    /** @var \Drupal\block\BlockInterface[] $blocks */
    $blocks = $this->entityTypeManager
      ->getStorage('block')
      ->loadByProperties([
        'theme' => $themeName,
        'status' => TRUE,
      ]);

    foreach ($blocks as $block) {
      // @phpstan-ignore instanceof.alwaysTrue
      if (!$block instanceof BlockInterface) {
        continue;
      }
      $region = $block->getRegion();
      if (!in_array($region, $populated, TRUE)) {
        $populated[] = $region;
      }
    }

    return $populated;
  }

  /**
   * Gets available responsive mode options for the settings form.
   *
   * @return array<string, string>
   *   Keyed by machine name, value is the label.
   */
  private function getResponsiveModeOptions(): array {
    $options = ['' => $this->t('- Select -')];

    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface[] $modes */
    $modes = $this->entityTypeManager
      ->getStorage('apex_responsive_image_mode')
      ->loadMultiple();

    foreach ($modes as $mode) {
      $options[$mode->id()] = $mode->label();
    }

    return $options;
  }

  /**
   * Loads image styles referenced by the mode's mappings.
   *
   * A mapping that names a style which will not load is skipped in silence,
   * costing one srcset candidate and raising nothing. That is deliberate — a
   * missing style must not take the whole image down — and it is why
   * ResponsiveImageFormatterRenderTest counts candidates against mappings.
   *
   * @param array<array{image_style: string}> $mappings
   *   The mode's image style mappings.
   *
   * @return list<\Drupal\image\ImageStyleInterface>
   *   The loaded image styles, in mapping order.
   */
  private function loadImageStyles(array $mappings): array {
    $result = [];
    $storage = $this->entityTypeManager->getStorage('image_style');

    foreach ($mappings as $mapping) {
      $style = $storage->load($mapping['image_style']);
      if ($style instanceof ImageStyleInterface) {
        $result[] = $style;
      }
    }

    return $result;
  }

  /**
   * Loads the fallback image style.
   *
   * @param \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $mode
   *   The responsive image mode entity.
   *
   * @return \Drupal\image\ImageStyleInterface|null
   *   The fallback image style, or NULL if not found.
   */
  private function loadFallbackStyle(ApexResponsiveImageModeInterface $mode): ?ImageStyleInterface {
    $styleId = $mode->getFallbackImageStyle();
    if ($styleId === '') {
      return NULL;
    }

    $style = $this->entityTypeManager
      ->getStorage('image_style')
      ->load($styleId);

    return $style instanceof ImageStyleInterface ? $style : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getType() === 'image';
  }

}
