<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_search\Unit;

use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_overlay_search\Hook\ApexOverlaySearchHooks;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * The settings payload follows the same gate as the library.
 *
 * `hook_page_attachments()` cannot see the `overlay_search` region: core
 * restricts its parameter to `#attached`/`#cache` and throws a LogicException
 * otherwise (`HtmlRenderer::invokePageAttachmentHooks()`). The attachment
 * therefore lives in `hook_preprocess_page()`, which receives
 * `$variables['page']`, gated on `!empty($variables['page']['overlay_search'])`
 * as `apex_layout`'s `LayoutCalculator::regionHasContent()` does, matching
 * `_overlay-search.html.twig` loading the library only for a non-empty region.
 *
 * @group apex_overlay_search
 */
#[Group('apex_overlay_search')]
final class SettingsAttachmentRegionGateTest extends UnitTestCase {

  /**
   * The theme used throughout.
   */
  private const THEME = 'apex_theme';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The hook applies cache metadata, which validates contexts against the
    // container.
    $cacheContexts = $this->createMock(CacheContextsManager::class);
    $cacheContexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContexts);
    \Drupal::setContainer($container);
  }

  /**
   * A non-empty overlay_search region gets the settings payload.
   */
  public function testSettingsAreAttachedWhenTheRegionHasContent(): void {
    $variables = [
      'page' => [
        'overlay_search' => ['some_block' => ['#markup' => 'search form']],
      ],
    ];
    $this->hooks()->preprocessPage($variables);

    self::assertArrayHasKey(
      'apexOverlaySearch',
      $variables['#attached']['drupalSettings'] ?? [],
      'The settings payload must be attached when the overlay region has content.',
    );
    self::assertContains(
      'config:' . self::THEME . '.settings',
      $variables['#cache']['tags'] ?? [],
    );
    self::assertContains('theme', $variables['#cache']['contexts'] ?? []);
  }

  /**
   * An empty overlay_search region gets no settings payload at all.
   *
   * `#attached` must not even be set, matching the fixture's
   * `hasOverlaySearchPayload()`, which distinguishes "absent" from "attached
   * but empty".
   */
  public function testNoSettingsAreAttachedWhenTheRegionIsEmpty(): void {
    $variables = ['page' => ['overlay_search' => []]];
    $this->hooks()->preprocessPage($variables);

    self::assertArrayNotHasKey(
      'apexOverlaySearch',
      $variables['#attached']['drupalSettings'] ?? [],
      'An empty overlay region must not ship the settings payload — the '
      . 'library that reads it is never loaded either.',
    );
  }

  /**
   * The same holds when the page has no `overlay_search` key at all.
   *
   * A theme with no block in the region never populates the key; `empty()`
   * must treat that like an explicitly empty array.
   */
  public function testNoSettingsAreAttachedWhenTheRegionKeyIsAbsent(): void {
    $variables = ['page' => []];
    $this->hooks()->preprocessPage($variables);

    self::assertArrayNotHasKey('#attached', $variables);
  }

  /**
   * The trigger SVG variable is independent of the region-content gate.
   *
   * It is a separate feature (the theme's `|default()` fallback in
   * `_header.html.twig`) and must keep working even when the settings
   * payload is withheld.
   */
  public function testTheTriggerSvgVariableIsSetRegardlessOfRegionContent(): void {
    $svg = '<svg viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"></circle></svg>';
    $svgSanitizer = $this->createMock(SvgSanitizerInterface::class);
    $svgSanitizer->method('sanitize')->willReturn($svg);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $key === 'overlay_search__trigger_svg' ? $svg : NULL,
      );

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn(self::THEME);

    $hooks = new ApexOverlaySearchHooks(
      $themeDetection,
      $svgSanitizer,
      $provider,
      new CssDimensionSanitizer($this->createMock(LoggerInterface::class)),
    );
    $hooks->setThemeSettingsProvider($provider);

    $variables = ['page' => ['overlay_search' => []]];
    $hooks->preprocessPage($variables);

    self::assertSame($svg, $variables['overlay_search_trigger_svg'] ?? NULL);
    self::assertArrayNotHasKey('#attached', $variables);
  }

  /**
   * Builds an ApexOverlaySearchHooks whose settings all read NULL.
   *
   * NULL for everything is what an unconfigured site looks like.
   */
  private function hooks(): ApexOverlaySearchHooks {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn(self::THEME);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturn(NULL);

    $hooks = new ApexOverlaySearchHooks(
      $themeDetection,
      $this->createMock(SvgSanitizerInterface::class),
      $provider,
      new CssDimensionSanitizer($this->createMock(LoggerInterface::class)),
    );
    $hooks->setThemeSettingsProvider($provider);

    return $hooks;
  }

}
