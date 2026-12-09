<?php

declare(strict_types=1);

// cspell:ignore robotstxt

namespace Drupal\Tests\apex_subtheme_helper\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\GeneratedUrl;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\apex_subtheme_helper\Hook\RobotsHooks;
use Drupal\apex_subtheme_helper\SubthemeDetectionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the robots.txt Sitemap line and the noindex screens.
 */
#[CoversClass(RobotsHooks::class)]
#[Group('apex_subtheme_helper')]
final class RobotsHooksTest extends UnitTestCase {

  /**
   * Builds the hook class and the container Url::fromRoute() reads.
   *
   * The gate is SubthemeDetectionInterface::isServedSubthemeInUse(), mocked
   * here: which theme is active, and whether APEX calls it APEX-based, is
   * that service's question and is tested in SubthemeDetectionTest.
   *
   * @param bool $served
   *   What the detection service reports: a served sub-theme is in use.
   * @param list<string> $modules
   *   The enabled modules.
   * @param string $robotsTxt
   *   The stored robots.txt text.
   * @param string|null $route
   *   The current route.
   */
  private function hooks(bool $served = TRUE, array $modules = ['simple_sitemap'], string $robotsTxt = "User-agent: *\n", ?string $route = 'user.login'): RobotsHooks {
    $detection = $this->createMock(SubthemeDetectionInterface::class);
    $detection->method('isServedSubthemeInUse')->willReturn($served);
    $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
    $urlGenerator->method('generateFromRoute')
      ->willReturn((new GeneratedUrl())->setGeneratedUrl('http://example.test/sitemap.xml'));
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('url_generator', $urlGenerator);
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);

    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')
      ->willReturnCallback(static fn (string $m): bool => in_array($m, $modules, TRUE));
    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn($route);
    $configFactory = $this->getConfigFactoryStub(['robotstxt.settings' => ['content' => $robotsTxt]]);
    assert($configFactory instanceof ConfigFactoryInterface);

    return new RobotsHooks($configFactory, $routeMatch, $moduleHandler, $detection);
  }

  /**
   * The Sitemap line is added on a sub-theme site with simple_sitemap.
   */
  public function testSitemapLineAdded(): void {
    $lines = $this->hooks()->robotsTxt();
    $this->assertContains('Sitemap: http://example.test/sitemap.xml', $lines);
    $this->assertCount(1, preg_grep('/^Sitemap:/', $lines));
  }

  /**
   * No Sitemap line where it would be wrong or doubled.
   */
  public function testSitemapLineSkipped(): void {
    $this->assertSame([], $this->hooks(modules: [])->robotsTxt(), 'No simple_sitemap.');
    $this->assertSame([], $this->hooks(robotsTxt: "Sitemap: http://x.test/a.xml\n")->robotsTxt(), 'Stored line.');
    foreach (RobotsHooks::SITEMAP_LINE_MODULES as $module) {
      $this->assertSame([], $this->hooks(modules: ['simple_sitemap', $module])->robotsTxt(), $module);
    }
    $this->assertSame([], $this->hooks(served: FALSE)->robotsTxt(), 'No served APEX sub-theme in use.');
  }

  /**
   * The noindex screens get "noindex, follow"; other screens are untouched.
   */
  public function testNoindexRoutes(): void {
    foreach (RobotsHooks::NOINDEX_ROUTES as $route) {
      $tags = [];
      $context = [];
      $this->hooks(route: $route)->metatagsAlter($tags, $context);
      $this->assertSame('noindex, follow', $tags['robots'] ?? NULL, $route);
    }
    $tags = [];
    $context = [];
    $this->hooks(route: 'entity.node.canonical')->metatagsAlter($tags, $context);
    $this->assertArrayNotHasKey('robots', $tags);
  }

  /**
   * A robots value already set, fw_site, or no served sub-theme: tags alone.
   */
  public function testNoindexSkipped(): void {
    $tags = ['robots' => 'index, follow'];
    $context = [];
    $this->hooks()->metatagsAlter($tags, $context);
    $this->assertSame('index, follow', $tags['robots']);

    $tags = [];
    $this->hooks(modules: ['fw_site'])->metatagsAlter($tags, $context);
    $this->assertArrayNotHasKey('robots', $tags);

    $tags = [];
    $this->hooks(served: FALSE)->metatagsAlter($tags, $context);
    $this->assertArrayNotHasKey('robots', $tags);
  }

  /**
   * The page records that its robots tag varies by route.
   */
  public function testRouteCacheContext(): void {
    $attachments = [];
    $this->hooks()->pageAttachments($attachments);
    $this->assertContains('route', $attachments['#cache']['contexts']);

    $attachments = [];
    $this->hooks(modules: ['fw_site'])->pageAttachments($attachments);
    $this->assertArrayNotHasKey('#cache', $attachments);
  }

}
