<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use Drupal\apex\Service\Security\SvgSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

/**
 * Adversarial tests for the allowlist SVG sanitizer.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SvgSanitizer::class)]
#[Group('apex')]
final class SvgSanitizerTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The sanitizer under test.
   */
  private SvgSanitizerInterface $sanitizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->sanitizer = new SvgSanitizer(new NullLogger());
  }

  /**
   * Hostile SVG payloads must be rejected entirely (empty string).
   *
   * @param string $svg
   *   The malicious markup.
   */
  #[DataProvider('provideDangerous')]
  public function testDangerousInputRejected(string $svg): void {
    $this->assertSame('', $this->sanitizer->sanitize($svg));
    $this->assertFalse($this->sanitizer->isValidSvg($svg));
  }

  /**
   * Data provider of hostile SVG payloads.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function provideDangerous(): array {
    return [
      'script tag' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)'
          . '</script></svg>',
      ],
      'event handler' => [
        '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>',
      ],
      'onclick attribute' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><rect onclick="x()"/></svg>',
      ],
      'javascript href' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:x()">'
          . 'y</a></svg>',
      ],
      'external xlink:href' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><use xlink:href='
          . '"http://evil.example/x"/></svg>',
      ],
      'external href' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><image href='
          . '"http://evil.example/x.png"/></svg>',
      ],
      'data uri' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><image href='
          . '"data:image/svg+xml;base64,PHN2Zz4="/></svg>',
      ],
      'foreignObject' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject>'
          . '<body>x</body></foreignObject></svg>',
      ],
      'set element' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><set attributeName='
          . '"onload"/></svg>',
      ],
      'css expression' => [
        '<svg xmlns="http://www.w3.org/2000/svg" fill="expression(alert(1))">'
          . '</svg>',
      ],
      'vbscript' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><a href="vbscript:x">y</a>'
          . '</svg>',
      ],
    ];
  }

  /**
   * A safe icon SVG round-trips with its allowed elements intact.
   */
  public function testSafeSvgPreserved(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
      . '<path d="M4 4h16v16H4z" fill="currentColor"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertNotSame('', $result);
    $this->assertStringContainsString('<path', $result);
    $this->assertStringContainsString('M4 4h16v16H4z', $result);
    $this->assertStringContainsString('fill', $result);
    $this->assertTrue($this->sanitizer->isValidSvg($svg));
  }

  /**
   * Disallowed elements are stripped while the SVG itself survives.
   */
  public function testDisallowedElementStripped(): void {
    // <image> without an href is not quick-rejected but is not allowlisted.
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><image x="0" y="0"/>'
      . '<path d="M0 0"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<path', $result);
    $this->assertStringNotContainsString('<image', $result);
  }

  /**
   * Disallowed attributes are stripped while the element survives.
   */
  public function testDisallowedAttributeStripped(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0" '
      . 'data-track="pixel"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<path', $result);
    $this->assertStringNotContainsString('data-track', $result);
  }

  /**
   * A style attribute with a dangerous url() value is stripped, SVG kept.
   */
  public function testDangerousStyleValueStripped(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" '
      . 'style="background:url(http://evil.example/x)"></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertNotSame('', $result);
    $this->assertStringNotContainsString('url(', $result);
    $this->assertStringNotContainsString('style', $result);
  }

  /**
   * A safe style value is preserved.
   */
  public function testSafeStyleValuePreserved(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" style="opacity:0.5">'
      . '<path d="M0 0"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('style', $result);
    $this->assertStringContainsString('opacity:0.5', $result);
  }

  /**
   * Layout properties are stripped from style while paint survives.
   *
   * The clickjacking payload: no script, no dangerous scheme, nothing the
   * element or attribute allowlists object to — just CSS that lifts the icon
   * out of its box and over the whole viewport.
   */
  public function testClickjackingOverlayStyleStripped(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" style="position:fixed;'
      . 'inset:0;width:100vw;height:100vh;z-index:2147483647;opacity:0.01;'
      . 'pointer-events:auto;fill:red"><rect width="100" height="100"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertNotSame('', $result);
    $this->assertStringNotContainsString('position', $result);
    $this->assertStringNotContainsString('inset', $result);
    $this->assertStringNotContainsString('100vw', $result);
    $this->assertStringNotContainsString('100vh', $result);
    $this->assertStringNotContainsString('z-index', $result);
    $this->assertStringNotContainsString('pointer-events', $result);
    // The paint declarations in the same attribute are kept.
    $this->assertStringContainsString('opacity:0.01', $result);
    $this->assertStringContainsString('fill:red', $result);
  }

  /**
   * Layout properties are stripped from a child element too, not just root.
   */
  public function testLayoutStyleStrippedFromChildElement(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect d="M0 0" '
      . 'style="position:absolute;top:-9999px;stroke:none"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringNotContainsString('position', $result);
    $this->assertStringNotContainsString('-9999px', $result);
    $this->assertStringContainsString('stroke:none', $result);
  }

  /**
   * The shipped social icon style survives byte-for-byte in meaning.
   *
   * `apex_social/config/platforms.yml` colors all 17 platform icons this way
   * and they pass through this sanitizer on every render, so this test is what
   * stands between a tightened allowlist and 17 un-colored icons.
   */
  public function testShippedSocialIconStylePreserved(): void {
    $svg = '<svg class="apex-social-icon__svg" '
      . 'xmlns="http://www.w3.org/2000/svg" viewBox="0 0 30 30"><g>'
      . '<path style="stroke:none;fill-rule:evenodd;'
      . 'fill: var(--apex-social-facebook);fill-opacity:1;" d="M 30 15"/>'
      . '</g></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('stroke:none', $result);
    $this->assertStringContainsString('fill-rule:evenodd', $result);
    $this->assertStringContainsString('fill:var(--apex-social-facebook)', $result);
    $this->assertStringContainsString('fill-opacity:1', $result);
  }

  /**
   * A comment cannot smuggle a layout property past the split.
   */
  public function testStyleCommentCannotSmuggleProperty(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" '
      . 'style="fill:red/*;position:fixed;*/;stroke:blue"></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringNotContainsString('position', $result);
    $this->assertStringContainsString('stroke:blue', $result);
  }

  /**
   * A style attribute of nothing but layout is removed, not left empty.
   */
  public function testStyleAttributeRemovedWhenNothingSurvives(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" '
      . 'style="position:fixed;inset:0"><path d="M0 0"/></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringNotContainsString('style', $result);
    $this->assertStringContainsString('<path', $result);
  }

  /**
   * Every allowed style property is also an allowed presentation attribute.
   *
   * The invariant the docblock states, pinned: the CSS allowlist is the same
   * set of facts as the attribute allowlist, so a property can never be
   * reachable through `style` that this class would strip as an attribute.
   */
  public function testStylePropertiesAreASubsetOfAllowedAttributes(): void {
    $reflection = new \ReflectionClass(SvgSanitizer::class);
    $properties = $reflection->getConstant('ALLOWED_STYLE_PROPERTIES');
    $attributes = $reflection->getConstant('ALLOWED_ATTRIBUTES');

    $this->assertIsArray($properties);
    $this->assertIsArray($attributes);
    $this->assertNotEmpty($properties);

    foreach ($properties as $property) {
      $this->assertContains(
        $property,
        $attributes,
        sprintf(
          'Style property "%s" is not in ALLOWED_ATTRIBUTES, so it is '
          . 'reachable through style but stripped as an attribute.',
          $property
        )
      );
    }
  }

  /**
   * Input over the byte cap is rejected, and input at the cap is not.
   *
   * The cap's risk is being set too low (rejection is silent), so the
   * boundary is asserted from both sides.
   *
   * The over-limit case is the at-limit string plus one space, which also pins
   * that the length is measured before trim(); otherwise megabytes of
   * whitespace would be copied before being rejected.
   */
  public function testOversizedInputIsRejectedAtTheBoundary(): void {
    $limit = (new \ReflectionClass(SvgSanitizer::class))
      ->getConstant('MAX_INPUT_LENGTH');
    $this->assertIsInt($limit);

    // One valid element padded out with filler bytes, sized to land exactly on
    // the limit.
    $shell = '<svg xmlns="http://www.w3.org/2000/svg"><desc>%s</desc></svg>';
    $atLimit = sprintf($shell, str_repeat('x', $limit - strlen($shell) + 2));

    $this->assertSame($limit, strlen($atLimit));
    $this->assertNotSame('', $this->sanitizer->sanitize($atLimit));
    $this->assertTrue($this->sanitizer->isValidSvg($atLimit));

    $overLimit = $atLimit . ' ';
    $this->assertSame('', $this->sanitizer->sanitize($overLimit));
    $this->assertFalse($this->sanitizer->isValidSvg($overLimit));
  }

  /**
   * The cap leaves ample room above the largest SVG the suite ships.
   *
   * Guards the number against being tightened toward the payloads it has to
   * keep accepting: the largest SVG this class sanitizes is 2,895 bytes
   * (apex_social's 17 platform icons) and the most detailed icon in the tree
   * is 14,059 bytes (apex_display's key.svg), both recorded in the
   * ::MAX_INPUT_LENGTH docblock. A cap below a legitimate paste deletes an
   * editor's icon with no visible cause.
   */
  public function testCapClearsTheLargestSvgTheSuiteShips(): void {
    $limit = (new \ReflectionClass(SvgSanitizer::class))
      ->getConstant('MAX_INPUT_LENGTH');

    $this->assertGreaterThanOrEqual(
      14059 * 10,
      $limit,
      'MAX_INPUT_LENGTH must stay an order of magnitude above the largest '
      . 'icon the suite ships, because rejection is silent.'
    );
  }

  /**
   * Nesting deep enough to exhaust the stack never reaches the recursion.
   *
   * Pins the invariant SvgSanitizer::parseAndSanitize() documents: libxml caps
   * document depth at 256 without XML_PARSE_HUGE, so ::sanitizeElement()
   * needs no depth counter of its own. This test fails the moment someone adds
   * LIBXML_PARSEHUGE to the loadXML() flags — the one change that would make
   * unbounded recursion reachable.
   */
  public function testDeeplyNestedSvgIsRejectedByTheParser(): void {
    $deep = '<svg xmlns="http://www.w3.org/2000/svg">'
      . str_repeat('<g>', 2000) . str_repeat('</g>', 2000) . '</svg>';

    $this->assertSame('', $this->sanitizer->sanitize($deep));
  }

  /**
   * Nesting within the parser's ceiling is sanitized normally.
   *
   * The other side of the boundary above: the depth limit is libxml's, not a
   * rule of ours, so ordinary nesting must be unaffected by it.
   */
  public function testShallowNestingIsPreserved(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg">'
      . str_repeat('<g>', 32) . '<path d="M0 0"/>' . str_repeat('</g>', 32)
      . '</svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<path', $result);
    $this->assertSame(32, substr_count($result, '<g>'));
  }

  /**
   * Comment, PI and CDATA nodes never reach the output.
   *
   * The output is printed with `|raw` inside HTML, where `<!--->` closes a
   * comment at once and `<?` opens a bogus comment that ends at the first
   * `>`. A node like that can carry `</svg><iframe srcdoc=...>` out of the
   * SVG, so ::sanitize() drops comments and PIs and turns CDATA into text.
   * The payloads below carry no pattern ::DANGEROUS_PATTERNS rejects, so the
   * icon is kept (and ::isValidSvg() accepts it) with the node stripped.
   *
   * @param string $svg
   *   The hostile markup.
   * @param bool $dropped
   *   TRUE when the node is dropped, so none of its content may survive.
   *   CDATA becomes text, so its content survives escaped (`&lt;iframe`).
   */
  #[DataProvider('provideNonElementNodeBreakout')]
  public function testNonElementNodesCannotBreakOut(string $svg, bool $dropped): void {
    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<path d="M0 0"', $result);
    $this->assertStringNotContainsString('<!--', $result);
    $this->assertStringNotContainsString('<?', $result);
    $this->assertStringNotContainsString('<![CDATA[', $result);
    $this->assertStringNotContainsString(']]>', $result);
    $this->assertStringNotContainsString('<iframe', $result);
    if ($dropped) {
      $this->assertStringNotContainsString('iframe', $result);
    }
    $this->assertTrue($this->sanitizer->isValidSvg($svg));
  }

  /**
   * Data provider of comment, PI and CDATA breakout payloads.
   *
   * @return array<string, array{string, bool}>
   *   Test cases.
   */
  public static function provideNonElementNodeBreakout(): array {
    $iframe = '</svg><iframe srcdoc="&lt;img src=x&gt;"></iframe>';
    $open = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/>';
    return [
      'comment opened with a dash' => [
        $open . '<!--->' . $iframe . '--></svg>',
        TRUE,
      ],
      'processing instruction' => [
        $open . '<?x >' . $iframe . '?></svg>',
        TRUE,
      ],
      'cdata section' => [
        $open . '<text><![CDATA[' . $iframe . ']]></text></svg>',
        FALSE,
      ],
      'nested comments' => [
        $open . '<g><!-- a --><g><title><!--->' . $iframe
          . '--></title><!-- b --></g></g></svg>',
        TRUE,
      ],
    ];
  }

  /**
   * Title and desc keep their text and lose every child element.
   *
   * Both are HTML integration points inside inline SVG, so an element child
   * is parsed as HTML: a nested `<title>` becomes HTML's RCDATA title, which
   * swallows the rest of the page up to a `</title>` that never comes.
   *
   * @param string $svg
   *   The markup.
   * @param string $expected
   *   The text-only element the output must carry.
   */
  #[DataProvider('provideTextOnlyElements')]
  public function testTextOnlyElementsLoseElementChildren(string $svg, string $expected): void {
    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<path d="M0 0"', $result);
    $this->assertStringContainsString($expected, $result);
    $this->assertSame(
      substr_count($expected, '<title') + substr_count($expected, '<desc'),
      substr_count($result, '<title') + substr_count($result, '<desc'),
    );
  }

  /**
   * Data provider of title and desc nesting.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function provideTextOnlyElements(): array {
    $open = '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/>';
    return [
      'title inside desc' => [
        $open . '<desc>a<title/>b</desc></svg>',
        '<desc>ab</desc>',
      ],
      'title inside title' => [
        $open . '<title>Icon<title>x</title></title></svg>',
        '<title>Icon</title>',
      ],
    ];
  }

  /**
   * An exported file's prolog does not stop the icon rendering.
   *
   * An XML declaration, a comment or a DOCTYPE is a parse error inside the
   * `<root>` wrapper, so an Illustrator export or any of the 13 theme logos
   * used to sanitize to nothing while ::isValidSvg() called it valid.
   *
   * @param string $svg
   *   The markup.
   */
  #[DataProvider('provideExportedFiles')]
  public function testExportedFilePrologIsAccepted(string $svg): void {
    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringStartsWith('<svg', $result);
    $this->assertStringEndsWith('</svg>', $result);
    $this->assertStringNotContainsString('<!', $result);
    $this->assertStringNotContainsString('<?', $result);
    $this->assertTrue($this->sanitizer->isValidSvg($svg));
  }

  /**
   * Data provider: an Illustrator-style export and every theme logo.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function provideExportedFiles(): array {
    $cases = [
      'illustrator export' => [
        '<?xml version="1.0" encoding="utf-8"?>' . "\n"
          . '<!-- Generator: Adobe Illustrator 27.0.0, SVG Export Plug-In -->'
          . "\n" . '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" '
          . '"http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . "\n"
          . '<svg version="1.1" xmlns="http://www.w3.org/2000/svg" '
          . 'viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>',
      ],
    ];
    // The logos live in the monorepo's themes/. Outside it the provider keeps
    // the export case, and ::testEveryThemeLogoIsCovered() skips.
    $root = self::monorepoRoot();
    $logos = $root === NULL ? [] : (glob($root . '/themes/*/logo.svg') ?: []);
    foreach ($logos as $logo) {
      $cases[basename(dirname($logo)) . ' logo'] = [
        (string) file_get_contents($logo),
      ];
    }
    return $cases;
  }

  /**
   * The theme logos the provider above reads are all present.
   *
   * Guards the glob: a moved directory would otherwise shrink the provider
   * to one case and stay green.
   */
  public function testEveryThemeLogoIsCovered(): void {
    $this->assertCount(
      13,
      glob(self::requireMonorepoRoot() . '/themes/*/logo.svg') ?: [],
    );
  }

  /**
   * An SVG with no element left after sanitizing is not a valid icon.
   *
   * It draws nothing, so accepting it would save an invisible icon with no
   * error.
   *
   * @param string $svg
   *   The markup.
   */
  #[DataProvider('provideEmptyIcons')]
  public function testIconWithNoElementIsInvalid(string $svg): void {
    $this->assertFalse($this->sanitizer->isValidSvg($svg));
  }

  /**
   * Data provider of SVGs that draw nothing.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function provideEmptyIcons(): array {
    return [
      'bare svg' => ['<svg/>'],
      'only a stripped child' => ['<svg><foo/></svg>'],
    ];
  }

  /**
   * A DOCTYPE with an internal subset is still rejected.
   *
   * The subset is where entities are declared, so it is never stripped.
   */
  public function testDoctypeWithInternalSubsetIsRejected(): void {
    $svg = '<!DOCTYPE svg [<!ENTITY x "y">]>'
      . '<svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>';

    $this->assertSame('', $this->sanitizer->sanitize($svg));
    $this->assertFalse($this->sanitizer->isValidSvg($svg));
  }

  /**
   * CDATA content survives as escaped text, never as markup.
   */
  public function testCdataBecomesEscapedText(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><text>'
      . '<![CDATA[a < b]]></text></svg>';

    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<text>a &lt; b</text>', $result);
  }

  /**
   * Empty and malformed input returns an empty string.
   *
   * @param string $svg
   *   The input.
   */
  #[DataProvider('provideEmptyOrMalformed')]
  public function testEmptyOrMalformedRejected(string $svg): void {
    $this->assertSame('', $this->sanitizer->sanitize($svg));
  }

  /**
   * Data provider for empty/malformed input.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function provideEmptyOrMalformed(): array {
    return [
      'empty' => [''],
      'whitespace' => ['   '],
      'not svg' => ['<div>hello</div>'],
      'unclosed tag' => [
        '<svg xmlns="http://www.w3.org/2000/svg"><g><path d="M0 0"/></svg>',
      ],
    ];
  }

  /**
   * A resource reference hidden from a raw-text check never survives.
   *
   * CSS decodes escapes before it tokenizes, so `\75rl(` and `u\rl(` are
   * `url(` to the browser, and `image-set()` loads a URL with no `url(` at
   * all. Each payload made Chromium fetch the attacker URL before the fix
   * (reattack finding S1). The icon itself is kept.
   *
   * @param string $svg
   *   The hostile markup.
   */
  #[DataProvider('provideEscapedResourceReference')]
  public function testEscapedResourceReferenceIsStripped(string $svg): void {
    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('<rect', $result);
    $this->assertStringNotContainsString('evil.example', $result);
    $this->assertStringNotContainsString('image-set', $result);
  }

  /**
   * Data provider of escaped and url-less resource references.
   *
   * @return array<string, array{string}>
   *   Test cases.
   */
  public static function provideEscapedResourceReference(): array {
    $wrap = static fn (string $attributes): array => [
      '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="50">'
        . '<rect width="50" height="50" ' . $attributes . '/></svg>',
    ];
    return [
      'style fill hex escape' => $wrap('style="fill:\75rl(http://evil.example/cssesc_fill.svg#a)"'),
      'style fill character escape' => $wrap('style="fill:u\rl(http://evil.example/cssesc_fill_char.svg#a)"'),
      'style fill hex escape with space' => $wrap('style="fill:\75 rl(http://evil.example/a.svg#a)"'),
      'style stroke hex escape' => $wrap('style="stroke:\75rl(http://evil.example/a.svg#a)"'),
      'style fill image-set' => $wrap('style="fill:image-set(\'http://evil.example/a.png\' 1x)"'),
      'style fill comment-split escape' => $wrap('style="fill:\75/**/rl(http://evil.example/a.svg#a)"'),
      'style font-family hex escape' => $wrap('style="font-family:\75rl(http://evil.example/f.woff)"'),
      'stroke attribute hex escape' => $wrap('stroke="\75rl(http://evil.example/cssesc_stroke_attr.svg#a)"'),
      'fill attribute character escape' => $wrap('fill="u\rl(http://evil.example/a.svg#a)"'),
      'fill attribute escaped url with fragment fallback' => $wrap('fill="\75rl(http://evil.example/a.svg#a) #fff"'),
      'mask attribute hex escape' => $wrap('mask="\75rl(http://evil.example/mask_attr_cssesc.png)"'),
      'mask attribute image-set' => $wrap('mask="image-set(\'http://evil.example/mask_attr_imageset.png\' 1x)"'),
      'mask attribute webkit image-set' => $wrap('mask="-webkit-image-set(\'http://evil.example/mask_attr_webkit_imageset.png\' 1x)"'),
      'clip-path attribute hex escape' => $wrap('clip-path="\75rl(http://evil.example/clip_attr_cssesc.svg#a)"'),
      'filter attribute hex escape' => $wrap('filter="\75rl(http://evil.example/f.svg#a)"'),
      'font-family attribute hex escape' => $wrap('font-family="\75rl(http://evil.example/f.woff)"'),
    ];
  }

  /**
   * Same-document paint references, colours and variables still pass.
   *
   * Positive controls for the test above: an allowlist that dropped every
   * paint value would satisfy it. A value written with an escape is emitted
   * decoded, the form that was judged.
   *
   * @param string $attributes
   *   The attributes on the `<rect>`.
   * @param string $expected
   *   Text the output must contain.
   */
  #[DataProvider('provideSafePaint')]
  public function testSafePaintIsKept(string $attributes, string $expected): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><defs><linearGradient '
      . 'id="grad"/></defs><rect width="5" height="5" ' . $attributes
      . '/></svg>';

    $this->assertStringContainsString($expected, $this->sanitizer->sanitize($svg));
  }

  /**
   * Data provider of paint values the allowlist accepts.
   *
   * @return array<string, array{string, string}>
   *   Attributes and the text the output must keep.
   */
  public static function provideSafePaint(): array {
    return [
      'fill attribute url(#grad)' => ['fill="url(#grad)"', 'fill="url(#grad)"'],
      'style fill url(#grad)' => ['style="fill:url(#grad)"', 'fill:url(#grad)'],
      'mask url(#m)' => ['mask="url(#m)"', 'mask="url(#m)"'],
      'clip-path url(#c)' => ['clip-path="url(#c)"', 'clip-path="url(#c)"'],
      'filter url(#f)' => ['filter="url(#f)"', 'filter="url(#f)"'],
      'hex colour' => ['fill="#1a2b3c"', 'fill="#1a2b3c"'],
      'hex colour with alpha' => ['style="fill:#1a2b3c80"', 'fill:#1a2b3c80'],
      'style var' => ['style="fill:var(--apex-x)"', 'fill:var(--apex-x)'],
      'attribute var' => ['stroke="var(--apex-x)"', 'stroke="var(--apex-x)"'],
      'named colour' => ['fill="red"', 'fill="red"'],
      'currentColor' => ['fill="currentColor"', 'fill="currentColor"'],
      'none' => ['stroke="none"', 'stroke="none"'],
      'rgb function' => ['style="stroke:rgb(113,146,161)"', 'stroke:rgb(113,146,161)'],
      'important' => ['style="fill:red !important"', 'fill:red !important'],
      'escaped keyword is decoded' => ['style="fill:\72 ed"', 'fill:red'],
    ];
  }

  /**
   * A namespaced attribute is judged and removed by its qualified name.
   *
   * `removeAttribute()` looks up the local name with no namespace, so a
   * `prefix:local` attribute that failed the allowlist used to stay in the
   * output (reattack finding S2).
   *
   * @param string $svg
   *   The markup.
   * @param string $forbidden
   *   Text that must not survive.
   */
  #[DataProvider('provideNamespacedAttribute')]
  public function testNamespacedAttributeIsRemoved(string $svg, string $forbidden): void {
    $result = $this->sanitizer->sanitize($svg);

    $this->assertStringContainsString('d="M0 0"', $result);
    $this->assertStringNotContainsString($forbidden, $result);
  }

  /**
   * Data provider of namespaced attributes outside the allowlist.
   *
   * @return array<string, array{string, string}>
   *   The markup and the text that must not survive.
   */
  public static function provideNamespacedAttribute(): array {
    return [
      'unknown prefix, unknown name' => [
        '<svg xmlns:q="urn:q"><path q:foo="bar" d="M0 0"/></svg>',
        'q:foo',
      ],
      'unknown prefix, href' => [
        '<svg xmlns:q="urn:q"><path q:href="#x" d="M0 0"/></svg>',
        'q:href',
      ],
      'prefixed allowed name with external url' => [
        '<svg xmlns:z="urn:z"><path z:fill="url(http://evil.example/z)" '
          . 'd="M0 0"/></svg>',
        'evil.example',
      ],
      'xml:base' => [
        '<svg><g xml:base="http://evil.example/"><path d="M0 0"/></g></svg>',
        'evil.example',
      ],
      'xlink:href off use' => [
        '<svg xmlns:xlink="http://www.w3.org/1999/xlink"><path '
          . 'xlink:href="#victim" d="M0 0"/></svg>',
        'xlink:href',
      ],
      'xlink namespace under another prefix on use' => [
        '<svg xmlns:q="http://www.w3.org/1999/xlink"><path d="M0 0"/>'
          . '<use q:href="#victim"/></svg>',
        'q:href',
      ],
    ];
  }

  /**
   * A same-document `xlink:href` on `<use>` is kept.
   *
   * Positive control for the test above.
   */
  public function testUseKeepsSameDocumentReference(): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" '
      . 'xmlns:xlink="http://www.w3.org/1999/xlink"><defs><path id="icon" '
      . 'd="M0 0"/></defs><use xlink:href="#icon"/></svg>';

    $this->assertStringContainsString('xlink:href="#icon"', $this->sanitizer->sanitize($svg));
  }

  /**
   * A flood of comment openers is rejected before it reaches the parser.
   *
   * The libxml parser records one error per `--` inside a comment, at a cost
   * that grows faster than the input: 256 KB of `<!--` took about a minute
   * (reattack finding S5).
   */
  public function testCommentFloodIsRejectedQuickly(): void {
    $flood = str_repeat('<!--', 64000);

    $start = microtime(TRUE);
    $result = $this->sanitizer->sanitize($flood);
    $elapsed = microtime(TRUE) - $start;

    $this->assertSame('', $result);
    $this->assertLessThan(1.0, $elapsed);
  }

  /**
   * The `--` cap is a boundary: at the cap the icon is kept, past it not.
   *
   * Custom properties count toward the cap, so its risk is being too low.
   */
  public function testDoubleHyphenCapBoundary(): void {
    $cap = (new \ReflectionClass(SvgSanitizer::class))
      ->getConstant('MAX_DOUBLE_HYPHENS');
    $this->assertIsInt($cap);

    $path = '<path style="fill:var(--a)" d="M0 0"/>';
    $atCap = '<svg>' . str_repeat($path, $cap) . '</svg>';
    $overCap = '<svg>' . str_repeat($path, $cap + 1) . '</svg>';

    $this->assertTrue($this->sanitizer->isValidSvg($atCap));
    $this->assertSame('', $this->sanitizer->sanitize($overCap));
  }

}
