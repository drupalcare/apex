<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Hook;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_width\Hook\ApexWidthHooks;
use Drupal\apex_width\Service\Width\CurrentNodeResolverInterface;
use Drupal\apex_width\Service\Width\WidthCalculatorInterface;
use Drupal\apex_width\Service\Width\WidthFormBuilderInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Proves the spacing-override sink allowlists its unit and clamps its number.
 *
 * When a spacing setting is in manual (auto-off) mode, ApexWidthHooks emits a
 * "--apex-container-gap:<value><unit>" override from untrusted theme-settings
 * config into an inline style block. The value+unit is routed through the
 * canonical CssDimensionSanitizer; a hostile unit must fall back to the
 * known-safe default and never reach the stylesheet, while a valid px/rem
 * pair passes through in canonical form.
 *
 * @group apex_width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidthHooks::class)]
#[Group('apex_width')]
final class ApexWidthDimensionSanitizationTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // pageAttachments() attaches cache contexts, which require a container
    // with a cache-contexts manager to validate the 'theme' token.
    $cacheContextsManager = $this->createMock(CacheContextsManager::class);
    $cacheContextsManager->method('assertValidTokens')->willReturn(TRUE);

    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cacheContextsManager);
    \Drupal::setContainer($container);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * Runs pageAttachments() for a given container-gap value+unit.
   *
   * Container-gap is switched to manual mode (auto off) so the override sink
   * fires; the two padding overrides stay in auto mode (skipped).
   *
   * @param mixed $value
   *   The raw container-gap value stored in config.
   * @param mixed $unit
   *   The raw (untrusted) container-gap unit stored in config.
   * @param array{value: mixed, unit: mixed, source: string}|null $width
   *   The resolved width the calculator returns; defaults to the uncapped
   *   site width, which emits no length of its own.
   *
   * @return string
   *   The CSS handed to the inline injector.
   */
  private function injectedCss(
    mixed $value,
    mixed $unit,
    ?array $width = NULL,
  ): string {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $calculator = $this->createMock(WidthCalculatorInterface::class);
    $calculator->method('calculateWidth')->willReturn($width ?? [
      'value' => 0,
      'unit' => 'px',
      'source' => 'site',
    ]);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed => match ($key) {
        'width__container_gap_auto_on' => FALSE,
        'width__container_gap_value' => $value,
        'width__container_gap_unit' => $unit,
        default => NULL,
      },
    );

    $captured = '';
    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->method('inject')->willReturnCallback(
      function (array &$attachments, string $css) use (&$captured): void {
        $captured = $css;
      },
    );

    $hooks = new ApexWidthHooks(
      $themeDetection,
      $calculator,
      $this->createMock(WidthFormBuilderInterface::class),
      $this->createMock(CurrentNodeResolverInterface::class),
      $this->createMock(TranslationInterface::class),
      $injector,
      $settings,
      new CssDimensionSanitizer(new NullLogger()),
    );

    $attachments = [];
    $hooks->pageAttachments($attachments);

    return $captured;
  }

  /**
   * A hostile gap unit is rejected; the known-safe default is emitted.
   *
   * @param string $unit
   *   The injection payload stored as the gap unit.
   * @param string $needle
   *   A fragment that must never appear in the CSS.
   */
  #[DataProvider('hostileUnitProvider')]
  public function testHostileUnitIsRejected(string $unit, string $needle): void {
    $css = $this->injectedCss(24, $unit);

    self::assertStringNotContainsString(
      $needle,
      $css,
      'The injection payload must never reach the stylesheet.',
    );
    // Falls back to the canonical default gap (24px).
    self::assertStringContainsString('--apex-container-gap:24px', $css);
  }

  /**
   * Provides hostile unit payloads that must be blocked.
   *
   * @return array<string, array{string, string}>
   *   Test cases: [payload unit, forbidden needle].
   */
  public static function hostileUnitProvider(): array {
    return [
      'rule breakout' => ['px;}html{display:none}', 'display:none'],
      'declaration injection' => ['px;position:fixed', 'position:fixed'],
      'disallowed unit' => ['vw', ':24vw'],
    ];
  }

  /**
   * An out-of-range gap number is clamped to the spacing ceiling the form uses.
   */
  public function testOversizeNumberIsClamped(): void {
    $css = $this->injectedCss(99999, 'px');

    self::assertStringContainsString('--apex-container-gap:200px', $css);
  }

  /**
   * A rem gap is clamped against the rem ceiling, not the px one.
   *
   * 50rem is 800px. A px-only bound would wave it through — which is exactly
   * what the old flat 1000px ceiling did — so the clamp reads the bound for
   * the unit the value is actually stored in.
   */
  public function testOversizeRemGapIsClampedAgainstTheRemCeiling(): void {
    $css = $this->injectedCss(50, 'rem');

    self::assertStringContainsString('--apex-container-gap:12.5rem', $css);
  }

  /**
   * The resolved site width is sanitized before it reaches the property.
   *
   * The width can come from the per-node or per-type store, both of which are
   * config that can arrive by import without ever passing the form.
   *
   * Sanitized, note, not capped: the width categories are deliberately
   * unbounded above, so a large number is emitted as typed. What the guard
   * still owes is the floor and the unit allowlist — a negative length is
   * invalid CSS and a stray unit is an injection vector, and neither of those
   * gets safer by also refusing 3000px.
   *
   * @param mixed $value
   *   The resolved width value.
   * @param string $unit
   *   The resolved width unit.
   * @param string $expected
   *   The expected custom-property declaration.
   */
  #[DataProvider('resolvedWidthProvider')]
  public function testResolvedWidthIsSanitized(
    mixed $value,
    string $unit,
    string $expected,
  ): void {
    $css = $this->injectedCss(24, 'px', [
      'value' => $value,
      'unit' => $unit,
      'source' => 'site',
    ]);

    self::assertStringContainsString($expected, $css);
  }

  /**
   * Provides resolved widths and the length each must emit.
   *
   * @return array<string, array{mixed, string, string}>
   *   Test cases: [value, unit, expected declaration].
   */
  public static function resolvedWidthProvider(): array {
    return [
      'ordinary width passes through' => [
        1400,
        'px',
        '--apex-site-width:1400px',
      ],
      // A 5K-wide canvas. The old 2560 ceiling silently rewrote this, which
      // is the whole reason the cap is gone.
      'a width beyond the old ceiling is honored' => [
        5120,
        'px',
        '--apex-site-width:5120px',
      ],
      'a large rem width is honored too' => [
        500,
        'rem',
        '--apex-site-width:500rem',
      ],
      // Still guarded: below the floor is invalid CSS, not a preference.
      'a negative width falls to the floor' => [
        -800,
        'px',
        '--apex-site-width:0px',
      ],
    ];
  }

  /**
   * A valid px/rem gap passes through in canonical form.
   *
   * @param mixed $value
   *   A safe numeric value.
   * @param string $unit
   *   A safe unit.
   * @param string $expected
   *   The expected custom-property declaration.
   */
  #[DataProvider('validGapProvider')]
  public function testValidGapIsEmitted(
    mixed $value,
    string $unit,
    string $expected,
  ): void {
    $css = $this->injectedCss($value, $unit);

    self::assertStringContainsString($expected, $css);
  }

  /**
   * Provides safe gaps that must pass through.
   *
   * @return array<string, array{mixed, string, string}>
   *   Test cases: [value, unit, expected declaration].
   */
  public static function validGapProvider(): array {
    return [
      'px integer' => [24, 'px', '--apex-container-gap:24px'],
      'rem fractional' => [1.5, 'rem', '--apex-container-gap:1.5rem'],
    ];
  }

}
