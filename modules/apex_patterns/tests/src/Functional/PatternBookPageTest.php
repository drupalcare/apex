<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\apex\Service\Document\StandaloneStylesheets;
use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Apex patterns page: access, content, availability and cacheability.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternBookPageTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns'];

  /**
   * The page under test.
   */
  private const PATH = 'apex/patterns';

  /**
   * The permission the route requires.
   */
  private const PERMISSION = 'view apex patterns';

  /**
   * Without the permission the page is refused, anonymous or logged in.
   */
  public function testWithoutThePermissionItIsForbidden(): void {
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet(self::PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * With the permission, every section is on the page, in its family.
   */
  public function testEverySectionIsShown(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $patterns = $this->visiblePatterns();
    $families = $this->container->get(PatternRegistryInterface::class)->families();
    self::assertGreaterThanOrEqual(56, count($patterns));

    // One card per listed pattern, found by its id, and one h2 per family and
    // shapes. A pattern that requires a module the site lacks is left out.
    $assert->elementsCount('css', 'article.apex-patterns-card', count($patterns));
    foreach (array_keys($patterns) as $id) {
      $assert->pageTextContains($id);
    }
    $assert->elementsCount('css', 'section.apex-patterns-family > .bp-container__head > h2', count($families) + 1);
    $assert->elementsCount('css', 'h1', 1);
    $assert->elementsCount('css', 'nav[aria-label] a.apex-patterns-jump', count($families) + 1);

    // The title and its one description line.
    $assert->elementTextEquals('css', 'h1', 'Apex patterns');
    $assert->elementExists('css', 'h1 + p.bp-hero__lead');
    $assert->pageTextNotContains('Ready-made sections');

    // The first card's name, summary and a wireframe are present.
    $first = reset($patterns);
    $assert->pageTextContains($first['name']);
    $assert->pageTextContains($first['summary']);
    $assert->elementExists('css', '.apex-patterns-card__figure[aria-hidden="true"] .apex-patterns-wf');
    // Each Details control names its card (WCAG 2.4.6).
    $assert->elementsCount('css', '.apex-patterns-card__spec > summary > .apex-patterns-card__sr', count($patterns));
  }

  /**
   * The page is a standalone document, like the blueprint page.
   *
   * Nothing of the site's theme or Drupal's page is in it, it has no script
   * but its structured data, and a search engine and a social card get what
   * they read on /apex/blueprint.
   */
  public function testItIsAStandaloneDocument(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();

    $assert->elementNotExists('css', '.apex-page');
    $assert->elementNotExists('css', '#toolbar-administration');
    $assert->elementNotExists('css', 'script:not([type="application/ld+json"])');
    $assert->elementNotExists('css', '[style]');
    $assert->elementNotExists('css', '.apex-patterns-card__figure:not([aria-hidden="true"])');
    // Every details block is closed to begin with.
    $assert->elementNotExists('css', '.apex-patterns-card__spec[open]');
    foreach (['body > header', 'body > main', 'body > footer'] as $landmark) {
      $assert->elementsCount('css', $landmark, 1);
    }

    $assert->elementExists('css', 'title:contains("Apex patterns")');
    $assert->elementExists('css', 'meta[name="description"][content*="ready-made layouts"]');
    $assert->elementExists('css', 'meta[name="robots"][content*="index"]');
    $assert->elementExists('css', 'link[rel="canonical"][href$="' . self::PATH . '"]');
    $assert->elementExists('css', 'meta[property="og:title"][content*="Apex patterns"]');
    $assert->elementExists('css', 'meta[name="twitter:card"]');
    $assert->elementExists('css', '.bp-foot__credit a[rel~="nofollow"]');

    $ldJson = $this->getSession()->getPage()->find('css', 'script[type="application/ld+json"]');
    $this->assertNotNull($ldJson);
    $data = json_decode($ldJson->getHtml(), TRUE);
    $this->assertIsArray($data, 'The structured data is not valid JSON.');
    $this->assertSame('CollectionPage', $data['@type']);
    $families = $this->container->get(PatternRegistryInterface::class)->families();
    $this->assertCount(count($families), $data['mainEntity']['itemListElement']);
    $this->assertStringEndsWith('/' . self::PATH . '#family-' . array_key_first($families), $data['mainEntity']['itemListElement'][0]['url']);
  }

  /**
   * A site is told what each pattern needs that it has not installed.
   *
   * A pattern can be used when every paragraph type in its tree is installed
   * on the test site. The installed types are read from the paragraphs_type
   * entity storage, not hard-coded, and the usable count is worked out from
   * them and each pattern's own bundles, not from the availability check under
   * test. Every other listed card names the module to enable, and
   * `pbp.simple.intro`, built only from `simple_bundle`, is usable.
   */
  public function testEverySectionButOneNamesWhatToEnable(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();

    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $installed = array_keys($this->container->get('entity_type.manager')->getStorage('paragraphs_type')->loadMultiple());
    $usable = 0;
    foreach ($this->visiblePatterns() as $pattern) {
      if (array_diff($availability->bundlesOf($pattern), $installed) === []) {
        $usable++;
      }
    }
    $listed = count($this->visiblePatterns());
    self::assertGreaterThanOrEqual(1, $usable);
    self::assertLessThan($listed, $usable);

    $assert->elementsCount('css', '.apex-patterns-card--missing', $listed - $usable);
    $assert->elementsCount('css', '.apex-patterns-card__missing', $listed - $usable);
    $assert->elementsCount('css', '.apex-patterns-card__badge--available', $usable);
    $assert->elementExists('css', '#pattern-pbp-simple-intro:not(.apex-patterns-card--missing) .apex-patterns-card__badge--available');
    $assert->pageTextContains('Enable paragraph_bundle_alert');
  }

  /**
   * The page carries its cache metadata and links its own stylesheet.
   */
  public function testCacheabilityAndStylesheets(): void {
    $this->drupalLogin($this->drupalCreateUser([self::PERMISSION]));
    $this->drupalGet(self::PATH);

    $tags = (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Tags');
    self::assertStringContainsString('apex_patterns:registry', $tags);
    self::assertStringContainsString('config:core.extension', $tags);
    self::assertStringContainsString('config:system.site', $tags);
    // Core optimises contexts in the header: user.permissions can be folded
    // into user.roles, and languages:language_interface reads as languages.
    $contexts = (string) $this->getSession()->getResponseHeader('X-Drupal-Cache-Contexts');
    self::assertMatchesRegularExpression('/user\.(permissions|roles)/', $contexts);
    self::assertStringContainsString('languages', $contexts);
    self::assertStringContainsString('theme', $contexts);

    // The shared standalone look (APEX parent) first, then the page's own
    // wireframes.
    $content = $this->getSession()->getPage()->getContent();
    $blueprint = strpos($content, StandaloneStylesheets::SHARED_STYLESHEET);
    $own = strpos($content, 'apex_patterns/css/patterns-book.css');
    self::assertNotFalse($blueprint);
    self::assertNotFalse($own);
    self::assertLessThan($own, $blueprint);
  }

  /**
   * The patterns the page lists: those whose required modules are enabled.
   *
   * `/apex/patterns` leaves a pattern out until the modules in its
   * `requires.modules` are enabled (CHANGELOG), so the price tiers pattern,
   * which requires apex_widgets, is not on a site without it.
   *
   * @return array<string, array<string, mixed>>
   *   The registry's patterns, keyed by id, without the hidden ones.
   */
  private function visiblePatterns(): array {
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $patterns = $this->container->get(PatternRegistryInterface::class)->patterns();
    return array_filter($patterns, static fn (array $pattern): bool => !$availability->hidden($pattern));
  }

}
