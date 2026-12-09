<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Toc;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\paragraphs_bundles\Service\Bundle\BundleSluggerInterface;
use Drupal\paragraphs_bundles\Service\Css\PbDynamicCssBuilder;

/**
 * Lists a page's paragraphs_bundles sections from the server (plan D4).
 *
 * Reuse check (rule 30), 2026-10-07: `aria-current="location"` has 0 hits
 * in the suite and core ships no table of contents (plan section 1a, #26).
 * Server-side so the links work without JavaScript.
 *
 * A section is a paragraph of a type paragraphs_bundles writes the id on
 * (SectionBundlesInterface, review m5), in one of the host's displayed
 * paragraph fields, that the viewer may see and that carries a non-empty
 * `pb_content_title` the viewer may see. Unpublished or access-denied
 * sections are never listed, so their titles cannot leak.
 *
 * The anchor is NOT composed here. paragraphs_bundles owns the grammar of
 * the id it writes on every section (PbDynamicCssBuilder::outerElementId(),
 * called from PbPreprocessHook::preprocessParagraph()); this class calls it.
 * Without paragraphs_bundles there is no id to point at, so the list is
 * empty. The slugger is optional for that reason (`@?` in services.yml),
 * and the PB classes are touched only when it is present.
 *
 * Fields are walked in their definition order and paragraphs in delta
 * order, which is the page order for a page with one paragraphs field (the
 * paragraphs_bundles page shape). Needs checking for a content type that
 * shows several paragraph fields in a custom display order.
 *
 * @package Drupal\apex_widgets\Service\Toc
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TocSectionSource implements TocSectionSourceInterface {

  /**
   * The paragraphs_bundles field that holds a section's title.
   */
  private const TITLE_FIELD = 'pb_content_title';

  /**
   * The view mode a canonical page renders its host in.
   */
  private const VIEW_MODE = 'full';

  /**
   * How many untitled containers deep sections are looked for.
   */
  private const MAX_DEPTH = 2;

  /**
   * Constructs the source.
   *
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entityRepository
   *   Resolves the translation for the current content language.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the host's view display.
   * @param \Drupal\apex_widgets\Service\Toc\SectionBundlesInterface $sectionBundles
   *   Says which paragraph types carry a paragraphs_bundles section id.
   * @param \Drupal\paragraphs_bundles\Service\Bundle\BundleSluggerInterface|null $slugger
   *   paragraphs_bundles' bundle slugger, or NULL when it is not installed.
   */
  public function __construct(
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SectionBundlesInterface $sectionBundles,
    private readonly ?BundleSluggerInterface $slugger = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function sections(FieldableEntityInterface $host, CacheableMetadata $cacheMetadata): array {
    $cacheMetadata->addCacheContexts(['languages:language_content']);
    $cacheMetadata->addCacheableDependency($host);
    if ($this->slugger === NULL) {
      return [];
    }

    $host = $this->entityRepository->getTranslationFromContext($host);
    $display = $this->display($host);
    if ($display === NULL) {
      return [];
    }
    $cacheMetadata->addCacheableDependency($display);

    $links = [];
    foreach ($host->getFieldDefinitions() as $fieldName => $definition) {
      if ($definition->getType() !== 'entity_reference_revisions'
        || $definition->getSetting('target_type') !== 'paragraph'
        || $display->getComponent($fieldName) === NULL) {
        continue;
      }
      $fieldAccess = $host->get($fieldName)->access('view', NULL, TRUE);
      $cacheMetadata->addCacheableDependency($fieldAccess);
      if (!$fieldAccess->isAllowed()) {
        continue;
      }
      foreach ($host->get($fieldName) as $item) {
        $paragraph = $item->entity ?? NULL;
        if ($paragraph instanceof ParagraphInterface) {
          $this->collect($paragraph, $cacheMetadata, $links, 0);
        }
      }
    }
    return $links;
  }

  /**
   * Adds a section's link, or looks inside an untitled container for them.
   *
   * A page built as one two-columns bundle (content left, an aside right)
   * keeps its titled sections inside the bundle's columns, so an untitled
   * paragraph is opened and its own paragraph fields walked in definition
   * order (left column before right). A titled section is listed and not
   * opened: its children are its own content, not page sections.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects cacheability.
   * @param array<int, array{url: string, label: string}> $links
   *   The links found so far.
   * @param int $depth
   *   How many containers deep this paragraph sits.
   */
  private function collect(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata, array &$links, int $depth): void {
    $link = $this->link($paragraph, $cacheMetadata);
    if ($link !== NULL) {
      $links[] = $link;
      return;
    }
    $access = $paragraph->access('view', NULL, TRUE);
    $cacheMetadata->addCacheableDependency($access);
    if ($depth >= self::MAX_DEPTH || !$access->isAllowed()) {
      return;
    }
    foreach ($paragraph->getFieldDefinitions() as $fieldName => $definition) {
      if ($definition->getType() !== 'entity_reference_revisions'
        || $definition->getSetting('target_type') !== 'paragraph') {
        continue;
      }
      $fieldAccess = $paragraph->get($fieldName)->access('view', NULL, TRUE);
      $cacheMetadata->addCacheableDependency($fieldAccess);
      if (!$fieldAccess->isAllowed()) {
        continue;
      }
      foreach ($paragraph->get($fieldName) as $item) {
        $child = $item->entity ?? NULL;
        if ($child instanceof ParagraphInterface) {
          $this->collect($child, $cacheMetadata, $links, $depth + 1);
        }
      }
    }
  }

  /**
   * The display the canonical page renders the host with.
   *
   * The `full` display when it exists and is enabled, else `default`: the
   * view-mode choice EntityViewDisplay::collectRenderDisplay() makes,
   * through the storage service rather than a static call, so the source
   * stays unit-testable.
   *
   * @param \Drupal\Core\Entity\FieldableEntityInterface $host
   *   The host.
   *
   * @return \Drupal\Core\Entity\Display\EntityViewDisplayInterface|null
   *   The display, or NULL when the bundle has none.
   */
  private function display(FieldableEntityInterface $host): ?EntityViewDisplayInterface {
    $storage = $this->entityTypeManager->getStorage('entity_view_display');
    $prefix = $host->getEntityTypeId() . '.' . $host->bundle() . '.';
    foreach ([self::VIEW_MODE, 'default'] as $mode) {
      $display = $storage->load($prefix . $mode);
      if ($display instanceof EntityViewDisplayInterface && $display->status()) {
        return $display;
      }
    }
    return NULL;
  }

  /**
   * The link for one section, or NULL when it is not a visible titled one.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The section paragraph.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the paragraph's and the access results' cacheability.
   *
   * @return array{url: string, label: string}|null
   *   The link, or NULL.
   */
  private function link(ParagraphInterface $paragraph, CacheableMetadata $cacheMetadata): ?array {
    $paragraph = $this->entityRepository->getTranslationFromContext($paragraph);
    $cacheMetadata->addCacheableDependency($paragraph);

    if (!$this->sectionBundles->writesSectionId($paragraph->bundle())) {
      return NULL;
    }
    $access = $paragraph->access('view', NULL, TRUE);
    $cacheMetadata->addCacheableDependency($access);
    if (!$access->isAllowed() || !$paragraph->hasField(self::TITLE_FIELD)) {
      return NULL;
    }
    $titleAccess = $paragraph->get(self::TITLE_FIELD)->access('view', NULL, TRUE);
    $cacheMetadata->addCacheableDependency($titleAccess);
    $label = trim((string) ($paragraph->get(self::TITLE_FIELD)->value ?? ''));
    if (!$titleAccess->isAllowed() || $label === '' || $this->slugger === NULL) {
      return NULL;
    }

    $id = PbDynamicCssBuilder::outerElementId(
      $this->slugger->slugify($paragraph->bundle()),
      (int) $paragraph->id(),
    );
    return ['url' => '#' . $id, 'label' => $label];
  }

}
