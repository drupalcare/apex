<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

use Drupal\Component\Utility\Color;
use Psr\Log\LoggerInterface;

/**
 * Provides SVG sanitization to prevent XSS attacks.
 *
 * Implements allowlist-based filtering of SVG elements and attributes
 * following OWASP recommendations for SVG security.
 *
 * @package Drupal\apex\Service\Security
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SvgSanitizer implements SvgSanitizerInterface {

  /**
   * Allowed SVG elements (safe for rendering).
   *
   * @var array<string>
   */
  private const ALLOWED_ELEMENTS = [
    'svg',
    'g',
    'path',
    'circle',
    'ellipse',
    'line',
    'polyline',
    'polygon',
    'rect',
    'text',
    'tspan',
    'defs',
    'clippath',
    'mask',
    'lineargradient',
    'radialgradient',
    'stop',
    'symbol',
    'title',
    'desc',
    'use',
  ];

  /**
   * Allowed elements that may hold text but no child elements.
   *
   * See ::sanitizeElement().
   *
   * @var array<string>
   */
  private const TEXT_ONLY_ELEMENTS = [
    'title',
    'desc',
  ];

  /**
   * Allowed SVG attributes (safe for rendering).
   *
   * @var array<string>
   */
  private const ALLOWED_ATTRIBUTES = [
    // Core attributes.
    'id',
    'class',
    'style',
    'lang',
    'tabindex',
    // Presentation attributes.
    'fill',
    'fill-opacity',
    'fill-rule',
    'stroke',
    'stroke-width',
    'stroke-linecap',
    'stroke-linejoin',
    'stroke-dasharray',
    'stroke-dashoffset',
    'stroke-miterlimit',
    'stroke-opacity',
    'opacity',
    'color',
    'display',
    'visibility',
    'transform',
    'clip-path',
    'clip-rule',
    'mask',
    'filter',
    // Dimensional attributes.
    'width',
    'height',
    'x',
    'y',
    'x1',
    'x2',
    'y1',
    'y2',
    'cx',
    'cy',
    'r',
    'rx',
    'ry',
    'dx',
    'dy',
    'points',
    'd',
    // Viewbox and aspect ratio.
    'viewbox',
    'preserveaspectratio',
    // Gradient attributes.
    'offset',
    'stop-color',
    'stop-opacity',
    'gradientunits',
    'gradienttransform',
    'spreadmethod',
    'fx',
    'fy',
    // Text attributes.
    'font-family',
    'font-size',
    'font-style',
    'font-weight',
    'text-anchor',
    'dominant-baseline',
    'alignment-baseline',
    'letter-spacing',
    'word-spacing',
    // Accessibility attributes.
    'aria-hidden',
    'aria-label',
    'aria-labelledby',
    'aria-describedby',
    'role',
    'focusable',
    // XML namespace (required for valid SVG).
    'xmlns',
    'xmlns:xlink',
    'version',
  ];

  /**
   * CSS properties allowed inside a `style` attribute.
   *
   * `style` is the one allowed attribute whose value is a whole CSS
   * declaration list, and ::isAttributeValueDangerous() screens it only for
   * script schemes. Without this allowlist an icon carrying
   * `position:fixed;inset:0;width:100vw;height:100vh;opacity:0.01` would
   * render as a full-viewport invisible click-intercepting overlay.
   *
   * The list is restricted to paint properties, a subset of the presentation
   * attributes in ::ALLOWED_ATTRIBUTES. Positional and dimensional properties
   * (`transform`, `width`, `height`) are absent: safe as SVG attributes
   * because the viewport clips them, unsafe as CSS.
   *
   * `style` stays allowed because the suite's shipped social icons color
   * themselves with `fill: var(--apex-social-*)`
   * (`apex_social/config/platforms.yml`, `SocialIconsBlock::sanitize()`).
   *
   * @var array<string>
   */
  private const ALLOWED_STYLE_PROPERTIES = [
    // Fill and stroke paint.
    'fill',
    'fill-opacity',
    'fill-rule',
    'stroke',
    'stroke-dasharray',
    'stroke-dashoffset',
    'stroke-linecap',
    'stroke-linejoin',
    'stroke-miterlimit',
    'stroke-opacity',
    'stroke-width',
    'opacity',
    'color',
    // Gradient stops.
    'stop-color',
    'stop-opacity',
    // Text paint and metrics.
    'font-family',
    'font-size',
    'font-style',
    'font-weight',
    'text-anchor',
    'dominant-baseline',
    'alignment-baseline',
    'letter-spacing',
    'word-spacing',
  ];

  /**
   * Properties whose CSS value can reference a resource.
   *
   * Checked by name in `style` and as presentation attributes. Their values
   * are allowlisted, never screened with a deny pattern: CSS removes escapes
   * before it tokenizes (`\75rl(` is `url(`) and `image-set()` loads a URL
   * with no `url(` at all, so a pattern over the raw text cannot win. See
   * ::isSafePaintValue().
   *
   * @var array<string>
   */
  private const URL_CAPABLE_PROPERTIES = [
    'fill',
    'stroke',
    'mask',
    'clip-path',
    'filter',
  ];

  /**
   * A same-document fragment reference such as `#icon-1`.
   */
  private const SAME_DOCUMENT_REFERENCE = '/^#[\w.:-]+$/D';

  /**
   * Most `--` sequences an input may hold before parsing.
   *
   * Inside a comment every `--` is a libxml error, and recording those errors
   * costs time that grows faster than linearly: 64,000 `<!--` (256 KB) took
   * 59 to 84 s in ::parseAndSanitize(). 1,024 of them cost under 10 ms. The
   * shipped SVGs hold at most 19 (all of `apex_social/config/platforms.yml`),
   * and `--` outside a comment, as in `var(--apex-x)`, is counted too, so the
   * cap keeps ample room for custom properties.
   */
  private const MAX_DOUBLE_HYPHENS = 1024;

  /**
   * Longest input this class will look at, in bytes.
   *
   * Every other guard is a pattern match that costs nothing on a payload
   * with no dangerous pattern, so cost is the attack. For shallow, valid,
   * allowlist-clean XML, cost and memory grow linearly (about 0.13 s and
   * 14 MB per MB). Malformed input is not linear: libxml records one error per
   * fault, and that cost grows faster than the input, which is why
   * ::MAX_DOUBLE_HYPHENS rejects comment-heavy input before parsing. A 32 MB
   * paste exceeds the default 256 MB `memory_limit`, and
   * `apex_menu_icon` sanitizes per render, so one such config value would
   * fatal every request that draws the menu.
   *
   * 256 KB is ~18x the largest icon shipped (14,059 bytes,
   * `apex_display/images/file/key.svg`). Rejection through ::sanitize() is
   * silent (empty string, same as a hostile payload), so a tighter cap could
   * delete an editor's icon with no visible cause. `apex_social`'s
   * SocialIconsBlock::blockValidate() calls ::isValidSvg() (line 854), so an
   * oversize paste surfaces there as a validation error.
   *
   * Bytes of markup only; see ::parseAndSanitize() for nesting.
   */
  private const MAX_INPUT_LENGTH = 262144;

  /**
   * Dangerous patterns that should never appear in SVG.
   *
   * @var array<string>
   */
  private const DANGEROUS_PATTERNS = [
    // Script-related.
    '/<script/i',
    '/javascript:/i',
    '/vbscript:/i',
    '/data:/i',
    // Event handlers (on* attributes).
    '/\bon\w+\s*=/i',
    // External references that could load malicious content.
    '/xlink:href\s*=\s*["\'][^#]/i',
    '/href\s*=\s*["\'](?!#)/i',
    // Expression/behavior CSS (IE-specific XSS vectors).
    '/expression\s*\(/i',
    '/behavior\s*:/i',
    '/binding\s*:/i',
    // ForeignObject can embed arbitrary HTML.
    '/<foreignobject/i',
    // Set can modify attributes dynamically.
    '/<set\b/i',
    '/<animate\b[^>]*attributename\s*=\s*["\']href/i',
  ];

  /**
   * Constructs an SvgSanitizer.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function sanitize(string $svg): string {
    // Measured before trim() so a multi-megabyte run of whitespace is rejected
    // rather than copied first. See ::MAX_INPUT_LENGTH.
    if (strlen($svg) > self::MAX_INPUT_LENGTH) {
      $this->logger->warning('SVG sanitization: Rejected SVG of @size bytes, over the @max byte limit', [
        '@size' => strlen($svg),
        '@max' => self::MAX_INPUT_LENGTH,
      ]);
      return '';
    }

    $svg = trim($svg);

    if (empty($svg)) {
      return '';
    }

    // Comment-heavy input is slow to parse. See ::MAX_DOUBLE_HYPHENS.
    if (substr_count($svg, '--') > self::MAX_DOUBLE_HYPHENS) {
      $this->logger->warning('SVG sanitization: Rejected SVG with more than @max "--" sequences', [
        '@max' => self::MAX_DOUBLE_HYPHENS,
      ]);
      return '';
    }

    // Check for dangerous patterns first (quick rejection).
    foreach (self::DANGEROUS_PATTERNS as $pattern) {
      if (preg_match($pattern, $svg)) {
        $this->logger->warning('SVG sanitization: Blocked potentially dangerous SVG content');
        return '';
      }
    }

    // Parse as XML for proper element/attribute filtering.
    $cleanSvg = $this->parseAndSanitize($svg);

    if ($cleanSvg === NULL) {
      $this->logger->warning('SVG sanitization: Failed to parse SVG as valid XML');
      return '';
    }

    return $cleanSvg;
  }

  /**
   * {@inheritdoc}
   */
  public function isValidSvg(string $svg): bool {
    // One code path decides. Every sink sanitizes at render time, so this is
    // the editor-facing question "will this icon render?", answered by the
    // same parse and allowlist walk rather than by a second set of patterns
    // that can drift from it (a DOCTYPE with an entity once passed here while
    // ::sanitize() returned an empty string).
    //
    // An empty svg root, or one whose children were all stripped, draws
    // nothing, so it is not a valid icon. saveXML() escapes every literal `<`
    // in text and attribute values, so each `<` followed by a letter in the
    // output starts an element: more than one means the root kept a child.
    return preg_match_all('/<[a-z]/i', $this->sanitize($svg)) > 1;
  }

  /**
   * Parses SVG as XML and filters elements/attributes.
   *
   * ::sanitizeElement() needs no depth counter: libxml refuses documents
   * nested deeper than 256 levels unless `XML_PARSE_HUGE` is set, so
   * ::loadXML() returns FALSE first and recursion is at most ~255 frames.
   *
   * Never add `LIBXML_PARSEHUGE` to the ::loadXML() flags: it would make
   * unbounded recursion reachable. Pinned by
   * SvgSanitizerTest::testDeeplyNestedSvgIsRejectedByTheParser().
   *
   * @param string $svg
   *   The SVG markup to parse.
   *
   * @return string|null
   *   The sanitized SVG, or NULL if parsing failed.
   */
  private function parseAndSanitize(string $svg): ?string {
    // Suppress XML errors and handle them gracefully.
    $previousErrorSetting = libxml_use_internal_errors(TRUE);

    try {
      $doc = new \DOMDocument();
      $doc->formatOutput = FALSE;
      $doc->preserveWhiteSpace = TRUE;

      // Drop the prolog an exported file carries: an XML declaration,
      // comments, and a DOCTYPE with no internal subset. Inside the <root>
      // wrapper each is a parse error, so a clean editor export rendered
      // nothing. A DOCTYPE with an internal subset (`[`, where entities are
      // declared) is not matched, stays, and fails the parse.
      $svg = (string) preg_replace(
        '/^(?:\s*(?:<\?xml\b[^?]*\?>|<!--.*?-->|<!DOCTYPE\b[^\[>]*>))*\s*/is',
        '',
        $svg,
      );

      // Wrap in a root element to handle fragments.
      $wrappedSvg = '<?xml version="1.0" encoding="UTF-8"?><root>' . $svg . '</root>';

      if (!$doc->loadXML($wrappedSvg, LIBXML_NONET | LIBXML_NOBLANKS)) {
        return NULL;
      }

      // Find the SVG element.
      $svgElements = $doc->getElementsByTagName('svg');
      if ($svgElements->length === 0) {
        return NULL;
      }

      $svgElement = $svgElements->item(0);
      if (!$svgElement instanceof \DOMElement) {
        return NULL;
      }

      // Recursively sanitize elements.
      $this->sanitizeElement($svgElement);

      // Export just the SVG element.
      $result = $doc->saveXML($svgElement);

      if ($result === FALSE) {
        return NULL;
      }

      // Remove XML declaration if present.
      $result = preg_replace('/^<\?xml[^?]*\?>\s*/i', '', $result);

      return $result ?: NULL;
    }
    finally {
      // Restore error handling and clear any errors.
      libxml_clear_errors();
      libxml_use_internal_errors($previousErrorSetting);
    }
  }

  /**
   * Recursively sanitizes a DOM element.
   *
   * @param \DOMElement $element
   *   The element to sanitize.
   */
  private function sanitizeElement(\DOMElement $element): void {
    $tagName = strtolower($element->tagName);

    // Remove element if not in allowlist.
    if (!in_array($tagName, self::ALLOWED_ELEMENTS, TRUE)) {
      $element->parentNode?->removeChild($element);
      return;
    }

    // Remove disallowed attributes. They are collected as nodes and removed
    // by node: removeAttribute() looks a name up without its namespace, so it
    // cannot find a `prefix:local` attribute and would leave it in place.
    $attributesToRemove = [];
    // Name and value pairs, rewritten to the form that was judged.
    // Only unprefixed allowlisted names are rewritten, so setAttribute() finds
    // the same attribute.
    $attributesToSet = [];
    foreach ($element->attributes as $attr) {
      // The qualified name, so `q:fill` is not mistaken for `fill`.
      $attrName = strtolower($attr->nodeName);

      // The HTML sinks honour `xlink:href`, and `<use>` clones the element it
      // names, so only a same-document reference on `<use>` is kept.
      if ($attrName === 'xlink:href') {
        if ($tagName !== 'use' || !preg_match(self::SAME_DOCUMENT_REFERENCE, $attr->value)) {
          $attributesToRemove[] = $attr;
        }
        continue;
      }

      // Check if attribute is allowed.
      if (!in_array($attrName, self::ALLOWED_ATTRIBUTES, TRUE)) {
        $attributesToRemove[] = $attr;
        continue;
      }

      // Filter style declaration by declaration so a hostile property does
      // not take the legitimate paint with it.
      if ($attrName === 'style') {
        $safeStyle = $this->sanitizeStyleValue($attr->value);
        if ($safeStyle === '') {
          $attributesToRemove[] = $attr;
        }
        elseif ($safeStyle !== $attr->value) {
          $attributesToSet[] = [$attr->nodeName, $safeStyle];
        }
        continue;
      }

      // Presentation attributes are CSS values too, so a paint reference is
      // allowlisted exactly as it is inside `style`.
      if (in_array($attrName, self::URL_CAPABLE_PROPERTIES, TRUE)) {
        $paint = $this->normalizeCssValue($attr->value);
        if (!$this->isSafePaintValue($paint)) {
          $attributesToRemove[] = $attr;
        }
        elseif ($paint !== $attr->value) {
          $attributesToSet[] = [$attr->nodeName, $paint];
        }
        continue;
      }

      // Check attribute value for dangerous content.
      $attrValue = $attr->value;
      if ($this->isAttributeValueDangerous($attrValue)) {
        $attributesToRemove[] = $attr;
      }
    }

    foreach ($attributesToRemove as $attr) {
      $element->removeAttributeNode($attr);
    }

    foreach ($attributesToSet as [$attrName, $attrValue]) {
      $element->setAttribute($attrName, $attrValue);
    }

    // Copy the child list first: the loop below removes and replaces nodes,
    // which would skip siblings in a live DOMNodeList.
    $children = [];
    foreach ($element->childNodes as $child) {
      $children[] = $child;
    }

    // Node types are allowlisted like elements. Only elements and plain text
    // survive. The output is printed with `|raw` inside HTML, where a
    // comment ends at `<!--->` and `<?` opens a bogus comment ending at the
    // first `>`, so a comment, PI or CDATA node could carry
    // `</svg><iframe ...>` out of the SVG. CDATA is legitimate text, so it
    // is kept as a text node, which ::saveXML() escapes.
    // DOMCdataSection extends DOMText, so it is tested first.
    // `title` and `desc` hold text only. In HTML they are integration
    // points, so an element child is parsed as HTML: a nested `<title>`
    // becomes HTML's RCDATA title and swallows the rest of the page.
    $textOnly = in_array($tagName, self::TEXT_ONLY_ELEMENTS, TRUE);
    foreach ($children as $child) {
      if ($child instanceof \DOMElement) {
        if ($textOnly) {
          $element->removeChild($child);
        }
        else {
          $this->sanitizeElement($child);
        }
      }
      elseif ($child instanceof \DOMCdataSection) {
        $element->replaceChild(new \DOMText($child->data), $child);
      }
      elseif (!$child instanceof \DOMText) {
        $element->removeChild($child);
      }
    }
  }

  /**
   * Filters a style attribute down to allowed paint declarations.
   *
   * Declaration-level: the threat is a property never meant to be exposed
   * (see ::ALLOWED_STYLE_PROPERTIES), not only a scheme inside a value.
   *
   * @param string $value
   *   The raw style attribute value.
   *
   * @return string
   *   The surviving declarations, or an empty string when none survive — in
   *   which case the caller removes the attribute rather than emitting
   *   `style=""`.
   */
  private function sanitizeStyleValue(string $value): string {
    // Strip CSS comments first: one can straddle a `;` so the surviving half
    // is not the screened half.
    $value = (string) preg_replace('#/\*.*?\*/#s', '', $value);

    $kept = [];
    foreach (explode(';', $value) as $declaration) {
      $separator = strpos($declaration, ':');
      if ($separator === FALSE) {
        continue;
      }

      $property = strtolower(trim(substr($declaration, 0, $separator)));
      $propertyValue = trim(substr($declaration, $separator + 1));

      if ($propertyValue === '') {
        continue;
      }
      if (!in_array($property, self::ALLOWED_STYLE_PROPERTIES, TRUE)) {
        continue;
      }
      // A paint reference is kept only in the form that was judged, so the
      // browser cannot decode it into something else.
      if (in_array($property, self::URL_CAPABLE_PROPERTIES, TRUE)) {
        $propertyValue = $this->normalizeCssValue($propertyValue);
        if (!$this->isSafePaintValue($propertyValue)) {
          continue;
        }
      }
      elseif ($this->isAttributeValueDangerous($propertyValue)) {
        continue;
      }

      $kept[] = $property . ':' . $propertyValue;
    }

    return implode(';', $kept);
  }

  /**
   * Checks a normalized paint, mask, clip-path or filter value.
   *
   * An allowlist of forms that cannot load anything: `none` or any other bare
   * keyword (named colors, `currentColor`), a hex color, a color function
   * holding no nested call, `var(--name)` with no fallback, or exactly
   * `url(#id)`. A trailing `!important` is allowed.
   *
   * @param string $value
   *   The value from ::normalizeCssValue().
   *
   * @return bool
   *   TRUE when the value is one of the allowed forms.
   */
  private function isSafePaintValue(string $value): bool {
    $value = (string) preg_replace('/\s*!\s*important$/i', '', $value);

    // Core validates 3 and 6 digit hex; the 4 and 8 digit alpha forms are
    // added here, as CssColorSanitizer::matchesColorFormat() does.
    if (str_starts_with($value, '#')) {
      return Color::validateHex($value)
        || preg_match('/^#(?:[0-9a-f]{4}|[0-9a-f]{8})$/iD', $value) === 1;
    }

    return preg_match(
      '/^(?:'
      // A keyword: no parenthesis, so it cannot be a function.
      . '[a-z][a-z-]*'
      // A color function. `(` is not in the class, so nothing nests.
      . '|(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\([\w.,%+\/\s-]*\)'
      . '|var\(\s*--[\w-]+\s*\)'
      . '|url\(\s*#[\w.:-]+\s*\)'
      . ')$/iD',
      $value,
    ) === 1;
  }

  /**
   * Reduces a CSS value to the text the browser tokenizes.
   *
   * Comments are removed and escapes decoded, so a check sees `url(` where
   * the raw text holds `\75rl(` or `u\rl(`.
   *
   * @param string $value
   *   The raw CSS value.
   *
   * @return string
   *   The value without comments or escapes, trimmed.
   */
  private function normalizeCssValue(string $value): string {
    $value = (string) preg_replace('#/\*.*?\*/#s', '', $value);
    return trim($this->decodeCssEscapes($value));
  }

  /**
   * Decodes CSS escapes as the CSS Syntax tokenizer does.
   *
   * Follows "consume an escaped code point" (CSS Syntax Level 3, 4.3.7):
   * one to six hex digits plus one optional whitespace give that code point
   * (U+FFFD for zero, a surrogate or one past U+10FFFF); any other character
   * stands for itself. A backslash before a newline is not an escape and is
   * kept, and one at the end gives U+FFFD. Matching is byte-wise, so an
   * escaped multibyte character keeps all its bytes.
   *
   * @param string $value
   *   The CSS text.
   *
   * @return string
   *   The decoded text.
   */
  private function decodeCssEscapes(string $value): string {
    if (!str_contains($value, '\\')) {
      return $value;
    }

    // The tokenizer's input preprocessing.
    $value = str_replace(["\r\n", "\r", "\f", "\0"], ["\n", "\n", "\n", "\u{FFFD}"], $value);

    return (string) preg_replace_callback(
      '/\\\\(?:([0-9a-f]{1,6})[ \t\n]?|(\n)|(.)|$)/is',
      static function (array $match): string {
        // A hex escape.
        if (isset($match[1])) {
          $codePoint = (int) hexdec($match[1]);
          if ($codePoint === 0 || $codePoint > 0x10FFFF
            || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
            return "\u{FFFD}";
          }
          return (string) mb_chr($codePoint, 'UTF-8');
        }
        // A backslash before a newline is not an escape.
        if (isset($match[2])) {
          return (string) $match[0];
        }
        // Any other character stands for itself; a final backslash is U+FFFD.
        return $match[3] ?? "\u{FFFD}";
      },
      $value,
      flags: PREG_UNMATCHED_AS_NULL,
    );
  }

  /**
   * Checks if an attribute value contains dangerous content.
   *
   * Screens values that cannot load a resource (paint references are
   * allowlisted instead; see ::URL_CAPABLE_PROPERTIES). The value is screened
   * as written and again with CSS escapes decoded.
   *
   * @param string $value
   *   The attribute value to check.
   *
   * @return bool
   *   TRUE if the value is dangerous, FALSE otherwise.
   */
  private function isAttributeValueDangerous(string $value): bool {
    $dangerousValuePatterns = [
      '/javascript:/i',
      '/vbscript:/i',
      '/data:/i',
      '/expression\s*\(/i',
      '/behavior\s*:/i',
      '/binding\s*:/i',
      '/url\s*\(\s*["\']?\s*(?!#)/i',
      '/image-set\s*\(/i',
    ];

    $decoded = $this->normalizeCssValue($value);
    foreach ($dangerousValuePatterns as $pattern) {
      if (preg_match($pattern, $value) || preg_match($pattern, $decoded)) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
