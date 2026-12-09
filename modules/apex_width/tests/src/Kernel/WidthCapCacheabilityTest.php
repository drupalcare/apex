<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex_width\Hook\ApexWidthHooks;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Pins that the page cap is invalidated when a width override changes.
 *
 * ApexWidthHooks::pageAttachments() builds the `--apex-site-width` cap from
 * the node > type > global cascade, but tagged it with the theme settings
 * only. Creating a per-type or per-node override therefore left a cached
 * page on the old cap until an unrelated invalidation. The cap must carry
 * the same cacheability as the parent's resolved width, whose owner for the
 * override levels is CascadingResolvedWidthProvider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class WidthCapCacheabilityTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * The rendered (and default) theme.
   */
  private const THEME = 'apex_theme';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('apex_node_width');
    $this->installConfig(['system']);
    $this->config('core.extension')->set('theme.' . self::THEME, 0)->save();
    $this->container->get('theme_handler')->reset();
    $this->container->get('config.typed')->clearCachedDefinitions();
    $this->config('system.theme')->set('default', self::THEME)->save();
    $this->config(self::THEME . '.settings')
      ->set('width__global_value', 1400.0)
      ->set('width__global_unit', 'px')
      ->set('width__per_type_on', TRUE)
      ->set('width__per_node_on', TRUE)
      ->save();
    $this->container->get('cache.memory')->deleteAll();

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme(self::THEME)
    );
  }

  /**
   * The cap varies by route and carries the override list tags.
   */
  public function testCapCarriesTheCascadeCacheability(): void {
    $this->pushNodeRoute($this->article());
    $cache = $this->capAttachments()['#cache'] ?? [];

    $this->assertContains('route', $cache['contexts'] ?? []);
    $this->assertContains('apex_node_width_list', $cache['tags'] ?? []);
    $this->assertContains('config:apex_type_width_list', $cache['tags'] ?? []);
  }

  /**
   * Saving a per-type override invalidates a cached cap.
   */
  public function testTypeOverrideInvalidatesTheCachedCap(): void {
    $this->pushNodeRoute($this->article());
    $this->cacheCap();

    $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width')
      ->create(['id' => 'article', 'value' => 900.0, 'unit' => 'px'])
      ->save();

    $this->assertFalse($this->container->get('cache.render')->get('cap'));
    $this->assertStringContainsString('--apex-site-width:900px', $this->capCss());
  }

  /**
   * Saving a per-node override invalidates a cached cap.
   */
  public function testNodeOverrideInvalidatesTheCachedCap(): void {
    $node = $this->article();
    $this->pushNodeRoute($node);
    $this->cacheCap();

    $this->container->get('entity_type.manager')
      ->getStorage('apex_node_width')
      ->create([
        'node_id' => (int) $node->id(),
        'width_value' => 640.0,
        'width_unit' => 'px',
      ])
      ->save();

    $this->assertFalse($this->container->get('cache.render')->get('cap'));
    $this->assertStringContainsString('--apex-site-width:640px', $this->capCss());
  }

  /**
   * Caches the current cap under its own tags, as the render cache would.
   */
  private function cacheCap(): void {
    $attachments = $this->capAttachments();
    $css = $this->flatten($attachments);
    $this->assertStringContainsString('--apex-site-width:1400px', $css);

    $bin = $this->container->get('cache.render');
    $bin->set('cap', $css, Cache::PERMANENT, $attachments['#cache']['tags'] ?? []);
    // Control: the item is really cached before the override is saved.
    $this->assertNotFalse($bin->get('cap'));
  }

  /**
   * Runs the page_attachments hook.
   *
   * @return array<mixed>
   *   The attachments.
   */
  private function capAttachments(): array {
    $attachments = [];
    $this->container->get(ApexWidthHooks::class)->pageAttachments($attachments);

    return $attachments;
  }

  /**
   * The serialized cap CSS.
   *
   * @return string
   *   The attachments, flattened for string assertions.
   */
  private function capCss(): string {
    return $this->flatten($this->capAttachments());
  }

  /**
   * Flattens attachments for string assertions.
   *
   * @param array<mixed> $attachments
   *   The attachments.
   *
   * @return string
   *   The serialized #attached array without NUL bytes.
   */
  private function flatten(array $attachments): string {
    return str_replace("\0", '', serialize($attachments['#attached'] ?? []));
  }

  /**
   * Creates an article.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  private function article(): NodeInterface {
    $node = Node::create(['type' => 'article', 'title' => 'Article']);
    $node->save();

    return $node;
  }

  /**
   * Makes a node's canonical route the current route.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node being viewed.
   */
  private function pushNodeRoute(NodeInterface $node): void {
    $request = Request::create('/node/' . $node->id());
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.canonical');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/node/{node}'));
    $request->attributes->set('node', $node);
    $request->attributes->set('_raw_variables', new InputBag(['node' => (string) $node->id()]));
    $stack = $this->container->get('request_stack');
    // KernelTestBase::tearDown() reads the session from the current request.
    $request->setSession($stack->getCurrentRequest()->getSession());
    $stack->push($request);
  }

}
