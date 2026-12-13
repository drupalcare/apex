<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Hook\ApexAnimationHooks;
use Drupal\apex_animation\Service\Animation\AnimationAttacherInterface;
use Drupal\apex_animation\Service\Animation\AnimationLibraryBuilderInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Proves the two keyword sinks in apex_animation reject hostile config.
 *
 * The animated border *color* has been sanitized since the module shipped
 * (see AnimatedBorderColorSanitizationTest); the border **style** and the two
 * text-animation **speeds** sat in the same concatenations with no check at
 * all. Every one of them is a `<select>` on the form, but the form is not the
 * only writer — config import, `drush cset`, migrations and REST reach the
 * same keys, and the schema's `Choice` constraints are not a control because
 * no mapping in this tree is `FullyValidatable`. So the guard has to sit at
 * render, and these tests write the hostile value straight to config to prove
 * it does.
 *
 * @group apex_animation
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexAnimationHooks::class)]
#[Group('apex_animation')]
final class AnimationKeywordSanitizationTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // pageAttachments() applies cache metadata, which resolves the context
    // manager from the container.
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * Builds the animated border CSS for 'top' with the given border style.
   *
   * @param mixed $style
   *   The raw (untrusted) border-style value to feed the hook.
   *
   * @return string
   *   The generated CSS rule.
   */
  private function buildCssForStyle(mixed $style): string {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'animation__region_top_border_width' => 3,
        'animation__region_top_border_style' => $style,
        'animation__region_top_border_color' => '#3498db',
        'animation__region_top_border_radius' => 0,
        default => NULL,
      },
    );

    $hooks = $this->hooks($settings);
    $method = new \ReflectionMethod($hooks, 'buildAnimatedBorderCss');

    return (string) $method->invoke($hooks, 'top', 'apex_theme');
  }

  /**
   * Collects the speed CSS the hook injects for the given stored speeds.
   *
   * @param mixed $siteNameSpeed
   *   The raw (untrusted) site-name animation speed.
   * @param mixed $titleSpeed
   *   The raw (untrusted) page-title animation speed.
   *
   * @return string
   *   Every CSS string the hook handed to the inline injector, concatenated.
   */
  private function buildSpeedCss(mixed $siteNameSpeed, mixed $titleSpeed): string {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'animation__site_name_speed' => $siteNameSpeed,
        'animation__title_speed' => $titleSpeed,
        default => NULL,
      },
    );

    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $collected = '';
    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->method('inject')->willReturnCallback(
      static function (array &$attachments, string $css) use (&$collected): void {
        $collected .= $css;
      },
    );

    $hooks = $this->hooks($settings, $themeDetection, $injector);
    $attachments = [];
    $hooks->pageAttachments($attachments);

    return $collected;
  }

  /**
   * Constructs the hook class with the collaborators a sink test needs.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $settings
   *   The stubbed settings provider carrying the hostile value.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface|null $themeDetection
   *   The theme detection stub, when the test drives pageAttachments().
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface|null $injector
   *   The injector stub that captures the emitted CSS.
   *
   * @return \Drupal\apex_animation\Hook\ApexAnimationHooks
   *   The hook class under test.
   */
  private function hooks(
    ThemeSettingsProvider $settings,
    ?ThemeDetectionServiceInterface $themeDetection = NULL,
    ?ApexInlineCssInjectorInterface $injector = NULL,
  ): ApexAnimationHooks {
    return new ApexAnimationHooks(
      $this->createMock(AnimationAttacherInterface::class),
      $this->createMock(AnimationLibraryBuilderInterface::class),
      $themeDetection ?? $this->createMock(ThemeDetectionServiceInterface::class),
      $injector ?? $this->createMock(ApexInlineCssInjectorInterface::class),
      $settings,
      new CssColorSanitizer(),
      new CssKeywordSanitizer(),
    );
  }

  /**
   * A border-style keyword outside the offered set never reaches the CSS.
   *
   * @param mixed $payload
   *   The value stored as the border style.
   * @param string $needle
   *   A fragment of the payload that must never reach the stylesheet.
   */
  #[DataProvider('hostileBorderStyleProvider')]
  public function testHostileBorderStyleIsRejected(mixed $payload, string $needle): void {
    $css = $this->buildCssForStyle($payload);

    self::assertStringNotContainsString(
      $needle,
      $css,
      'The injection payload must never reach the stylesheet.',
    );
    self::assertStringContainsString(
      '--apex-animated-border-style:solid',
      $css,
      'A rejected keyword falls back to the canonical default.',
    );
  }

  /**
   * Provides border-style payloads that must be blocked.
   *
   * @return array<string, array{mixed, string}>
   *   Test cases: [payload, forbidden needle].
   */
  public static function hostileBorderStyleProvider(): array {
    return [
      'rule breakout' => ['solid}html{display:none', 'display:none'],
      'declaration injection' => ['solid;position:fixed', 'position:fixed'],
      'comment escape' => ['solid/*', '/*'],
      'unoffered keyword' => ['groove', 'groove'],
      'non-string' => [['solid'], 'Array'],
    ];
  }

  /**
   * Each keyword the form offers survives verbatim.
   *
   * @param string $style
   *   A border style the select offers.
   */
  #[DataProvider('offeredBorderStyleProvider')]
  public function testOfferedBorderStyleIsEmitted(string $style): void {
    self::assertStringContainsString(
      '--apex-animated-border-style:' . $style . ';',
      $this->buildCssForStyle($style),
      'An offered keyword must be emitted unchanged.',
    );
  }

  /**
   * Provides the border styles the animated border select offers.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function offeredBorderStyleProvider(): array {
    return [
      'solid' => ['solid'],
      'dashed' => ['dashed'],
      'dotted' => ['dotted'],
      'double' => ['double'],
    ];
  }

  /**
   * A hostile animation speed never reaches the custom property.
   *
   * Both speeds are checked in one pass: they are read four lines apart and
   * concatenated into the same rule, so a guard on one and not the other is
   * exactly the omission this test exists to catch.
   *
   * The companion value is deliberately `5s` — an offered speed that is NOT the
   * default — so the two outcomes are distinguishable. Were it the default,
   * "the payload was rejected and replaced" and "the payload was passed
   * straight through" would produce the same string on the good side, and only
   * one of the two properties would really be under test.
   *
   * @param mixed $payload
   *   The value stored as the animation speed.
   * @param string $needle
   *   A fragment of the payload that must never reach the stylesheet.
   */
  #[DataProvider('hostileSpeedProvider')]
  public function testHostileSpeedIsRejected(mixed $payload, string $needle): void {
    $default = ApexAnimationDefaults::TEXT_ANIMATION_SPEED;
    $good = '5s';
    self::assertNotSame($default, $good, 'The companion value must not be the default.');

    $cases = [
      // [site name value, title value, expected site name, expected title].
      [$payload, $good, $default, $good],
      [$good, $payload, $good, $default],
    ];

    foreach ($cases as [$siteName, $title, $expectedSiteName, $expectedTitle]) {
      $css = $this->buildSpeedCss($siteName, $title);

      self::assertStringNotContainsString(
        $needle,
        $css,
        'The injection payload must never reach the stylesheet.',
      );
      self::assertStringContainsString(
        '--apex-animation-site-name-speed:' . $expectedSiteName . ';',
        $css,
        'A rejected speed falls back to the canonical default; an offered one survives.',
      );
      self::assertStringContainsString(
        '--apex-animation-title-speed:' . $expectedTitle . ';',
        $css,
        'A rejected speed falls back to the canonical default; an offered one survives.',
      );
    }
  }

  /**
   * Provides animation-speed payloads that must be blocked.
   *
   * @return array<string, array{mixed, string}>
   *   Test cases: [payload, forbidden needle].
   */
  public static function hostileSpeedProvider(): array {
    return [
      'rule breakout' => ['5s}html{display:none', 'display:none'],
      'declaration injection' => ['5s;position:fixed', 'position:fixed'],
      'unoffered duration' => ['7s', '7s'],
      'non-string' => [['5s'], 'Array'],
    ];
  }

  /**
   * Each speed the form offers survives verbatim.
   *
   * @param string $speed
   *   A speed the select offers.
   */
  #[DataProvider('offeredSpeedProvider')]
  public function testOfferedSpeedIsEmitted(string $speed): void {
    self::assertStringContainsString(
      '--apex-animation-site-name-speed:' . $speed . ';',
      $this->buildSpeedCss($speed, $speed),
      'An offered speed must be emitted unchanged.',
    );
  }

  /**
   * Provides the speeds the animation-speed select offers.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function offeredSpeedProvider(): array {
    return [
      '15s' => ['15s'],
      '10s' => ['10s'],
      '5s' => ['5s'],
      '3s' => ['3s'],
    ];
  }

}
