<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\FunctionalJavascript;

use Drupal\comment\CommentInterface;
use Drupal\comment\Tests\CommentTestTrait;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The replies toggle is built by JS, so only a browser can see it at all.
 *
 * `apex-comments.js` appends a toggle button into every parent comment's
 * footer and binds a click listener; none of it exists in a template, so
 * Functional tests cannot see it.
 *
 * The invariant is that it appears once. Drupal's AJAX calls
 * `Drupal.detachBehaviors(el, settings, 'unload')` then `attachBehaviors()`;
 * if `detach()` clears the `once()` marker without removing what `attach()`
 * built, the next attach appends a second toggle while the first button's
 * listener stays live.
 *
 * The first assertion is the control: the count is exactly one before and
 * after the cycle, so a broken selector, missing library or unthreaded
 * fixture cannot pass vacuously.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_comment')]
#[RunTestsInSeparateProcesses]
final class CommentRepliesToggleTest extends ApexThemeWebDriverTestBase {

  use CommentTestTrait;

  /**
   * {@inheritdoc}
   *
   * No `history` here, deliberately: this class touches neither the "new"
   * checkbox nor the badge, and core marks `history` `lifecycle: deprecated`
   * (`core/modules/history/history.info.yml`), so installing it only raises a
   * deprecation.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_comment', 'comment', 'node'];

  /**
   * The node the comments hang off.
   */
  private NodeInterface $node;

  /**
   * The selector for a toggle wrapper the behavior appends.
   */
  private const TOGGLE = '.apex-comment__replies-wrapper';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);
    $this->addDefaultCommentField('node', 'article');

    $this->node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => 'A node with threaded comments',
    ]);

    // The toggle is built only for a comment with replies, so the fixture is
    // threaded; a flat comment would make every assertion pass vacuously.
    $parent = $this->createComment('The parent comment');
    $this->createComment('A reply', (int) $parent->id());
    $this->createComment('Another reply', (int) $parent->id());

    $this->drupalLogin($this->drupalCreateUser(['access comments']));
  }

  /**
   * Detach then attach leaves exactly one toggle, not two.
   */
  public function testDetachRemovesWhatAttachBuilt(): void {
    $this->drupalGet($this->node->toUrl());

    // The behavior ran: `once()` stamps the comments wrapper it claimed.
    $this->assertSession()->waitForElement(
      'css',
      '[data-drupal-selector="comments"][data-once~="apex-comment-replies-toggle"]',
    );

    // Control: the toggle was built at all.
    $this->assertSame(
      1,
      $this->toggleCount(),
      'The behavior did not build exactly one replies toggle, so nothing '
      . 'below is measuring the teardown. Check the fixture is threaded and '
      . 'that apex_comment/comments is attached.',
    );

    // What Drupal's AJAX does around replaced content.
    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');"
      . 'Drupal.attachBehaviors(document.body, drupalSettings);',
    );

    $this->assertSame(
      1,
      $this->toggleCount(),
      'A detach/attach cycle left more than one replies toggle in the '
      . 'footer. detach() cleared the once marker without removing the DOM '
      . 'that attach() built, so the second attach appended another toggle '
      . 'and the first button keeps a live click listener. Same shape as the '
      . 'apex_preloader leak fixed in b288445.',
    );
  }

  /**
   * The toggle still works after a detach/attach cycle.
   *
   * Removing DOM on detach is correct only if the second attach rebinds the
   * listener; this fails if a teardown fix went too far.
   */
  public function testTheRebuiltToggleStillToggles(): void {
    $this->drupalGet($this->node->toUrl());
    $this->assertSession()->waitForElement(
      'css',
      '[data-drupal-selector="comments"][data-once~="apex-comment-replies-toggle"]',
    );

    $this->getSession()->executeScript(
      "Drupal.detachBehaviors(document.body, drupalSettings, 'unload');"
      . 'Drupal.attachBehaviors(document.body, drupalSettings);',
    );

    $button = $this->assertSession()->waitForElement(
      'css',
      self::TOGGLE . ' button',
    );
    $this->assertNotNull($button, 'No toggle button after the cycle.');

    // Replies start visible and the button hides them: `apex-comments.js:82`
    // sets aria-expanded to "true" at build time.
    $this->assertSame(
      'true',
      $button->getAttribute('aria-expanded'),
      'The rebuilt toggle did not start expanded, so the second attach did '
      . 'not build the button the same way the first one did.',
    );

    $button->click();
    $this->assertJsCondition(
      'document.querySelector("' . self::TOGGLE . ' button")'
      . '.getAttribute("aria-expanded") === "false"',
      5000,
      'Clicking the rebuilt toggle did nothing, so the teardown removed the '
      . 'listener and the second attach never rebound one. That is the '
      . 'failure mode of fixing the leak by removing too much.',
    );
  }

  /**
   * The toggle paints no fill, so its text is the region text, not a button's.
   *
   * The theme's button rule colors every button `--r-button-text`, which a
   * scheme picks against `--r-button-background`. The toggle is transparent,
   * so that color landed on the region ground: measured white on near-white.
   * The fixture gives the button text, the link hover and the menu hover text
   * three distinct values; with the theme defaults they all equal the region
   * text and every assertion here would pass vacuously.
   */
  public function testTheToggleTakesTheRegionTextNotTheButtonText(): void {
    $this->drupalGet($this->node->toUrl());
    $button = $this->assertSession()->waitForElement(
      'css',
      self::TOGGLE . ' button',
    );
    $this->assertNotNull($button, 'The behavior built no replies toggle.');

    $read = <<<'JS'
      (() => {
        const b = document.querySelector('.apex-comment__replies-wrapper button');
        const probe = document.createElement('span');
        probe.style.color = 'var(--r-text)';
        b.parentElement.append(probe);
        const ring = document.createElement('span');
        ring.style.color = 'var(--apex-focus-ring-color)';
        b.append(ring);
        const out = {
          color: getComputedStyle(b).color,
          fill: getComputedStyle(b.querySelector('svg')).fill,
          regionText: getComputedStyle(probe).color,
          ring: getComputedStyle(ring).color,
        };
        probe.remove();
        ring.remove();
        return JSON.stringify(out);
      })()
      JS;

    $this->getSession()->executeScript(
      "const w = document.querySelector('[data-drupal-selector=\"comments\"]');"
      . "w.style.setProperty('--r-button-text', 'rgb(1, 2, 3)');"
      . "w.style.setProperty('--r-button-text-hover', 'rgb(1, 2, 3)');"
      . "w.style.setProperty('--r-link-hover', 'rgb(7, 8, 9)');"
      . "w.style.setProperty('--r-menu-text-hover', 'rgb(4, 5, 6)');",
    );

    $rest = json_decode((string) $this->getSession()->evaluateScript($read), TRUE);
    $this->assertNotSame(
      'rgb(1, 2, 3)',
      $rest['regionText'],
      'The probe resolved --r-text to the planted button text, so the '
      . 'comparison below cannot tell the two apart.',
    );
    $this->assertSame(
      $rest['regionText'],
      $rest['color'],
      'The transparent replies toggle does not take the region text. With '
      . 'no color of its own it inherits the button text, chosen for a '
      . 'filled button, and can vanish on the region ground.',
    );
    $this->assertSame($rest['color'], $rest['fill'], 'The toggle icon does not follow its label color.');
    $this->assertSame(
      $rest['regionText'],
      $rest['ring'],
      'The focus ring is drawn outside the transparent toggle, on the region '
      . 'ground, so it must be the region text.',
    );

    // :focus pairs the text with --r-menu-background-hover, so it takes that
    // ground's own text, never --r-link-hover.
    $this->getSession()->executeScript(
      "document.querySelector('" . self::TOGGLE . " button').focus();",
    );
    $focused = json_decode((string) $this->getSession()->evaluateScript($read), TRUE);
    $this->assertSame(
      'rgb(4, 5, 6)',
      $focused['color'],
      'The focused toggle does not take --r-menu-text-hover, the text paired '
      . 'with the --r-menu-background-hover ground it paints.',
    );
    $this->assertSame($focused['color'], $focused['fill'], 'The focused toggle icon does not follow its label.');
  }

  /**
   * How many toggle wrappers are in the document right now.
   *
   * @return int
   *   The count.
   */
  private function toggleCount(): int {
    return (int) $this->getSession()->evaluateScript(
      'document.querySelectorAll("' . self::TOGGLE . '").length',
    );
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

}
