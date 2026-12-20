<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Functional;

use Drupal\apex_social\ApexSocialDefaults;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex_social\Traits\ApexSocialFixtureTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: what a site builder can reach, and what a submit stores.
 *
 * The surface is the block's own configuration form at
 * `admin/structure/block/manage/{block}`, built by
 * `SocialIconsBlock::blockForm()` into three vertical tabs. All nine stored
 * settings are reachable on a stock install.
 *
 * "Add Link" and each row's "Remove" are AJAX buttons with their own
 * `#submit`; without JavaScript they fall back to a full POST and rebuild,
 * which is what these tests exercise.
 *
 * Validation is server-side: `blockValidate()` re-checks hex colors, URLs,
 * custom labels and custom SVG in PHP, so the tests submit values a browser
 * would have blocked.
 *
 * Known behavior: a custom label is escaped again on every save (the render
 * half is pinned in `SocialIconsOutputTest`). Row weights are renumbered on
 * every save; the visible order is preserved.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_social')]
#[RunTestsInSeparateProcesses]
final class SocialIconsBlockFormTest extends ApexThemeBrowserTestBase {

  use ApexSocialFixtureTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_social'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->placeSocialBlock();
    $this->loginAsBlockAdmin();
  }

  /**
   * Every stored setting has a field, in one of the three tabs.
   */
  public function testEveryStoredSettingHasReachableField(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $assert->elementExists('css', 'details#edit-settings-links-section');
    $assert->elementExists('css', 'details#edit-settings-display-settings');
    $assert->elementExists('css', 'details#edit-settings-effects');

    $assert->fieldExists('settings[display_settings][social__size]');
    $assert->fieldExists('settings[display_settings][social__color_mode]');
    $assert->fieldExists('settings[display_settings][social__custom_color]');
    $assert->fieldExists('settings[display_settings][social__shape]');
    $assert->fieldExists('settings[display_settings][social__fill]');
    $assert->fieldExists('settings[effects][social__hover]');
    $assert->fieldExists('settings[effects][social__entrance]');
    $assert->fieldExists('settings[effects][social__tooltip_on]');
    $assert->fieldExists($this->linkUrlField('facebook'));
  }

  /**
   * The form's defaults are the declared constants.
   */
  public function testTheFormDefaultsAreTheDeclaredConstants(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $assert = $this->assertSession();

    $assert->fieldValueEquals(
      'settings[display_settings][social__size]',
      ApexSocialDefaults::SIZE,
    );
    $assert->fieldValueEquals(
      'settings[display_settings][social__custom_color]',
      ApexSocialDefaults::CUSTOM_COLOR,
    );
    $assert->fieldValueEquals(
      'settings[display_settings][social__shape]',
      ApexSocialDefaults::SHAPE,
    );
    $assert->fieldValueEquals(
      'settings[display_settings][social__fill]',
      ApexSocialDefaults::FILL,
    );
    $assert->fieldValueEquals(
      'settings[effects][social__hover]',
      ApexSocialDefaults::HOVER,
    );
    $assert->fieldValueEquals(
      'settings[effects][social__entrance]',
      ApexSocialDefaults::ENTRANCE,
    );
    $assert->checkboxNotChecked('settings[effects][social__tooltip_on]');
    $this->assertSession()->elementAttributeContains(
      'css',
      'input[name="settings[display_settings][social__color_mode]"]'
      . '[value="' . ApexSocialDefaults::COLOR_MODE . '"]',
      'checked',
      'checked',
    );
  }

  /**
   * A new block offers 17 platforms and enables none of them.
   */
  public function testNewBlockShipsSeventeenDisabledRows(): void {
    $this->drupalGet($this->blockConfigureUrl());

    $rows = $this->getSession()->getPage()->findAll(
      'css',
      'table#social-links-table tbody tr',
    );
    self::assertCount(17, $rows);

    foreach (array_keys($this->storedBlockSettings()['social__links']) as $key) {
      self::assertIsString($key);
      $this->assertSession()->checkboxNotChecked(
        $this->linkEnabledField($key),
      );
    }
  }

  /**
   * Enabling one row is the whole path from form to painted page.
   */
  public function testEnablingOneRowRoundTripsToThePage(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => 'https://www.facebook.com/apex',
      $this->linkEnabledField('facebook') => TRUE,
      'settings[display_settings][social__shape]' => 'pill',
      'settings[effects][social__tooltip_on]' => TRUE,
    ], 'Save block');

    $settings = $this->storedBlockSettings();
    self::assertSame('pill', $settings['social__shape']);
    self::assertTrue($settings['social__tooltip_on']);
    self::assertTrue($this->storedLink('facebook')['enabled']);
    self::assertSame(
      'https://www.facebook.com/apex',
      $this->storedLink('facebook')['url'],
    );
    self::assertFalse($this->storedLink('twitter')['enabled']);

    $this->drupalGet('<front>');
    self::assertSame(
      'https://www.facebook.com/apex',
      $this->socialLinkElement('facebook')->getAttribute('href'),
    );
  }

  /**
   * A submitted URL is trimmed and the weight is stored as an integer.
   */
  public function testSubmitTrimsTheUrlAndCastsTheWeight(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('rss') => '  rss.xml  ',
      $this->linkEnabledField('rss') => TRUE,
    ], 'Save block');

    $link = $this->storedLink('rss');
    self::assertSame('rss.xml', $link['url']);
    self::assertIsInt($link['weight']);
  }

  /**
   * An invalid hex color is rejected server-side.
   */
  public function testInvalidCustomColorIsRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      // Six characters, so it passes the schema-derived `#maxlength` of 7 and
      // reaches the hex check.
      'settings[display_settings][social__custom_color]' => 'purple',
    ], 'Save block');

    // The shared color builder's refusal, reported once.
    $this->assertSession()->pageTextContains('must be a six-digit hex color');
    $this->assertSession()->pageTextNotContains(
      // cspell:disable-next-line -- the browser's own message, quoted.
      'Please enter a valid hex color code',
    );
    self::assertSame(
      ApexSocialDefaults::CUSTOM_COLOR,
      $this->storedBlockSettings()['social__custom_color'],
    );
  }

  /**
   * Custom color mode with no color is rejected server-side.
   */
  public function testCustomColorModeWithoutColorIsRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[display_settings][social__color_mode]' => 'custom',
      'settings[display_settings][social__custom_color]' => '',
    ], 'Save block');

    $this->assertSession()->pageTextContains(
      'Custom color is required when using custom color mode.',
    );
    self::assertSame(
      ApexSocialDefaults::COLOR_MODE,
      $this->storedBlockSettings()['social__color_mode'],
    );
  }

  /**
   * Switching off Custom mode deletes the color it gated.
   *
   * `#states` is client-side only and the hidden input still POSTs, so the
   * test submits with the color still in the box, as a browser does.
   */
  public function testLeavingCustomModeDeletesTheColor(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[display_settings][social__color_mode]' => 'custom',
      'settings[display_settings][social__custom_color]' => '#336699',
    ], 'Save block');

    // Control: the value really was stored.
    self::assertSame(
      '#336699',
      $this->storedBlockSettings()['social__custom_color'],
    );

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[display_settings][social__color_mode]' => 'brand',
      'settings[display_settings][social__custom_color]' => '#336699',
    ], 'Save block');

    self::assertSame(
      ApexSocialDefaults::COLOR_MODE,
      $this->storedBlockSettings()['social__color_mode'],
    );
    self::assertSame(
      ApexSocialDefaults::CUSTOM_COLOR,
      $this->storedBlockSettings()['social__custom_color'],
    );
  }

  /**
   * Re-entering Custom mode starts from an empty color, not the old one.
   *
   * If the reset above left the value, the form would arrive pre-filled with
   * a color the site has not been using.
   */
  public function testReenteringCustomModeShowsNoStaleColor(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[display_settings][social__color_mode]' => 'custom',
      'settings[display_settings][social__custom_color]' => '#336699',
    ], 'Save block');

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[display_settings][social__color_mode]' => 'brand',
      'settings[display_settings][social__custom_color]' => '#336699',
    ], 'Save block');

    $this->drupalGet($this->blockConfigureUrl());
    $this->assertSession()->fieldValueEquals(
      'settings[display_settings][social__custom_color]',
      ApexSocialDefaults::CUSTOM_COLOR,
    );
  }

  /**
   * A malformed URL is rejected, naming the platform it belongs to.
   */
  public function testMalformedUrlIsRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => 'http:// not a url',
    ], 'Save block');

    $this->assertSession()->pageTextContains(
      'Invalid URL or email address for facebook.',
    );
  }

  /**
   * A dangerous scheme is rejected at the form, not only at render.
   */
  public function testDangerousSchemeIsRejectedAtTheForm(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => 'javascript:alert(1)',
    ], 'Save block');

    $this->assertSession()->pageTextContains(
      'Invalid URL or email address for facebook.',
    );
    self::assertSame(
      'https://www.facebook.com/yourpage',
      $this->storedLink('facebook')['url'],
    );
  }

  /**
   * Ordinary internal links save: a fragment, a query, a percent-encoding.
   *
   * `/#email` is the value apex_theme's own optional config ships, and block
   * validation is all-or-nothing.
   */
  #[DataProvider('ordinaryInternalLinks')]
  public function testOrdinaryInternalLinksAreAccepted(string $url): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => $url,
    ], 'Save block');

    $this->assertSession()->pageTextNotContains(
      'Invalid URL or email address',
    );
    self::assertSame($url, $this->storedLink('facebook')['url']);
  }

  /**
   * Internal links that a site builder can reasonably type.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by what each one exercises.
   */
  public static function ordinaryInternalLinks(): array {
    return [
      'fragment (the shipped value)' => ['/#email'],
      'query string' => ['/contact?x=1'],
      'percent-encoded path' => ['/path%20x'],
      'plain relative file' => ['rss.xml'],
      'absolute path' => ['/news/2024'],
    ];
  }

  /**
   * A protocol-relative URL is rejected instead of passing as a local path.
   *
   * `//evil.test/x` would resolve to a third-party origin;
   * UrlHelper::isExternal() treats a leading `//` as external.
   */
  public function testProtocolRelativeUrlIsRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => '//evil.test/x',
    ], 'Save block');

    $this->assertSession()->pageTextContains(
      'Invalid URL or email address for facebook.',
    );
    self::assertSame(
      'https://www.facebook.com/yourpage',
      $this->storedLink('facebook')['url'],
    );
  }

  /**
   * A URL with a space is still rejected.
   *
   * The control for the accept-list above: a validator returning TRUE
   * unconditionally would otherwise pass.
   */
  public function testUrlWithSpaceIsStillRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('facebook') => '/a b',
    ], 'Save block');

    $this->assertSession()->pageTextContains(
      'Invalid URL or email address for facebook.',
    );
  }

  /**
   * The AJAX add button also works as a plain submit.
   */
  public function testAddLinkWorksWithoutJavaScript(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'custom',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
      'settings[links_section][add_link][custom_settings][new_label]'
        => 'Our forum',
      'settings[links_section][add_link][custom_settings][new_icon]'
        => '<svg viewBox="0 0 10 10"><circle r="5"/></svg>',
      'settings[links_section][add_link][custom_settings][new_color]'
        => '#abcdef',
    ], 'Add Link');

    $rows = $this->getSession()->getPage()->findAll(
      'css',
      'table#social-links-table tbody tr',
    );
    self::assertCount(18, $rows);
    $this->assertSession()->pageTextContains('Our forum');

    $this->submitForm([], 'Save block');

    $links = $this->storedBlockSettings()['social__links'];
    self::assertCount(18, $links);
    $custom = array_filter(
      $links,
      static fn (array $link): bool => $link['platform'] === 'custom',
    );
    self::assertCount(1, $custom);
    $added = reset($custom);
    self::assertSame('https://example.com/f', $added['url']);
    self::assertSame('#abcdef', $added['color']);
    self::assertTrue($added['enabled']);
  }

  /**
   * Both color inputs are the shared APEX color field.
   *
   * The builder's `#element_validate` lives inside the Add Link button's
   * validation subtree: a bad color is refused when the row is added, and
   * shorthand is stored as `#rrggbb`.
   */
  public function testBothColorInputsAreTheSharedColorField(): void {
    $assert = $this->assertSession();
    $this->drupalGet($this->blockConfigureUrl());
    $custom = $assert->fieldExists(
      'settings[display_settings][social__custom_color]',
    );
    $brand = $assert->fieldExists(
      'settings[links_section][add_link][custom_settings][new_color]',
    );
    foreach ([$custom, $brand] as $field) {
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $field->getAttribute('class'),
      );
      $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
    }
    // Derived from the schema's Length, never typed.
    $this->assertSame('7', $custom->getAttribute('maxlength'));

    $add = [
      'settings[links_section][add_link][new_platform]' => 'custom',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
      'settings[links_section][add_link][custom_settings][new_label]'
        => 'Our forum',
      'settings[links_section][add_link][custom_settings][new_color]'
        => 'rebeccapurple',
    ];
    $this->submitForm($add, 'Add Link');
    $assert->pageTextContains('must be a six-digit hex color');
    $assert->pageTextNotContains('Our forum');

    $add['settings[links_section][add_link][custom_settings][new_color]']
      = '#abc';
    $this->submitForm($add, 'Add Link');
    $this->submitForm([], 'Save block');
    $colors = array_column(
      array_filter(
        $this->storedBlockSettings()['social__links'],
        static fn (array $link): bool => $link['platform'] === 'custom',
      ),
      'color',
    );
    self::assertSame(['#aabbcc'], array_values($colors));
  }

  /**
   * The add form rejects a URL its own validator rejects.
   *
   * The Add Link button limits validation to its subtree, so
   * `blockValidate()` never sees the field.
   */
  public function testTheAddFormRejectsUrlItsOwnValidatorRejects(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'facebook',
      'settings[links_section][add_link][new_url]' => 'javascript:alert(1)',
    ], 'Add Link');

    $this->assertSession()->pageTextContains('Invalid URL or email address');
    self::assertCount(
      17,
      $this->getSession()->getPage()->findAll(
        'css',
        'table#social-links-table tbody tr',
      ),
    );
    self::assertCount(17, $this->storedBlockSettings()['social__links']);
  }

  /**
   * Adding a platform fills its EMPTY row instead of duplicating it.
   *
   * The empty row is created through the real form, because
   * `placeSocialBlock()` merges `social__links` over the 17 defaults.
   */
  public function testAddingPlatformFillsItsEmptyRow(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      $this->linkUrlField('whatsapp') => '',
    ], 'Save block');

    // Control: the row really is empty.
    self::assertSame('', $this->storedLink('whatsapp')['url']);
    $before = count($this->storedBlockSettings()['social__links']);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'whatsapp',
      'settings[links_section][add_link][new_url]' => 'https://wa.me/123',
    ], 'Add Link');
    $this->submitForm([], 'Save block');

    $stored = $this->storedBlockSettings()['social__links'];
    self::assertSame('https://wa.me/123', $stored['whatsapp']['url']);
    self::assertTrue($stored['whatsapp']['enabled']);
    self::assertCount($before, $stored, 'A row was added instead of filled.');

    $suffixed = array_values(array_filter(
      array_keys($stored),
      static fn(string $key): bool => str_starts_with($key, 'whatsapp_'),
    ));
    self::assertSame([], $suffixed, 'A suffixed duplicate row was created.');
  }

  /**
   * A platform whose row already has a URL still gains a second row.
   *
   * The control for the test above: two accounts on one network is a real
   * case, and a fill-always rule would overwrite the first.
   */
  public function testAddingPlatformThatIsAlreadyPopulatedAddsRow(): void {
    $original = $this->storedLink('facebook')['url'];
    $before = count($this->storedBlockSettings()['social__links']);

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'facebook',
      'settings[links_section][add_link][new_url]' => 'https://fb.test/b',
    ], 'Add Link');
    $this->submitForm([], 'Save block');

    $stored = $this->storedBlockSettings()['social__links'];
    self::assertCount($before + 1, $stored);
    self::assertSame($original, $stored['facebook']['url']);
  }

  /**
   * A valid URL still adds, so the rejection above is not blanket.
   *
   * The control for the test above: a broken Add Link button would otherwise
   * pass.
   */
  public function testTheAddFormStillAcceptsValidUrl(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'facebook',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
    ], 'Add Link');

    $this->assertSession()->pageTextNotContains('Invalid URL or email address');
    self::assertCount(
      18,
      $this->getSession()->getPage()->findAll(
        'css',
        'table#social-links-table tbody tr',
      ),
    );
  }

  /**
   * The remove button drops a row without JavaScript.
   */
  public function testRemoveDropsRowWithoutJavaScript(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->getSession()->getPage()->pressButton('remove_snapchat');

    $this->assertSession()->fieldNotExists(
      $this->linkUrlField('snapchat'),
    );
    $this->submitForm([], 'Save block');

    $links = $this->storedBlockSettings()['social__links'];
    self::assertCount(16, $links);
    self::assertArrayNotHasKey('snapchat', $links);
  }

  /**
   * An unsafe custom SVG is rejected before it can be stored.
   */
  public function testAnUnsafeCustomSvgIsRejected(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'custom',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
      'settings[links_section][add_link][custom_settings][new_label]' => 'Bad',
      'settings[links_section][add_link][custom_settings][new_icon]'
        => '<svg onload="alert(1)"><script>alert(1)</script></svg>',
    ], 'Add Link');

    $this->submitForm([], 'Save block');

    $this->assertSession()->pageTextContains(
      'The SVG icon contains invalid or unsafe content.',
    );
    self::assertCount(17, $this->storedBlockSettings()['social__links']);
  }

  /**
   * A custom label is HTML-escaped once more on every save.
   */
  public function testCustomLabelIsEscapedAgainOnEverySave(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'custom',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
      'settings[links_section][add_link][custom_settings][new_label]'
        => 'Bob & Co',
    ], 'Add Link');
    $this->submitForm([], 'Save block');

    self::assertSame('Bob &amp; Co', $this->customLinkLabel());

    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([], 'Save block');

    self::assertSame('Bob &amp;amp; Co', $this->customLinkLabel());
  }

  /**
   * A benign custom SVG is stored sanitized, not as the bytes that were typed.
   *
   * The sanitizer in `blockSubmit()` keeps untrusted markup out of exported
   * config. ::testAnUnsafeCustomSvgIsRejected covers the earlier
   * `blockValidate()` guard, which fires first, so this needs input the
   * validator accepts and the sanitizer still changes: `data-foo` is absent
   * from `SvgSanitizer::ALLOWED_ATTRIBUTES`. The surviving `<circle` is the
   * control.
   */
  public function testCustomSvgIsStoredSanitizedNotVerbatim(): void {
    $this->drupalGet($this->blockConfigureUrl());
    $this->submitForm([
      'settings[links_section][add_link][new_platform]' => 'custom',
      'settings[links_section][add_link][new_url]' => 'https://example.com/f',
      'settings[links_section][add_link][custom_settings][new_label]' => 'Forum',
      'settings[links_section][add_link][custom_settings][new_icon]'
        => '<svg viewBox="0 0 8 8" data-foo="1"><circle r="4"/></svg>',
    ], 'Add Link');
    $this->submitForm([], 'Save block');

    $icon = $this->customLinkIcon();
    self::assertStringNotContainsString(
      'data-foo',
      $icon,
      'An attribute outside the sanitizer allowlist rested in block config.',
    );
    self::assertStringContainsString('<circle', $icon);
  }

  /**
   * The stored label of the single custom link.
   *
   * @return string
   *   The label as block config holds it.
   */
  private function customLinkLabel(): string {
    $custom = array_filter(
      $this->storedBlockSettings()['social__links'],
      static fn (array $link): bool => $link['platform'] === 'custom',
    );
    self::assertCount(1, $custom);

    return (string) reset($custom)['label'];
  }

  /**
   * The stored icon markup of the single custom link.
   *
   * @return string
   *   The SVG as block config holds it.
   */
  private function customLinkIcon(): string {
    $custom = array_filter(
      $this->storedBlockSettings()['social__links'],
      static fn (array $link): bool => $link['platform'] === 'custom',
    );
    self::assertCount(1, $custom);

    return (string) reset($custom)['icon'];
  }

}
