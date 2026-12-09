<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit;

use Drupal\apex_table\Service\Table\TableStyleBuilderInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins every content-table rule to one scope: a field, or an editor.
 *
 * Content tables are styled on the page through the field wrapper and in
 * the front-end editor through the field widget's wrapper
 * (TableStyleBuilderInterface::CONTENT_SCOPE). Measured 2026-10-08: the
 * rules named only `.apex-table-content.field`, so a table in the editor
 * had 8px/12px cells at 16px against the page's 12px/16px at 14px. A rule
 * tied to `.field` reaches the page and silently skips the editor, so no
 * content rule may name `.apex-table-content.field` outside the scope.
 * Rules that pair the class with a modifier instead
 * (`.apex-table-content.apex-table--bordered`) never named `.field` and
 * reach both wrappers already; wrapping them would raise their
 * specificity, so they are left as they are.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_table')]
final class ContentTableScopeDriftTest extends UnitTestCase {

  /**
   * The stylesheets holding content-table rules, relative to the module.
   */
  private const STYLESHEETS = [
    '/css/components/apex-table-global.css',
    '/css/components/apex-table-content.css',
  ];

  /**
   * No content-table rule is tied to the page's field wrapper alone.
   */
  public function testEveryContentRuleUsesTheScope(): void {
    $scoped = 0;
    $offenders = [];
    foreach (self::STYLESHEETS as $file) {
      $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 3) . $file));
      $scoped += substr_count($css, TableStyleBuilderInterface::CONTENT_SCOPE);
      $rest = str_replace(TableStyleBuilderInterface::CONTENT_SCOPE, '', $css);
      if (preg_match_all('/\.apex-table-content\.field(?![\w-])[^,{]*/', $rest, $matches)) {
        foreach ($matches[0] as $match) {
          $offenders[] = $file . ': ' . trim($match);
        }
      }
    }

    // Control: the scan reads the rules (42 when this was written).
    $this->assertGreaterThan(30, $scoped, 'Too few content-table rules were read; the scan is not looking at the stylesheets.');
    // Control: the matcher flags the old scope.
    $this->assertSame(1, preg_match('/\.apex-table-content\.field(?![\w-])/', '.apex-page .apex-table-content.field td'));
    // Control: a modifier rule is not an offender.
    $this->assertSame(0, preg_match('/\.apex-table-content\.field(?![\w-])/', '.apex-page .apex-table-content.apex-table--bordered td'));

    $this->assertSame([], $offenders, 'A content-table rule names `.apex-table-content.field` instead of TableStyleBuilderInterface::CONTENT_SCOPE, so it misses the editor: ' . implode(' | ', $offenders));
  }

  /**
   * The scope keeps the specificity of the selector it replaced.
   *
   * `:is()` counts its most specific argument: two classes either way, so
   * no content rule wins or loses against the theme or the other contexts.
   */
  public function testTheScopeKeepsItsSpecificity(): void {
    $this->assertSame(
      '.apex-table-content:is(.field, .' . TableStyleBuilderInterface::EDITOR_CLASS . ')',
      TableStyleBuilderInterface::CONTENT_SCOPE,
    );
    $this->assertMatchesRegularExpression('/^[a-z-]+$/', TableStyleBuilderInterface::EDITOR_CLASS);
  }

}
