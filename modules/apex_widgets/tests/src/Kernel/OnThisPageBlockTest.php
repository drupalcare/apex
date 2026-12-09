<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\paragraphs_bundles\Service\Css\PbDynamicCssBuilder;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * The on-this-page block lists exactly the sections a visitor may see.
 *
 * Plan acceptance 5 (server half): titled, published sections are listed
 * with the id paragraphs_bundles writes on them; an unpublished section and
 * an untitled one are absent; fewer than two sections render nothing; the
 * build carries the node's and every section's cache tags. Runs under
 * stark with the REAL theme detection, so the absence of the widget assets
 * is also measured, not stubbed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class OnThisPageBlockTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'paragraphs_bundles',
    'apex',
    'apex_widgets',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('paragraph');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'field', 'filter', 'node']);

    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();

    // A type paragraphs_bundles manages (shipped in its config/optional), so
    // PB writes the section id on it; plus one it does not manage.
    ParagraphsType::create(['id' => 'simple_bundle', 'label' => 'Section'])->save();
    ParagraphsType::create(['id' => 'wg_test_other', 'label' => 'Other'])->save();
    // paragraphs_bundles may already have created its shared title storage.
    if (FieldStorageConfig::loadByName('paragraph', 'pb_content_title') === NULL) {
      FieldStorageConfig::create([
        'field_name' => 'pb_content_title',
        'entity_type' => 'paragraph',
        'type' => 'string',
      ])->save();
    }
    foreach (['simple_bundle', 'wg_test_other'] as $bundle) {
      FieldConfig::create([
        'field_name' => 'pb_content_title',
        'entity_type' => 'paragraph',
        'bundle' => $bundle,
      ])->save();
    }

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_sections',
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_sections',
      'entity_type' => 'node',
      'bundle' => 'page',
    ])->save();
    EntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
      'status' => TRUE,
    ])->setComponent('field_sections', ['type' => 'entity_reference_revisions_entity_view'])
      ->save();
  }

  /**
   * Visible titled sections are listed with PB's own ids, nothing else.
   */
  public function testListsOnlyVisibleTitledSections(): void {
    $first = $this->section('Overview');
    $hidden = $this->section('Secret plans', FALSE);
    $untitled = $this->section('');
    // Titled and visible, but PB writes no id on it: a link would be dead.
    $unmanaged = $this->section('Not a PB section', TRUE, 'wg_test_other');
    $second = $this->section('Results');
    $node = $this->page([$first, $hidden, $untitled, $unmanaged, $second]);

    $build = $this->buildBlock($node);

    $this->assertSame('apex_widgets:on-this-page', $build['#component'] ?? NULL);
    $this->assertSame([
      ['url' => '#' . $this->pbId($first), 'label' => 'Overview'],
      ['url' => '#' . $this->pbId($second), 'label' => 'Results'],
    ], $build['#props']['links']);
    // The id grammar, pinned literally as well as through PB's function.
    $this->assertSame('#pb-simple-' . $first->id(), $build['#props']['links'][0]['url']);

    $tags = $build['#cache']['tags'] ?? [];
    $this->assertContains('node:' . $node->id(), $tags);
    $this->assertContains('paragraph:' . $first->id(), $tags);
    $this->assertContains('paragraph:' . $hidden->id(), $tags);
    $contexts = $build['#cache']['contexts'] ?? [];
    $this->assertContains('route', $contexts);
    $this->assertContains('theme', $contexts);

    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    // Named by its own heading, as planned (review m2).
    $this->assertMatchesRegularExpression('#<nav[^>]*aria-labelledby="(apex-wg-on-this-page-title[^"]*)"#', $html);
    preg_match('#aria-labelledby="([^"]+)"#', $html, $m);
    $this->assertStringContainsString('<h2 id="' . $m[1] . '" class="apex-wg-on-this-page__title">Contents</h2>', $html);
    $this->assertStringNotContainsString('Secret plans', $html);
    $this->assertStringNotContainsString('Not a PB section', $html);
    $this->assertSame(2, substr_count($html, 'class="apex-wg-on-this-page__link"'));
    // Stark is not an APEX theme: no widget CSS or JS.
    $libraries = $build['#attached']['library'] ?? [];
    $this->assertNotContains('apex_widgets/on-this-page', $libraries);
    $this->assertNotContains('apex_widgets/on-this-page-spy', $libraries);
  }

  /**
   * The block hides its own title by default; the nav heading names it.
   */
  public function testBlockTitleHiddenByDefault(): void {
    $block = $this->container->get('plugin.manager.block')
      ->createInstance('wg_on_this_page', []);
    $this->assertSame('0', $block->getConfiguration()['label_display']);
  }

  /**
   * Layout, sticky and heading level reach the markup.
   */
  public function testLayoutOptions(): void {
    $node = $this->page([$this->section('Overview'), $this->section('Results')]);
    $build = $this->buildBlock($node, [
      'wg_toc_orientation' => 'horizontal',
      'wg_toc_sticky' => TRUE,
      'wg_toc_heading_level' => 3,
    ]);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('apex-wg-on-this-page--horizontal', $html);
    $this->assertStringContainsString('apex-wg-on-this-page--sticky', $html);
    $this->assertMatchesRegularExpression('#<h3 id="[^"]+" class="apex-wg-on-this-page__title">#', $html);
  }

  /**
   * Values arriving by import without the form fall back, never leak.
   */
  public function testImportedNonsenseFallsBack(): void {
    $node = $this->page([$this->section('Overview'), $this->section('Results')]);
    $build = $this->buildBlock($node, [
      'wg_toc_orientation' => 'diagonal" onclick="x',
      'wg_toc_heading_level' => 9,
    ]);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringNotContainsString('diagonal', $html);
    $this->assertStringNotContainsString('<h9', $html);
    $this->assertMatchesRegularExpression('#<h2 id="[^"]+" class="apex-wg-on-this-page__title">#', $html);
    $this->assertStringNotContainsString('apex-wg-on-this-page--sticky', $html);
  }

  /**
   * One visible section is not navigation: nothing renders, cache kept.
   */
  public function testFewerThanTwoSectionsRenderNothing(): void {
    $node = $this->page([$this->section('Overview'), $this->section('Hidden', FALSE)]);

    $build = $this->buildBlock($node);

    $this->assertArrayNotHasKey('#component', $build);
    $this->assertContains('node:' . $node->id(), $build['#cache']['tags'] ?? []);
  }

  /**
   * Off a node page the block lists nothing.
   */
  public function testNoNodeNoList(): void {
    $build = $this->container->get('plugin.manager.block')
      ->createInstance('wg_on_this_page', ['label' => 'Contents'])
      ->build();
    $this->assertArrayNotHasKey('#component', $build);
    $this->assertContains('route', $build['#cache']['contexts'] ?? []);
  }

  /**
   * A call to action renders only with an allowed destination.
   */
  public function testCallToAction(): void {
    $node = $this->page([$this->section('Overview'), $this->section('Results')]);

    $good = $this->buildBlock($node, [
      'wg_toc_cta_title' => 'Talk to us',
      'wg_toc_cta_uri' => 'https://www.example.com/contact',
    ]);
    $this->assertSame(
      ['url' => 'https://www.example.com/contact', 'title' => 'Talk to us'],
      $good['#props']['cta'],
    );

    // Configuration can arrive by import without the form's validation.
    $bad = $this->buildBlock($node, [
      'wg_toc_cta_title' => 'Click',
      'wg_toc_cta_uri' => 'javascript:alert(1)',
    ]);
    $this->assertSame([], $bad['#props']['cta']);
  }

  /**
   * Saves a section paragraph.
   *
   * @param string $title
   *   The section title; '' for none.
   * @param bool $published
   *   Whether the section is published.
   * @param string $type
   *   The paragraph type.
   *
   * @return \Drupal\paragraphs\Entity\Paragraph
   *   The saved paragraph.
   */
  private function section(string $title, bool $published = TRUE, string $type = 'simple_bundle'): Paragraph {
    $paragraph = Paragraph::create([
      'type' => $type,
      'pb_content_title' => $title,
      'status' => $published,
    ]);
    $paragraph->save();
    return $paragraph;
  }

  /**
   * Saves a published page holding the sections in order.
   *
   * @param list<\Drupal\paragraphs\Entity\Paragraph> $sections
   *   The sections.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  private function page(array $sections): NodeInterface {
    $node = Node::create([
      'type' => 'page',
      'title' => 'A page',
      'status' => TRUE,
      'field_sections' => $sections,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Builds the block on the node's canonical route.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node the route points at.
   * @param array<string, string> $configuration
   *   Extra block configuration.
   *
   * @return array<string, mixed>
   *   The block build.
   */
  private function buildBlock(NodeInterface $node, array $configuration = []): array {
    $request = Request::create('/node/' . $node->id());
    $request->attributes->set('_route', 'entity.node.canonical');
    $request->attributes->set('_route_object', new Route('/node/{node}'));
    $request->attributes->set('node', $node);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();

    return $this->container->get('plugin.manager.block')
      ->createInstance('wg_on_this_page', ['label' => 'Contents'] + $configuration)
      ->build();
  }

  /**
   * The id paragraphs_bundles writes on a section.
   *
   * @param \Drupal\paragraphs\Entity\Paragraph $paragraph
   *   The section.
   *
   * @return string
   *   The DOM id.
   */
  private function pbId(Paragraph $paragraph): string {
    return PbDynamicCssBuilder::outerElementId(
      $this->container->get('paragraphs_bundles.bundle_slugger')->slugify($paragraph->bundle()),
      (int) $paragraph->id(),
    );
  }

}
