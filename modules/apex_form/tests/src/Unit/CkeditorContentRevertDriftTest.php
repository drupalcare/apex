<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the stylesheet that hands editor content back to the theme.
 *
 * CKEditor 5's content styles are un-layered, so on the front-end editor its
 * blockquote, table, hr, code and pre rules beat apex_theme's
 * `@layer apex.base` rules at any specificity. apex_form cancels them with an
 * un-layered stylesheet whose every value is `revert-layer`, which rolls each
 * property back to the layered rules (owner, 2026-10-07, step 1b). Four facts
 * keep that working and keep it from turning into a second theme:
 *
 * - (a) The file is un-layered and its head comment says why.
 * - (b) Every declaration in it is `revert-layer`: no color, size or other
 *   value of its own (rules 31 and 34).
 * - (c) It reverts exactly the properties in self::CONTRACT, on exactly those
 *   selectors, every one under `.apex-page .ck-content`.
 * - (d) CKEditor's build still declares each property it cancels, on the
 *   element named. An upgrade that drops or renames a rule turns a revert
 *   inert; an upgrade that adds one is caught by CkeditorContentElementsTest
 *   in a browser.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
final class CkeditorContentRevertDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * The revert stylesheet, relative to the module.
   */
  private const STYLESHEET = '/css/components/apex-form-ckeditor5-content.css';

  /**
   * CKEditor 5's content stylesheet: Drupal 11's per-plugin builds, or 12's.
   */
  private const CKEDITOR_BUILDS = [
    '/assets/vendor/ckeditor5',
    '/assets/vendor/ckeditor5/ckeditor5.css',
  ];

  /**
   * Each reverted property, and the CKEditor declaration it cancels.
   *
   * Keyed by the rule's selector list as written in the stylesheet, then by
   * the property reverted there. The value lists `[CKEditor selector,
   * CKEditor property]` pairs, at least one per property. A logical property
   * cancels its physical counterparts: stylelint refuses physical ones.
   */
  private const CONTRACT = [
    '.apex-page .ck-content blockquote, .apex-page .ck-content[dir="rtl"] blockquote' => [
      'border-inline' => [
        ['.ck-content blockquote', 'border-left'],
        ['.ck-content[dir=rtl] blockquote', 'border-right'],
      ],
      'font-style' => [['.ck-content blockquote', 'font-style']],
      'margin-inline' => [['.ck-content blockquote', 'margin-left']],
      'overflow' => [['.ck-content blockquote', 'overflow']],
      'padding-inline' => [['.ck-content blockquote', 'padding-left']],
    ],
    '.apex-page .ck-content code' => [
      'background' => [
        ['.ck-content code', 'background-color'],
        ['.ck-content pre code', 'background'],
      ],
      'border-radius' => [['.ck-content code', 'border-radius']],
      'padding' => [['.ck-content code', 'padding']],
    ],
    '.apex-page .ck-content pre' => [
      'background' => [['.ck-content pre', 'background']],
      'border' => [['.ck-content pre', 'border']],
      'border-radius' => [['.ck-content pre', 'border-radius']],
      'color' => [['.ck-content pre', 'color']],
      'direction' => [['.ck-content pre', 'direction']],
      'font-style' => [['.ck-content pre', 'font-style']],
      'min-width' => [['.ck-content pre', 'min-width']],
      'padding' => [['.ck-content pre', 'padding']],
      'tab-size' => [['.ck-content pre', 'tab-size']],
      'text-align' => [['.ck-content pre', 'text-align']],
      'white-space' => [['.ck-content pre', 'white-space']],
    ],
    '.apex-page .ck-content hr' => [
      'background' => [['.ck-content hr', 'background']],
      'border' => [['.ck-content hr', 'border']],
      'height' => [['.ck-content hr', 'height']],
      'margin' => [['.ck-content hr', 'margin']],
    ],
    '.apex-page .ck-content figure.table:not(.layout-table)' => [
      'display' => [['.ck-content figure.table:not(.layout-table)', 'display']],
      'height' => [['.ck-content figure.table:not(.layout-table)', 'height']],
      'margin' => [['.ck-content .table:not(.layout-table)', 'margin']],
      'width' => [['.ck-content figure.table:not(.layout-table)', 'width']],
    ],
    '.apex-page .ck-content figure.table:not(.layout-table) > table' => [
      'border' => [['.ck-content figure.table:not(.layout-table)>table', 'border']],
      'border-collapse' => [['.ck-content figure.table:not(.layout-table)>table', 'border-collapse']],
      'border-spacing' => [['.ck-content figure.table:not(.layout-table)>table', 'border-spacing']],
      'height' => [['.ck-content figure.table:not(.layout-table)>table', 'height']],
      'width' => [['.ck-content figure.table:not(.layout-table)>table', 'width']],
    ],
    '.apex-page .ck-content figure.table:not(.layout-table) :is(td, th)' => [
      'border' => [['.ck-content figure.table:not(.layout-table)>table>tbody>tr>td', 'border']],
      'min-width' => [['.ck-content figure.table:not(.layout-table)>table>tbody>tr>td', 'min-width']],
      'overflow-wrap' => [['.ck-content .table td', 'overflow-wrap']],
      'padding' => [['.ck-content figure.table:not(.layout-table)>table>tbody>tr>td', 'padding']],
      'text-align' => [['.ck-content[dir=ltr] .table th', 'text-align']],
    ],
    // Header cells only: a data cell's background is CKEditor's focus state.
    '.apex-page .ck-content figure.table:not(.layout-table) th' => [
      'background' => [['.ck-content figure.table:not(.layout-table)>table>thead>tr>th', 'background']],
      'font-weight' => [['.ck-content figure.table:not(.layout-table)>table>thead>tr>th', 'font-weight']],
    ],
    '.apex-page .ck-content figure.table:not(.layout-table) > table > caption, .apex-page .ck-content figure.table:not(.layout-table) > figcaption' => [
      'background-color' => [['.ck-content figure.table>table>caption', 'background-color']],
      'caption-side' => [['.ck-content figure.table>table>caption', 'caption-side']],
      'color' => [['.ck-content figure.table>table>caption', 'color']],
      'display' => [['.ck-content figure.table>table>caption', 'display']],
      'font-size' => [['.ck-content figure.table>table>caption', 'font-size']],
      'overflow-wrap' => [['.ck-content figure.table>table>caption', 'overflow-wrap']],
      'padding' => [['.ck-content figure.table>table>caption', 'padding']],
      'text-align' => [['.ck-content figure.table>table>caption', 'text-align']],
      'word-break' => [['.ck-content figure.table>table>caption', 'word-break']],
    ],
    '.apex-page .ck-content .image > figcaption' => [
      'background-color' => [['.ck-content .image>figcaption', 'background-color']],
      'break-before' => [['.ck-content .image>figcaption', 'break-before']],
      'caption-side' => [['.ck-content .image>figcaption', 'caption-side']],
      'color' => [['.ck-content .image>figcaption', 'color']],
      'display' => [['.ck-content .image>figcaption', 'display']],
      'font-size' => [['.ck-content .image>figcaption', 'font-size']],
      'overflow-wrap' => [['.ck-content .image>figcaption', 'overflow-wrap']],
      'padding' => [['.ck-content .image>figcaption', 'padding']],
      'word-break' => [['.ck-content .image>figcaption', 'word-break']],
    ],
  ];

  /**
   * Fact (a): no layer, and the head comment says why.
   */
  public function testTheFileIsUnlayeredAndSaysWhy(): void {
    $css = $this->read(dirname(__DIR__, 3) . self::STYLESHEET);
    $this->assertDoesNotMatchRegularExpression('/@layer\b/', (string) preg_replace('#/\*.*?\*/#s', '', $css), 'The revert stylesheet sits in a layer; revert-layer there cannot reach CKEditor\'s un-layered rules.');
    preg_match('#^\s*/\*.*?\*/#s', $css, $head);
    $this->assertNotEmpty($head, 'The stylesheet has no head comment.');
    // The same reason test scripts/apex-validation/check-cascade-layers.py
    // applies to un-layered files.
    $this->assertMatchesRegularExpression('/un-?layer|no @layer|not layered|outside the layer|deliberately un|cascade layer/i', $head[0]);
  }

  /**
   * Facts (b) and (c): only revert-layer, exactly the contract.
   */
  public function testItRevertsExactlyTheContract(): void {
    $found = [];
    $declarations = 0;
    foreach ($this->rules($this->stylesheet()) as [$selector, $body]) {
      $selector = $this->normalize($selector);
      foreach (array_filter(array_map('trim', explode(';', $body))) as $declaration) {
        $declarations++;
        [$property, $value] = array_map('trim', explode(':', $declaration, 2)) + [1 => ''];
        $this->assertSame('revert-layer', $value, sprintf(
          '`%s { %s }` sets a value of its own. This file may only hand '
          . 'properties back to the theme (rules 31 and 34).',
          $selector,
          $declaration,
        ));
        // Top-level commas only: `:is(ol, ul)` is one selector.
        foreach (preg_split('/,(?![^()]*\))/', $selector) ?: [] as $one) {
          $this->assertStringStartsWith('.apex-page .ck-content', trim($one), 'Every selector must stay inside the front-end editor content.');
        }
        $found[$selector][] = $property;
      }
    }
    // Control: the scan read the declarations.
    $this->assertGreaterThan(30, $declarations);

    $expected = array_map(static fn (array $properties): array => array_keys($properties), self::CONTRACT);
    foreach ([&$found, &$expected] as &$map) {
      ksort($map);
      foreach ($map as &$properties) {
        sort($properties);
      }
    }
    unset($map, $properties);
    $this->assertSame($expected, $found);
  }

  /**
   * Fact (d): CKEditor still declares every property cancelled.
   */
  public function testEveryRevertCancelsRealCkeditorDeclaration(): void {
    $build = $this->ckeditorRules();
    // Control: the build parse sees CKEditor's content rules.
    $this->assertGreaterThan(20, count($build));

    foreach (self::CONTRACT as $selector => $properties) {
      foreach ($properties as $property => $sources) {
        foreach ($sources as [$ckSelector, $ckProperty]) {
          $hit = FALSE;
          foreach ($build as [$ruleSelector, $body]) {
            $selectors = array_map('trim', explode(',', $ruleSelector));
            if (in_array($ckSelector, $selectors, TRUE)
              && preg_match('/(?:^|;)\s*' . preg_quote($ckProperty, '/') . '\s*:/', $body)) {
              $hit = TRUE;
              break;
            }
          }
          $this->assertTrue($hit, sprintf(
            'CKEditor no longer declares `%s { %s }`, which `%s { %s: '
            . 'revert-layer }` cancels. Drop the revert, or point it at the '
            . 'rule that replaced it.',
            $ckSelector,
            $ckProperty,
            $selector,
            $property,
          ));
        }
      }
    }
  }

  /**
   * Splits a comment-free stylesheet into innermost rules.
   *
   * @param string $css
   *   A stylesheet without comments.
   *
   * @return list<array{0: string, 1: string}>
   *   Selector and body pairs.
   */
  private function rules(string $css): array {
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER);
    return array_map(static fn (array $m): array => [$m[1], $m[2]], $matches);
  }

  /**
   * Collapses whitespace in a selector list to single spaces.
   *
   * @param string $selector
   *   A selector list.
   *
   * @return string
   *   The selector list, one space between parts.
   */
  private function normalize(string $selector): string {
    return trim((string) preg_replace('/\s+/', ' ', $selector));
  }

  /**
   * Reads the revert stylesheet without comments.
   *
   * @return string
   *   The stylesheet.
   */
  private function stylesheet(): string {
    $css = $this->read(dirname(__DIR__, 3) . self::STYLESHEET);
    return (string) preg_replace('#/\*.*?\*/#s', '', $css);
  }

  /**
   * Reads every `.ck-content` rule from this checkout's CKEditor build.
   *
   * @return list<array{0: string, 1: string}>
   *   Selector and body pairs.
   */
  private function ckeditorRules(): array {
    $file = (new \ReflectionClass(\Drupal::class))->getFileName();
    $this->assertIsString($file);
    // core/lib/Drupal.php.
    $core = dirname($file, 2);
    $sources = [];
    // Drupal 12 ships one stylesheet; Drupal 11 inlines each plugin's styles
    // in its own build file.
    $onDrupal12 = file_exists($core . self::CKEDITOR_BUILDS[1]);
    if ($onDrupal12) {
      $sources[] = $this->read($core . self::CKEDITOR_BUILDS[1]);
    }
    else {
      $this->assertDirectoryExists($core . self::CKEDITOR_BUILDS[0]);
      $files = self::sourceTreeWalker($core . self::CKEDITOR_BUILDS[0]);
      foreach ($files as $path) {
        if ($path instanceof \SplFileInfo && $path->getExtension() === 'js') {
          $sources[] = $this->read($path->getPathname());
        }
      }
    }

    $rules = [];
    foreach ($sources as $source) {
      if (!$onDrupal12) {
        // Drupal 11's builds are JS strings of flat rules.
        preg_match_all('/([^{}"\'`]*\.ck-content[^{}"\'`]*)\{([^{}]*)\}/', $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
          $rules[] = [trim($m[1]), $m[2]];
        }
        continue;
      }
      // Drupal 12's stylesheet nests rules (`.ck-content pre{...& code{...}}`),
      // which a flat `{...}` match drops, with the rule that holds them.
      foreach ($this->flatten($source) as $rule) {
        if (str_contains($rule[0], '.ck-content')) {
          $rules[] = $rule;
        }
      }
    }
    return $rules;
  }

  /**
   * Flattens a stylesheet with native CSS nesting into selector/body pairs.
   *
   * A nested rule takes its parent's selector: `&` is replaced by it, and a
   * selector without `&` becomes a descendant of it. At-rule preludes
   * (`@media`) are looked through. A body holds only a rule's own
   * declarations, so a parent and its nested rules are listed separately.
   *
   * @param string $css
   *   A stylesheet.
   * @param string $parent
   *   The enclosing rule's selector, empty at the top level.
   *
   * @return list<array{0: string, 1: string}>
   *   Resolved selector and own-declarations pairs.
   */
  private function flatten(string $css, string $parent = ''): array {
    $rules = [];
    $length = strlen($css);
    $prelude = '';
    $position = 0;
    while ($position < $length) {
      $char = $css[$position];
      if ($char === '{') {
        $depth = 1;
        $end = $position + 1;
        while ($end < $length && $depth > 0) {
          $depth += match ($css[$end]) {
            '{' => 1,
            '}' => -1,
            default => 0,
          };
          $end++;
        }
        $inner = substr($css, $position + 1, $end - $position - 2);
        // Declarations before the nested rule are not part of its selector.
        $semicolon = strrpos($prelude, ';');
        if ($semicolon !== FALSE) {
          $prelude = substr($prelude, $semicolon + 1);
        }
        $selector = trim($prelude);
        if (str_starts_with($selector, '@')) {
          array_push($rules, ...$this->flatten($inner, $parent));
        }
        else {
          $resolved = $this->resolveSelector($selector, $parent);
          array_push($rules, ...$this->flatten($inner, $resolved));
          $rules[] = [$resolved, $this->ownDeclarations($inner)];
        }
        $prelude = '';
        $position = $end;
        continue;
      }
      $prelude .= $char;
      $position++;
    }
    return $rules;
  }

  /**
   * Resolves a nested selector against its parent's.
   *
   * @param string $selector
   *   The selector list as written.
   * @param string $parent
   *   The enclosing selector list, empty at the top level.
   *
   * @return string
   *   The selector list with no `&` left.
   */
  private function resolveSelector(string $selector, string $parent): string {
    if ($parent === '') {
      return $selector;
    }
    $resolved = [];
    foreach (explode(',', $parent) as $outer) {
      foreach (explode(',', $selector) as $inner) {
        $inner = trim($inner);
        $resolved[] = str_contains($inner, '&')
          ? str_replace('&', trim($outer), $inner)
          : trim($outer) . ' ' . $inner;
      }
    }
    return implode(',', $resolved);
  }

  /**
   * Returns a rule body without its nested blocks.
   *
   * @param string $body
   *   The text between a rule's braces.
   *
   * @return string
   *   Its own declarations.
   */
  private function ownDeclarations(string $body): string {
    $own = '';
    $depth = 0;
    foreach (str_split($body) as $char) {
      if ($char === '{') {
        $depth++;
        // The nested rule's selector ran into $own after the last `;`.
        $cut = strrpos($own, ';');
        $own = $cut === FALSE ? '' : substr($own, 0, $cut + 1);
      }
      elseif ($char === '}') {
        $depth--;
      }
      elseif ($depth === 0) {
        $own .= $char;
      }
    }
    return $own;
  }

  /**
   * Reads a file, failing loudly when it is missing.
   *
   * @param string $path
   *   An absolute path.
   *
   * @return string
   *   The contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    return $contents;
  }

}
