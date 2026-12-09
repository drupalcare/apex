<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\system\Entity\Menu;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Previous/next through a real menu, for each scope and at both ends.
 *
 * Menu "docs": A, B (with child B1), Hidden (an unpublished page the
 * visitor may not see), C. WIDGET-CATALOGUE.md W04.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class MenuPagerBlockTest extends KernelTestBase {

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
    'link',
    'menu_link_content',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
    'apex_widgets',
  ];

  /**
   * Pages by name.
   *
   * @var array<string, \Drupal\node\NodeInterface>
   */
  private array $pages = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('menu_link_content');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'filter', 'node']);
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    Menu::create(['id' => 'docs', 'label' => 'Docs'])->save();

    $weight = 0;
    $parents = [];
    foreach (['A' => NULL, 'B' => NULL, 'B1' => 'B', 'Hidden' => NULL, 'C' => NULL] as $name => $parent) {
      $node = Node::create(['type' => 'page', 'title' => $name, 'status' => $name !== 'Hidden']);
      $node->save();
      $this->pages[$name] = $node;
      $link = MenuLinkContent::create([
        'title' => $name,
        'menu_name' => 'docs',
        'link' => ['uri' => 'entity:node/' . $node->id()],
        'parent' => $parent === NULL ? '' : $parents[$parent],
        'weight' => $weight++,
      ]);
      $link->save();
      $parents[$name] = $link->getPluginId();
    }
  }

  /**
   * Siblings: B sits between A and C; Hidden is skipped; B1 is not a sibling.
   */
  public function testSiblings(): void {
    $props = $this->pager('B', 'siblings')['#props'];
    $this->assertSame('A', $props['previous']['title']);
    $this->assertSame('C', $props['next']['title']);
    $this->assertStringEndsWith('/node/' . $this->pages['C']->id(), $props['next']['url']);
  }

  /**
   * Tree: B's next is its child B1, B1's next skips Hidden to C.
   */
  public function testTreeReadingOrder(): void {
    $this->assertSame('B1', $this->pager('B', 'tree')['#props']['next']['title']);
    $b1 = $this->pager('B1', 'tree')['#props'];
    $this->assertSame('B', $b1['previous']['title']);
    $this->assertSame('C', $b1['next']['title']);
  }

  /**
   * At the first page only "next" renders; off the menu nothing renders.
   */
  public function testEndsAndOffMenu(): void {
    $first = $this->pager('A', 'siblings');
    $this->assertSame([], $first['#props']['previous']);
    $html = (string) $this->container->get('renderer')->renderInIsolation($first);
    $this->assertStringContainsString('rel="next"', $html);
    $this->assertStringNotContainsString('rel="prev"', $html);
    $this->assertStringContainsString('aria-label="Previous and next page"', $html);

    $stray = Node::create(['type' => 'page', 'title' => 'Stray', 'status' => TRUE]);
    $stray->save();
    $off = $this->pagerFor($stray, 'siblings');
    $this->assertArrayNotHasKey('#component', $off);
    $this->assertContains('route.menu_active_trails:docs', $off['#cache']['contexts']);
    $this->assertContains('config:system.menu.docs', $off['#cache']['tags']);
  }

  /**
   * Builds the block on a named page.
   *
   * @param string $name
   *   The page name.
   * @param string $scope
   *   The scope.
   *
   * @return array<string, mixed>
   *   The build.
   */
  private function pager(string $name, string $scope): array {
    return $this->pagerFor($this->pages[$name], $scope);
  }

  /**
   * Builds the block on a node's canonical route.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string $scope
   *   The scope.
   *
   * @return array<string, mixed>
   *   The build.
   */
  private function pagerFor(NodeInterface $node, string $scope): array {
    $request = Request::create('/node/' . $node->id());
    $request->attributes->set('_route', 'entity.node.canonical');
    $request->attributes->set('_route_object', new Route('/node/{node}'));
    $request->attributes->set('node', $node);
    $request->attributes->set('_raw_variables', new InputBag(['node' => (string) $node->id()]));
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $this->container->get('current_route_match')->resetRouteMatch();
    $this->container->get('menu.active_trail')->reset();

    return $this->container->get('plugin.manager.block')
      ->createInstance('wg_menu_pager', [
        'wg_pager_menu' => 'docs',
        'wg_pager_scope' => $scope,
      ])
      ->build();
  }

}
