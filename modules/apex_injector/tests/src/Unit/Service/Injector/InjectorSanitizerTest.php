<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Service\Injector;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_injector\Service\Injector\InjectorSanitizer;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins the CSS sanitizer's one hard guarantee: no breakout token survives.
 *
 * The injected CSS is emitted inside a `<style>` element as trusted
 * markup, so a `</style>` that reaches the page ends the element early
 * and everything after it is parsed as HTML. These cases exist so a future
 * edit to the pattern list cannot re-open that.
 *
 * @group apex_injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(InjectorSanitizer::class)]
#[Group('apex_injector')]
final class InjectorSanitizerTest extends UnitTestCase {

  /**
   * The sanitizer under test.
   */
  private InjectorSanitizer $sanitizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sanitizer = new InjectorSanitizer();
  }

  /**
   * Nested payloads that a single removal pass reassembles into a tag.
   *
   * Each case is written so that deleting the matched substring JOINS
   * its neighbors into a fresh instance of the same pattern. A single
   * pass emits the live tag; the fixed-point loop does not.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by nesting depth.
   */
  public static function breakoutPayloads(): array {
    return [
      'plain close tag' => ['a{}</style><script>x=1</script>'],
      'depth 1 close' => ['a{}</sty</stylele>'],
      'depth 1 script' => ['b{}<scr<styleipt>'],
      'depth 2 close' => ['a{}</sty</sty</stylelele>'],
      'depth 3 close' => ['a{}</sty</sty</sty</stylelelele>'],
      'depth 2 combined' => [
        'c{}</sty</sty</stylelele><img src=x onerror="x=1">',
      ],
      'null byte close' => ["a{}<\0/style>"],
    ];
  }

  /**
   * Tests that no payload can reassemble a style or script tag.
   *
   * @param string $payload
   *   The hostile CSS to sanitize.
   */
  #[DataProvider('breakoutPayloads')]
  public function testNoBreakoutTokenSurvives(string $payload): void {
    $result = $this->sanitizer->sanitizeCss($payload);

    foreach (['</style', '<style', '</script', '<script'] as $token) {
      $this->assertStringNotContainsStringIgnoringCase(
        $token,
        $result,
        sprintf('"%s" survived sanitization of: %s', $token, $payload),
      );
    }
  }

  /**
   * Tests that the result is a fixed point — sanitizing it again is a no-op.
   *
   * This makes the render-time second pass redundant rather than
   * load-bearing.
   *
   * @param string $payload
   *   The hostile CSS to sanitize.
   */
  #[DataProvider('breakoutPayloads')]
  public function testSanitizingIsIdempotent(string $payload): void {
    $once = $this->sanitizer->sanitizeCss($payload);
    $this->assertSame($once, $this->sanitizer->sanitizeCss($once));
  }

  /**
   * Payloads spliced with a CSS comment rather than with a nested tag.
   *
   * Unlike `breakoutPayloads()`, which attacks the pattern pass (closed by the
   * fixed-point loop), these attack the compression pass: a CSS comment is not
   * a dangerous pattern, so `sanitizeCss()` leaves the spliced form alone and
   * `compressCss()` then strips the comment, assembling a live `</style>`
   * after the fixed point.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by the token each one reassembles.
   */
  public static function commentSplicedPayloads(): array {
    return [
      'close style' => ['body{}</sty/*z*/le><img src=x onerror="x=1">'],
      'open script' => ['body{}<scr/*z*/ipt>x=1</script>'],
      'two comments' => ['body{}</st/*a*/y/*b*/le><img src=x>'],
      'javascript url' => ['a{background:url(java/*z*/script:x)}'],
      // cspell:disable-next-line -- a split XSS vector, not prose.
      'ie expression' => ['a{width:expres/*z*/sion(x)}'],
      // cspell:disable-next-line -- a split XSS vector, not prose.
      'ie behavior' => ['a{behav/*z*/ior:url(x.htc)}'],
      'moz binding' => ['a{-moz-bind/*z*/ing:url(x.xml)}'],
    ];
  }

  /**
   * Tests that the SHIPPED entry point holds the guarantee, not just a half.
   *
   * The assertions above call `sanitizeCss()`, but both production call sites
   * (`ThemeSettingsSubscriber` on submit, `InjectorAttacher` on render) call
   * `processCss()`, so the shipped entry point needs its own pin.
   *
   * @param string $payload
   *   The hostile CSS to process.
   */
  #[DataProvider('commentSplicedPayloads')]
  #[DataProvider('breakoutPayloads')]
  public function testProcessedCssCarriesNoDangerousToken(string $payload): void {
    $result = $this->sanitizer->processCss($payload);

    $tokens = [
      '</style', '<style', '</script', '<script',
      'javascript:', 'expression(', 'behavior:', '-moz-binding:',
    ];
    foreach ($tokens as $token) {
      $this->assertStringNotContainsStringIgnoringCase(
        $token,
        $result,
        sprintf('"%s" survived processCss() of: %s', $token, $payload),
      );
    }
  }

  /**
   * Tests that processCss still compresses, so the pin cannot pass by inertia.
   *
   * The control for the test above: `processCss()` returning its input
   * untouched would satisfy every "does not contain" assertion. Compression is
   * the observable proof that both halves executed.
   */
  public function testProcessCssStillCompresses(): void {
    $this->assertSame(
      'a{color:red}b{margin:0}',
      $this->sanitizer->processCss('a{color:red}  /* note */  b{margin:0}'),
      'processCss() no longer compresses, so the no-dangerous-token '
      . 'assertions above may be passing on unprocessed input.',
    );
  }

  /**
   * CSS whose whitespace is syntax survives compression intact.
   *
   * @return array<string, array{string}>
   *   CSS that must come back byte-for-byte.
   */
  public static function significantWhitespace(): array {
    return [
      'calc operator' => ['a{width:calc(1px + 2px)}'],
      'media and' => ['@media screen and (min-width:48em){a{color:red}}'],
      'descendant after a pseudo-class' => [':is(a,b) span{color:red}'],
      'descendant pseudo-class' => ['nav :hover{color:red}'],
      'child combinator' => ['ul > li{color:red}'],
    ];
  }

  /**
   * Compression never removes a space the CSS grammar needs.
   *
   * Stripping spaces around `:`, `>`, `+`, `~` and parentheses would break
   * calc(), media queries and descendant selectors.
   */
  #[DataProvider('significantWhitespace')]
  public function testCompressionKeepsSignificantWhitespace(string $css): void {
    $this->assertSame($css, $this->sanitizer->processCss($css));
  }

  /**
   * Tests that null bytes are stripped from the output.
   *
   * A null byte is not whitespace, so `\s*` never matches it. The strip is
   * the only thing that removes one, and nothing else would notice it gone.
   */
  public function testNullBytesAreStripped(): void {
    $out = $this->sanitizer->sanitizeCss("a{color:re\0d}\0");

    $this->assertStringNotContainsString("\0", $out);
    $this->assertStringContainsString('a{color:red}', $out);
  }

  /**
   * Tests that ordinary CSS is left alone.
   *
   * A sanitizer that mangles valid input is its own kind of defect.
   */
  public function testValidCssIsUnchanged(): void {
    $css = ".apex-thing {\n  color: var(--r-color, Canvas);\n}\n";

    $this->assertSame($css, $this->sanitizer->sanitizeCss($css));
  }

  /**
   * Tests that a data: image URL still survives, but a data: script does not.
   *
   * The allowance is deliberate — the pattern excludes `data:image/`.
   */
  public function testDataImageUrlsAreAllowedAndOthersAreNot(): void {
    $allowed = '.a{background:url(data:image/svg+xml;base64,AAAA)}';
    $this->assertSame($allowed, $this->sanitizer->sanitizeCss($allowed));

    $blocked = $this->sanitizer->sanitizeCss(
      '.a{background:url(data:text/html;base64,AAAA)}',
    );
    $this->assertStringNotContainsString('url(data:text/html', $blocked);
  }

  /**
   * External @import statements, in each spelling the pattern must catch.
   *
   * @return array<string, array{string}>
   *   CSS whose @import must go, followed by the rule that must survive.
   */
  public static function externalImports(): array {
    return [
      'url https' => ['@import url(https://evil.example/x.css);a{color:red}'],
      'url http quoted' => ['@import url("http://evil.example/x.css");a{color:red}'],
      'url protocol-relative' => ['@import url(//evil.example/x.css);a{color:red}'],
      'quoted https' => ['@import "https://evil.example/x.css";a{color:red}'],
      'quoted protocol-relative with media' => [
        "@import '//evil.example/x.css' screen;a{color:red}",
      ],
      'spaced url' => ['@import url( "https://evil.example/x.css" );a{color:red}'],
    ];
  }

  /**
   * The whole external @import goes, and the author's next rule survives.
   *
   * The old pattern removed only `@import url(http` and left the rest of the
   * statement behind, an invalid prelude that makes the browser drop the
   * author's NEXT rule. So the assertion is on the exact output, not just on
   * the absence of `@import`.
   *
   * @param string $css
   *   An external @import followed by `a{color:red}`.
   */
  #[DataProvider('externalImports')]
  public function testExternalImportIsRemovedWholeAndTheNextRuleSurvives(string $css): void {
    $result = $this->sanitizer->processCss($css);

    $this->assertStringNotContainsStringIgnoringCase('@import', $result);
    $this->assertSame('a{color:red}', $result);
  }

  /**
   * Ordinary CSS that names a URL is left alone.
   *
   * A background image on another host is ordinary CSS, and a relative
   * `@import` resolves against the site itself, so neither is touched.
   *
   * @return array<string, array{string}>
   *   CSS that must come back byte-for-byte.
   */
  public static function keptUrls(): array {
    return [
      'property url https' => ['a{background:url(https://cdn.example/p.png)}'],
      'relative import' => ['@import "local.css";a{color:red}'],
    ];
  }

  /**
   * Tests that ordinary URL use survives processCss() unchanged.
   *
   * @param string $css
   *   The CSS to process.
   */
  #[DataProvider('keptUrls')]
  public function testOrdinaryUrlsAreKept(string $css): void {
    $this->assertSame($css, $this->sanitizer->processCss($css));
  }

  /**
   * External @import spellings the pattern KNOWINGLY lets through.
   *
   * Accepted under the trust model: only `restrict access` users reach this
   * input and they can already inject JavaScript, so the pattern is hygiene,
   * not a boundary, and chasing every CSS escape would be a parser, not a
   * pattern. Pinned so that a future change to them is a visible decision.
   *
   * @return array<string, array{string}>
   *   CSS that passes processCss() unchanged today.
   */
  public static function knownPasses(): array {
    return [
      'no whitespace after import' => ['@import"https://e/x";a{color:red}'],
      'escaped at-keyword' => ['@\69mport "https://e/x";a{color:red}'],
      'escaped scheme' => ['@import url(\68ttps://e/x);a{color:red}'],
    ];
  }

  /**
   * Tests that the known, accepted passes are still passes.
   *
   * @param string $css
   *   The CSS to process.
   */
  #[DataProvider('knownPasses')]
  public function testKnownAcceptedPassesAreUnchanged(string $css): void {
    $this->assertSame($css, $this->sanitizer->processCss($css));
  }

}
