<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Unit\Hook;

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
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Locks the site-width layout invariants as a red build.
 *
 * The maintainer's HARD RULES for page geometry:
 *
 * 1. `.apex-page` is 100% wide, always. Never capped.
 * 2. `.apex-page > .apex-container` is 100% wide, always. Never capped, never
 *    centered. This is the full-bleed band.
 * 3. The site width (`--apex-site-width`) is capped on
 *    `.apex-container__inner`.
 * 4. `.apex-container__inner` is always centered.
 *
 * These four are not stylistic preferences: Mono's color bands and Duo's
 * inset frame are *made of* the difference between a full-bleed outer and a
 * capped centered inner. Move the cap or the centering onto the outer and the
 * two boxes become the same rectangle — both effects vanish, with every gate
 * still green. That is exactly what happened in `a303fab57`, and
 * `MonoDuoCssContractTest` did not catch it because it pins CSS *text*, never
 * geometry. This test pins the geometry.
 *
 * The invariants live in two places, so the test checks both:
 * - the static rules in `themes/apex_theme/css/layout/apex-layout.css` and
 *   `.../apex-container-queries.css`;
 * - the dynamic cap emitted by `ApexWidthHooks::pageAttachments()`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexWidthHooks::class)]
#[Group('apex_width')]
final class LayoutInvariantCssTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Path to the layout CSS, relative to the mix project root.
   */
  private const LAYOUT_CSS = 'themes/apex_theme/css/layout/apex-layout.css';

  /**
   * Path to the container-query CSS, relative to the mix project root.
   */
  private const QUERIES_CSS = 'themes/apex_theme/css/layout/apex-container-queries.css';

  /**
   * Declarations that must never appear on the page or the outer container.
   */
  private const CAP_PROPERTIES = ['max-inline-size', 'max-width'];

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
   * Rule 3: the dynamic cap lands on the inner, for a capped site width.
   */
  public function testDynamicCapTargetsTheInner(): void {
    $css = $this->injectedCss(1400.0, 'px');

    self::assertStringContainsString(
      '.apex-container__inner:not(.apex-full-width){--apex-site-width:1400px',
      $css,
      'HARD RULE 3: the --apex-site-width cap must be emitted on '
      . '.apex-container__inner.',
    );
    $this->assertNoCapOnOuter($css);
  }

  /**
   * Rule 3: the uncapped ("0 = no max-width") branch also targets the inner.
   *
   * The two branches of pageAttachments() emit the same selector; a regression
   * that only moved one of them would still break the geometry on half the
   * sites.
   */
  public function testUncappedBranchTargetsTheInner(): void {
    $css = $this->injectedCss(0.0, 'px');

    self::assertStringContainsString(
      '.apex-container__inner:not(.apex-full-width){--apex-site-width:none;max-width:none}',
      $css,
      'HARD RULE 3: the uncapped branch must also target the inner.',
    );
    $this->assertNoCapOnOuter($css);
  }

  /**
   * Rules 1 + 2: the page and the outer container are 100% and uncapped.
   */
  public function testPageAndOuterContainerAreFullWidth(): void {
    $css = $this->loadCss(self::LAYOUT_CSS);

    $this->assertDeclaredTogether(
      $css,
      ['.apex-page', '.apex-container', '.apex-container__inner'],
      'inline-size',
      '100%',
      'HARD RULES 1 + 2: .apex-page and .apex-container must be 100% wide.',
    );

    foreach (['.apex-page', '.apex-container'] as $selector) {
      foreach ($this->declarationsFor($css, $selector) as $property => $value) {
        self::assertNotContains(
          $property,
          self::CAP_PROPERTIES,
          sprintf(
            'HARD RULES 1 + 2: %s must never carry a width cap, found '
            . '"%s: %s". The cap belongs on .apex-container__inner.',
            $selector,
            $property,
            $value,
          ),
        );
      }
    }
  }

  /**
   * Rule 2 + 4: the inner is centered; the outer is not.
   */
  public function testCenteringLivesOnTheInner(): void {
    $css = $this->loadCss(self::LAYOUT_CSS);

    $inner = $this->declarationsFor($css, '.apex-container__inner');
    self::assertSame(
      'auto',
      $inner['margin-inline'] ?? NULL,
      'HARD RULE 4: .apex-container__inner must set margin-inline: auto.',
    );

    $outer = $this->declarationsFor($css, '.apex-container');
    self::assertArrayNotHasKey(
      'margin-inline',
      $outer,
      'HARD RULE 2: .apex-container is the full-bleed band and must not be '
      . 'centered. Centering belongs on .apex-container__inner.',
    );
  }

  /**
   * The apex-container query context stays on the capped inner.
   *
   * Descendants query the resolved site width through it. Moving it to the
   * outer is how the cap was dragged along with it last time.
   */
  public function testContainerQueryContextLivesOnTheInner(): void {
    $css = $this->loadCss(self::QUERIES_CSS);

    $inner = $this->declarationsFor($css, '.apex-container__inner');
    self::assertSame(
      'apex-container',
      $inner['container-name'] ?? NULL,
      'The apex-container query context must be declared on '
      . '.apex-container__inner, the width-capped box.',
    );

    $outer = $this->declarationsFor($css, '.apex-container');
    self::assertArrayNotHasKey(
      'container-name',
      $outer,
      'The outer .apex-container must not become a query context: whoever '
      . 'does that next will move the width cap out with it.',
    );
  }

  /**
   * Asserts the emitted CSS never caps the outer container.
   *
   * @param string $css
   *   The CSS handed to the inline injector.
   */
  private function assertNoCapOnOuter(string $css): void {
    self::assertDoesNotMatchRegularExpression(
      '/(^|[\s,}])\.apex-container(?![_a-zA-Z0-9-])[^{]*\{[^}]*max-width/',
      $css,
      'HARD RULE 2: the outer .apex-container must never receive a width cap.',
    );
  }

  /**
   * Asserts a property/value pair is declared for every given selector.
   *
   * The selectors may share one grouped rule or each have their own.
   *
   * @param string $css
   *   The stylesheet source.
   * @param list<string> $selectors
   *   The selectors that must all carry the declaration.
   * @param string $property
   *   The CSS property name.
   * @param string $value
   *   The expected value.
   * @param string $message
   *   The assertion failure message.
   */
  private function assertDeclaredTogether(
    string $css,
    array $selectors,
    string $property,
    string $value,
    string $message,
  ): void {
    foreach ($selectors as $selector) {
      $declarations = $this->declarationsFor($css, $selector);
      self::assertSame(
        $value,
        $declarations[$property] ?? NULL,
        $message . ' Missing on ' . $selector . '.',
      );
    }
  }

  /**
   * Collects every declaration that applies to a selector on its own.
   *
   * Only rules whose selector list contains the selector as a *whole* compound
   * selector are considered — `.apex-container` never matches
   * `.apex-container__inner`, `.apex-container .apex-region`, or
   * `.apex-page--duo .apex-container`. That is deliberate: the invariants are
   * about the properties the box carries in its own right.
   *
   * @param string $css
   *   The stylesheet source.
   * @param string $selector
   *   The compound selector to look for.
   *
   * @return array<string, string>
   *   Property => value, later declarations winning.
   */
  private function declarationsFor(string $css, string $selector): array {
    $declarations = [];
    // Matches innermost rules only: neither part can cross a brace, so an
    // at-rule preamble (@layer/@media) can never be captured as a selector.
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);

    foreach ($rules as $rule) {
      if (!$this->selectorListHas($rule[1], $selector)) {
        continue;
      }
      foreach (explode(';', $rule[2]) as $declaration) {
        if (!str_contains($declaration, ':')) {
          continue;
        }
        [$property, $value] = explode(':', $declaration, 2);
        $declarations[trim($property)] = trim($value);
      }
    }

    return $declarations;
  }

  /**
   * Determines whether a selector list contains a selector standalone.
   *
   * @param string $selectorList
   *   The raw selector list, comments and newlines included.
   * @param string $selector
   *   The compound selector to look for.
   *
   * @return bool
   *   TRUE when one comma-separated entry is exactly the selector.
   */
  private function selectorListHas(string $selectorList, string $selector): bool {
    // Strip comments; the regex hands us whatever preceded the brace.
    $clean = (string) preg_replace('#/\*.*?\*/#s', '', $selectorList);

    foreach (explode(',', $clean) as $entry) {
      if (trim($entry) === $selector) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Loads a theme stylesheet by its project-root-relative path.
   *
   * @param string $relativePath
   *   The path relative to the mix project root.
   *
   * @return string
   *   The stylesheet source.
   */
  private function loadCss(string $relativePath): string {
    // __DIR__ = .../modules/apex/modules/apex_width/tests/src/Unit/Hook
    // 8 levels up reaches the mix project root.
    $path = self::requireMonorepoRoot() . '/' . $relativePath;
    self::assertFileExists($path, 'Stylesheet not found: ' . $path);
    $contents = file_get_contents($path);
    self::assertIsString($contents);

    return $contents;
  }

  /**
   * Runs pageAttachments() for a given resolved site width.
   *
   * All three spacing settings stay in auto mode, so the only CSS emitted is
   * the site-width rule under test.
   *
   * @param float $value
   *   The resolved width value (0.0 = uncapped).
   * @param string $unit
   *   The resolved width unit.
   *
   * @return string
   *   The CSS handed to the inline injector.
   */
  private function injectedCss(float $value, string $unit): string {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $calculator = $this->createMock(WidthCalculatorInterface::class);
    $calculator->method('calculateWidth')->willReturn([
      'value' => $value,
      'unit' => $unit,
      'source' => 'site',
    ]);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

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

}
