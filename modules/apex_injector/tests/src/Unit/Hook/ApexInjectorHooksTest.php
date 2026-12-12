<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_injector\Hook\ApexInjectorHooks;
use Drupal\apex_injector\Service\Injector\InjectorAttacherInterface;
use Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests the cache metadata hook_page_attachments_alter() adds.
 *
 * The injected CSS and JS follow the theme's settings, so a page that carries
 * them must be invalidated when those settings change. Without the config tag
 * a cached page keeps serving code an admin has since disabled or edited.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexInjectorHooks::class)]
#[Group('apex_injector')]
final class ApexInjectorHooksTest extends UnitTestCase {

  /**
   * With an APEX theme active, the theme's settings tag and context are set.
   */
  public function testAttachmentsCarryTheThemeSettingsCacheMetadata(): void {
    // Cache::mergeContexts() asserts its tokens through the
    // cache_contexts_manager service when zend.assertions is on. Same mock
    // and container setup as core/tests/Drupal/Tests/Core/Cache/
    // CacheableMetadataTest.php:35-41.
    $cacheContextsManager = $this->getMockBuilder(CacheContextsManager::class)
      ->disableOriginalConstructor()
      ->getMock();
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    // A sub-theme name, so a hard-coded 'config:apex_sub_example.settings'
    // fails.
    $themeDetection->method('getActiveThemeName')->willReturn('apex_sub_example');

    $attacher = $this->createMock(InjectorAttacherInterface::class);
    $attacher->expects($this->once())
      ->method('attachInjections')
      ->with($this->anything(), 'apex_sub_example');

    $hooks = new ApexInjectorHooks(
      $themeDetection,
      $attacher,
      $this->createMock(InjectorFileManagerInterface::class),
      $this->createMock(ApexCssFileManagerInterface::class),
    );

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);

    $this->assertContains('config:apex_sub_example.settings', $attachments['#cache']['tags'] ?? []);
    $this->assertContains('theme', $attachments['#cache']['contexts'] ?? []);
  }

}
