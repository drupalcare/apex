<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half: three gates, one payload, and a DOM contract in two trees.
 *
 * The API half of this module is guarded by the router. This half is guarded
 * by nothing but two hook bodies, and both are unreachable from a Unit test
 * because what they produce is a property of an assembled page:
 *
 *   1. Three gates, checked in the same order by both hooks — an APEX theme is
 *      active, the visitor holds 'administer themes', and the feature toggle
 *      is on. Each is one early return, and each is the only thing standing
 *      between an editing UI and an anonymous visitor. The permission gate in
 *      particular is not the router's: page_attachments_alter() runs on every
 *      page, so a dropped check would ship the panel's whole drupalSettings
 *      payload — including its write endpoints — into the front page HTML.
 *   2. The payload is a contract with JavaScript, and the parts of it that
 *      matter most are derived twice. `regionSelectors` and `colorVars` are
 *      built here from RegionsProvider so the client's instant preview paints
 *      the same DOM nodes the server-side CSS renderer does; drift between the
 *      two is silent — the panel keeps working, the preview simply stops
 *      matching what a save produces. Asserting them against RegionsProvider,
 *      rather than against a literal, is the whole value.
 *   3. The `endpoints` map is the third statement of the routing file, after
 *      the router and the JavaScript. It is built with Url::fromRoute(), so a
 *      renamed route is a fatal error rather than a bad link — but only on a
 *      page that actually runs the hook.
 *   4. hook_preprocess_page() sets one boolean, and apex_theme's
 *      page.html.twig opens `#apex-color-container` / `#apex-color-preview`
 *      and closes them around `#apex-color-panel` on the strength of it. That
 *      is a module variable driving markup in a tree this lead does not own,
 *      which makes it exactly the kind of cross-tree contract that breaks
 *      quietly. Consuming the theme is allowed; the assertion here is what
 *      would catch either side changing.
 *
 * Fixture rule, both clauses: settings live in apex_theme.settings and every
 * hook is gated on ThemeDetectionService::isApexTheme().
 *
 * FINDING, filed not fixed (runtime change, live-gated). Both hooks repeat the
 * same three-gate sequence — theme, permission, toggle — with the toggle read
 * straight from the config object rather than through
 * ApexFeatureRegistryInterface, which this module already feeds via its
 * ApexColorEditorFeatureProvider (getSettingsKeys() names the very same key).
 * Nothing is broken today; the duplication is a second declaration of a fact
 * the feature registry already owns, and the two can drift.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class ColorEditorAttachmentPipelineTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color_editor'];

  /**
   * The feature toggle, as the schema hook and the subscriber both name it.
   */
  private const TOGGLE = 'color_editor__on';

  /**
   * The permission both hooks check, which is core's rather than the module's.
   */
  private const PERMISSION = 'administer themes';

  /**
   * The two assets the `live-editor` library ships.
   *
   * The library *name* never appears in the response — core renders resolved
   * asset URLs — so the attachment is asserted on the files, which is also
   * what actually has to arrive for the panel to work.
   */
  private const ASSETS = [
    'apex_color_editor/js/live-editor.js',
    'apex_color_editor/css/live-editor.css',
  ];

  /**
   * Nothing at all is attached while the feature toggle is off.
   *
   * The negative case is the one that protects every site that never turns the
   * editor on, and it is asserted for an administrator — the visitor who
   * passes the other two gates — so that a pass here can only mean the toggle
   * itself held.
   */
  public function testNothingIsAttachedWhileTheToggleIsOff(): void {
    $this->setToggle(FALSE);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertPayloadAbsent();
  }

  /**
   * With all three gates open, the library, the payload and the DOM arrive.
   *
   * One test rather than three because the three are one event: the hook runs
   * or it does not. What is worth separating is which *parts* of the payload
   * are asserted, and those are the ones a Unit test cannot see — the endpoint
   * map resolved through the router, and the two maps derived from
   * RegionsProvider.
   */
  public function testAllThreeGatesOpenAttachTheEditor(): void {
    $this->setToggle(TRUE);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->payload();

    $this->assertTrue($settings['enabled']);
    $this->assertSame('apex_theme', $settings['theme']);

    $assets = $this->moduleAssetUrls();
    foreach (self::ASSETS as $asset) {
      $this->assertNotEmpty(
        array_filter(
          $assets,
          static fn (string $url): bool => str_contains($url, $asset),
        ),
        sprintf('%s did not reach the page.', $asset),
      );
    }

    // The theme opens and closes its wrapper on the preprocess boolean.
    $this->assertSession()->elementExists('css', '#apex-color-container');
    $this->assertSession()->elementExists('css', '#apex-color-preview');
    $this->assertSession()->elementExists('css', '#apex-color-panel');
  }

  /**
   * Every endpoint the JavaScript is handed resolves to a live route.
   *
   * The map is the routing file's third statement, after the router and the
   * JS, and Url::fromRoute() only proves the route *name* exists. So each URL
   * is fetched, over HTTP, from the same session the page was rendered for.
   * A path the router no longer knows answers 404, and that is the failure
   * this catches: a renamed path that kept its route name leaves the JS
   * pointing at nothing, and nothing else in the toolchain compares the two.
   *
   * Both write endpoints answer 405 to a GET, and that they do is itself
   * worth asserting. While `/region-colors/{region}` existed, a GET to
   * `/region-colors/save` did **not** fall through to the POST-only route:
   * Symfony collected the method mismatch, kept matching, and the
   * unconstrained placeholder answered 200 for a region called "save". That
   * route is gone (reset is global; there is no per-region anything), so the
   * method matrix is now the tidy one — and a per-region route reintroduced
   * later would turn these two 405s back into 200s and fail here.
   *
   * No endpoint carries the module's old `__REGION__` placeholder any more,
   * which is asserted rather than assumed: a URL still containing it would
   * mean the JS was handed a path with a token nothing substitutes.
   */
  public function testEveryEndpointHandedToJavaScriptResolves(): void {
    $this->setToggle(TRUE);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $endpoints = $this->payload()['endpoints'];
    $this->assertNotEmpty($endpoints);
    $postOnly = 0;

    foreach (array_keys($endpoints) as $key) {
      $url = $endpoints[$key];
      $this->assertIsString($url, sprintf('Endpoint %s is not a URL.', $key));
      $this->assertStringNotContainsString(
        '__REGION__',
        $url,
        sprintf('Endpoint %s still carries a placeholder to substitute.', $key),
      );

      $status = $this->getHttpClient()->get($this->buildUrl($url), [
        'http_errors' => FALSE,
        'cookies' => $this->getSessionCookies(),
      ])->getStatusCode();

      $this->assertNotSame(
        404,
        $status,
        sprintf('Endpoint %s (%s) does not route anywhere.', $key, $url),
      );
      $this->assertContains(
        $status,
        [200, 405],
        sprintf('Endpoint %s answered %d.', $key, $status),
      );
      if ($status === 405) {
        $postOnly++;
      }
    }

    $this->assertSame(
      2,
      $postOnly,
      'Both write endpoints should refuse a GET outright. A 200 here means '
      . 'a placeholder route is shadowing them again; see this docblock.',
    );
  }

  /**
   * The two maps the client preview paints with agree with RegionsProvider.
   *
   * This is the module's one source-of-truth claim and its most fragile one.
   * Server-side, a saved color becomes a CSS custom property on a selector
   * that RegionsProvider computes; client-side, the instant preview sets the
   * same property on the same selector from these two maps. If either drifts,
   * the editor still works — the preview simply shows something the save will
   * not reproduce, with no error anywhere.
   *
   * Asserted against the provider rather than against literals, because a test
   * that restated the selectors would pass while the product painted the wrong
   * element.
   */
  public function testThePreviewMapsAreDerivedFromTheRegionsProvider(): void {
    $this->setToggle(TRUE);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $settings = $this->payload();
    $provider = $this->container->get('apex.regions_provider');

    foreach (array_keys($provider->getRegions()) as $region) {
      $this->assertSame(
        $provider->buildRegionSelectors((string) $region),
        $settings['regionSelectors'][$region] ?? NULL,
        sprintf('Region %s has drifted from its canonical selectors.', $region),
      );
    }

    $attributes = $this->container
      ->get('apex_color.attribute_provider')
      ->getAttributeKeys();
    $this->assertNotEmpty($attributes);

    foreach ($attributes as $attribute) {
      $this->assertSame(
        $provider->getColorAttributeCssVar((string) $attribute),
        $settings['colorVars'][$attribute] ?? NULL,
        sprintf('Attribute %s maps to the wrong CSS variable.', $attribute),
      );
    }
  }

  /**
   * A visitor without the permission gets no payload, toggle on or not.
   *
   * The router protects the endpoints; nothing protects this. Both hooks run
   * on every page for every visitor, so the permission check inside them is
   * the only reason an anonymous front page does not ship the panel's write
   * endpoints, the site's whole region-color state, and the wrapper markup
   * that tells the JS where to paint.
   */
  public function testAVisitorWithoutThePermissionGetsNothing(): void {
    $this->setToggle(TRUE);

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertPayloadAbsent();

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertPayloadAbsent();
  }

  /**
   * Under a non-APEX theme the module is inert, even for an administrator.
   *
   * This is the gate that keeps an APEX module off another theme's pages, and
   * it is the first of the three so that the other two never get to run. It is
   * also the only one whose failure would be invisible on an APEX site: every
   * assertion above would still pass.
   */
  public function testUnderANonApexThemeTheModuleIsInert(): void {
    $this->setToggle(TRUE);
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->resetAll();

    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertPayloadAbsent();
    $this->assertSession()->elementNotExists('css', '#apex-color-container');
  }

  /**
   * The toggle button is IN the page, and it obeys the gate.
   *
   * It used to be fetched over AJAX from `apex_color.render_button` and
   * appended to `document.body` by JS, and this test used to prove the
   * endpoint rendered — which is not the same claim, and the difference is
   * where the bug lived. The client read `response.text()` without checking
   * `response.ok`, so a 403, a 404 or a 500 was treated as button markup and
   * produced nothing at all: no button, no console message, no log entry.
   * Flushing all caches rebuilds the router, which is one window in which
   * that request does not answer with the button.
   *
   * So the assertion that matters is the one made here — the button is in the
   * page render, from `hook_page_bottom()`, behind the same gate as the
   * library — because it is what makes that entire failure mode unreachable.
   * The three hooks the JS binds to are an id and two BEM element classes;
   * the component's docblock calls them a contract, and this holds it.
   */
  public function testTheButtonIsRenderedIntoTheGatedPage(): void {
    $this->setToggle(TRUE);
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'button#apex-color-button');
    $this->assertSession()->elementExists('css', '.apex-color-button__icon');
    $this->assertSession()->elementExists('css', '.apex-color-button__text');
    $this->assertSession()->elementAttributeExists(
      'css',
      '#apex-color-button',
      'aria-label',
    );

    // The same page, with the feature switched off, must not carry it.
    $this->setToggle(FALSE);
    $this->drupalGet('<front>');
    $this->assertSession()->elementNotExists('css', '#apex-color-button');
  }

  /**
   * A visitor without the permission never receives the button.
   *
   * The button is now part of the page render rather than a separate
   * permission-checked request, so the render-time gate is the only thing
   * keeping an editing control off an ordinary user's page.
   */
  public function testAVisitorWithoutThePermissionGetsNoButton(): void {
    $this->setToggle(TRUE);

    $this->drupalGet('<front>');
    $this->assertSession()->elementNotExists('css', '#apex-color-button');

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet('<front>');
    $this->assertSession()->elementNotExists('css', '#apex-color-button');
  }

  /**
   * The toggle is a real, typed, saveable theme setting.
   *
   * Three separate declarations have to agree for the feature to be turnable
   * on at all, and each is owned by a different file: the schema key comes
   * from ApexColorEditorConfigSchema (a hook, not a config/schema file, so no
   * schema test can see it), the checkbox from ThemeSettingsSubscriber, and
   * the key name from ApexColorEditorFeatureProvider::getSettingsKeys(). A
   * mismatch between any two leaves a checkbox that saves nothing.
   *
   * Functional tests run against a real config save, which is the only place
   * an untyped key would surface.
   */
  public function testTheToggleIsATypedSaveableThemeSetting(): void {
    $definition = $this->container
      ->get('config.typed')
      ->getDefinition('apex_theme.settings');
    $this->assertArrayHasKey(
      self::TOGGLE,
      $definition['mapping'],
      'The toggle has no config schema; every save writes untyped config.',
    );
    $this->assertSame(
      'boolean',
      $definition['mapping'][self::TOGGLE]['type'],
    );

    $ownership = $this->container
      ->get('apex.feature_registry')
      ->getSettingsOwnership();
    $this->assertSame(
      'apex_color_editor',
      $ownership[self::TOGGLE] ?? NULL,
      'The feature registry names a different key than the schema does.',
    );

    $this->drupalLogin($this->drupalCreateUser([
      self::PERMISSION,
      'access administration pages',
    ]));
    $this->drupalGet('admin/appearance/settings/apex_theme');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists(self::TOGGLE);

    $this->submitForm([self::TOGGLE => TRUE], 'Save configuration');
    $this->assertTrue(
      (bool) $this->config('apex_theme.settings')->get(self::TOGGLE),
      'Checking the box did not turn the feature on.',
    );
  }

  /**
   * Sets the feature toggle and clears everything that caches its effect.
   *
   * @param bool $on
   *   Whether the editor is enabled.
   */
  private function setToggle(bool $on): void {
    $this->config('apex_theme.settings')->set(self::TOGGLE, $on)->save();
    $this->resetAll();
  }

  /**
   * Reads the module's drupalSettings payload out of the rendered page.
   *
   * @return array<string, mixed>
   *   The `apexColor` settings branch.
   */
  private function payload(): array {
    $settings = $this->getDrupalSettings();
    $this->assertArrayHasKey(
      'apexColor',
      $settings,
      'The editor payload is missing from the page.',
    );

    return $settings['apexColor'];
  }

  /**
   * Asserts the page carries neither the payload nor the module's assets.
   */
  private function assertPayloadAbsent(): void {
    $this->assertArrayNotHasKey('apexColor', $this->getDrupalSettings());
    $this->assertSame([], $this->moduleAssetUrls());
  }

  /**
   * Every stylesheet and script URL on the page that belongs to this module.
   *
   * @return list<string>
   *   Asset URLs, in document order.
   */
  private function moduleAssetUrls(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $urls[] = (string) $link->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $script) {
      $urls[] = (string) $script->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'apex_color_editor'),
    ));
  }

}
