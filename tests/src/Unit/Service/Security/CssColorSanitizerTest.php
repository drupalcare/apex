<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Security\CssColorSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shared CSS color value sanitizer.
 *
 * Verifies that valid color formats are accepted and dangerous
 * injection patterns are blocked. This is a boundary service
 * used by apex_color, apex_schemes, and apex_ai_gateway.
 *
 * @group apex_color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CssColorSanitizer::class)]
#[Group('apex_color')]
class CssColorSanitizerTest extends TestCase {

  /**
   * The sanitizer under test.
   */
  private CssColorSanitizer $sanitizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sanitizer = new CssColorSanitizer();
  }

  /**
   * Tests valid hex colors are accepted.
   */
  #[DataProvider('validHexProvider')]
  public function testValidHexColors(string $value): void {
    self::assertNotNull(
      $this->sanitizer->sanitize($value),
      "Hex color '$value' should be accepted.",
    );
  }

  /**
   * Provides valid hex color values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function validHexProvider(): array {
    return [
      '3-digit hex' => ['#fff'],
      '6-digit hex' => ['#ff0000'],
      '8-digit hex with alpha' => ['#ff000080'],
      '3-digit uppercase' => ['#FFF'],
      '6-digit mixed case' => ['#3498Db'],
    ];
  }

  /**
   * Tests invalid hex patterns are rejected.
   */
  #[DataProvider('invalidHexProvider')]
  public function testInvalidHexColors(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value),
      "Invalid hex '$value' should be rejected.",
    );
  }

  /**
   * Provides invalid hex color values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function invalidHexProvider(): array {
    return [
      'no hash' => ['ff0000'],
      '1 digit' => ['#f'],
      '2 digits' => ['#ff'],
      '4 digits' => ['#ffff'],
      '5 digits' => ['#fffff'],
      '7 digits' => ['#fffffff'],
      '9 digits' => ['#fffffffff'],
      'non-hex chars' => ['#gggggg'],
    ];
  }

  /**
   * Tests CSS keyword colors are accepted.
   */
  #[DataProvider('keywordProvider')]
  public function testKeywordColors(string $value): void {
    self::assertTrue(
      $this->sanitizer->isValid($value),
      "Keyword '$value' should be valid.",
    );
  }

  /**
   * Provides CSS keyword color values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function keywordProvider(): array {
    return [
      'transparent' => ['transparent'],
      'currentcolor' => ['currentcolor'],
      'currentColor mixed case' => ['currentColor'],
      'inherit' => ['inherit'],
      'TRANSPARENT upper' => ['TRANSPARENT'],
    ];
  }

  /**
   * Tests CSS system colors are accepted.
   */
  #[DataProvider('systemColorProvider')]
  public function testSystemColors(string $value): void {
    self::assertTrue(
      $this->sanitizer->isValid($value),
      "System color '$value' should be valid.",
    );
  }

  /**
   * Provides CSS system color values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function systemColorProvider(): array {
    return [
      'Canvas' => ['Canvas'],
      'CanvasText' => ['CanvasText'],
      'LinkText' => ['LinkText'],
      'Highlight' => ['Highlight'],
      'ButtonFace' => ['ButtonFace'],
    ];
  }

  /**
   * Tests CSS color functions are accepted.
   */
  #[DataProvider('colorFunctionProvider')]
  public function testColorFunctions(string $value): void {
    self::assertNotNull(
      $this->sanitizer->sanitize($value),
      "Color function '$value' should be accepted.",
    );
  }

  /**
   * Provides CSS color function values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function colorFunctionProvider(): array {
    return [
      'rgb' => ['rgb(255, 0, 0)'],
      'rgba' => ['rgba(255, 0, 0, 0.5)'],
      'hsl' => ['hsl(120, 100%, 50%)'],
      'hsla' => ['hsla(120, 100%, 50%, 0.5)'],
      'color-mix' => ['color-mix(in srgb, #ff0000 50%, transparent)'],
    ];
  }

  /**
   * Tests gradients are rejected when not allowed.
   */
  public function testGradientsRejectedByDefault(): void {
    $gradient = 'linear-gradient(to right, #ff0000, #0000ff)';
    self::assertNull(
      $this->sanitizer->sanitize($gradient),
      'Gradients should be rejected when allowGradients is FALSE.',
    );
  }

  /**
   * Tests gradients are accepted when allowed.
   */
  #[DataProvider('gradientProvider')]
  public function testGradientsAcceptedWhenAllowed(string $value): void {
    self::assertNotNull(
      $this->sanitizer->sanitize($value, allowGradients: TRUE),
      "Gradient '$value' should be accepted with allowGradients.",
    );
  }

  /**
   * Provides CSS gradient values.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function gradientProvider(): array {
    return [
      'linear' => ['linear-gradient(to right, #ff0000, #0000ff)'],
      'radial' => ['radial-gradient(circle, #ff0000, #0000ff)'],
      'conic' => ['conic-gradient(from 0deg, #ff0000, #0000ff)'],
      'repeating-linear' => ['repeating-linear-gradient(45deg, #ff0000, #0000ff 10%)'],
      'repeating-radial' => ['repeating-radial-gradient(circle, #ff0000, #0000ff)'],
    ];
  }

  /**
   * Tests semicolon injection is blocked.
   */
  public function testBlocksSemicolonInjection(): void {
    self::assertNull(
      $this->sanitizer->sanitize('#ff0000; background: url(evil)'),
      'Semicolons should be blocked.',
    );
  }

  /**
   * Tests brace injection is blocked.
   */
  public function testBlocksBraceInjection(): void {
    self::assertNull(
      $this->sanitizer->sanitize('#ff0000} .evil { color: red'),
      'Braces should be blocked.',
    );
  }

  /**
   * Tests a markup breakout inside a color value is blocked.
   *
   * Reachable through ApexAnimationHooks::buildAnimatedBorderCss(), which
   * concatenates the sanitized color into a declaration block that
   * ApexInlineCssInjector emits inside an inline <style> as Markup (core does
   * not filter it), so `</style>` would close the element.
   */
  #[DataProvider('markupBreakoutProvider')]
  public function testBlocksMarkupBreakout(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value),
      "Markup breakout '$value' should be blocked.",
    );
  }

  /**
   * Provides markup-breakout attempts.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function markupBreakoutProvider(): array {
    return [
      'open rgb then style close' => [
        'rgb(</style><script>alert(1)</script>',
      ],
      'closed rgb then style close' => [
        'rgb(0,0,0)</style><script>alert(1)</script>',
      ],
      'color-mix then img onerror' => [
        'color-mix(</style><img src=x onerror=alert(1)>',
      ],
      'hsl then comment open' => ['hsl(<!--'],
      'double quote' => ['rgb("quote'],
      'single quote' => ["rgb('quote"],
    ];
  }

  /**
   * Tests an unclosed or unbalanced color function is rejected.
   *
   * An unclosed call is also a risk in a generated .css file: the parser
   * keeps consuming until the parenthesis balances, swallowing later rules.
   */
  #[DataProvider('unclosedFunctionProvider')]
  public function testRejectsUnclosedColorFunction(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value),
      "Unclosed function '$value' should be rejected.",
    );
  }

  /**
   * Provides unclosed or unbalanced color functions.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function unclosedFunctionProvider(): array {
    return [
      'bare open paren' => ['rgb('],
      'missing close' => ['rgb(0, 0, 0'],
      'trailing content' => ['rgb(0, 0, 0) red'],
      'extra close' => ['rgb(0, 0, 0))'],
    ];
  }

  /**
   * Tests a legal nested color function is still accepted.
   *
   * Negative control for the two tests above: a guard that rejected
   * everything would satisfy them. `color-mix()` nests, so this also pins
   * that the check counts depth.
   */
  public function testAcceptsNestedColorFunction(): void {
    $value = 'color-mix(in srgb, var(--r-text) 50%, var(--r-background))';

    self::assertSame(
      $value,
      $this->sanitizer->sanitize($value),
      'A balanced nested color function should be accepted.',
    );
  }

  /**
   * Tests url() injection is blocked.
   */
  #[DataProvider('urlInjectionProvider')]
  public function testBlocksUrlInjection(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value),
      "URL injection '$value' should be blocked.",
    );
  }

  /**
   * Provides url() injection attempts.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function urlInjectionProvider(): array {
    return [
      'url()' => ['url(https://evil.com/payload)'],
      'url() with space' => ['url (https://evil.com)'],
      'URL() uppercase' => ['URL(https://evil.com)'],
    ];
  }

  /**
   * Tests a CSS escape is rejected inside an allowed shape.
   *
   * CSS decodes escapes before it tokenizes, so `\75 rl(` is `url(` to the
   * browser while the raw text matches no blocked pattern. Gradients are
   * allowed here so the gradient case reaches the backslash check.
   */
  #[DataProvider('cssEscapeProvider')]
  public function testRejectsCssEscape(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value, TRUE),
      "CSS escape '$value' should be rejected.",
    );
  }

  /**
   * Provides CSS-escaped payloads inside allowed color shapes.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function cssEscapeProvider(): array {
    return [
      'hex escape with space in rgb' => ['rgb(\75 rl(//evil.example/x))'],
      'hex escape mid word in rgb' => ['rgb(u\72l(//evil.example/x))'],
      'hex escape in gradient' => ['linear-gradient(\75rl(//e.x/a), red)'],
      'hex escape of expression in hsl' => ['hsl(e\78pression(1))'],
      'character escape in rgb' => ['rgb(u\rl(//evil.example/x))'],
    ];
  }

  /**
   * Tests expression() injection is blocked.
   */
  public function testBlocksExpressionInjection(): void {
    self::assertNull(
      $this->sanitizer->sanitize('expression(alert(1))'),
      'expression() should be blocked.',
    );
  }

  /**
   * Tests javascript: injection is blocked.
   */
  public function testBlocksJavascriptProtocol(): void {
    self::assertNull(
      $this->sanitizer->sanitize('javascript:alert(1)'),
      'javascript: should be blocked.',
    );
  }

  /**
   * Tests data: injection is blocked.
   */
  public function testBlocksDataProtocol(): void {
    self::assertNull(
      $this->sanitizer->sanitize('data:text/html,<script>'),
      'data: should be blocked.',
    );
  }

  /**
   * Tests control characters are stripped.
   */
  public function testStripsControlCharacters(): void {
    // Null byte injected into a valid hex color.
    $result = $this->sanitizer->sanitize("#ff\x0000ff");
    self::assertNotNull($result, 'Should sanitize to valid hex after stripping control chars.');
    self::assertStringNotContainsString("\x00", $result);
  }

  /**
   * Stripped control characters and surrounding space leave the clean value.
   *
   * @param string $value
   *   The submitted value.
   * @param string $expected
   *   The value the sanitizer must return.
   */
  #[DataProvider('normalizedValueProvider')]
  public function testReturnsTheNormalizedValue(string $value, string $expected): void {
    self::assertSame($expected, $this->sanitizer->sanitize($value));
  }

  /**
   * Provides values the sanitizer cleans rather than rejects.
   *
   * @return array<string, array{string, string}>
   *   The submitted value, and the clean value.
   */
  public static function normalizedValueProvider(): array {
    return [
      // The whole 0x00-0x1F range is stripped, not only 0x00-0x08.
      'tab inside hex' => ["#ff\t0000", '#ff0000'],
      'vertical tab inside rgb' => ["rgb(0,\x0b0,0)", 'rgb(0,0,0)'],
      'padded hex' => [' #fff ', '#fff'],
      'padded rgb' => [' rgb(0,0,0) ', 'rgb(0,0,0)'],
    ];
  }

  /**
   * Tests CSS comments are stripped.
   */
  public function testStripsCssComments(): void {
    $result = $this->sanitizer->sanitize('#ff0000/* comment */');
    // After stripping the comment, #ff0000 should be valid.
    self::assertNotNull($result);
  }

  /**
   * Tests overlong values are rejected.
   */
  public function testRejectsOverlongValues(): void {
    $long = '#' . str_repeat('a', 600);
    self::assertNull(
      $this->sanitizer->sanitize($long),
      'Values over 500 characters should be rejected.',
    );
  }

  /**
   * Tests empty and whitespace values.
   */
  public function testRejectsEmptyValues(): void {
    self::assertNull($this->sanitizer->sanitize(''));
    self::assertNull($this->sanitizer->sanitize('   '));
  }

  /**
   * Tests isValid returns boolean correctly.
   */
  public function testIsValidReturnsBoolean(): void {
    self::assertTrue($this->sanitizer->isValid('#ff0000'));
    self::assertFalse($this->sanitizer->isValid('not-a-color'));
    self::assertFalse($this->sanitizer->isValid(''));
  }

  /**
   * Tests behavior binding injection is blocked.
   */
  public function testBlocksBehaviorBinding(): void {
    self::assertNull(
      $this->sanitizer->sanitize('behavior:url(evil.htc)'),
      'behavior: should be blocked.',
    );
    self::assertNull(
      $this->sanitizer->sanitize('-moz-binding:url(evil.xml#xss)'),
      '-moz-binding should be blocked.',
    );
  }

  /**
   * Tests each blocked pattern is rejected inside an allowed-list shape.
   *
   * Every value here is a balanced call to an allowed color function, so the
   * format check alone would accept it; only the one pattern or character
   * named in the case stands between it and the output. Dropping any single
   * entry of the blocklist, or of the semicolon/brace check, fails one case.
   */
  #[DataProvider('blockedInsideShapeProvider')]
  public function testBlocksPatternInsideAllowedFunction(string $value): void {
    self::assertNull(
      $this->sanitizer->sanitize($value),
      "Blocked content inside '$value' should be rejected.",
    );
  }

  /**
   * Provides balanced color calls that each carry one blocked pattern.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function blockedInsideShapeProvider(): array {
    return [
      'url in rgb' => ['rgb(url(//evil.example/x))'],
      'url with space in rgb' => ['rgb(url (//evil.example/x))'],
      'URL upper in rgb' => ['rgb(URL(//evil.example/x))'],
      'expression in hsl' => ['hsl(expression(1))'],
      'expression with space in hsl' => ['hsl(expression (1))'],
      'EXPRESSION upper in hsl' => ['hsl(EXPRESSION(1))'],
      'javascript in rgba' => ['rgba(javascript:1)'],
      'javascript with space in rgba' => ['rgba(javascript :1)'],
      'JAVASCRIPT upper in rgba' => ['rgba(JAVASCRIPT:1)'],
      'data in hsla' => ['hsla(data:1)'],
      'data with space in hsla' => ['hsla(data :1)'],
      'DATA upper in hsla' => ['hsla(DATA:1)'],
      'behavior in color-mix' => ['color-mix(behavior:1)'],
      'behavior with space in color-mix' => ['color-mix(behavior :1)'],
      'BEHAVIOR upper in color-mix' => ['color-mix(BEHAVIOR:1)'],
      'binding in rgb' => ['rgb(binding:1)'],
      'binding with space in rgb' => ['rgb(binding :1)'],
      'BINDING upper in rgb' => ['rgb(BINDING:1)'],
      'moz-binding without colon in rgb' => ['rgb(-moz-binding)'],
      'MOZ-BINDING upper in rgb' => ['rgb(-MOZ-BINDING)'],
      'less-than in rgb' => ['rgb(0 < 1)'],
      'greater-than in rgb' => ['rgb(0 > 1)'],
      'double quote in rgb' => ['rgb("0")'],
      'single quote in rgb' => ["rgb('0')"],
      'semicolon in rgb' => ['rgb(0; 0; 0)'],
      'open brace in rgb' => ['rgb(0 { 0)'],
      'close brace in rgb' => ['rgb(0 } 0)'],
    ];
  }

  /**
   * Tests a value of exactly the maximum length is accepted.
   *
   * Pins the boundary of the 500-byte cap: `>` must not become `>=`.
   */
  public function testAcceptsValueAtMaximumLength(): void {
    $value = 'rgb(' . str_repeat(' ', 495) . ')';
    self::assertSame(500, strlen($value));

    self::assertSame($value, $this->sanitizer->sanitize($value));
  }

  /**
   * Tests a value one byte over the maximum length is rejected.
   */
  public function testRejectsValueOneByteOverMaximumLength(): void {
    $value = 'rgb(' . str_repeat(' ', 496) . ')';
    self::assertSame(501, strlen($value));

    self::assertNull($this->sanitizer->sanitize($value));
  }

  /**
   * Tests the cap counts bytes, not characters.
   *
   * 253 characters but 501 bytes. The value is otherwise a balanced rgb()
   * call, so the byte cap is the only check that rejects it: a character
   * count would let it through.
   */
  public function testMaximumLengthCountsBytes(): void {
    $value = 'rgb(' . str_repeat("\u{00E9}", 248) . ')';
    self::assertSame(501, strlen($value));
    self::assertSame(253, mb_strlen($value));

    self::assertNull($this->sanitizer->sanitize($value));
  }

  /**
   * Tests the length is measured after comments are stripped.
   */
  public function testMaximumLengthIsMeasuredAfterCommentStripping(): void {
    $value = '#ff0000/*' . str_repeat('x', 600) . '*/';

    self::assertSame('#ff0000', $this->sanitizer->sanitize($value));
  }

  /**
   * Tests the 8-digit hex form accepts only hex digits, in either case.
   */
  #[DataProvider('eightDigitHexProvider')]
  public function testEightDigitHexCharset(string $value, bool $accepted): void {
    self::assertSame(
      $accepted,
      $this->sanitizer->isValid($value),
      "8-digit hex '$value' acceptance is wrong.",
    );
  }

  /**
   * Provides 8-digit hex values and whether each is accepted.
   *
   * @return array<string, array{string, bool}>
   *   Test cases.
   */
  public static function eightDigitHexProvider(): array {
    return [
      'all lowercase digits' => ['#abcdef12', TRUE],
      'all uppercase digits' => ['#ABCDEF12', TRUE],
      'only numeric digits' => ['#01234567', TRUE],
      'lowercase g' => ['#abcdef1g', FALSE],
      'uppercase G' => ['#ABCDEF1G', FALSE],
      'trailing garbage after 8 digits' => ['#abcdef12zz', FALSE],
      'space inside' => ['#abcd ef12', FALSE],
    ];
  }

  /**
   * Tests the closed-call and depth checks on color functions.
   */
  #[DataProvider('closedCallProvider')]
  public function testClosedCallCheck(string $value, bool $allowGradients, bool $accepted): void {
    self::assertSame(
      $accepted,
      $this->sanitizer->isValid($value, $allowGradients),
      "Closed-call result for '$value' is wrong.",
    );
  }

  /**
   * Provides function-form values and whether each is accepted.
   *
   * @return array<string, array{string, bool, bool}>
   *   Value, whether gradients are allowed, and whether it is accepted.
   */
  public static function closedCallProvider(): array {
    return [
      // Depth returns to zero early, then a second group closes the value.
      'second group after close' => ['rgb(0)(0)', FALSE, FALSE],
      // Ends in ')' but one call is left open.
      'ends closed but depth stays open' => ['rgb((0)', FALSE, FALSE],
      'two levels of nesting' => [
        'color-mix(in srgb, rgb(0 0 calc(1 + 1)) 50%, var(--x))',
        FALSE,
        TRUE,
      ],
      'empty call' => ['rgb()', FALSE, TRUE],
      'unclosed gradient' => ['linear-gradient(#000, #fff', TRUE, FALSE],
      'gradient with trailing group' => [
        'linear-gradient(#000, #fff)(1)',
        TRUE,
        FALSE,
      ],
      'gradient left open at depth' => ['radial-gradient((#000)', TRUE, FALSE],
      'uppercase function name' => ['RGB(0, 0, 0)', FALSE, TRUE],
      'uppercase gradient name' => ['LINEAR-GRADIENT(#000, #fff)', TRUE, TRUE],
    ];
  }

  /**
   * Tests arbitrary strings are rejected.
   */
  public function testRejectsArbitraryStrings(): void {
    self::assertNull($this->sanitizer->sanitize('hello world'));
    self::assertNull($this->sanitizer->sanitize('red'));
    self::assertNull($this->sanitizer->sanitize('123'));
    self::assertNull($this->sanitizer->sanitize('rgb'));
  }

}
