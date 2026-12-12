<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Functional;

use Drupal\block\Entity\Block;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_social\Traits\ApexSocialFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The output half: what a placed Social Icons block puts on the page.
 *
 * Everything asserted travels PHP to SDC props to Twig, and the SDC prop
 * schema is a live gate in that path. A block placed by hand renders nothing:
 * `defaultConfiguration()` ships every link disabled. The fixture uses the
 * APEX theme because the theme's own default block lives there, though the
 * block renders under any theme.
 *
 * Known gaps pinned below:
 * - The platform roster is declared in `platforms.yml`, `getDefaultLinks()`,
 *   the SDC `enum` and `icons.css`; nothing makes them agree.
 * - `apex_theme` ships a populated social block, so enabling this module
 *   publishes those links.
 * - A custom label is escaped at `build()` and again by Twig.
 *
 * The two SDC stylesheets are attached by core whenever either component
 * renders, so the feature library assertions filter them out.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_social')]
#[RunTestsInSeparateProcesses]
final class SocialIconsOutputTest extends ApexThemeBrowserTestBase {

  use ApexSocialFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_social'];

  /**
   * A stock placement renders nothing at all.
   */
  public function testStockPlacementRendersNothing(): void {
    $this->placeSocialBlock();
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    self::assertFalse($this->socialListIsPresent());
    $this->assertSession()
      ->elementNotExists('css', '#block-apex-social-icons-test');
  }

  /**
   * Installing this module under apex_theme publishes 12 real accounts.
   */
  public function testTheThemeShipsAPopulatedSocialBlock(): void {
    $this->drupalGet('<front>');

    self::assertTrue($this->themeSocialListIsPresent());
    $hrefs = $this->themeSocialHrefs();
    self::assertCount(12, $hrefs);
    self::assertNotContains('/#email', $hrefs);
    self::assertContains(
      'https://www.facebook.com/flashwebcenter',
      $hrefs,
    );
    self::assertContains(
      'https://www.drupal.org/u/flashwebcenter',
      $hrefs,
    );
  }

  /**
   * One enabled link renders the container and its item.
   */
  public function testOneEnabledLinkRendersTheContainer(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'facebook' => $this->socialLink(
          'facebook',
          'https://www.facebook.com/apex',
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    $list = $this->socialList();
    self::assertSame('list', $list->getAttribute('role'));
    self::assertSame(
      'Social media links',
      $list->getAttribute('aria-label'),
    );
    self::assertSame('2.5rem', $this->listStyleProperty(
      '--apex-social-icon-size',
    ));
    self::assertSame('0.75rem', $this->listStyleProperty(
      '--apex-social-gap',
    ));
    self::assertStringContainsString(
      'apex-social--brand-colors',
      (string) $list->getAttribute('class'),
    );

    $link = $this->socialLinkElement('facebook');
    self::assertSame(
      'https://www.facebook.com/apex',
      $link->getAttribute('href'),
    );
    self::assertSame('_blank', $link->getAttribute('target'));
    self::assertSame(
      'noopener noreferrer',
      $link->getAttribute('rel'),
    );
    self::assertSame(
      'Facebook (opens in new tab)',
      trim((string) $link->find('css', '.visually-hidden')?->getText()),
    );
    self::assertStringContainsString(
      '<svg',
      (string) $link->find('css', '.apex-social__icon')?->getHtml(),
    );
    self::assertSame(
      'true',
      $link->find('css', '.apex-social__icon')?->getAttribute('aria-hidden'),
    );
  }

  /**
   * An email link gets its mailto: prefix exactly once.
   *
   * The component's `icon.twig:19` owns the prefix; the block passes the bare
   * address.
   */
  public function testEmailLinkHrefIsPrefixedOnce(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'email' => $this->socialLink('email', 'hello@example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    $link = $this->socialLinkElement('email');
    self::assertSame(
      'mailto:hello@example.com',
      $link->getAttribute('href'),
    );
    self::assertNull($link->getAttribute('target'));
    self::assertSame(
      'Send email to Email',
      trim((string) $link->find('css', '.visually-hidden')?->getText()),
    );
  }

  /**
   * A non-email link gets no mailto: prefix at all.
   *
   * The control for the test above; the pair pins the contract.
   */
  public function testNonEmailLinkGetsNoMailtoPrefix(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://facebook.com/x'),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      'https://facebook.com/x',
      $this->socialLinkElement('facebook')->getAttribute('href'),
    );
  }

  /**
   * A same-site path stays in this tab and does not announce a new one.
   */
  public function testSameSitePathStaysInThisTab(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'rss' => $this->socialLink('rss', 'rss.xml'),
      ],
    ]);
    $this->drupalGet('<front>');

    $link = $this->socialLinkElement('rss');
    self::assertSame('rss.xml', $link->getAttribute('href'));
    self::assertNull($link->getAttribute('target'));
    self::assertSame(
      'RSS',
      trim((string) $link->find('css', '.visually-hidden')?->getText()),
    );
  }

  /**
   * An off-site link still opens in a new tab and says so.
   *
   * The control for the test above: a `new_tab` that was always FALSE would
   * otherwise pass.
   */
  public function testOffSiteLinkOpensInANewTab(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://facebook.com/x'),
      ],
    ]);
    $this->drupalGet('<front>');

    $link = $this->socialLinkElement('facebook');
    self::assertSame('_blank', $link->getAttribute('target'));
    self::assertSame(
      'noopener noreferrer',
      $link->getAttribute('rel'),
    );
    self::assertSame(
      'Facebook (opens in new tab)',
      trim((string) $link->find('css', '.visually-hidden')?->getText()),
    );
  }

  /**
   * The display style matches apex_share's three: icon, icon and label, label.
   *
   * Owner, 2026-10-02: social and share must offer the same options. A
   * visible label is hidden from assistive tech, because the visually-hidden
   * text already says it with its context, and the tooltip only exists in
   * the icon-only style, where it does not repeat a visible label.
   */
  public function testDisplayStyleMatchesShare(): void {
    $this->removeThemeSocialBlock();
    $cases = [
      'icon_only' => [TRUE, FALSE],
      'icon_label' => [TRUE, TRUE],
      'label_only' => [FALSE, TRUE],
    ];
    foreach ($cases as $style => [$icon, $label]) {
      $this->placeSocialBlock([
        'social__style' => $style,
        'social__tooltip_on' => TRUE,
        'social__links' => [
          'facebook' => $this->socialLink('facebook', 'https://facebook.com/x'),
        ],
      ]);
      $this->drupalGet('<front>');
      $assert = $this->assertSession();
      $assert->elementExists('css', '.apex-social--' . str_replace('_', '-', $style));
      $link = $this->socialLinkElement('facebook');
      self::assertSame($icon, $link->find('css', '.apex-social__icon') !== NULL, "{$style}: icon.");
      $visible = $link->find('css', '.apex-social__label');
      self::assertSame($label, $visible !== NULL, "{$style}: visible label.");
      if ($visible) {
        self::assertSame('Facebook', $visible->getText());
        self::assertSame('true', $visible->getAttribute('aria-hidden'));
      }
      self::assertSame(
        'Facebook (opens in new tab)',
        trim((string) $link->find('css', '.visually-hidden')?->getText()),
      );
      self::assertSame($style === 'icon_only', $link->hasAttribute('data-apex-social-tooltip'), "{$style}: tooltip.");
      $this->removeThemeSocialBlock();
      foreach (Block::loadMultiple() as $block) {
        if ($block->getPluginId() === 'apex_social_icons') {
          $block->delete();
        }
      }
    }
  }

  /**
   * A stock placement attaches no feature library.
   */
  public function testDefaultsAttachNoFeatureLibrary(): void {
    $this->removeThemeSocialBlock();
    $this->placeSocialBlock([
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame([], $this->socialFeatureAssets());
    self::assertSame(1, $this->countSocialAssets('components/icon/icon.css'));
    self::assertSame(1, $this->countSocialAssets('components/icons/icons.css'));
  }

  /**
   * Non-default effects attach exactly their own libraries.
   */
  public function testNonDefaultEffectsAttachTheirLibraries(): void {
    $this->removeThemeSocialBlock();
    $this->placeSocialBlock([
      'social__shape' => 'pill',
      'social__fill' => 'solid',
      'social__hover' => 'glow',
      'social__entrance' => 'fade',
      'social__tooltip_on' => TRUE,
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    // Five, not six: `apex_social/entrance` only depends on
    // `apex/entrance-animation`, whose asset is served from `/apex/js/`.
    // Asserted separately below.
    self::assertCount(5, $this->socialFeatureAssets());
    self::assertSame(1, $this->countSocialAssets('shape-pill.css'));
    self::assertSame(1, $this->countSocialAssets('fill-solid.css'));
    self::assertSame(1, $this->countSocialAssets('hover-glow.css'));
    self::assertSame(1, $this->countSocialAssets('entrance-fade.css'));
    self::assertSame(1, $this->countSocialAssets('tooltip.css'));
    self::assertSame(
      1,
      $this->countApexAssets('apex-entrance-animation.js'),
      'The shared entrance behavior must reach the page: without it the '
      . 'icons keep the entrance CSS start state and never become visible.',
    );

    $classes = (string) $this->socialList()->getAttribute('class');
    self::assertStringContainsString('apex-social--shape-pill', $classes);
    self::assertStringContainsString('apex-social--fill-solid', $classes);
    self::assertStringContainsString('apex-social--hover-glow', $classes);
    self::assertStringContainsString('apex-social--entrance-fade', $classes);
    self::assertStringContainsString('apex-social--tooltip', $classes);
    self::assertTrue(
      $this->socialList()->hasAttribute('data-apex-social-entrance'),
    );
    self::assertSame(
      'Facebook',
      $this->socialLinkElement('facebook')
        ->getAttribute('data-apex-social-tooltip'),
    );
  }

  /**
   * The solid fill hands each item the platform's own color variable.
   */
  public function testSolidFillWritesThePlatformColorVariable(): void {
    $this->placeSocialBlock([
      'social__fill' => 'solid',
      'social__links' => [
        'linkedin' => $this->socialLink('linkedin', 'https://example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      'var(--apex-social-linkedin)',
      $this->styleProperty(
        $this->socialItem('linkedin'),
        '--apex-social-platform-color',
      ),
    );
  }

  /**
   * Disabled rows never reach the page, and weight decides the order.
   */
  public function testOnlyEnabledLinksRenderInWeightOrder(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'youtube' => $this->socialLink('youtube', 'https://example.com/y', 2),
        'drupal' => $this->socialLink('drupal', 'https://example.com/d', 0),
        'reddit' => $this->socialLink('reddit', 'https://example.com/r', 1, [
          'enabled' => FALSE,
        ]),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      ['drupal', 'youtube'],
      $this->renderedPlatformOrder(),
    );
  }

  /**
   * Custom color mode writes the override the stylesheet re-points to.
   */
  public function testCustomColorModeWritesTheOverride(): void {
    $this->placeSocialBlock([
      'social__color_mode' => 'custom',
      'social__custom_color' => '#336699',
      'social__size' => 'large',
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    $classes = (string) $this->socialList()->getAttribute('class');
    self::assertStringContainsString('apex-social--custom-color', $classes);
    self::assertStringNotContainsString(
      'apex-social--brand-colors',
      $classes,
    );
    self::assertSame(
      '#336699',
      $this->listStyleProperty('--apex-social-override'),
    );
    self::assertSame(
      '4rem',
      $this->listStyleProperty('--apex-social-icon-size'),
    );
    self::assertSame(
      '1rem',
      $this->listStyleProperty('--apex-social-gap'),
    );
  }

  /**
   * Custom color mode with no color claims the mode but overrides nothing.
   */
  public function testCustomColorModeWithoutAColorOverridesNothing(): void {
    $this->placeSocialBlock([
      'social__color_mode' => 'custom',
      'social__size' => 'small',
      'social__links' => [
        'facebook' => $this->socialLink('facebook', 'https://example.com'),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertStringContainsString(
      'apex-social--custom-color',
      (string) $this->socialList()->getAttribute('class'),
    );
    self::assertSame(
      '',
      $this->listStyleProperty('--apex-social-override'),
    );
    self::assertSame(
      '1.875rem',
      $this->listStyleProperty('--apex-social-icon-size'),
    );
  }

  /**
   * A hostile stored per-link color never reaches the style attribute.
   *
   * Pins the render-path guard, not the `blockValidate()` one: a config
   * import or `drush cset` writes `social__links` without validation. The
   * valid-color case in ::testCustomPlatformUsesItsStoredBrandColor is the
   * control.
   */
  public function testAHostileStoredColorNeverReachesTheStyleAttribute(): void {
    $this->placeSocialBlock([
      'social__fill' => 'solid',
      'social__links' => [
        'custom_1' => $this->socialLink(
          'custom',
          'https://example.com/mine',
          0,
          [
            'label' => 'Our forum',
            'icon' => '<svg viewBox="0 0 10 10"><circle r="5"/></svg>',
            'color' => '#000;position:fixed;inset:0',
          ],
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    $item = $this->socialItem('custom');

    // Read the raw attribute: styleProperty() stops at the first semicolon
    // and would hide an injection behind a clean `#000`.
    $raw = (string) $item->getAttribute('style');

    self::assertStringNotContainsString('position', $raw);
    self::assertStringNotContainsString('inset', $raw);
    self::assertStringNotContainsString(
      '#000;',
      $raw,
      'A stored color carrying its own declaration must not reach the '
      . 'style attribute intact.',
    );
  }

  /**
   * A custom platform paints from its own stored brand color.
   */
  public function testCustomPlatformUsesItsStoredBrandColor(): void {
    $this->placeSocialBlock([
      'social__fill' => 'solid',
      'social__links' => [
        'custom_1' => $this->socialLink(
          'custom',
          'https://example.com/mine',
          0,
          [
            'label' => 'Our forum',
            'icon' => '<svg viewBox="0 0 10 10"><circle r="5"/></svg>',
            'color' => '#abcdef',
          ],
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    $item = $this->socialItem('custom');
    self::assertSame(
      '#abcdef',
      $this->styleProperty($item, '--apex-social-custom'),
    );
    self::assertSame(
      '#abcdef',
      $this->styleProperty($item, '--apex-social-platform-color'),
    );
    self::assertSame(
      'Our forum (opens in new tab)',
      trim((string) $this->socialLinkElement('custom')
        ->find('css', '.visually-hidden')?->getText()),
    );
    self::assertStringContainsString(
      '<circle',
      (string) $this->socialLinkElement('custom')
        ->find('css', '.apex-social__icon')?->getHtml(),
    );
  }

  /**
   * A hostile stored custom SVG never reaches the rendered markup.
   *
   * The consumer is `icon.twig`'s `{{ svg|raw }}`, so the render-path
   * sanitizer is the only barrier; config import bypasses `blockValidate()`.
   * The control is ::testCustomPlatformUsesItsStoredBrandColor, which asserts
   * a benign `<circle` does reach `.apex-social__icon`. `SvgSanitizer`
   * rejects dangerous markup outright, so the payload collapses to empty.
   */
  public function testAHostileStoredSvgNeverReachesTheMarkup(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'custom_1' => $this->socialLink(
          'custom',
          'https://example.com/mine',
          0,
          [
            'label' => 'Our forum',
            'icon' => '<svg onload="alert(1)" viewBox="0 0 10 10">'
              . '<script>alert(2)</script><circle r="5"/></svg>',
            'color' => '#abcdef',
          ],
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    $icon = (string) $this->socialLinkElement('custom')
      ->find('css', '.apex-social__icon')?->getHtml();

    self::assertStringNotContainsString('onload', $icon);
    self::assertStringNotContainsString('<script', $icon);

    // Page-level, because `|raw` means a miss here is markup in the response,
    // not an escaped string a scoped assertion could still read as harmless.
    $this->assertSession()->responseNotContains('alert(1)');
    $this->assertSession()->responseNotContains('alert(2)');
  }

  /**
   * A custom label containing an ampersand is escaped a second time.
   */
  public function testACustomLabelIsEscapedAgainAtRender(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'custom_1' => $this->socialLink(
          'custom',
          'https://example.com/mine',
          0,
          ['label' => 'Bob & Co', 'icon' => '', 'color' => ''],
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      'Bob &amp; Co (opens in new tab)',
      trim((string) $this->socialLinkElement('custom')
        ->find('css', '.visually-hidden')?->getText()),
    );
  }

  /**
   * A dangerous scheme stored in config is neutralized at render.
   */
  public function testDangerousSchemeRendersAsAHash(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'facebook' => $this->socialLink(
          'facebook',
          'javascript:alert(1)',
        ),
      ],
    ]);
    $this->drupalGet('<front>');

    self::assertSame(
      '#',
      $this->socialLinkElement('facebook')->getAttribute('href'),
    );
  }

  /**
   * A platform the SDC enum does not list takes a DEV site's page down.
   *
   * Core runs SDC prop validation inside a bare `assert()`
   * (ComponentsTwigExtension.php:106), so with `zend.assertions=-1` (PHP's
   * production default) the enum is not evaluated and the page returns 200.
   * The guard is on the status code, not `ini_get()`: separate processes mean
   * the test process's ini is neither the CLI's nor the server's. CI pins the
   * ini in `.github/workflows/apex-ci.yml` (`env.PHP_INI_VALUES`).
   */
  public function testUnknownPlatformBreaksTheWholePageWhereAssertionsRun(): void {
    $this->placeSocialBlock([
      'social__links' => [
        'myspace' => $this->socialLink('myspace', 'https://example.com/m'),
      ],
    ]);
    $this->drupalGet('<front>');

    // drupal.org's GitLab CI serves pages with zend.assertions=-1 and the
    // project cannot change its web server's ini, so there this check cannot
    // run. A 200 that still renders the unlisted platform is that case.
    if ($this->getSession()->getStatusCode() === 200 && getenv('GITLAB_CI') !== FALSE) {
      $this->markTestSkipped('The web server runs with zend.assertions=-1 here; SDC prop validation is compiled away.');
    }

    // Not statusCodeEquals(): a 200 here means assert() did not run in the
    // server process, so the failure message says so.
    self::assertSame(
      500,
      $this->getSession()->getStatusCode(),
      'A 200 does not mean an unlisted platform is safe, it means SDC prop '
      . 'validation did not run: the server process has zend.assertions=-1, '
      . 'so ComponentsTwigExtension.php:106 compiled its assert() away and no '
      . '*.component.yml schema in modules/apex is being enforced at all. '
      . 'Fix the ini (CI: env.PHP_INI_VALUES in .github/workflows/apex-ci.yml) '
      . 'before concluding anything about this module.',
    );
    $this->assertSession()->pageTextContains(
      'The website encountered an unexpected error',
    );
    self::assertFalse($this->themeSocialListIsPresent());
  }

}
