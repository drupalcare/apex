<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Controller;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_patterns\Service\Library\PatternLibraryBuilderInterface;
use Drupal\apex_patterns\Service\Library\RegionBandResolverInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Http\Exception\CacheableNotFoundHttpException;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The pattern library: /apex/patterns/library and one page per group.
 *
 * A normal themed page, so every item wears the site's own styles. The only
 * inputs are the group id, checked against the registry's groups, the
 * optional `?region=`, checked against the regions the resolver offers, and
 * the optional `?item=`, which shows one item of the group on its own page
 * and must be one of the group's items (an unknown one of any is a 404).
 * Nothing is written, so there is no CSRF surface.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternLibraryController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * The preview widths, in CSS pixels: phone, tablet, desktop.
   *
   * The one place they are set. The group page hands them to
   * js/patterns-preview.js through drupalSettings
   * (apexPatterns.preview.widths), which draws one button per width and never
   * names a width itself.
   *
   * @var list<int>
   */
  public const PREVIEW_WIDTHS = [390, 768, 1440];

  /**
   * Constructs the controller.
   *
   * @param \Drupal\apex_patterns\Service\Library\PatternLibraryBuilderInterface $builder
   *   Builds the page model.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   Tells whether the active theme is an APEX theme.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   Names the active theme for its settings cache tag.
   * @param \Drupal\apex_patterns\Service\Library\RegionBandResolverInterface $bands
   *   Offers the regions a group can be shown on.
   */
  public function __construct(
    private readonly PatternLibraryBuilderInterface $builder,
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly ThemeManagerInterface $themeManager,
    private readonly RegionBandResolverInterface $bands,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(PatternLibraryBuilderInterface::class),
      $container->get(ThemeDetectionServiceInterface::class),
      $container->get('theme.manager'),
      $container->get(RegionBandResolverInterface::class),
    );
  }

  /**
   * The group index.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function index(): array {
    $this->assertApexTheme();
    return [
      '#theme' => 'apex_patterns_library',
      '#mode' => 'index',
      '#groups' => $this->builder->groups(),
      '#group' => NULL,
      '#attached' => ['library' => ['apex_patterns/library']],
      '#cache' => $this->cache(),
    ];
  }

  /**
   * One group's page.
   *
   * @param string $group
   *   The library group id.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request; `?region=` shows the items inside that region's band and
   *   `?item=` shows that one item alone.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function group(string $group, Request $request): array {
    return $this->groupPage($group, $request, FALSE);
  }

  /**
   * The group page's title: the group's own name.
   *
   * @param string $group
   *   The library group id.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The group's translated name, or the generic library title when the id
   *   is unknown (the page itself answers 404).
   */
  public function groupTitle(string $group): TranslatableMarkup|string {
    foreach ($this->builder->groups() as $entry) {
      if ($entry['id'] === $group) {
        return $entry['name'];
      }
    }
    return $this->t('Apex pattern library');
  }

  /**
   * One group's page for a width frame: the same page, no site chrome.
   *
   * Same access, 404s and `?region=` handling as group(); the bare page
   * template and the page_top removal are the hooks' (ApexPatternsHooks).
   *
   * @param string $group
   *   The library group id.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request; `?region=` shows the items inside that region's band.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function preview(string $group, Request $request): array {
    return $this->groupPage($group, $request, TRUE);
  }

  /**
   * Builds the group page, with or without the switcher links.
   *
   * @param string $group
   *   The library group id.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   * @param bool $bare
   *   TRUE for the width frame: no links to other pages.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function groupPage(string $group, Request $request, bool $bare): array {
    $this->assertApexTheme();
    $region = NULL;
    if ($request->query->has('region')) {
      $value = $request->query->all()['region'];
      $region = is_string($value) ? $value : '';
      if ($this->bands->wrapper($region) === NULL) {
        throw new CacheableNotFoundHttpException($this->cacheability());
      }
    }
    $item = NULL;
    if ($request->query->has('item')) {
      $value = $request->query->all()['item'];
      $item = is_string($value) ? $value : '';
    }
    $model = $this->builder->group($group, $region, $item);
    if ($model === NULL) {
      throw new CacheableNotFoundHttpException($this->cacheability());
    }
    $band = NULL;
    if ($region !== NULL) {
      $wrapper = $this->bands->wrapper($region);
      $band = [
        '#theme' => 'apex_patterns_region_band',
        '#region' => $wrapper['region'] ?? [],
        '#inner' => $wrapper['inner'] ?? NULL,
        '#content' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => ['class' => ['apex-patterns-library__items']],
          'items' => $model['items'],
        ],
      ];
    }
    $regionLabel = $region === NULL ? '' : $this->bandLabel($region, (string) ($this->bands->offered()[$region] ?? ''));
    $attached = ['library' => ['apex_patterns/library']];
    if (!$bare) {
      $attached = $this->previewAttachment($group, $region, $item, (string) $model['name'], (string) $regionLabel);
    }
    return [
      '#theme' => 'apex_patterns_library',
      '#mode' => 'group',
      '#groups' => [],
      '#group' => $model,
      '#band' => $band,
      '#region_label' => $regionLabel,
      '#switcher' => $bare ? [] : $this->switcher($group, $region, $item),
      '#item_links' => $bare ? [] : $this->itemLinks($group, $region, $item, $model['index']),
      '#title' => $model['name'],
      '#attached' => $attached,
      '#cache' => $this->cache(),
    ];
  }

  /**
   * The group page's attachments: the library and the width bar's settings.
   *
   * The frame shows the preview route with the same `?region=`, so it varies
   * only by what the page already varies by (url.query_args:region). The width
   * is chosen in the browser and adds no cache context.
   *
   * @param string $group
   *   The library group id.
   * @param string|null $region
   *   The region shown, or NULL for the plain page.
   * @param string|null $item
   *   The one item shown, or NULL for the whole group.
   * @param string $groupName
   *   The group's name, for the frame title.
   * @param string $regionLabel
   *   The region's label, or '' for the plain page.
   *
   * @return array<string, mixed>
   *   The `#attached` array.
   */
  private function previewAttachment(string $group, ?string $region, ?string $item, string $groupName, string $regionLabel): array {
    $options = ['query' => $this->query($region, $item)];
    return [
      'library' => ['apex_patterns/library', 'apex_patterns/preview'],
      'drupalSettings' => [
        'apexPatterns' => [
          'preview' => [
            'widths' => self::PREVIEW_WIDTHS,
            'url' => Url::fromRoute('apex_patterns.library.preview', ['group' => $group], $options)->toString(),
            'group' => $groupName,
            'region' => $regionLabel,
          ],
        ],
      ],
    ];
  }

  /**
   * The region switcher: a plain link to the page, then one per region.
   *
   * @param string $group
   *   The library group id.
   * @param string|null $current
   *   The region shown, or NULL for the plain page.
   * @param string|null $item
   *   The one item shown, kept on every link, or NULL for the whole group.
   *
   * @return list<array{label: \Drupal\Core\StringTranslation\TranslatableMarkup|string, url: string, current: bool}>
   *   The links.
   */
  private function switcher(string $group, ?string $current, ?string $item): array {
    $links = [[
      'label' => $this->t('Plain page'),
      'url' => Url::fromRoute('apex_patterns.library.group', ['group' => $group], ['query' => $this->query(NULL, $item)])->toString(),
      'current' => $current === NULL,
    ],
    ];
    foreach ($this->bands->offered() as $id => $label) {
      $links[] = [
        'label' => $this->bandLabel((string) $id, (string) $label),
        'url' => Url::fromRoute('apex_patterns.library.group', ['group' => $group], ['query' => $this->query((string) $id, $item)])->toString(),
        'current' => $current === $id,
      ];
    }
    return $links;
  }

  /**
   * One link per item of the group, plus the previous and next item.
   *
   * Each item gets its own page (`?item=`), so a reviewer can look at one
   * pattern at a time; the region shown is kept on every link.
   *
   * @param string $group
   *   The library group id.
   * @param string|null $region
   *   The region shown, or NULL for the plain page.
   * @param string|null $current
   *   The one item shown, or NULL for the whole group.
   * @param list<array{id: string, name: \Drupal\Core\StringTranslation\TranslatableMarkup|string}> $index
   *   Every item of the group, in order.
   *
   * @return array{all: string, items: list<array{label: mixed, url: string, current: bool}>, previous: array{label: mixed, url: string}|null, next: array{label: mixed, url: string}|null}
   *   The link to the whole group, one link per item, and the neighbours of
   *   the current item (NULL at either end, or when no item is chosen).
   */
  private function itemLinks(string $group, ?string $region, ?string $current, array $index): array {
    $url = fn (?string $id): string => Url::fromRoute('apex_patterns.library.group', ['group' => $group], ['query' => $this->query($region, $id)])->toString();
    $links = [];
    $position = NULL;
    foreach ($index as $delta => $entry) {
      $links[] = [
        'label' => $entry['name'],
        'url' => $url($entry['id']),
        'current' => $entry['id'] === $current,
      ];
      if ($entry['id'] === $current) {
        $position = $delta;
      }
    }
    $neighbour = function (int $delta) use ($index, $url): ?array {
      return isset($index[$delta]) ? ['label' => $index[$delta]['name'], 'url' => $url($index[$delta]['id'])] : NULL;
    };
    return [
      'all' => $url(NULL),
      'items' => $links,
      'previous' => $position === NULL ? NULL : $neighbour($position - 1),
      'next' => $position === NULL ? NULL : $neighbour($position + 1),
    ];
  }

  /**
   * The query of a library link: the region and the item, when set.
   *
   * @param string|null $region
   *   The region shown, or NULL.
   * @param string|null $item
   *   The one item shown, or NULL.
   *
   * @return array<string, string>
   *   The query arguments.
   */
  private function query(?string $region, ?string $item): array {
    return array_filter(['region' => $region, 'item' => $item], fn ($value) => $value !== NULL);
  }

  /**
   * A region's label with its light or dark tone, when the tone is known.
   *
   * @param string $region
   *   The region machine name.
   * @param string $label
   *   The region's label.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   For example "Footer Container · dark", or just the label.
   */
  private function bandLabel(string $region, string $label): TranslatableMarkup|string {
    return match ($this->bands->tone($region)) {
      'light' => $this->t('@region · light', ['@region' => $label]),
      'dark' => $this->t('@region · dark', ['@region' => $label]),
      default => $label,
    };
  }

  /**
   * Throws a 404 unless the active theme is an APEX theme.
   */
  private function assertApexTheme(): void {
    if (!$this->themeDetection->isApexTheme()) {
      $notFound = (new CacheableMetadata())
        ->addCacheContexts(['theme'])
        ->addCacheTags(['config:system.theme']);
      throw new CacheableNotFoundHttpException($notFound);
    }
  }

  /**
   * The cacheability of everything the pages show.
   */
  private function cacheability(): CacheableMetadata {
    $theme = $this->themeManager->getActiveTheme()->getName();
    return (new CacheableMetadata())
      ->addCacheTags($this->builder->cacheTags())
      ->addCacheTags(['config:system.theme', 'config:' . $theme . '.settings'])
      ->addCacheableDependency($this->bands->cacheability())
      ->addCacheContexts([
        'theme',
        'user.permissions',
        'languages:language_interface',
        'url.query_args:region',
        'url.query_args:item',
      ]);
  }

  /**
   * The cacheability as a render array's `#cache`.
   *
   * @return array<string, list<string>>
   *   Tags and contexts.
   */
  private function cache(): array {
    $cacheability = $this->cacheability();
    return [
      'tags' => $cacheability->getCacheTags(),
      'contexts' => $cacheability->getCacheContexts(),
    ];
  }

}
