<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_menu_icon\Traits\ApexMenuIconFixtureTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: what an `apex_icon` payload becomes on a page.
 *
 * `apex_menu_icon` writes no markup: the `apex_menu:item` SDC includes
 * `apex_menu_icon:icon` and turns the payload into a span, so the module is
 * observable end to end only in a rendered APEX menu block.
 *
 * There is one writer of `$item['icon']`: `apex_menu` declares
 * `MenuIconProviderInterface`, `MenuIconManager` implements it, and the
 * processor asks for the payload rather than deriving its own. The opt-in and
 * the sanitizer are therefore on the path that renders. Assertions are written
 * against what rendered, not any hook's return value.
 *
 * Anonymous is the reading user: every link points at `/user/login`, an
 * anonymous-only route, so a logged-in admin would get an empty tree.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_icon')]
#[RunTestsInSeparateProcesses]
final class MenuIconRenderTest extends ApexThemeBrowserTestBase {

  use ApexMenuIconFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_menu_icon', 'menu_link_content'];

  /**
   * A well-formed icon on an opted-in menu reaches the page.
   */
  public function testIconRendersOnAnOptedInMenu(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    $span = $this->iconSpan();
    self::assertStringContainsString('<svg', $span->getHtml());
    self::assertStringContainsString('viewBox', $span->getHtml());
  }

  /**
   * The icon span is decorative and says so.
   *
   * The link's accessible name has to come from the title alone. At
   * `position=replace` the title is still in the DOM as `.visually-hidden`
   * for exactly that reason, which ::testReplaceKeepsTheTitleForScreenReaders
   * pins separately.
   */
  public function testIconIsAriaHidden(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame('true', $this->iconSpan()->getAttribute('aria-hidden'));
  }

  /**
   * Each position emits its own BEM modifier on the span.
   *
   * @param string $position
   *   The stored position.
   */
  #[DataProvider('positionProvider')]
  public function testPositionModifierClass(string $position): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload($position));
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $classes = $this->spanClasses($this->iconSpan());
    self::assertContains('apex-menu__icon', $classes);
    self::assertContains('apex-menu__icon--' . $position, $classes);
  }

  /**
   * The three stored positions.
   *
   * @return list<array{string}>
   *   Test cases.
   */
  public static function positionProvider(): array {
    return [['before'], ['after'], ['replace']];
  }

  /**
   * Setting `position=replace` hides the title but keeps it readable.
   */
  public function testReplaceKeepsTheTitleForScreenReaders(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload('replace'));
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $this->assertSession()->elementExists(
      'css',
      '#block-apex-menu-icon-test .apex-menu__url-title.visually-hidden',
    );
    $this->assertSession()->elementTextContains(
      'css',
      '#block-apex-menu-icon-test .apex-menu__url-title.visually-hidden',
      'Iconned',
    );
  }

  /**
   * Width, height and color reach the page as inline custom properties.
   *
   * This is the only place the three per-icon overrides are observable: the
   * SDC joins whichever are non-empty into one `style` attribute, and the
   * stylesheet reads them as `--apex-menu-icon-*`.
   */
  public function testInlineCustomProperties(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $span = $this->iconSpan();
    self::assertSame(
      '32px',
      $this->spanStyleProperty($span, '--apex-menu-icon-width'),
    );
    self::assertSame(
      '24px',
      $this->spanStyleProperty($span, '--apex-menu-icon-height'),
    );
    self::assertSame(
      '#ff0000',
      $this->spanStyleProperty($span, '--apex-menu-icon-color'),
    );
  }

  /**
   * An icon with no color emits no color property at all.
   *
   * The absence is the assertion. Emitting `--apex-menu-icon-color:` with an
   * empty value would shadow the stylesheet's `currentcolor` inheritance,
   * which is what "inherit from the link text" is built on.
   */
  public function testAbsentColorEmitsNoProperty(): void {
    $this->enableIconsOn('main');
    $icon = $this->iconPayload();
    $icon['color'] = '';
    $this->createIconLink('Iconned', $icon);
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame(
      '',
      $this->spanStyleProperty($this->iconSpan(), '--apex-menu-icon-color'),
    );
  }

  /**
   * The item carries the has-icon and position classes the CSS is scoped to.
   *
   * `menu-icon.css` scopes 20-odd rules to `.apex-menu__item--has-icon` and
   * four more to the `--icon-before` / `--icon-after` pair, so an icon that
   * rendered without them is styled by nothing.
   */
  public function testItemCarriesTheHasIconClasses(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload('after'));
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $classes = $this->itemClasses();
    self::assertContains('apex-menu__item--has-icon', $classes);
    self::assertContains('apex-menu__item--icon-after', $classes);
  }

  /**
   * A link with no icon renders no span and no has-icon class.
   */
  public function testNoIconRendersNothing(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Plain');
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertCount(0, $this->iconSpans());
    self::assertNotContains('apex-menu__item--has-icon', $this->itemClasses());
  }

  /**
   * An `apex_icon` payload with an empty `svg` renders NOTHING.
   *
   * `MenuIconManager::buildIcon()` returns NULL when `svg` is empty, so there
   * is no span, no has-icon class and no styling hook.
   *
   * A real shape: the save path writes `apex_icon` only for a non-empty
   * sanitized SVG, but config import, migration and direct entity saves reach
   * `link.options` without `menu_link_content_presave()`.
   */
  public function testEmptySvgRendersNothing(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Hollow', [
      'svg' => '',
      'position' => 'before',
      'height' => 24,
      'width' => 32,
      'color' => '#ff0000',
    ]);
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertCount(0, $this->iconSpans());
    self::assertNotContains('apex-menu__item--has-icon', $this->itemClasses());
  }

  /**
   * The per-menu opt-in gates rendering.
   *
   * `enabled_menus` ships empty (the module is config-inert on install). The
   * gate lives in `MenuIconManager::buildIcon()`, the only way to a payload,
   * so an un-ticked menu renders no icons and the stored data is untouched.
   */
  public function testTheOptInGatesRendering(): void {
    $this->enableIconsOn();
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame(
      [],
      $this->storedEnabledMenus(),
      'No menu is opted in.',
    );
    self::assertCount(
      0,
      $this->iconSpans(),
      'No icon rendered on a menu that was never opted in.',
    );
    self::assertNotContains('apex-menu__item--has-icon', $this->itemClasses());
  }

  /**
   * The opt-in hides icons without deleting them: re-ticking brings them back.
   *
   * The complement of ::testTheOptInGatesRendering: the gate is a gate, not a
   * delete. The toggle does not reset its data because that lives on
   * editor-created menu links, not in this module's config.
   *
   * Also the cacheability half: every menu render varies by
   * `apex_menu_icon.settings`, else re-ticking would show the opted-out page
   * until a cache clear. No `drupalGet()` here is preceded by one, on purpose.
   */
  public function testOptingBackInRestoresTheIcons(): void {
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();

    $this->enableIconsOn();
    $this->drupalGet('user/register');
    self::assertCount(0, $this->iconSpans());

    $this->enableIconsOn('main');
    $this->drupalGet('user/register');
    self::assertCount(1, $this->iconSpans());
  }

  /**
   * FINDING (b), fixed: the rendered SVG meets the sanitizer.
   *
   * The `apex_menu_icon:icon` SDC prints `{{ svg|raw }}` and states in its
   * own docblock that the markup "is assumed already sanitized by
   * SvgSanitizerInterface upstream (MenuIconManager)". On the path that
   * actually rendered, it was not: the parent's `processIcon()` copied
   * `$iconData['svg']` verbatim out of `link.options`, and `MenuIconManager`
   * — the only caller of the sanitizer on the read side — was never reached.
   *
   * That was defense-in-depth lost rather than an open hole, and the
   * distinction is worth keeping straight. The save boundary always
   * sanitized: `menuLinkContentPresave()` runs every posted SVG through
   * `SvgSanitizer`, so an editor using the form could not store this. What
   * was exposed is every path that writes `link.options` without passing that
   * hook — config import, migration, a custom module, an update hook — and
   * for those the read-side guard the SDC relies on did not exist.
   *
   * The test stores markup the sanitizer strips and asserts the page does not
   * carry it, which is the claim in its strongest and least arguable form.
   *
   * `SvgSanitizer` is fail-closed, not scrubbing: a `<script>` or an `on*`
   * handler anywhere in the payload matches its dangerous-pattern pass and
   * the whole string is rejected, rather than the element being lifted out
   * and the rest kept. So the item renders with no icon at all — the same
   * outcome as ::testEmptySvgRendersNothing, reached from the other end. The
   * `<path>` in the fixture is there to make that explicit: even the part
   * that would have survived an element-level filter does not appear.
   */
  public function testHostileSvgIsRejectedBeforeItReachesThePage(): void {
    $this->enableIconsOn('main');
    $hostile = '<svg viewBox="0 0 16 16" onload="alert(1)">'
      . '<script>alert(2)</script>'
      . '<path d="M0 0h16v16H0z"/></svg>';
    $this->createIconLink('Hostile', [
      'svg' => $hostile,
      'position' => 'before',
      'height' => 24,
      'width' => 32,
      'color' => '',
    ]);
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertCount(
      0,
      $this->iconSpans(),
      'The render path went through the sanitizer, which rejected it whole.',
    );
    $html = $this->getSession()->getPage()->getContent();
    self::assertStringNotContainsString('alert(2)', $html);
    self::assertStringNotContainsString('onload="alert(1)"', $html);
  }

  /**
   * A comment node cannot carry markup out of the SVG on the page.
   *
   * The SDC prints the SVG with `|raw` into HTML, where `<!--->` ends a
   * comment at once, so a comment the XML sanitizer kept would close the
   * `<svg>` and open an `<iframe>`. The payload matches none of the
   * sanitizer's dangerous patterns, so it is not rejected whole: the icon
   * renders, and only the comment is dropped.
   */
  public function testCommentBreakoutDoesNotReachThePage(): void {
    $this->enableIconsOn('main');
    $icon = $this->iconPayload();
    $icon['svg'] = '<svg viewBox="0 0 16 16"><path d="M0 0h16v16H0z"/>'
      . '<!---></svg><iframe srcdoc="&lt;img src=x&gt;"></iframe>--></svg>';
    $this->createIconLink('Breakout', $icon);
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $this->assertSession()->statusCodeEquals(200);
    self::assertCount(1, $this->iconSpans());
    self::assertStringContainsString(
      'M0 0h16v16H0z',
      $this->iconSpan()->getHtml(),
    );
    $html = $this->getSession()->getPage()->getContent();
    self::assertStringNotContainsString('iframe', $html);
    self::assertStringNotContainsString('<!--->', $html);
  }

  /**
   * The legacy single `size` key still drives both dimensions.
   *
   * `size` predates the `width`/`height` split and both readers fall back to
   * it. Links saved before the split still carry it, and nothing migrates
   * them — so this is a live shape, not history.
   */
  public function testLegacySizeKeyFeedsBothDimensions(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Legacy', [
      'svg' => '<svg viewBox="0 0 16 16"><path d="M0 0h16v16H0z"/></svg>',
      'position' => 'before',
      'size' => 48,
    ]);
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $span = $this->iconSpan();
    self::assertSame(
      '48px',
      $this->spanStyleProperty($span, '--apex-menu-icon-width'),
    );
    self::assertSame(
      '48px',
      $this->spanStyleProperty($span, '--apex-menu-icon-height'),
    );
  }

  /**
   * The module's stylesheet is attached when a menu renders.
   *
   * FINDING (e), fixed — and `menu-icon.css` is named rather than "any asset
   * of ours" because the two stylesheets this module can put on a page answer
   * different questions. `components/icon/icon.css` rides along with the SDC
   * and was always there; `css/menu-icon.css` is attached by
   * ::preprocessApexMenu(), the hook that did not fire until `apex_menu` gave
   * its four menu-type suggestions a `base hook`. An assertion that merely
   * counted assets was green throughout the whole period the item-layout
   * rules never loaded.
   */
  public function testStylesheetIsAttached(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertNotSame(
      [],
      array_filter(
        $this->menuIconAssets(),
        static fn (string $url): bool => str_contains($url, 'menu-icon.css'),
      ),
      'preprocess_apex_menu() ran and attached the item-layout stylesheet.',
    );
  }

  /**
   * The stylesheet follows the opt-in, in both directions.
   *
   * The same hook is the only thing that attaches it, so an opted-out menu
   * must not pull the rules in. The theme's own menu blocks are removed
   * first: two of them render this same `main` menu, and either would attach
   * the stylesheet for us and answer the question wrongly.
   */
  public function testStylesheetIsAbsentOnAnOptedOutMenu(): void {
    $this->enableIconsOn();
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->removeThemeMenuBlocks();
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame(
      [],
      array_filter(
        $this->menuIconAssets(),
        static fn (string $url): bool => str_contains($url, 'menu-icon.css'),
      ),
    );
  }

  /**
   * The two CSS-shaped display settings reach a page.
   *
   * Asserted here rather than in the admin-form class because a form field
   * only shows a value was saved. The assertion names the selector and the
   * layer, not just the value; both are load-bearing.
   */
  public function testChangedDisplaySettingsAreInjected(): void {
    $this->config('apex_menu_icon.settings')
      ->set('icon_gap', 20)
      ->set('enable_transitions', FALSE)
      ->save();

    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    $style = $this->injectedDisplayCss();

    self::assertStringContainsString('@layer apex.components{', $style);
    self::assertStringContainsString('.apex-menu__icon{', $style);
    self::assertStringContainsString('--apex-menu-icon-gap:20px', $style);
    self::assertStringContainsString('--apex-menu-icon-transition:none', $style);

    // The unchanged property is absent; apex.tokens owns that default.
    self::assertStringNotContainsString('--apex-menu-icon-size', $style);

    // And the scope really is the component - nothing global was emitted.
    self::assertStringNotContainsString(':root', $style);
  }

  /**
   * At their defaults the display settings emit nothing at all.
   *
   * Unset means omit, not "emit the default": writing `--apex-menu-icon-gap:6px`
   * would make the stylesheet's own declaration unreachable and give one fact
   * two owners.
   *
   * ::injectedDisplayCss() returns the sentinel '(no tag)' so an empty string
   * cannot pass merely because the tag was never found.
   */
  public function testDefaultDisplaySettingsInjectNothing(): void {
    $this->enableIconsOn('main');
    $this->createIconLink('Iconned', $this->iconPayload());
    $this->placeIconMenuBlock();
    $this->drupalGet('user/register');

    self::assertSame('(no tag)', $this->injectedDisplayCss());
  }

  /**
   * Returns the module's injected display <style> contents.
   *
   * @return string
   *   The style tag's text, or the literal '(no tag)' when none was emitted.
   */
  private function injectedDisplayCss(): string {
    $node = $this->getSession()->getPage()
      ->find('css', 'style[data-apex-menu-icon="display"]');

    return $node === NULL ? '(no tag)' : $node->getText();
  }

}
