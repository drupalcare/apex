<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\Service\Toc\SectionBundlesInterface;
use Drupal\apex_widgets\Service\Toc\TocSectionSource;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\paragraphs_bundles\Service\Bundle\BundleSluggerInterface;
use Drupal\paragraphs_bundles\Service\Css\PbDynamicCssBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;

/**
 * TocSectionSource lists exactly the sections a visitor may jump to.
 *
 * Unit tier with mocks (plan section 2.5), so every exclusion is driven
 * one at a time: paragraphs_bundles absent, a field the display hides, a
 * denied or unmanaged or untitled section, a title the viewer may not see.
 * The anchor must be PB's own outerElementId(), never a local copy.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TocSectionSource::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class TocSectionSourceTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   *
   * CacheableMetadata validates context tokens through the container's
   * cache_contexts_manager; a permissive one is enough here.
   */
  protected function setUp(): void {
    parent::setUp();
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Without paragraphs_bundles there is nothing to link to.
   */
  public function testNoSluggerNoSections(): void {
    $host = $this->host([$this->paragraph(1, 'simple_bundle', 'Overview')]);
    $cache = new CacheableMetadata();

    $source = new TocSectionSource(
      $this->repository(),
      $this->displays(TRUE),
      $this->sectionBundles(),
      NULL,
    );

    $this->assertSame([], $source->sections($host, $cache));
    $this->assertContains('node:1', $cache->getCacheTags(), 'The host still varies the result.');
  }

  /**
   * Only managed, viewable, titled sections with a viewable title.
   */
  public function testListsOnlyLinkableSections(): void {
    $host = $this->host([
      $this->paragraph(1, 'simple_bundle', 'Overview'),
      $this->paragraph(2, 'simple_bundle', 'Secret', AccessResult::forbidden()),
      $this->paragraph(3, 'wg_other', 'Not managed'),
      $this->paragraph(4, 'simple_bundle', '   '),
      $this->paragraph(5, 'simple_bundle', 'Hidden title', NULL, AccessResult::forbidden()),
      $this->paragraph(6, 'simple_bundle', 'Results'),
    ]);
    $cache = new CacheableMetadata();

    $links = $this->source()->sections($host, $cache);

    $this->assertSame([
      ['url' => '#' . PbDynamicCssBuilder::outerElementId('simple', 1), 'label' => 'Overview'],
      ['url' => '#' . PbDynamicCssBuilder::outerElementId('simple', 6), 'label' => 'Results'],
    ], $links);
    $this->assertContains('paragraph:2', $cache->getCacheTags(), 'A denied section still varies the result.');
  }

  /**
   * A paragraph field the page does not display yields no section.
   */
  public function testFieldNotInDisplayIsSkipped(): void {
    $host = $this->host([$this->paragraph(1, 'simple_bundle', 'Overview')]);
    $source = new TocSectionSource(
      $this->repository(),
      $this->displays(FALSE),
      $this->sectionBundles(),
      $this->slugger(),
    );
    $this->assertSame([], $source->sections($host, new CacheableMetadata()));
  }

  /**
   * The source with every collaborator in its permissive state.
   *
   * @return \Drupal\apex_widgets\Service\Toc\TocSectionSource
   *   The source.
   */
  private function source(): TocSectionSource {
    return new TocSectionSource(
      $this->repository(),
      $this->displays(TRUE),
      $this->sectionBundles(),
      $this->slugger(),
    );
  }

  /**
   * A repository that returns entities unchanged.
   *
   * @return \Drupal\Core\Entity\EntityRepositoryInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   */
  private function repository(): EntityRepositoryInterface&MockObject {
    $repository = $this->createMock(EntityRepositoryInterface::class);
    $repository->method('getTranslationFromContext')->willReturnArgument(0);
    return $repository;
  }

  /**
   * An entity type manager whose page display shows field_sections or not.
   *
   * @param bool $showsSections
   *   Whether the default display has the field.
   *
   * @return \Drupal\Core\Entity\EntityTypeManagerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock. `full` does not exist, so `default` is used.
   */
  private function displays(bool $showsSections): EntityTypeManagerInterface&MockObject {
    $display = $this->createMock(EntityViewDisplayInterface::class);
    $display->method('status')->willReturn(TRUE);
    $display->method('getComponent')->willReturn($showsSections ? ['type' => 'x'] : NULL);
    $display->method('getCacheTags')->willReturn([]);
    $display->method('getCacheContexts')->willReturn([]);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturnCallback(
      static fn (string $id) => $id === 'node.page.default' ? $display : NULL,
    );
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getStorage')->with('entity_view_display')->willReturn($storage);
    return $manager;
  }

  /**
   * PB's rule, stubbed: simple_bundle is managed, nothing else is.
   *
   * @return \Drupal\apex_widgets\Service\Toc\SectionBundlesInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   */
  private function sectionBundles(): SectionBundlesInterface&MockObject {
    $bundles = $this->createMock(SectionBundlesInterface::class);
    $bundles->method('writesSectionId')->willReturnCallback(
      static fn (string $bundle): bool => $bundle === 'simple_bundle',
    );
    return $bundles;
  }

  /**
   * PB's slugger: strips `_bundle`, hyphenates.
   *
   * @return \Drupal\paragraphs_bundles\Service\Bundle\BundleSluggerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   */
  private function slugger(): BundleSluggerInterface&MockObject {
    $slugger = $this->createMock(BundleSluggerInterface::class);
    $slugger->method('slugify')->willReturnCallback(
      static fn (string $bundle): string => str_replace('_', '-', preg_replace('/_bundle$/', '', $bundle)),
    );
    return $slugger;
  }

  /**
   * A node page whose one paragraphs field holds the given sections.
   *
   * @param list<\Drupal\paragraphs\ParagraphInterface> $sections
   *   The sections, in order.
   *
   * @return \Drupal\Core\Entity\FieldableEntityInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The host.
   */
  private function host(array $sections): FieldableEntityInterface&MockObject {
    $definition = $this->createMock(FieldDefinitionInterface::class);
    $definition->method('getType')->willReturn('entity_reference_revisions');
    $definition->method('getSetting')->with('target_type')->willReturn('paragraph');

    $items = array_map(static function (ParagraphInterface $p): \stdClass {
      $item = new \stdClass();
      $item->entity = $p;
      return $item;
    }, $sections);
    $list = $this->createMockForIntersectionOfInterfaces([
      FieldItemListInterface::class,
      \IteratorAggregate::class,
    ]);
    $list->method('access')->willReturn(AccessResult::allowed());
    $list->method('getIterator')->willReturn(new \ArrayIterator($items));

    $host = $this->createMock(FieldableEntityInterface::class);
    $host->method('getEntityTypeId')->willReturn('node');
    $host->method('bundle')->willReturn('page');
    $host->method('getCacheTags')->willReturn(['node:1']);
    $host->method('getCacheContexts')->willReturn([]);
    $host->method('getCacheMaxAge')->willReturn(-1);
    $host->method('getFieldDefinitions')->willReturn(['field_sections' => $definition]);
    $host->method('get')->with('field_sections')->willReturn($list);
    return $host;
  }

  /**
   * A section paragraph.
   *
   * @param int $id
   *   The paragraph id.
   * @param string $bundle
   *   The paragraph type.
   * @param string $title
   *   The pb_content_title value.
   * @param \Drupal\Core\Access\AccessResult|null $access
   *   View access to the paragraph; allowed by default.
   * @param \Drupal\Core\Access\AccessResult|null $titleAccess
   *   View access to the title field; allowed by default.
   *
   * @return \Drupal\paragraphs\ParagraphInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The paragraph.
   */
  private function paragraph(int $id, string $bundle, string $title, ?AccessResult $access = NULL, ?AccessResult $titleAccess = NULL): ParagraphInterface&MockObject {
    $titleList = $this->createMock(FieldItemListInterface::class);
    $titleList->method('access')->willReturn($titleAccess ?? AccessResult::allowed());
    $titleList->method('__get')->with('value')->willReturn($title);
    // `?? ''` on a magic property asks __isset() first, as on a real list.
    $titleList->method('__isset')->with('value')->willReturn(TRUE);

    $paragraph = $this->createMock(ParagraphInterface::class);
    $paragraph->method('id')->willReturn($id);
    $paragraph->method('bundle')->willReturn($bundle);
    $paragraph->method('access')->willReturn($access ?? AccessResult::allowed());
    $paragraph->method('hasField')->willReturn(TRUE);
    // A real paragraph always lists its field definitions; none nest here.
    $paragraph->method('getFieldDefinitions')->willReturn([]);
    $paragraph->method('get')->with('pb_content_title')->willReturn($titleList);
    $paragraph->method('getCacheTags')->willReturn(['paragraph:' . $id]);
    $paragraph->method('getCacheContexts')->willReturn([]);
    $paragraph->method('getCacheMaxAge')->willReturn(-1);
    return $paragraph;
  }

}
