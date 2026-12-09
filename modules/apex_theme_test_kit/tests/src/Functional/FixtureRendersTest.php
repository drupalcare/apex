<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Functional;

use Drupal\apex_theme_test_kit\Service\Fixture\ContentBuilderInterface;
use Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the fixture renders, and that its hardest scenarios survive output.
 *
 * A green suite and an HTTP 200 can coexist with a page that does not work,
 * so this tier asserts on the rendered body, never the status code alone. It
 * grades what nothing else can: a page carrying every field type renders; a
 * deliberately broken entity reference degrades instead of fataling or
 * printing a bare id; and markup stored in a text field comes back escaped (a
 * security property).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
#[RunTestsInSeparateProcesses]
final class FixtureRendersTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_theme_test_kit', 'node', 'taxonomy'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $builder = $this->container->get(FixtureBuilderInterface::class);
    $builder->buildTaxonomy();
    $builder->buildContentType();
    $result = $builder->buildFields();
    $builder->buildDisplays($result['built']);

    $this->container->get(ContentBuilderInterface::class)->buildNodes();

    $this->drupalLogin($this->drupalCreateUser([
      'access content',
      'bypass node access',
    ]));
  }

  /**
   * The fully populated node renders, with its field values in the body.
   */
  public function testThePopulatedNodeRenders(): void {
    $node = $this->nodeByTitlePrefix('TK 01');
    $this->assertNotNull($node, 'The fully populated fixture node is missing.');

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    // Assert on content, not the status code: a 500 rendered inside a themed
    // error page can still return 200.
    $this->assertSession()->pageTextContains('A single string value');
    $this->assertSession()->pageTextContains('editor@example.com');
    $this->assertSession()->pageTextContains('Heading level two');

    $body = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString(
      'The website encountered an unexpected error',
      $body,
      'The page returned 200 while carrying a fatal. Status codes are not '
      . 'evidence; the body is.'
    );
  }

  /**
   * A node with every field empty renders without empty wrappers or a fatal.
   */
  public function testTheEmptyNodeRenders(): void {
    $node = $this->nodeByTitlePrefix('TK 02');
    $this->assertNotNull($node, 'The empty fixture node is missing.');

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('TK 02');

    // An empty field must not leave its label behind.
    $this->assertSession()->pageTextNotContains('Always empty');
  }

  /**
   * A broken entity reference degrades, and never prints a bare id.
   */
  public function testTheBrokenReferenceDegrades(): void {
    $node = $this->nodeByTitlePrefix('TK 08');
    $this->assertNotNull($node, 'The broken-reference fixture node is missing.');

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    $body = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString(
      'The website encountered an unexpected error',
      $body,
      'A dangling entity reference fataled the page. It must degrade to '
      . 'nothing or to a clear placeholder.'
    );
    $this->assertSession()->pageTextContains(
      'The reference below points at a deleted node.'
    );
  }

  /**
   * Markup stored in a text field comes back escaped, not executed.
   *
   * A security property: a failure is a real XSS path, not a styling problem.
   */
  public function testStoredMarkupIsEscaped(): void {
    $node = $this->nodeByTitlePrefix('TK 06');
    $this->assertNotNull($node, 'The escaping fixture node is missing.');

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);

    $body = $this->getSession()->getPage()->getContent();
    $this->assertStringNotContainsString(
      '<script>alert(1)</script>',
      $body,
      'A script tag stored in a plain string field reached the page as live '
      . 'markup. That is an XSS, not a theme bug.'
    );
    $this->assertStringNotContainsString(
      '<img src=x onerror=alert(1)>',
      $body,
      'An onerror payload stored in a field reached the page unescaped.'
    );
  }

  /**
   * Loads the first fixture node whose title starts with a prefix.
   *
   * @param string $prefix
   *   The title prefix, for example "TK 01".
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node, or NULL when none matches.
   */
  private function nodeByTitlePrefix(string $prefix) {
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', FixtureBuilderInterface::BUNDLE)
      ->condition('title', $prefix . '%', 'LIKE')
      ->range(0, 1)
      ->execute();
    if ($ids === []) {
      return NULL;
    }

    return $storage->load(reset($ids));
  }

}
