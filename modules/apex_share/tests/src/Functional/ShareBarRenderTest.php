<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Functional;

use Drupal\block\Entity\Block;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The share bar's rendered output, from theme setting to markup.
 *
 * ShareRenderer is a props factory: it turns apex_theme.settings into the
 * apex_share:bar prop bag, and bar.twig + button.twig turn that bag into
 * markup. The Unit tests assert the halves; only a browser response shows the
 * seam, and only the seam can disagree.
 *
 * This is the first 6b.2 unit that pays for the 22-module theme fixture, and
 * the reason is architectural rather than stylistic: apex_share stores NOTHING
 * in a config object of its own. Every knob it has lives in
 * `apex_theme.settings`, whose schema is assembled by
 * ApexConfigSchemaInfo::configSchemaInfoAlter() for that one config name — so
 * under `stark` there is no place to put a setting, and with no
 * `share__platforms_list` ShareLinkBuilder returns no links and the module
 * renders nothing at all. A "cheap stark" variant of this test could only ever
 * assert the empty case. Read the split as: units whose settings live in their
 * own config object stay on a plain BrowserTestBase; units configured through
 * theme settings must install the theme.
 *
 * Both render entry points are covered, because they resolve (url, title)
 * differently and only agree from ShareRenderer down: the block path
 * (ApexShareBlock + ShareContextResolver, current route) and the node
 * pseudo-field path (ApexShareHooks::nodeView(), the node being rendered).
 *
 * The site is installed once per test method, and installing 22 modules plus a
 * theme is by far the most expensive thing here — so each method reconfigures
 * settings in place and asserts a whole behavior rather than one attribute.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
#[RunTestsInSeparateProcesses]
final class ShareBarRenderTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_share', 'node', 'block', 'views'];

  /**
   * The node title, chosen so URL-encoding is observable in the hrefs.
   */
  private const NODE_TITLE = 'APEX & Share Test';

  /**
   * The absolute canonical URL of the test node.
   */
  private string $nodeUrl;

  /**
   * The placed share block.
   */
  private Block $block;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType([
      'type' => 'article',
      'name' => 'Article',
    ]);
    $node = $this->drupalCreateNode([
      'type' => 'article',
      'title' => self::NODE_TITLE,
      'promote' => 1,
    ]);
    // Built from the base URL rather than from $node->toUrl(), which is the
    // call under test — an expectation must not be produced by the code it
    // checks.
    $this->nodeUrl = $this->baseUrl . '/node/' . $node->id();

    // The /node listing: `frontpage` up to Drupal 11.4, `promoted_content`
    // from 11.5, which ships it disabled.
    foreach (['frontpage', 'promoted_content'] as $id) {
      View::load($id)?->enable()->save();
    }
    \Drupal::service('router.builder')->rebuild();

    $this->block = $this->drupalPlaceBlock(
      'apex_share_bar',
      ['region' => 'content_below'],
    );
  }

  /**
   * With no platform enabled the module renders nothing, not an empty shell.
   *
   * ShareLinkBuilder returning [] makes ShareRenderer return NULL and the block
   * return [], so there is no <nav> and no attached library. This is the state
   * of a fresh install, so it is also what most sites see first.
   */
  public function testBarIsAbsentUntilPlatformIsEnabled(): void {
    $assert = $this->assertSession();

    $this->drupalGet('node/1');
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', 'nav.apex-share');

    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
    ]);

    $this->drupalGet('node/1');
    $assert->elementExists('css', 'nav.apex-share');
    $assert->elementExists('css', '.apex-share__item--facebook a');
  }

  /**
   * Every platform href carries the page URL and title, URL-encoded.
   *
   * The patterns come from config/share_urls.yml and the {url} / {title}
   * tokens are substituted with rawurlencode()d values — a raw title would
   * break the query string of every platform that takes one.
   */
  public function testPlatformLinksCarryTheEncodedUrlAndTitle(): void {
    $assert = $this->assertSession();

    $this->setShareSettings([
      'share__platforms_list' => [
        'facebook' => 'facebook',
        'twitter' => 'twitter',
        'email' => 'email',
      ],
    ]);

    $this->drupalGet('node/1');

    $url = rawurlencode($this->nodeUrl);
    $title = rawurlencode(self::NODE_TITLE);

    $assert->elementAttributeContains(
      'css',
      '.apex-share__item--facebook a',
      'href',
      'https://www.facebook.com/sharer/sharer.php?u=' . $url,
    );
    $assert->elementAttributeContains(
      'css',
      '.apex-share__item--twitter a',
      'href',
      'https://x.com/intent/tweet?url=' . $url . '&text=' . $title,
    );
    $assert->elementAttributeContains(
      'css',
      '.apex-share__item--email a',
      'href',
      'mailto:?subject=' . $title . '&body=' . $url,
    );

    // The bar also hands the raw (unencoded) pair to JavaScript, which is what
    // the copy-link and Web Share buttons act on.
    $assert->elementAttributeContains(
      'css',
      'nav.apex-share',
      'data-apex-share-url',
      $this->nodeUrl,
    );
    $assert->elementAttributeContains(
      'css',
      'nav.apex-share',
      'data-apex-share-title',
      self::NODE_TITLE,
    );
  }

  /**
   * The new-window setting drives every platform link except email.
   *
   * ShareLinkBuilder hard-codes `new_tab => FALSE` for email because a mailto:
   * href opens a mail client, not a tab — target="_blank" there leaves the
   * user on a blank page. So email must ignore the setting in BOTH directions,
   * which is why this asserts it on and off rather than only off.
   */
  public function testOnlyEmailIgnoresTheNewWindowSetting(): void {
    $assert = $this->assertSession();

    $this->setShareSettings([
      'share__platforms_list' => [
        'facebook' => 'facebook',
        'email' => 'email',
      ],
      'share__new_window_on' => TRUE,
    ]);

    $this->drupalGet('node/1');
    $assert->elementAttributeContains(
      'css',
      '.apex-share__item--facebook a',
      'target',
      '_blank',
    );
    $assert->elementAttributeContains(
      'css',
      '.apex-share__item--facebook a',
      'rel',
      'noopener noreferrer',
    );
    $assert->elementAttributeNotExists(
      'css',
      '.apex-share__item--email a',
      'target',
    );

    $this->setShareSettings(['share__new_window_on' => FALSE]);

    $this->drupalGet('node/1');
    $assert->elementAttributeNotExists(
      'css',
      '.apex-share__item--facebook a',
      'target',
    );
    $assert->elementAttributeNotExists(
      'css',
      '.apex-share__item--email a',
      'target',
    );
  }

  /**
   * A custom color reaches the inline style only if it survives sanitization.
   *
   * The value goes from config into a `style` attribute, so it is a trust
   * boundary: a config import (or a hand-edited settings file) can carry
   * anything, and the form's `maxlength`/`pattern` are client-side only.
   * CssColorSanitizer returns NULL for a value containing `;` or `}`, and
   * ShareRenderer must then omit the custom property rather than emit it.
   */
  public function testCustomColorReachesTheStyleOnlyWhenItIsSafe(): void {
    $assert = $this->assertSession();

    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
      'share__color_mode' => 'custom',
      'share__custom_color' => '#fff;}html{display:none',
    ]);

    $this->drupalGet('node/1');
    // The mode still applies (the class is on), but the hostile value is gone.
    $assert->elementExists('css', 'nav.apex-share.apex-social--custom-color');
    $style = $this->assertSession()
      ->elementExists('css', 'nav.apex-share')
      ->getAttribute('style');
    $this->assertIsString($style);
    $this->assertStringNotContainsString('apex-social-override', $style);
    $this->assertStringNotContainsString('display:none', $style);

    $this->setShareSettings(['share__custom_color' => '#1877f2']);

    $this->drupalGet('node/1');
    $style = $this->assertSession()
      ->elementExists('css', 'nav.apex-share')
      ->getAttribute('style');
    $this->assertIsString($style);
    $this->assertStringContainsString(
      '--apex-social-override: #1877f2',
      $style,
    );
  }

  /**
   * A listing view mode is forced inline; the canonical keeps the setting.
   *
   * Float_left / float_right / bottom_bar are `position: fixed` layouts built
   * for ONE bar per page. A teaser listing renders N nodes, so honoring the
   * setting there would stack N bars at the same viewport edge and hide all
   * but the topmost. ApexShareHooks::nodeView() therefore overrides the
   * position to inline for every non-'full' view mode — a deliberate rule, and
   * the kind that a later "why is this ignoring my setting?" cleanup would
   * quietly remove without a test naming it.
   *
   * The override belongs to the pseudo-field path only, so the block is
   * removed here: placing the block on a listing to get ONE floating bar for
   * the page is the documented way to have both, and it would otherwise put a
   * legitimate float_left bar on the very page this asserts has none.
   */
  public function testListingViewModesAreForcedInlineButCanonicalIsNot(): void {
    $assert = $this->assertSession();

    $this->block->delete();
    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
      'share__content_types_list' => ['article' => 'article'],
      'share__position' => 'float_left',
    ]);
    \Drupal::service('entity_display.repository')
      ->getViewDisplay('node', 'article', 'teaser')
      ->setComponent('apex_share', ['weight' => 100])
      ->save();

    // /node renders the frontpage view in the teaser view mode.
    $this->drupalGet('node');
    $assert->statusCodeEquals(200);
    $assert->elementExists(
      'css',
      '.apex-share--position-inline',
    );
    $assert->elementNotExists(
      'css',
      '.apex-share--position-float-left',
    );

    // The canonical route renders the 'full' view mode, where one fixed bar
    // per page is exactly right, so the setting stands.
    $this->drupalGet('node/1');
    $assert->elementExists(
      'css',
      '.apex-share--position-float-left',
    );
  }

  /**
   * The block resolves the enclosing page, and declines on admin routes.
   *
   * ShareContextResolver is what makes the block different from the
   * pseudo-field: with no entity in the route it shares the page itself, which
   * is how a Views listing gets one correct share bar. Admin routes are
   * excluded outright — nothing behind `_admin_route` is a public page, and a
   * share button there would publish an admin URL.
   */
  public function testBlockSharesPlainPagesAndSkipsAdminRoutes(): void {
    $assert = $this->assertSession();

    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
    ]);
    // Render admin pages with the same theme, so "no bar on an admin route"
    // can only mean the resolver declined — not that the block was never in
    // the active theme to begin with.
    $this->config('system.theme')->set('admin', 'apex_theme')->save();
    $this->drupalLogin($this->drupalCreateUser([
      'access administration pages',
      'administer blocks',
    ]));

    // A non-entity route — the frontpage listing. The bar exists and points at
    // that page. Note it must NOT be a route that redirects to an entity:
    // /user/login sends an authenticated visitor to /user/{uid}, which is an
    // entity canonical, and the bar would then correctly share the profile.
    $this->drupalGet('node');
    $assert->statusCodeEquals(200);
    $assert->elementAttributeContains(
      'css',
      'nav.apex-share',
      'data-apex-share-url',
      $this->baseUrl . '/node',
    );

    // An admin route this user can actually reach: /admin/config itself 403s
    // until the account can see something inside it (core's
    // _access_admin_menu_block_page), which would make the assertion below
    // pass for the wrong reason.
    $this->drupalGet('admin/structure/block');
    $assert->statusCodeEquals(200);
    $assert->elementNotExists('css', 'nav.apex-share');
  }

  /**
   * Writes apex_share theme settings onto the installed APEX theme.
   *
   * Apex_theme.settings is the module's only store — see the class docblock.
   * ShareRenderer bubbles `config:apex_theme.settings` as a cache tag, so a
   * write here invalidates whatever the previous request cached.
   *
   * @param array<string, mixed> $values
   *   Setting keys mapped to values, merged onto whatever is already stored.
   */
  private function setShareSettings(array $values): void {
    $config = $this->config('apex_theme.settings');
    foreach ($values as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $value);
    }
    $config->save();
  }

  /**
   * Brand mode puts `apex-share--brand` on the wrapper.
   *
   * **This class is load-bearing across a module boundary.** `apex_social`'s
   * icons.css declares the 17 `--apex-social-{platform}` brand colors on
   * `.apex-social--brand-colors, .apex-share--brand` — on the wrappers rather
   * than on `:root`, per the maintainer's instruction of 2026-08-18 that the
   * variables belong on the icons' parent wrapper.
   *
   * So renaming this class here silently strips every share button of its
   * brand color, in another module, with no error anywhere. Nothing pinned
   * it before: the neighboring test asserts the CUSTOM class only.
   */
  public function testBrandModePutsTheSharedPaletteClassOnTheWrapper(): void {
    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
      'share__color_mode' => 'brand',
    ]);
    $this->drupalGet('node/1');

    $this->assertSession()
      ->elementExists('css', 'nav.apex-share.apex-share--brand');

    // Control: the two modes are mutually exclusive, so a wrapper in brand
    // mode must NOT also carry the custom class -- otherwise the override
    // rule would win and every button would ignore its brand color.
    $this->assertSession()
      ->elementNotExists('css', 'nav.apex-share.apex-social--custom-color');
  }

  /**
   * The label-only style drops the utility buttons' icons too.
   *
   * Platform buttons skipped their icon in this style, but copy link, print
   * and the QR code kept a large icon beside their label (owner, solo.local,
   * 2026-10-02). The copy and check glyphs are one shared icon inside the copy
   * button's icon wrapper (`.apex-copy__icon`, swapped by `apex-copy--done`),
   * so a label-only bar has neither; the copy is still confirmed by the shared
   * routine's announcement. There is no separate check-icon element any more.
   * Control: the icon-and-label style keeps the utility icons.
   */
  public function testLabelOnlyDropsTheUtilityIcons(): void {
    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
      'share__style' => 'label_only',
      'share__copy_link_on' => TRUE,
      'share__print_on' => TRUE,
      'share__qrcode_on' => TRUE,
    ]);
    $this->drupalGet('node/1');
    $assert = $this->assertSession();
    $assert->elementTextContains('css', '.apex-share__copy-btn', 'Copy link');
    $assert->elementNotExists('css', '.apex-share__copy-icon');
    $assert->elementNotExists('css', '.apex-share__print-btn .apex-share__icon');
    $assert->elementNotExists('css', '.apex-share__qr-btn .apex-share__icon');
    $assert->elementNotExists('css', '.apex-share__copy-btn .apex-copy__icon');

    $this->setShareSettings(['share__style' => 'icon_label']);
    $this->drupalGet('node/1');
    $assert->elementExists('css', '.apex-share__copy-icon');
    $assert->elementExists('css', '.apex-share__copy-btn .apex-copy__icon');
    $assert->elementExists('css', '.apex-share__print-btn .apex-share__icon');
    $assert->elementExists('css', '.apex-share__qr-btn .apex-share__icon');
  }

  /**
   * An entrance animation attaches the shared trigger and the marker attribute.
   *
   * **This module had NO test for its entrance animation at all** — measured
   * 2026-09-23 across all 13 `apex_share` test files, while apex_social pinned
   * its equivalent. The gap mattered the moment the trigger became shared:
   * `apex_share` and `apex_social` each shipped an 81-line copy of one
   * IntersectionObserver behavior, and the copies differed only in local
   * variable names, so they were replaced by `apex/entrance-animation`.
   *
   * **The failure this catches is silent and total.** The entrance CSS holds
   * the bar at `opacity: 0` (fade) or translated off (slide) and only releases
   * it when the JS adds `.apex-share--entered`. If the shared behavior stops
   * being attached — a dependency dropped from either entrance library, a
   * renamed asset — the bar never appears, and nothing else fails: no error,
   * no warning, the markup is perfect. So both halves are asserted, because
   * either one alone can be true while the feature is broken:
   *   - the trigger reaches the page (it lives in the PARENT now, `/apex/js/`);
   *   - the bar carries `data-apex-share-entrance`, which is the only thing
   *     the trigger selects on, and the `--entrance-fade` class the CSS needs.
   */
  public function testAnEntranceAnimationAttachesTheSharedTrigger(): void {
    $this->setShareSettings([
      'share__platforms_list' => ['facebook' => 'facebook'],
      'share__entrance' => 'fade',
    ]);
    $this->drupalGet('node/1');

    $scripts = [];
    foreach ($this->getSession()->getPage()->findAll('css', 'script[src]') as $node) {
      $scripts[] = (string) $node->getAttribute('src');
    }
    $shared = array_filter(
      $scripts,
      static fn (string $url): bool
        => str_contains($url, 'apex-entrance-animation.js'),
    );

    self::assertCount(
      1,
      $shared,
      'apex/entrance-animation must be attached exactly once. Zero means the '
      . 'bar stays at its entrance start state forever; more than one means '
      . 'both entrance libraries are pulling it in without deduplication.',
    );

    // CONTROL: the per-module copy is gone, so its old asset must NOT appear.
    // Without this, a stale library definition attaching both files would
    // still satisfy the assertion above.
    self::assertSame(
      [],
      array_values(array_filter(
        $scripts,
        static fn (string $url): bool
          => str_contains($url, 'apex-share-entrance.js'),
      )),
      'The retired per-module entrance JS must no longer be attached.',
    );

    $bar = $this->assertSession()->elementExists('css', 'nav.apex-share');
    self::assertTrue(
      $bar->hasAttribute('data-apex-share-entrance'),
      'The trigger selects on this attribute; without it the JS attaches and '
      . 'finds nothing, which looks identical to the JS being absent.',
    );
    self::assertStringContainsString(
      'apex-share--entrance-fade',
      (string) $bar->getAttribute('class'),
    );
  }

}
