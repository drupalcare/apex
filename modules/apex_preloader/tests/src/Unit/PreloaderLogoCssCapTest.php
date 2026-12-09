<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssUrlEscaperInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_preloader\Hook\ApexPreloaderHooks;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionServiceInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Render\RendererInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A configured logo size must reach the overlay -- not stop at a token cap.
 *
 * THE DEFECT, in two halves that had to both be true to hide it. The
 * settings form allows `preloader__logo_width_value` /
 * `_height_value` up to 512px (`ThemeSettingsSubscriber.php:444-457`), and
 * `PreloaderDecisionService::getDecision()` clamps and returns them. But
 * (a) `ApexPreloaderHooks::buildCriticalCss()` never put either value into
 * the injected CSS at all -- only `--apex-preloader-logo-opacity` reached
 * the page -- and (b) `overlay.css` hard-capped
 * `.apex-preloader__logo`/`__hero-logo` at `max-inline-size:
 * var(--apex-space-3xl)` (~77-96px, a generic spacing token unrelated to
 * this setting), unconditionally. So a builder who set 300px got a
 * `width="300"` HTML attribute (the Twig/SDC half already worked -- see
 * `html.html.twig:61-62`) and a visually unchanged ~80px logo, silently.
 *
 * Fixed by emitting `--apex-preloader-logo-width`/`-height` alongside the
 * existing `-opacity` variable (same component-root scope, never `:root`
 * -- rule 35) and having overlay.css read them, falling back to the
 * existing token only when the hook has not run (defense in depth, same
 * shape as the pre-existing `-opacity` fallback).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
final class PreloaderLogoCssCapTest extends TestCase {

  /**
   * The overlay component's stylesheet, read as plain text.
   */
  private const OVERLAY_CSS = __DIR__
    . '/../../../components/overlay/overlay.css';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // CacheableMetadata::applyTo() (called from preprocessHtml()) resolves
    // the context manager from the container to validate cache context
    // tokens. Same setup as AnimationKeywordSanitizationTest, for the same
    // reason.
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * A full config array covering every key the two methods under test read.
   *
   * @param int $width
   *   The logo width, already clamped as the decision service would.
   * @param int $height
   *   The logo height, already clamped as the decision service would.
   *
   * @return array<string, mixed>
   *   A config array shaped like
   *   `PreloaderDecisionServiceInterface::getDecision()['config']`.
   */
  private function config(int $width, int $height): array {
    return [
      'style' => 'logo',
      'background_type' => 'solid',
      'background_color' => '#ffffff',
      'background_opacity_value' => 100,
      'background_gradient_from' => '#000000',
      'background_gradient_to' => '#000000',
      'spinner_color' => '#1f2029',
      'text_font_size_value' => 24,
      'logo_opacity_value' => 100,
      'logo_width_value' => $width,
      'logo_height_value' => $height,
      'hide_below_width_value' => 0,
      'min_display_time_value' => 300,
      'max_display_time_value' => 5000,
      'transition' => 'fade',
      'progress' => 'none',
      'force_show_30s_on' => FALSE,
      'hide_on' => 'load',
      'message' => NULL,
      'message_format' => 'plain_text',
    ];
  }

  /**
   * Builds the hooks class with every collaborator stubbed but the decision.
   *
   * @param array<string, mixed> $config
   *   The config the decision service should report as shown.
   * @param list<string> $injected
   *   By reference: every CSS string the inline injector was called with.
   *
   * @return \Drupal\apex_preloader\Hook\ApexPreloaderHooks
   *   The hooks class under test.
   */
  private function hooks(array $config, array &$injected): ApexPreloaderHooks {
    $decision = $this->createMock(PreloaderDecisionServiceInterface::class);
    $decision->method('getDecision')->willReturn([
      'show' => TRUE,
      'config' => $config,
      'cache_contexts' => [],
    ]);

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->method('inject')->willReturnCallback(
      function (
        array &$attachments,
        string $css,
        string $module,
        string $feature,
        ?string $layer = NULL,
      ) use (&$injected): void {
        $injected[] = $css;
      },
    );

    return new ApexPreloaderHooks(
      $decision,
      $themeDetection,
      $this->createMock(RendererInterface::class),
      $injector,
      $this->createMock(CssUrlEscaperInterface::class),
    );
  }

  /**
   * THE RED-PROOF CASE: the configured width/height reach the injected CSS.
   *
   * Before the fix, `buildCriticalCss()` never referenced
   * `logo_width_value`/`logo_height_value` at all, so neither
   * `--apex-preloader-logo-width` nor `-height` appeared in the injected
   * CSS regardless of what was configured.
   */
  public function testTheConfiguredLogoSizeReachesTheInjectedCss(): void {
    $injected = [];
    $variables = [];
    $this->hooks($this->config(300, 250), $injected)
      ->preprocessHtml($variables);

    self::assertNotSame(
      [],
      $injected,
      'preprocessHtml() showed the overlay but never called the inline CSS '
      . 'injector, so nothing below can be measured.',
    );
    $css = implode('', $injected);
    self::assertStringContainsString(
      '--apex-preloader-logo-width:300px',
      $css,
      'The configured logo width (300px) was not emitted as a CSS custom '
      . 'property.',
    );
    self::assertStringContainsString(
      '--apex-preloader-logo-height:250px',
      $css,
      'The configured logo height (250px) was not emitted as a CSS custom '
      . 'property.',
    );
  }

  /**
   * THE OTHER HALF OF THE RED-PROOF: the stylesheet must read that variable.
   *
   * Emitting the custom property is only half the fix -- overlay.css has to
   * consume it. Before the fix both logo selectors capped
   * `max-inline-size`/`max-block-size` at the fixed `--apex-space-3xl`
   * token alone, so even a correctly emitted variable would still have had
   * no effect on the rendered size.
   */
  public function testTheStylesheetReadsTheEmittedSizeVariables(): void {
    $css = file_get_contents(self::OVERLAY_CSS);
    self::assertIsString($css, 'overlay.css could not be read.');

    foreach (['apex-preloader__logo', 'apex-preloader__hero-logo'] as $class) {
      $pattern = '#\.' . preg_quote($class, '#') . '\s*\{([^}]*)\}#s';
      self::assertMatchesRegularExpression(
        $pattern,
        $css,
        "overlay.css no longer declares .{$class}.",
      );
      preg_match($pattern, $css, $matches);
      $rule = $matches[1];

      self::assertStringContainsString(
        '--apex-preloader-logo-width',
        $rule,
        ".{$class}'s max-inline-size ignores the configured logo width.",
      );
      self::assertStringContainsString(
        '--apex-preloader-logo-height',
        $rule,
        ".{$class}'s max-block-size ignores the configured logo height.",
      );
    }
  }

}
