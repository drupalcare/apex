<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Shared machinery for pinning the cascade-layer parse-order contract.
 *
 * Drupal renders `html_head` items before the CSS `<link>` tags, so an inline
 * `@layer apex.X{...}` parsed on its own would fix the wrong nested order
 * (`apex.X` at position 0, every other APEX layer in the wrong sequence), and
 * `apex-layers.css` arrives too late to prevent it. So the ladder is declared
 * inline ahead of every inline layered block by
 * `ApexInlineCssInjector::ensureLadder()`, in its own
 * `<style data-apex-layers="ladder">` at `#weight -1000`.
 * `HtmlResponseAttachmentsProcessor::processHtmlHead()` keys its output as
 * `$head[$key] = $data`, collapsing every request into one tag. The honest
 * assertion is therefore the document position of the ladder tag against the
 * module's own tag, not a string prefix on the payload.
 *
 * Shared rather than copied per module: the marker for a module's own tag is
 * supplied by the consuming class and the ordering check lives here once.
 * `self::layerLadder()` asks the injector for the expected prelude, since
 * the ladder has exactly one owner.
 *
 * No lint can replace it: a layered block parsed before its ladder is not a
 * CSS error, and only the precedence between APEX layers silently inverts.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait LadderParseOrderTrait {

  /**
   * The attribute marking the tag that owns the ladder.
   */
  private const LADDER_MARKER = 'data-apex-layers="ladder"';

  /**
   * The cascade ladder as the injector itself emits it.
   *
   * Asked of the injector rather than written out, so it cannot drift from
   * the one owner.
   *
   * @return string
   *   The full `@layer ...;` prelude, including its terminating semicolon.
   */
  private function layerLadder(): string {
    $attachments = [];
    $this->container->get('apex.css.inline_injector')->inject(
      $attachments,
      '.apex-ladder-probe{color:currentColor}',
      'apex_ladder_probe',
      'probe',
      'base',
    );
    $value = (string) $attachments['#attached']['html_head'][0][0]['#value'];

    return substr($value, 0, (int) strpos($value, ';') + 1);
  }

  /**
   * Asserts the ladder tag is present exactly once and carries the ladder.
   *
   * The count matters: "once per response" is core's keying behavior, so a
   * second tag means something hand-rolled an `html_head` entry.
   */
  private function assertLadderDeclaredOnce(): void {
    $ladders = $this->getSession()->getPage()->findAll(
      'css',
      'style[data-apex-layers="ladder"]',
    );
    $this->assertCount(1, $ladders, 'The ladder is declared exactly once.');
    $this->assertStringStartsWith(
      $this->layerLadder(),
      $ladders[0]->getHtml(),
      'The ladder tag does not carry the ladder the injector emits.',
    );
  }

  /**
   * Asserts the ladder tag reaches the document before the given tag.
   *
   * Position in the response body, because that is the order a browser parses
   * them in.
   *
   * @param string $marker
   *   A literal substring identifying the consuming module's own style tag,
   *   normally its data attribute — e.g. `data-apex-width="css"`.
   */
  private function assertLadderPrecedes(string $marker): void {
    $html = $this->getSession()->getPage()->getContent();
    $ladder = strpos($html, self::LADDER_MARKER);
    $block = strpos($html, $marker);

    $this->assertNotFalse($ladder, 'The ladder tag is not in the document.');
    $this->assertNotFalse(
      $block,
      sprintf('No tag matching "%s" is in the document.', $marker),
    );
    $this->assertLessThan(
      $block,
      $ladder,
      'The layered block is parsed before the ladder that orders it.',
    );
  }

}
