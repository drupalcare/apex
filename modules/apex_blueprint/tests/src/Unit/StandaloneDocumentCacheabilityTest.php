<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_blueprint\Service\Document\StandaloneDocument;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The document head depends on the host and on the active theme's settings.
 *
 * The canonical, home and ItemList URLs are absolute and the logo and favicon
 * come from the active theme, so a page that prints the head must be cached
 * per site URL and be invalidated when those settings change.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StandaloneDocument::class)]
#[Group('apex_blueprint')]
final class StandaloneDocumentCacheabilityTest extends UnitTestCase {

  /**
   * The head contributes url.site and the global and active-theme tags.
   */
  public function testHeadContributesHostAndThemeSettingsCacheability(): void {
    $cacheability = new CacheableMetadata();
    $head = $this->document()->head('apex_blueprint.page', 'Name', 'Description', 'WebPage', [], $cacheability);

    // Control: the head itself was built, so the call really ran.
    self::assertSame('https://example.test/route', $head['canonical']);
    self::assertContains('url.site', $cacheability->getCacheContexts());
    self::assertContains('config:system.theme.global', $cacheability->getCacheTags());
    self::assertContains('config:apex_test_theme.settings', $cacheability->getCacheTags());
  }

  /**
   * Omitting the metadata is still allowed and changes nothing in the head.
   */
  public function testHeadIsTheSameWithoutCacheability(): void {
    $document = $this->document();
    $with = $document->head('apex_blueprint.page', 'Name', 'Description', 'WebPage', [], new CacheableMetadata());
    $without = $document->head('apex_blueprint.page', 'Name', 'Description');

    self::assertEquals($with, $without);
  }

  /**
   * Builds the service with just enough collaborators for head().
   */
  private function document(?RendererInterface $renderer = NULL): StandaloneDocument {
    $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
    $urlGenerator->method('generateFromRoute')->willReturnCallback(
      static fn (string $route): string => $route === '<front>' ? 'https://example.test/' : 'https://example.test/route',
    );
    $container = new ContainerBuilder();
    $container->set('url_generator', $urlGenerator);
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);

    $theme = $this->createMock(ThemeDetectionServiceInterface::class);
    $theme->method('getActiveThemeName')->willReturn('apex_test_theme');
    $site = $this->createMock(Config::class);
    $site->method('get')->willReturn('Site');
    $config = $this->createMock(ConfigFactoryInterface::class);
    $config->method('get')->willReturn($site);
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn('');

    return new StandaloneDocument(
      $theme,
      $renderer ?? $this->createMock(RendererInterface::class),
      $config,
      $this->createMock(LanguageManagerInterface::class),
      $settings,
      $this->createMock(FileUrlGeneratorInterface::class),
    );
  }

}
