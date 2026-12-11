<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Functional;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex_blueprint\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: one accordion, owned by two modules, filled by one of them.
 *
 * The module's whole surface is one render array injected into the APEX theme
 * settings form by an event subscriber, so every claim is a property of an
 * assembled form.
 *
 * What has to hold:
 *
 *   1. The accordion is built by `apex_theme_settings` (the coordinator) and
 *      filled by this module. When the module is absent the coordinator draws
 *      an invitation to install it; when present, the visualization. Both
 *      directions are asserted.
 *   2. The stylesheet arrives; unstyled, the ~30 nested divs render as an
 *      unreadable wall of text rather than an error.
 *   3. The subscriber runs at priority 100, the highest on the event, which
 *      puts the blueprint at the top of the form.
 *
 * The form exists only under an APEX theme
 * (`ApexThemeSettingsFormAlterHooks::formAlter()` returns early unless
 * `isApexBasedTheme()`), so this needs the theme fixture.
 *
 * `css/blueprint.css` follows the admin theme (light and Gin dark), sharing
 * the Grouped Region Overview's --apex-status-* palette. Maintainer's ruling,
 * 2026-10-04: "keep follow the admin colors, we must respect that". It
 * replaces the 2026-09-26 ruling that the blueprint keep its own palette.
 * The requirement kept is that no style is inline; everything comes from the
 * attached library.
 *
 * The accordion title is the coordinator's:
 * `ThemeSettingsBuilder::buildBlueprintSettings()`
 * (ThemeSettingsBuilder.php:334, called at :83) creates it before the event,
 * and the subscriber only fills it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_blueprint')]
#[RunTestsInSeparateProcesses]
final class BlueprintFormIntegrationTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_blueprint'];

  /**
   * The theme settings form this module writes into.
   */
  private const FORM_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * The visualization's root element, as the template opens it.
   */
  private const ROOT = '.apex-blueprint';

  /**
   * The one stylesheet the `blueprint` library ships.
   *
   * Asserted on the file rather than the library name, because core renders
   * resolved asset URLs and the name never appears in the response.
   */
  private const STYLESHEET = 'apex_blueprint/css/blueprint.css';

  /**
   * The visualization renders, inside the accordion, on the settings form.
   *
   * A mistyped service id, an unregistered theme hook or a missing template
   * is invisible to PHPCS, PHPStan and a Unit test, and fatal here.
   */
  public function testTheVisualizationRendersInsideTheAccordion(): void {
    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', self::ROOT);

    // Inside the accordion, not loose in the form.
    $this->assertSession()->elementExists(
      'css',
      'details ' . self::ROOT,
    );

    // The template's own landmarks, so a rendered-but-empty div fails: the
    // page map, a tile per region, a details panel per region, the legend.
    $this->assertSession()->elementExists('css', '.apex-blueprint__map');
    $this->assertSession()->elementExists('css', 'button.apex-blueprint__tile[data-apex-blueprint-target="content"]');
    $this->assertSession()->elementExists('css', '.apex-blueprint__panel[data-apex-blueprint-panel="content"]');
    $this->assertSession()->elementExists('css', '.apex-blueprint__legend');
    // The quiet redesign: the marketing hero is gone from the settings form.
    $this->assertSession()->elementNotExists('css', '.apex-blueprint__hero');
  }

  /**
   * The stylesheet reaches the admin form and nothing else.
   *
   * It must arrive: `BlueprintRenderer::build()` attaches the library on the
   * render array, where a typo produces no error and the markup still renders
   * unreadably.
   *
   * It must not arrive elsewhere (the load-bearing half): `blueprint.css` is
   * an admin stylesheet with generic class names, confined only by where the
   * render array is built; one preprocess or `page_attachments` would ship it
   * site-wide. Checked on the front page for an administrator.
   */
  public function testTheStylesheetLoadsOnTheAdminFormAndNowhereElse(): void {
    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));

    $this->drupalGet(self::FORM_PATH);
    $this->assertNotEmpty(
      $this->blueprintStylesheets(),
      sprintf('%s did not reach the form.', self::STYLESHEET),
    );

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(
      [],
      $this->blueprintStylesheets(),
      'The admin-only blueprint stylesheet is loading on a visitor-facing '
      . 'page.',
    );
  }

  /**
   * Without the module the coordinator draws an invitation instead.
   *
   * `ThemeSettingsBuilder` asks the feature registry whether `apex_blueprint`
   * is present and swaps the section's contents. Asserts the registry notices
   * the module leaving, the fallback renders, and the accordion survives.
   */
  public function testWithoutTheModuleTheCoordinatorInvitesYouToInstallIt(): void {
    $this->container->get('module_installer')
      ->uninstall(['apex_blueprint']);
    $this->resetAll();

    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', self::ROOT);
    $this->assertSession()->pageTextContains(
      'Visual Page Blueprint Available',
    );
    $this->assertSession()->pageTextContains('drush en apex_blueprint -y');
  }

  /**
   * The subscriber holds the highest priority on the form event.
   *
   * Priority 100 puts the blueprint first on the form. Asserted as the
   * maximum, not the literal, so a new subscriber outranking it fails here.
   */
  public function testTheSubscriberOutranksEveryOtherFormListener(): void {
    $dispatcher = $this->container->get('event_dispatcher');
    $event = ApexThemeSettingsEvents::FORM_ALTER;
    $ours = NULL;
    $priorities = [];

    foreach ($dispatcher->getListeners($event) as $listener) {
      $priority = $dispatcher->getListenerPriority($event, $listener);
      $priorities[] = $priority;
      if (is_array($listener)
        && $listener[0] instanceof ThemeSettingsSubscriber) {
        $ours = $priority;
      }
    }

    $this->assertNotEmpty($priorities);
    $this->assertNotNull(
      $ours,
      'The blueprint subscriber is not listening on the form event.',
    );
    $this->assertSame(
      max($priorities),
      $ours,
      'Another subscriber now outranks the blueprint; the section will no '
      . 'longer be built first.',
    );
  }

  /**
   * The module declares itself to the feature registry and owns no settings.
   *
   * `ThemeSettingsBuilder` asks `registry->has('apex_blueprint')`, so a wrong
   * provider shows the install invitation on a site that has the module.
   *
   * The empty `getSettingsKeys()` is a claim: the module writes no theme
   * setting, and the submit-side cleanup of disabled features keys off that
   * list.
   */
  public function testTheModuleIsRegisteredAndOwnsNoSettings(): void {
    $registry = $this->container->get('apex.feature_registry');

    $this->assertTrue(
      $registry->has('apex_blueprint'),
      'The coordinator cannot see this module, so it will draw the '
      . '"install me" invitation over the top of a working blueprint.',
    );

    $provider = $registry->getAll()['apex_blueprint'] ?? NULL;
    $this->assertNotNull($provider);
    $this->assertSame(
      ['apex_blueprint/blueprint'],
      $provider->getLibraries(),
    );
    $this->assertSame(
      [],
      $provider->getSettingsKeys(),
      'This module stores nothing; a key here would be cleaned up by the '
      . 'coordinator as an orphan on every save.',
    );
  }

  /**
   * The rendered accordion title is the coordinator's, never the subscriber's.
   *
   * The coordinator builds the section before the event, so its title always
   * wins; reading the subscriber alone suggests otherwise.
   */
  public function testTheAccordionTitleIsTheCoordinatorsAndNeverTheSubscribers(): void {
    $this->drupalLogin($this->drupalCreateUser(self::PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);

    $summaries = [];
    foreach (
      $this->getSession()->getPage()->findAll('css', 'summary') as $summary
    ) {
      $text = $summary->getText();
      if (str_contains($text, 'Theme Blueprint')) {
        $summaries[] = $text;
      }
    }

    $this->assertCount(
      1,
      $summaries,
      'There is not exactly one blueprint accordion on the form.',
    );
    // Asserted on the heading, not page text: "Page Structure" also occurs in
    // the coordinator's #description and Mink matches case-insensitively.
    $this->assertStringContainsString(
      'Theme Blueprint & Flexibility Showcase',
      $summaries[0],
    );
    $this->assertStringNotContainsString('Page Structure', $summaries[0]);
  }

  /**
   * The blueprint stylesheet URLs on the current page.
   *
   * @return list<string>
   *   Matching stylesheet hrefs, in document order.
   */
  private function blueprintStylesheets(): array {
    $urls = [];

    foreach (
      $this->getSession()->getPage()->findAll(
        'css',
        'link[rel="stylesheet"]',
      ) as $link
    ) {
      $href = (string) $link->getAttribute('href');
      if (str_contains($href, self::STYLESHEET)) {
        $urls[] = $href;
      }
    }

    return $urls;
  }

}
