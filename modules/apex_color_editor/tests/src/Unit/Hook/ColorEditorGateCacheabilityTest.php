<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Unit\Hook;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_color\Service\Color\ColorAttributeProviderInterface;
use Drupal\apex_color\Service\Color\RegionColorStateReaderInterface;
use Drupal\apex_color_editor\Hook\ApexColorEditorHooks;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the cacheability of the live editor's two-branch gate.
 *
 * Both `pageAttachmentsAlter()` and `preprocessPage()` branch on the
 * `administer themes` permission and on `{theme}.settings:color_editor__on`,
 * and both used to declare nothing at all. Two silent consequences: nothing
 * obliged Dynamic Page Cache to keep the administrator's variation of a page
 * apart from the anonymous one, and switching the editor off left pages
 * cached with it still attached.
 *
 * This is the mirror of `ApexColorPageAttachmentsTest`. That one goes red
 * when `apex_color` *regains* a `user.permissions` context it has no branch
 * for; this one goes red when the editor *loses* one it does.
 *
 * The assertions deliberately live on the **negative** paths. A page served
 * to someone without the permission, or with the editor switched off, is a
 * cached render too — and it is the one whose missing metadata produces the
 * long-standing "the button appears on some page loads and not others".
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexColorEditorHooks::class)]
#[Group('apex_color_editor')]
final class ColorEditorGateCacheabilityTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // CacheableMetadata::addCacheContexts() optimizes its tokens through the
    // container, so the hooks cannot run without one.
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
   * A visitor without the permission still gets the metadata that says so.
   */
  public function testTheAttachmentDeclaresThePermissionItBranchesOn(): void {
    $attachments = [];
    $this->hooks('apex_theme', permitted: FALSE)
      ->pageAttachmentsAlter($attachments);

    self::assertContains('user.permissions', $attachments['#cache']['contexts']);
    self::assertContains('theme', $attachments['#cache']['contexts']);
    self::assertArrayNotHasKey('library', $attachments['#attached'] ?? []);
  }

  /**
   * The editor switched off still tags the config that switched it off.
   */
  public function testTheAttachmentDeclaresTheConfigItBranchesOn(): void {
    $attachments = [];
    $this->hooks('apex_theme', permitted: TRUE, enabled: FALSE)
      ->pageAttachmentsAlter($attachments);

    self::assertContains(
      'config:apex_theme.settings',
      $attachments['#cache']['tags'],
    );
    self::assertArrayNotHasKey('drupalSettings', $attachments['#attached'] ?? []);
  }

  /**
   * The tag names the ACTIVE theme, not a hardcoded one.
   */
  public function testTheTagFollowsTheActiveTheme(): void {
    $attachments = [];
    $this->hooks('apex_healthcare', permitted: FALSE)
      ->pageAttachmentsAlter($attachments);

    self::assertContains(
      'config:apex_healthcare.settings',
      $attachments['#cache']['tags'],
    );
  }

  /**
   * Metadata another module already declared survives.
   *
   * `apex_color` writes its own contexts and tags onto this same array, and
   * hook order between the two modules is not something either fixes. An
   * overwriting `applyTo()` would drop whichever ran first.
   */
  public function testItMergesRatherThanOverwrites(): void {
    $attachments = [
      '#cache' => [
        'contexts' => ['languages:language_interface'],
        'tags' => ['config:apex_theme.settings'],
      ],
    ];
    $this->hooks('apex_theme', permitted: FALSE)
      ->pageAttachmentsAlter($attachments);

    self::assertContains(
      'languages:language_interface',
      $attachments['#cache']['contexts'],
    );
    self::assertContains('user.permissions', $attachments['#cache']['contexts']);
    self::assertSame(
      ['config:apex_theme.settings'],
      $attachments['#cache']['tags'],
    );
  }

  /**
   * The preprocess hook declares the same two things.
   *
   * It sets the variable the theme uses to render the panel shell, off the
   * identical gate, so it needs identical metadata. ThemeManager::render()
   * collects `$variables['#cache']` from preprocess and bubbles it.
   */
  public function testThePreprocessGateDeclaresTheSameThings(): void {
    $variables = [];
    $this->hooks('apex_theme', permitted: FALSE)
      ->preprocessPage($variables);

    self::assertFalse($variables['apex_color_editor_enabled']);
    self::assertContains('user.permissions', $variables['#cache']['contexts']);
    self::assertContains(
      'config:apex_theme.settings',
      $variables['#cache']['tags'],
    );
  }

  /**
   * The button is rendered into the page, not fetched over HTTP.
   *
   * It used to be `fetch()`ed from `apex_color.render_button` and appended to
   * `document.body` by JS, which is why it intermittently failed to appear:
   * the client read `response.text()` without checking `response.ok`, so any
   * non-2xx body was treated as button markup and silently produced nothing.
   * Nothing about it needed a round trip — the gate is already known
   * server-side. This asserts the button is in the page render, which is the
   * property that made the whole failure mode impossible.
   */
  public function testTheButtonIsRenderedIntoThePage(): void {
    $pageBottom = [];
    $this->hooks('apex_theme', permitted: TRUE)->pageBottom($pageBottom);

    self::assertSame(
      'apex_color_editor:button',
      $pageBottom['apex_color_editor_button']['#component'],
    );
  }

  /**
   * The button obeys the same gate as the library, on both branches.
   *
   * They have to agree: a button with no library behind it does nothing when
   * clicked, and a library with no button is dead weight on every page.
   */
  public function testTheButtonObeysTheGate(): void {
    $withoutPermission = [];
    $this->hooks('apex_theme', permitted: FALSE)
      ->pageBottom($withoutPermission);
    self::assertArrayNotHasKey(
      'apex_color_editor_button',
      $withoutPermission,
    );

    $switchedOff = [];
    $this->hooks('apex_theme', permitted: TRUE, enabled: FALSE)
      ->pageBottom($switchedOff);
    self::assertArrayNotHasKey('apex_color_editor_button', $switchedOff);

    // And the gate still declares itself on the negative branch.
    self::assertContains(
      'user.permissions',
      $switchedOff['#cache']['contexts'],
    );
  }

  /**
   * A non-APEX theme gets no attachment and no metadata at all.
   */
  public function testNonApexThemeIsLeftUntouched(): void {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(FALSE);

    $hooks = new ApexColorEditorHooks(
      $themeDetection,
      $this->createMock(ColorAttributeProviderInterface::class),
      $this->createMock(RegionColorStateReaderInterface::class),
      $this->createMock(ConfigFactoryInterface::class),
      $this->createMock(AccountProxyInterface::class),
      $this->createMock(RegionsProviderInterface::class),
    );

    $attachments = [];
    $hooks->pageAttachmentsAlter($attachments);

    self::assertSame([], $attachments);
  }

  /**
   * Builds the hooks under an APEX theme with the gate in a given state.
   *
   * @param string $themeName
   *   The active theme machine name.
   * @param bool $permitted
   *   Whether the current user has `administer themes`.
   * @param bool $enabled
   *   The stored value of `color_editor__on`.
   *
   * @return \Drupal\apex_color_editor\Hook\ApexColorEditorHooks
   *   The hook implementations, ready to run.
   */
  private function hooks(
    string $themeName,
    bool $permitted,
    bool $enabled = TRUE,
  ): ApexColorEditorHooks {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn($themeName);

    $currentUser = $this->createMock(AccountProxyInterface::class);
    $currentUser->method('hasPermission')
      ->with('administer themes')
      ->willReturn($permitted);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('color_editor__on')->willReturn($enabled);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with($themeName . '.settings')
      ->willReturn($config);

    return new ApexColorEditorHooks(
      $themeDetection,
      $this->createMock(ColorAttributeProviderInterface::class),
      $this->createMock(RegionColorStateReaderInterface::class),
      $configFactory,
      $currentUser,
      $this->createMock(RegionsProviderInterface::class),
    );
  }

}
