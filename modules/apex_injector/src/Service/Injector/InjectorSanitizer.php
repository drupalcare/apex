<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

/**
 * Provides CSS sanitization and compression.
 *
 * Removes unwanted CSS constructs and compresses output. This is hygiene
 * for a user who can already inject JavaScript (`restrict access`), not a
 * security boundary against them.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class InjectorSanitizer implements InjectorSanitizerInterface {

  /**
   * Patterns to remove: hygiene for a user who can already inject JS.
   *
   * @var array<string>
   */
  private const DANGEROUS_PATTERNS = [
    // JavaScript URLs.
    '/javascript\s*:/i',
    // VBScript URLs.
    '/vbscript\s*:/i',
    // IE expression() function.
    '/expression\s*\(/i',
    // IE behavior property.
    '/behavior\s*:/i',
    // Mozilla binding.
    '/-moz-binding\s*:/i',
    // Data URLs with scripts (but allow data: images).
    '/url\s*\(\s*["\']?\s*data\s*:\s*(?!image\/)/i',
    // A whole external @import statement, in every spelling: url(…) or a
    // quoted string, with http:, https: or a protocol-relative `//`. The
    // statement goes up to its `;`, so no broken prelude is left behind to
    // swallow the author's next rule. Relative imports and `url(https://…)`
    // in a property (an ordinary background image) are left alone. Hygiene
    // for a user who can already inject JS; InjectorSanitizerTest pins it.
    '/@import\s+(?:url\s*\(\s*)?["\']?\s*(?:https?:)?\/\/[^;{}]*;?/i',
    // HTML comments that might break out.
    '/<!--/i',
    '/-->/i',
    // Script tags (shouldn't be in CSS but just in case).
    '/<\s*script/i',
    '/<\s*\/\s*script/i',
    // Style tags that could break out of inline style.
    '/<\s*style/i',
    '/<\s*\/\s*style/i',
  ];

  /**
   * {@inheritdoc}
   */
  public function sanitizeCss(string $css): string {
    if (empty($css)) {
      return '';
    }

    // Remove null bytes first: a null byte is not whitespace, so `\s*` never
    // matches one and `<\0/style>` would slip past the `</style` pattern and
    // become a live `</style>` once stripped. The result is Markup::create()d
    // into a <style> tag by InjectorAttacher, so order is the guard.
    $css = str_replace("\0", '', $css);

    // Remove dangerous patterns until the string stops changing: deleting a
    // match can join its neighbors into a fresh instance of the pattern
    // (`</sty</stylele>` becomes `</style>`), and preg_replace() does not
    // rescan its own replacements. At the fixed point no pattern matches, so
    // no breakout token is present. It terminates because every pattern
    // replaces with '', so each pass changes nothing or shortens the string.
    do {
      $previous = $css;
      foreach (self::DANGEROUS_PATTERNS as $pattern) {
        $css = preg_replace($pattern, '', $css) ?? $css;
      }
    } while ($css !== $previous);

    // Normalize line endings.
    $css = str_replace(["\r\n", "\r"], "\n", $css);

    return $css;
  }

  /**
   * {@inheritdoc}
   */
  public function compressCss(string $css): string {
    if (empty($css)) {
      return '';
    }

    // Remove CSS comments.
    $css = preg_replace('/\/\*[\s\S]*?\*\//', '', $css) ?? $css;

    // Remove multiple spaces.
    $css = preg_replace('/\s+/', ' ', $css) ?? $css;

    // Remove spaces around the delimiters where whitespace carries no meaning.
    // Not around `:`, `>`, `+`, `~`, `(` or `)`, where a space is syntax
    // (`calc(1px + 2px)`, `and (min-width...)`, `:is(a) b`, `a :hover`).
    $css = preg_replace('/\s*([{};,])\s*/', '$1', $css) ?? $css;

    // Remove last semicolon before closing brace.
    $css = preg_replace('/;+}/', '}', $css) ?? $css;

    // Remove newlines and trim.
    $css = str_replace(["\n", "\r"], '', $css);
    $css = trim($css);

    return $css;
  }

  /**
   * {@inheritdoc}
   */
  public function processCss(string $css): string {
    // Compress first, sanitize last: the order is the guarantee. The
    // sanitizeCss() fixed point holds only for its own output, and
    // compressCss() strips CSS comments, which can join fragments into a live
    // pattern (removing the comment from `</sty/*z*/le>` rebuilds `</style>`).
    // Nothing runs after the fixed point, so a future edit to compressCss
    // cannot reopen this. Newline splicing is not a bypass: compressCss()
    // turns whitespace runs into a space before deleting newlines. The test
    // class holds the split vectors verbatim.
    $css = $this->compressCss($css);
    $css = $this->sanitizeCss($css);
    return $css;
  }

}
