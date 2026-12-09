<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The "new" badge has no children to style, and core is why.
 *
 * `themes/apex_theme/templates/content/comment.html.twig` ships the `<mark>`
 * with two spans inside it, and neither can ever paint:
 *
 * - before core decides the comment is new, the mark carries core's `hidden`
 *   class and the whole subtree is `display: none`;
 * - the moment core decides it IS new,
 *   `core/modules/history/js/comment-new-indicator.js:33` runs
 *   `placeholder.textContent = newCommentString`, which replaces every child
 *   with a single text node.
 *
 * The revealed mark has zero children and reads core's lowercase "new", so
 * `.apex-comment-new__dot` and `.apex-comment-new__text` style elements that
 * exist in neither state; this test stops them coming back. The spans are
 * `apex_theme`'s to remove (core's `comment.html.twig:78` ships the mark
 * empty); until then the module declines to style them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_comment')]
final class NewIndicatorMarkupContractTest extends UnitTestCase {

  /**
   * The module ships no rule for a badge child core is going to destroy.
   *
   * The positive control matters more: a grep for absence proves nothing
   * unless the same grep finds `.apex-comment-new` (the mark itself, ours to
   * style).
   */
  public function testNoRuleTargetsTheBadgeChildren(): void {
    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/css/apex-comments.css'
    );

    // Strip comments first: the stylesheet explains the deletion in prose.
    $rules = (string) preg_replace('#/\*.*?\*/#s', '', $css);

    $this->assertStringContainsString(
      '.apex-comment-new',
      $rules,
      'Positive control: the mark itself is still styled by this file.',
    );
    $this->assertStringNotContainsString('.apex-comment-new__dot', $rules);
    $this->assertStringNotContainsString('.apex-comment-new__text', $rules);
  }

}
