<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Hook;

use Drupal\apex\Service\Css\ApexCssFileManagerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Hook\ApexColorHooks;
use Drupal\apex_color\Service\Color\RegionColorCssServiceInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the cache metadata the region-color attachment declares.
 *
 * The stylesheet this hook attaches is sitewide: a pure function of the
 * active theme's stored colors, with no permission read or per-user branch.
 * A `user.permissions` context would split every APEX page's render cache by
 * permissions hash for nothing, and looks prudent, so a test goes red if it
 * returns. The permission-gated attachment belongs to apex_color_editor.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexColorHooks::class)]
#[Group('apex_color')]
final class ApexColorPageAttachmentsTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // CacheableMetadata::addCacheContexts() optimizes its tokens through
    // the container, so the hook cannot run without one.
    $contexts = $this->getMockBuilder(CacheContextsManager::class)
      ->disableOriginalConstructor()
      ->getMock();
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $contexts->method('optimizeTokens')
      ->willReturnCallback(static fn (array $tokens): array => $tokens);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * The attachment declares theme settings and the theme, and nothing else.
   */
  public function testTheAttachmentDeclaresOnlyWhatItDependsOn(): void {
    $attachments = $this->runHook('apex_theme');

    self::assertSame(
      ['config:apex_theme.settings'],
      $attachments['#cache']['tags'],
    );
    self::assertSame(['theme'], $attachments['#cache']['contexts']);
    self::assertNotContains(
      'user.permissions',
      $attachments['#cache']['contexts'],
    );
  }

  /**
   * The tag names the ACTIVE theme, not a hardcoded one.
   *
   * A sub-theme reads its own settings object, so a fixed tag would leave
   * stale stylesheets after a color change.
   */
  public function testTheTagFollowsTheActiveTheme(): void {
    $attachments = $this->runHook('apex_healthcare');

    self::assertSame(
      ['config:apex_healthcare.settings'],
      $attachments['#cache']['tags'],
    );
  }

  /**
   * A non-APEX theme gets no attachment and no metadata at all.
   */
  public function testNonApexThemeIsLeftUntouched(): void {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(FALSE);

    $cssGenerator = $this->createMock(RegionColorCssServiceInterface::class);
    $cssGenerator->expects(self::never())->method('attach');

    $hooks = new ApexColorHooks(
      $themeDetection,
      $cssGenerator,
      $this->createMock(ApexCssFileManagerInterface::class),
    );

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);

    self::assertSame([], $attachments);
  }

  /**
   * Runs the hook under an APEX theme and returns the attachments.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return array<string, mixed>
   *   The attachments array after the hook has run.
   */
  private function runHook(string $themeName): array {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn($themeName);

    $hooks = new ApexColorHooks(
      $themeDetection,
      $this->createMock(RegionColorCssServiceInterface::class),
      $this->createMock(ApexCssFileManagerInterface::class),
    );

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);

    return $attachments;
  }

}
