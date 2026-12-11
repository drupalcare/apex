<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use Drupal\apex_patterns\Service\Stage\PatternStageTrait;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;

/**
 * Joins the registry, availability and sample trees into the library model.
 *
 * Sections render through the sample tree builder (unsaved paragraphs, never
 * saved) and the paragraph view builder, so they wear their own markup and
 * the theme's styles. Bundle, element and tag components get their sample from
 * the component sample builder; foundations get theirs from the foundation
 * sample builder; the rest still show a placeholder.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternLibraryBuilder implements PatternLibraryBuilderInterface {

  use StringTranslationTrait;
  use PatternStageTrait;

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped registry.
   * @param \Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface $availability
   *   Whether this site can use a section.
   * @param \Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface $treeBuilder
   *   Registry pattern to unsaved sample paragraph tree.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Gives the paragraph view builder.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Turns a registry string into the visitor's language.
   * @param \Drupal\apex_patterns\Service\Library\ComponentSampleBuilderInterface $componentSamples
   *   Builds the sample of a bundle, element or tag component.
   * @param \Drupal\apex_patterns\Service\Library\FoundationSampleBuilderInterface $foundationSamples
   *   Builds the sample of a foundation (a family of design tokens).
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_patterns channel: a sample that throws is logged, not fatal.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly PatternAvailabilityInterface $availability,
    private readonly SampleTreeBuilderInterface $treeBuilder,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PatternTranslatorInterface $translator,
    private readonly ComponentSampleBuilderInterface $componentSamples,
    private readonly FoundationSampleBuilderInterface $foundationSamples,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function groups(): array {
    $groups = [];
    foreach ($this->registry->libraryGroups() as $id => $group) {
      $groups[] = [
        'id' => (string) $id,
        'name' => $this->translator->translate((string) $group['name']),
        'count' => count($group['items'] ?? []),
        'url' => Url::fromRoute('apex_patterns.library.group', ['group' => (string) $id])->toString(),
      ];
    }
    return $groups;
  }

  /**
   * {@inheritdoc}
   */
  public function group(string $groupId, ?string $region = NULL, ?string $only = NULL): ?array {
    $groups = $this->registry->libraryGroups();
    if (!isset($groups[$groupId])) {
      return NULL;
    }
    $index = [];
    foreach ($groups[$groupId]['items'] ?? [] as $itemId) {
      $entry = $this->registry->pattern((string) $itemId)
        ?? $this->registry->component((string) $itemId)
        ?? $this->registry->foundation((string) $itemId);
      if ($entry !== NULL) {
        $index[] = [
          'id' => (string) $itemId,
          'name' => $this->translator->translate((string) $entry['name']),
          'stage' => $this->registry->pattern((string) $itemId) === NULL ? NULL : $this->stageOf($entry),
        ];
      }
    }
    if ($only !== NULL && !in_array($only, array_column($index, 'id'), TRUE)) {
      return NULL;
    }
    // Sections are grouped by stage (rule 9): open before boxed, and the
    // ground order of STAGE_CLASSES inside each; registry order is kept inside
    // a stage. What is not a section follows, in registry order, unheaded.
    $buckets = [];
    foreach (PatternTreeBuilderInterface::STAGE_CLASSES as $width => $grounds) {
      foreach (array_keys($grounds) as $ground) {
        $buckets[$width . '.' . $ground] = [];
      }
    }
    $others = [];
    foreach ($index as $entry) {
      if ($entry['stage'] === NULL) {
        $others[] = $entry;
      }
      else {
        $buckets[$entry['stage']['width'] . '.' . $entry['stage']['ground']][] = $entry;
      }
    }
    // A stage heading sits one level above the items it heads (a region
    // band's h2 already moves both down one).
    $heading_level = $region === NULL ? 2 : 3;
    $headed = $only === NULL && count(array_filter($buckets)) > 0;
    $items = [];
    $ordered = [];
    foreach ($buckets as $key => $entries) {
      // Bucket keys are "width.ground" strings; skip anything else.
      if (!is_string($key)) {
        continue;
      }
      $heading_added = FALSE;
      foreach ($entries as $entry) {
        $ordered[] = $entry;
        if ($only !== NULL && $entry['id'] !== $only) {
          continue;
        }
        $item = $this->groupItem($entry['id'], $groupId, $region, $only, $headed ? $heading_level + 1 : $heading_level);
        if ($item === NULL) {
          continue;
        }
        if ($headed && !$heading_added) {
          [$width, $ground] = explode('.', $key);
          $items[] = [
            '#type' => 'html_tag',
            '#tag' => 'h' . $heading_level,
            '#value' => $this->t('@width, @ground', [
              '@width' => $this->stageLabel($width),
              '@ground' => $this->stageLabel($ground),
            ]),
            '#attributes' => ['class' => ['apex-patterns-library__stage-title']],
          ];
          $heading_added = TRUE;
        }
        $items[] = $item;
      }
    }
    foreach ($others as $entry) {
      $ordered[] = $entry;
      if ($only !== NULL && $entry['id'] !== $only) {
        continue;
      }
      $item = $this->groupItem($entry['id'], $groupId, $region, $only, $heading_level);
      if ($item !== NULL) {
        $items[] = $item;
      }
    }
    return [
      'id' => $groupId,
      'name' => $this->translator->translate((string) $groups[$groupId]['name']),
      'items' => $items,
      // The index follows the order the items are shown in.
      'index' => array_map(
        static fn (array $entry): array => ['id' => $entry['id'], 'name' => $entry['name']],
        $ordered,
      ),
    ];
  }

  /**
   * One item of a group page, with its heading level and its own-page link.
   *
   * @param string $itemId
   *   A pattern, component or foundation id.
   * @param string $groupId
   *   The library group id.
   * @param string|null $region
   *   The region being shown, or NULL.
   * @param string|null $only
   *   The one item shown on its own page, or NULL.
   * @param int $level
   *   The item name's heading level.
   *
   * @return array<string, mixed>|null
   *   The item's render array, or NULL when it is hidden on this site.
   */
  private function groupItem(string $itemId, string $groupId, ?string $region, ?string $only, int $level): ?array {
    $item = $this->item($itemId, $region);
    if ($item === NULL) {
      return NULL;
    }
    $item['#heading_level'] = $level;
    // The item alone on its own page, to check it without the others (not on
    // that page itself).
    if ($only === NULL) {
      $query = array_filter(['region' => $region, 'item' => $itemId]);
      $item['#own_page'] = Url::fromRoute('apex_patterns.library.preview', ['group' => $groupId], ['query' => $query])->toString();
    }
    return $item;
  }

  /**
   * {@inheritdoc}
   */
  public function cacheTags(): array {
    return array_merge(
      [PatternRegistryInterface::CACHE_TAG],
      $this->availability->cacheTags(),
      // The samples link the newest published node the viewer may see.
      ['node_list'],
      // The color role names come from the regions file.
      ['config:apex.regions'],
    );
  }

  /**
   * One item as a render array, or NULL for an id the registry does not hold.
   *
   * @param string $itemId
   *   A pattern id or a component id.
   * @param string|null $region
   *   The region being shown, or NULL.
   *
   * @return array<string, mixed>|null
   *   A render array of apex_patterns_library_item.
   */
  private function item(string $itemId, ?string $region): ?array {
    $pattern = $this->registry->pattern($itemId);
    if ($pattern !== NULL) {
      return $this->availability->hidden($pattern) ? NULL : $this->sectionItem($pattern);
    }
    $component = $this->registry->component($itemId);
    if ($component !== NULL) {
      return $this->componentItem($component);
    }
    $foundation = $this->registry->foundation($itemId);
    if ($foundation !== NULL) {
      return $this->foundationItem($foundation, $region);
    }
    return NULL;
  }

  /**
   * A section item: label, classes, availability and the rendered sample.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array<string, mixed>
   *   A render array of apex_patterns_library_item.
   */
  private function sectionItem(array $pattern): array {
    $availability = $this->availability->check($pattern);
    $sample = NULL;
    $failed = FALSE;
    if ($availability['available']) {
      try {
        $root = $this->treeBuilder->build($pattern);
        $sample = $this->entityTypeManager->getViewBuilder('paragraph')->view($root, 'default');
      }
      catch (\InvalidArgumentException) {
        $failed = TRUE;
      }
      catch (\Exception $e) {
        $failed = $this->sampleFailed((string) $pattern['id'], $e);
      }
    }
    return [
      '#theme' => 'apex_patterns_library_item',
      '#id' => (string) $pattern['id'],
      '#name' => $this->translator->translate((string) $pattern['name']),
      '#kind' => 'section',
      '#classes' => $this->classesOf($pattern),
      '#stage' => $this->stageItem($pattern),
      '#serves' => $this->servesItem($pattern),
      '#available' => $availability['available'],
      '#missing_modules' => $availability['missing_modules'],
      '#missing_bundles' => $availability['missing_bundles'],
      '#sample' => $sample,
      '#sample_failed' => $failed,
      // A listing's rows come from a view the editor picks; the sample never
      // fakes them, so the library says why the listing is empty.
      '#listing_note' => ($pattern['tree']['bundle'] ?? '') === 'views_bundle',
    ];
  }

  /**
   * A component item: label, classes, availability and its sample.
   *
   * A component the sample builder has no sample for keeps the placeholder.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return array<string, mixed>
   *   A render array of apex_patterns_library_item.
   */
  private function componentItem(array $component): array {
    $availability = $this->componentSamples->availability($component);
    $sample = NULL;
    $failed = FALSE;
    if ($availability['available']) {
      try {
        $sample = $this->componentSamples->build($component);
      }
      catch (\InvalidArgumentException) {
        $failed = TRUE;
      }
      catch (\Exception $e) {
        $failed = $this->sampleFailed((string) $component['id'], $e);
      }
    }
    return [
      '#theme' => 'apex_patterns_library_item',
      '#id' => (string) $component['id'],
      '#name' => $this->translator->translate((string) $component['name']),
      '#kind' => 'component',
      '#classes' => $this->componentSamples->classes($component),
      '#available' => $availability['available'],
      '#missing_modules' => $availability['missing_modules'],
      '#missing_bundles' => $availability['missing_bundles'],
      '#sample' => $sample,
      '#sample_failed' => $failed,
    ];
  }

  /**
   * A foundation item: its name and one specimen row per design token.
   *
   * @param array<string, mixed> $foundation
   *   A registry foundation.
   * @param string|null $region
   *   The region being shown, or NULL.
   *
   * @return array<string, mixed>
   *   A render array of apex_patterns_library_item.
   */
  private function foundationItem(array $foundation, ?string $region): array {
    $availability = $this->foundationSamples->availability($foundation);
    $sample = NULL;
    $failed = FALSE;
    if ($availability['available']) {
      try {
        $sample = $this->foundationSamples->build($foundation, $region);
      }
      catch (\InvalidArgumentException) {
        $failed = TRUE;
      }
      catch (\Exception $e) {
        $failed = $this->sampleFailed((string) $foundation['id'], $e);
      }
    }
    return [
      '#theme' => 'apex_patterns_library_item',
      '#id' => (string) $foundation['id'],
      '#name' => $this->translator->translate((string) $foundation['name']),
      '#kind' => 'foundation',
      '#classes' => [],
      '#available' => $availability['available'],
      '#missing_modules' => $availability['missing_modules'],
      '#missing_bundles' => $availability['missing_bundles'],
      '#sample' => $sample,
      '#sample_failed' => $failed,
    ];
  }

  /**
   * The registry classes of a pattern, global first.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return list<string>
   *   The class names.
   */
  private function classesOf(array $pattern): array {
    $classes = array_merge(
      [(string) ($pattern['classes']['global'] ?? '')],
      array_map('strval', (array) ($pattern['classes']['variant'] ?? [])),
    );
    return array_values(array_filter($classes, static fn (string $class): bool => $class !== ''));
  }

  /**
   * Logs a sample that threw, so the page shows "could not be built" instead.
   *
   * @param string $id
   *   The item id.
   * @param \Exception $e
   *   What the sample builder threw.
   *
   * @return bool
   *   Always TRUE: the value of the item's sample_failed.
   */
  private function sampleFailed(string $id, \Exception $e): bool {
    $this->logger->error('The library sample of @id could not be built: @class: @message', [
      '@id' => $id,
      '@class' => $e::class,
      '@message' => $e->getMessage(),
    ]);
    return TRUE;
  }

}
