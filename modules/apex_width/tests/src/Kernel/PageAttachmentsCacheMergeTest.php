<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex_a11y\Hook\ApexA11yHooks;
use Drupal\apex_width\Hook\ApexWidthHooks;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Pins that page-attachment hooks merge cacheability instead of replacing it.
 *
 * Core passes ONE `$attachments` array to every hook_page_attachments() and
 * hook_page_attachments_alter() implementation (HtmlRenderer::
 * invokePageAttachmentHooks()). CacheableMetadata::applyTo() ASSIGNS
 * `#cache` tags, contexts and max-age, so a bare `new CacheableMetadata()`
 * applied by a later hook erased every earlier hook's cacheability: the
 * width cap's override list tags were missing from the page response, and a
 * cached page kept the old cap after an override was saved.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class PageAttachmentsCacheMergeTest extends KernelTestBase {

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
    'apex_a11y',
    'apex_injector',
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
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme(self::THEME)
    );

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $node = Node::create(['type' => 'article', 'title' => 'Article']);
    $node->save();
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

  /**
   * The width cap's list tags survive apex_a11y's hook running after it.
   */
  public function testWidthTagsSurviveA11yHook(): void {
    $attachments = [];
    $this->container->get(ApexWidthHooks::class)->pageAttachments($attachments);
    // Control: the width hook really added its tags before a11y runs.
    $this->assertContains('apex_node_width_list', $attachments['#cache']['tags'] ?? []);

    $this->container->get(ApexA11yHooks::class)->pageAttachments($attachments);

    $this->assertWidthCacheability($attachments['#cache'] ?? []);
  }

  /**
   * An earlier hook's tag, context and max-age survive both APEX hooks.
   */
  public function testEarlierHookCacheabilitySurvives(): void {
    $attachments = [
      '#cache' => [
        'tags' => ['earlier_hook_tag'],
        'contexts' => ['url.query_args'],
        'max-age' => 60,
      ],
    ];
    $this->container->get(ApexA11yHooks::class)->pageAttachments($attachments);
    $this->container->get(ApexWidthHooks::class)->pageAttachments($attachments);
    $cache = $attachments['#cache'];

    $this->assertContains('earlier_hook_tag', $cache['tags']);
    $this->assertContains('url.query_args', $cache['contexts']);
    // Replacing max-age with PERMANENT would cache a page past its limit.
    $this->assertSame(60, $cache['max-age']);
    $this->assertWidthCacheability($cache);
  }

  /**
   * Core's real attachment chain (hooks then alters) keeps the width tags.
   */
  public function testCorePageAttachmentChainKeepsWidthTags(): void {
    $page = [];
    $this->container->get('main_content_renderer.html')
      ->invokePageAttachmentHooks($page);

    $this->assertWidthCacheability($page['#cache'] ?? []);
  }

  /**
   * Asserts the width cap's cascade cacheability is present.
   *
   * @param array<string, mixed> $cache
   *   A #cache array.
   */
  private function assertWidthCacheability(array $cache): void {
    $this->assertContains('apex_node_width_list', $cache['tags'] ?? []);
    $this->assertContains('config:apex_type_width_list', $cache['tags'] ?? []);
    $this->assertContains('config:' . self::THEME . '.settings', $cache['tags'] ?? []);
    $this->assertContains('route', $cache['contexts'] ?? []);
    $this->assertContains('theme', $cache['contexts'] ?? []);
  }

}
