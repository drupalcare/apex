<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Functional;

use Drupal\apex_copyright\CopyrightDefaults;
use Drupal\block\Entity\Block;
use Drupal\Tests\apex\Traits\LadderParseOrderTrait;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The collapse breakpoint's dynamic CSS, as it reaches the page head.
 *
 * The collapse breakpoint is the one copyright setting that cannot be a CSS
 * custom property: it is the condition of a media query, and a media query
 * cannot read var(). So ApexCopyrightHooks::pageAttachments() reads the placed
 * block's configuration and injects a <style> tag per response. That whole
 * path — is a block placed, is its layout one that collapses, is the stored
 * value inside its own bounds, does the cascade ladder come first — only
 * exists once a page has been assembled, which is why it is asserted here and
 * not in a Kernel test.
 *
 * A plain BrowserTestBase: the hook keys off the active theme's placed blocks,
 * not off APEX theme detection, so the theme fixture would buy nothing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_copyright')]
#[RunTestsInSeparateProcesses]
final class ApexCopyrightCollapseCssTest extends BrowserTestBase {

  use LadderParseOrderTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'apex_copyright'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The placed Copyright block.
   */
  private Block $block;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->block = $this->drupalPlaceBlock(
      'apex_copyright_block',
      ['region' => 'footer'],
    );
  }

  /**
   * The injected media query tracks the stored breakpoint, and is clamped.
   *
   * The clamp is not belt-and-braces duplication of the form's #min/#max: the
   * form is only one of the ways a value can be stored (config import and a
   * hand-edited block YAML are the others), and an unclamped integer here goes
   * straight into a media query. Both bounds resolve to CopyrightDefaults, so
   * this also pins that the render path reads the same owner as the form.
   */
  public function testCollapseCssTracksTheConfiguredBreakpoint(): void {
    $assert = $this->assertSession();

    // The default layout is inline, so CSS is injected from the start.
    $this->drupalGet('user/login');
    $assert->responseContains('data-apex-copyright="collapse"');
    $assert->responseContains(
      '@media (max-width: ' . CopyrightDefaults::DEFAULT_BREAKPOINT . 'px)',
    );

    // Rule 28: the ladder must reach the document before this block, because
    // html_head is emitted before the <link> that would otherwise declare it.
    // Since 1e7040b48 the ladder is its own tag rather than a prelude inside
    // this one, so the order asserted is the order of the two tags. Its one
    // owner is ApexInlineCssInjector, and a copy here would be the very
    // duplication the cascade-layer lint exists to prevent.
    $this->assertLadderDeclaredOnce();
    $this->assertStringContainsString(
      '@layer apex.components{',
      $this->collapseStyle(),
    );
    $this->assertLadderPrecedes('data-apex-copyright="collapse"');

    // An in-range value is used verbatim, under two-column as well as inline.
    $this->configureBlock([
      'copyright__layout' => 'two-column',
      'copyright__collapse_breakpoint' => 900,
    ]);
    $this->drupalGet('user/login');
    $assert->responseContains('@media (max-width: 900px)');

    // Out of range in either direction falls back to the default rather than
    // clamping to the bound - a stored value that far out is not a near-miss.
    $this->configureBlock([
      'copyright__collapse_breakpoint' => CopyrightDefaults::MAX_BREAKPOINT + 1,
    ]);
    $this->drupalGet('user/login');
    $assert->responseContains(
      '@media (max-width: ' . CopyrightDefaults::DEFAULT_BREAKPOINT . 'px)',
    );

    $this->configureBlock([
      'copyright__collapse_breakpoint' => CopyrightDefaults::MIN_BREAKPOINT - 1,
    ]);
    $this->drupalGet('user/login');
    $assert->responseContains(
      '@media (max-width: ' . CopyrightDefaults::DEFAULT_BREAKPOINT . 'px)',
    );
  }

  /**
   * Nothing is injected when there is no collapsing block on the page.
   *
   * The stacked layout is already vertical, so collapsing it is a no-op; and a
   * disabled block must not leave its media query behind on every response.
   */
  public function testNoCollapseCssWithoutACollapsingBlock(): void {
    $assert = $this->assertSession();

    $this->configureBlock(['copyright__layout' => 'stacked']);
    $this->drupalGet('user/login');
    // Assert the page rendered at all, so "not contains" cannot pass on an
    // error response.
    $assert->statusCodeEquals(200);
    $assert->responseNotContains('data-apex-copyright="collapse"');

    $this->configureBlock(['copyright__layout' => 'inline']);
    $this->block->setStatus(FALSE)->save();
    $this->drupalGet('user/login');
    $assert->statusCodeEquals(200);
    $assert->responseNotContains('data-apex-copyright="collapse"');
  }

  /**
   * Returns the text of the injected collapse <style> tag.
   *
   * @return string
   *   The style element's CSS.
   */
  private function collapseStyle(): string {
    $style = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-copyright="collapse"]',
    );
    $this->assertNotNull($style, 'The collapse style tag is present.');

    return trim($style->getText());
  }

  /**
   * Overwrites the given settings on the placed block and saves it.
   *
   * @param array<string, mixed> $settings
   *   Block plugin settings to change; every other setting is kept.
   */
  private function configureBlock(array $settings): void {
    $this->block
      ->set('settings', $settings + $this->block->get('settings'))
      ->save();
  }

}
