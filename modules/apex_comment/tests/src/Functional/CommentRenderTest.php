<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Functional;

use Behat\Mink\Element\NodeElement;
use Drupal\comment\CommentInterface;
use Drupal\comment\Tests\CommentTestTrait;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: nine settings whose only proof is assembled markup.
 *
 * `apex_comment` renders nothing itself: it preprocesses two theme hooks and
 * hands variables to templates in `apex_theme`. Only a full page render
 * reaches the last link (template branches on the variable).
 *
 * Visibility flags use the `is not defined or var` idiom, not
 * `|default(true)`, which treats FALSE as empty. `heading_first` moves the
 * `<h*>` into a different template branch, so the two orders differ
 * structurally.
 *
 * Known gaps: `getReplyCount()` costs one query per comment and no template
 * prints the result (see `testTheReplyCountIsComputedAndThenPrintedNowhere()`);
 * `show_picture` is excluded from the visibility sweep because `user_picture`
 * is absent on the test profile, and is covered at the variable layer by
 * `testTheHiddenPictureToggleStillReachesTheTemplate()`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_comment')]
#[RunTestsInSeparateProcesses]
final class CommentRenderTest extends ApexThemeBrowserTestBase {

  use CommentTestTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_comment', 'comment', 'node', 'history'];

  /**
   * The node the comments hang off.
   */
  private NodeInterface $node;

  /**
   * The comment under test.
   */
  private CommentInterface $comment;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->addDefaultCommentField('node', 'article');

    $this->node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'A node with comments',
    ]);

    $this->comment = $this->createComment('The first comment');

    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'access comments',
      'post comments',
      'skip comment approval',
    ]));
  }

  /**
   * A comment renders through the APEX template, not core's.
   *
   * `preprocessComment()` returns early on a non-APEX theme and core's
   * template would still render; only the APEX class names show the module ran.
   */
  public function testACommentRendersThroughTheApexTemplate(): void {
    $this->drupalGet($this->node->toUrl());

    $article = $this->commentElement();
    $this->assertStringContainsString(
      'apex-clear',
      (string) $article->getAttribute('class'),
    );
    $this->assertNotNull($article->find('css', 'header.apex-comment__header'));
    $this->assertNotNull($article->find('css', 'footer.apex-comment__footer'));
    $this->assertSame(
      (string) $this->comment->id(),
      $article->getAttribute('data-comment-id'),
    );
  }

  /**
   * By default the subject heading is emitted before the author header.
   *
   * Screen reader users navigate by heading, so it must come first in document
   * order; comparing source offsets asserts the document, not CSS.
   */
  public function testTheHeadingIsEmittedBeforeTheHeaderByDefault(): void {
    $this->drupalGet($this->node->toUrl());

    $this->assertSession()->elementExists(
      'css',
      'article.apex-comment--heading-first',
    );
    $this->assertLessThan(
      $this->offsetOf('class="apex-comment__header"'),
      $this->offsetOf('apex-comment__title'),
      'The heading is no longer emitted before the author header.',
    );
  }

  /**
   * Switching author-first on moves the heading after the header.
   *
   * The setting picks a different template branch, so the class and the
   * document order must move together.
   */
  public function testAuthorFirstMovesTheHeadingAfterTheHeader(): void {
    $this->setSetting('comment__author_first_on', TRUE);
    $this->drupalGet($this->node->toUrl());

    $this->assertSession()->elementExists(
      'css',
      'article.apex-comment--heading-after',
    );
    $this->assertSession()->elementNotExists(
      'css',
      'article.apex-comment--heading-first',
    );
    $this->assertGreaterThan(
      $this->offsetOf('class="apex-comment__header"'),
      $this->offsetOf('apex-comment__title'),
      'The heading did not move after the author header.',
    );
  }

  /**
   * The heading tag setting picks the element the subject is wrapped in.
   *
   * Asserted in both orders: the author-first branch is a separate copy of
   * the template lines and could drift on its own.
   */
  public function testTheHeadingTagFollowsTheSetting(): void {
    foreach (['h2', 'h5'] as $tag) {
      foreach ([FALSE, TRUE] as $authorFirst) {
        $this->setSetting('comment__title_tag', $tag);
        $this->setSetting('comment__author_first_on', $authorFirst);
        $this->drupalGet($this->node->toUrl());

        $this->assertSession()->elementExists(
          'css',
          $tag . '.apex-comment__title',
        );
      }
    }
  }

  /**
   * The heading id is the one aria-labelledby points at.
   *
   * `title_id` is consumed twice in the template (heading id and article);
   * a mismatch would label the article by a missing element, invisibly.
   */
  public function testTheHeadingIdIsWhatAriaLabelledbyPointsAt(): void {
    $this->drupalGet($this->node->toUrl());

    $article = $this->commentElement();
    $labelledBy = (string) $article->getAttribute('aria-labelledby');
    $this->assertSame(
      'comment-' . $this->comment->id() . '-title',
      $labelledBy,
    );
    $this->assertNotNull(
      $article->find('css', '#' . $labelledBy . '.apex-comment__title'),
      'aria-labelledby names an element the template never emits.',
    );
  }

  /**
   * Each visibility toggle really removes the element it names.
   *
   * Each pass asserts the element is present first, so a selector that
   * stopped matching cannot pass as a working toggle. `show_picture` is
   * absent (see the class docblock).
   */
  public function testEachVisibilityToggleRemovesItsElement(): void {
    // A list of pairs, to avoid the recursive-domain-guard sniff.
    $cases = [
      ['comment__show_author_on', '.apex-comment__author'],
      ['comment__show_date_on', 'time.apex-comment__time'],
      ['comment__show_permalink_on', '.apex-comment__permalink'],
      ['comment__show_new_indicator_on', 'mark.apex-comment-new'],
    ];

    foreach ($cases as [$setting, $selector]) {
      $this->setSetting($setting, TRUE);
      $this->drupalGet($this->node->toUrl());
      $this->assertSession()->elementExists('css', $selector);

      $this->setSetting($setting, FALSE);
      $this->drupalGet($this->node->toUrl());
      $this->assertSession()->elementNotExists('css', $selector);

      $this->setSetting($setting, TRUE);
    }
  }

  /**
   * The "new" badge is suppressed when core's history module is not installed.
   *
   * `history` is in `$modules` so the sweep can prove the toggle: the
   * template emits the `<mark>` with core's `hidden` class, which only
   * `history/js/comment-new-indicator.js` (attached by
   * `HistoryHooks::commentView()`) removes. Uninstalling it here shows the
   * module, not the setting, decided the absence.
   */
  public function testTheNewIndicatorIsSuppressedWithoutTheHistoryModule(): void {
    $this->setSetting('comment__show_new_indicator_on', TRUE);
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementExists('css', 'mark.apex-comment-new');

    \Drupal::service('module_installer')->uninstall(['history']);
    $this->rebuildContainer();

    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementNotExists('css', 'mark.apex-comment-new');
    // The comment still renders, and the setting was never touched.
    $this->assertSession()->elementExists('css', '.apex-comment__header');
    $this->assertTrue((bool) $this->config('apex_theme.settings')
      ->get('comment__show_new_indicator_on'));
  }

  /**
   * The picture toggle is proved at the variable, not the markup.
   *
   * There is no `user_picture` field on this profile, so the template's
   * `show_picture and user_picture` guard is FALSE regardless; this catches a
   * toggle that stopped being read.
   */
  public function testTheHiddenPictureToggleStillReachesTheTemplate(): void {
    $preprocessor = \Drupal::service('apex_comment.preprocessor');

    $this->setSetting('comment__show_picture_on', FALSE);
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementNotExists('css', '.apex-comment__picture');
    $this->assertFalse($preprocessor->getDisplaySettings()['show_picture']);

    $this->setSetting('comment__show_picture_on', TRUE);
    $this->drupalGet($this->node->toUrl());
    $this->assertTrue($preprocessor->getDisplaySettings()['show_picture']);
  }

  /**
   * The date is rendered in the selected format, and stamped in ISO 8601.
   *
   * The human string follows the setting; the `datetime` attribute is always
   * machine-readable 'c'.
   */
  public function testTheDateIsRenderedInTheSelectedFormat(): void {
    $this->setSetting('comment__date_format', 'long');
    $this->drupalGet($this->node->toUrl());

    $created = (int) $this->comment->getCreatedTime();
    $formatter = \Drupal::service('date.formatter');

    $time = $this->commentElement()->find('css', 'time.apex-comment__time');
    $this->assertNotNull($time);
    $this->assertSame(
      $formatter->format($created, 'long'),
      trim($time->getText()),
    );
    $this->assertSame(
      $formatter->format($created, 'custom', 'c'),
      $time->getAttribute('datetime'),
    );
  }

  /**
   * The relative option renders an interval, not a date.
   *
   * `apex_relative` is a sentinel the preprocessor handles before
   * `DateFormatter::format()`; without it core silently falls back to a date.
   */
  public function testTheRelativeFormatRendersAnIntervalNotADate(): void {
    $this->setSetting('comment__date_format', 'apex_relative');
    $this->drupalGet($this->node->toUrl());

    $time = $this->commentElement()->find('css', 'time.apex-comment__time');
    $this->assertNotNull($time);

    $text = trim($time->getText());
    $this->assertStringEndsWith('ago', $text);
    $this->assertNotSame(
      \Drupal::service('date.formatter')->format(
        (int) $this->comment->getCreatedTime(),
        'medium',
      ),
      $text,
    );
  }

  /**
   * The form position setting moves the add-comment form across the list.
   *
   * Read by the field preprocessor, not the comment one. Asserted by source
   * offset because both branches emit the same form.
   */
  public function testTheFormPositionMovesTheAddCommentForm(): void {
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementExists('css', '.apex-comment-add--before');
    $this->assertLessThan(
      $this->offsetOf('apex-comment__header'),
      $this->offsetOf('apex-comment-add--before'),
      'The form claims to be before the comments but is not.',
    );

    $this->setSetting('comment__form_position', 'after');
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementExists('css', '.apex-comment-add--after');
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-comment-add--before',
    );
    $this->assertGreaterThan(
      $this->offsetOf('apex-comment__header'),
      $this->offsetOf('apex-comment-add--after'),
      'The form claims to be after the comments but is not.',
    );
  }

  /**
   * The comment library is attached where comments render, and only there.
   *
   * The library is attached from the field template behind
   * `comments or comment_form` and `apex_modules.apex_comment`. The front page
   * is the negative: an attach moved to `page_attachments` would fail here.
   */
  public function testTheCommentLibraryIsAttachedOnlyWhereCommentsRender(): void {
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->responseContains('apex-comments.css');
    $this->assertSession()->responseContains('apex-comments.js');

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains('apex-comments.css');
  }

  /**
   * The reply count is computed correctly and printed nowhere.
   *
   * No template prints it, so the query is pure cost; this goes red when
   * `getReplyCount()` is deleted or a template starts using it.
   */
  public function testTheReplyCountIsComputedAndThenPrintedNowhere(): void {
    $reply = $this->createComment('A reply', (int) $this->comment->id());
    $this->assertNotNull($reply->id());

    $preprocessor = \Drupal::service('apex_comment.preprocessor');
    $this->assertSame(1, $preprocessor->getReplyCount($this->comment));
    $this->assertSame(0, $preprocessor->getReplyCount($reply));

    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->elementExists('css', 'article.js-comment');
    $this->assertSession()->responseNotContains('replies_count');
    $this->assertSession()->responseNotContains('apex-comment__replies');
  }

  /**
   * A theme that is not APEX-based gets core's markup, untouched.
   *
   * Both hooks open with the `isApexBasedTheme()` guard, and
   * `hook_preprocess_comment()` fires for every theme.
   */
  public function testANonApexThemeGetsCoreCommentMarkupUntouched(): void {
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The first comment');
    $this->assertSession()->elementNotExists(
      'css',
      '.apex-comment__header',
    );
    $this->assertSession()->responseNotContains('apex-comments.css');
  }

  /**
   * The rendered page is invalidated when the theme settings change.
   *
   * Both preprocessors apply a `config:<theme>.settings` tag and `theme`
   * context. The tag is not attributed to `apex_comment` (several modules add
   * it); every other test here depends on the page carrying it.
   */
  public function testTheRenderedPageCarriesTheThemeSettingsCacheTag(): void {
    $this->drupalGet($this->node->toUrl());

    $tags = explode(
      ' ',
      (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Tags'),
    );
    $this->assertContains('config:apex_theme.settings', $tags);
  }

  /**
   * Creates a published comment on the test node.
   *
   * @param string $subject
   *   The comment subject, also used as the body.
   * @param int|null $parentId
   *   (optional) The parent comment id, for a threaded reply.
   *
   * @return \Drupal\comment\CommentInterface
   *   The saved comment.
   */
  private function createComment(
    string $subject,
    ?int $parentId = NULL,
  ): CommentInterface {
    $values = [
      'entity_id' => $this->node->id(),
      'entity_type' => 'node',
      'field_name' => 'comment',
      'comment_type' => 'comment',
      'subject' => $subject,
      'comment_body' => ['value' => $subject, 'format' => 'plain_text'],
      'status' => 1,
      'uid' => 0,
      'name' => 'A commenter',
    ];
    if ($parentId !== NULL) {
      $values['pid'] = $parentId;
    }

    $comment = \Drupal::entityTypeManager()
      ->getStorage('comment')
      ->create($values);
    $comment->save();

    return $comment;
  }

  /**
   * Returns the rendered comment article, failing if it is absent.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The comment's `<article>` element.
   */
  private function commentElement(): NodeElement {
    $element = $this->getSession()->getPage()->find(
      'css',
      'article[data-comment-id="' . $this->comment->id() . '"]',
    );
    $this->assertNotNull(
      $element,
      'The comment did not render through the APEX template.',
    );

    return $element;
  }

  /**
   * Returns the byte offset of a fragment in the response, failing if absent.
   *
   * @param string $fragment
   *   The literal markup fragment to locate.
   *
   * @return int
   *   Its offset in the response body.
   */
  private function offsetOf(string $fragment): int {
    $offset = strpos($this->getSession()->getPage()->getContent(), $fragment);
    $this->assertNotFalse(
      $offset,
      sprintf('"%s" is not in the response at all.', $fragment),
    );

    return (int) $offset;
  }

  /**
   * Saves one apex_theme setting and clears what a re-request would reuse.
   *
   * @param string $key
   *   The setting key.
   * @param mixed $value
   *   The value to store.
   */
  private function setSetting(string $key, mixed $value): void {
    $this->config('apex_theme.settings')->set($key, $value)->save();
  }

}
