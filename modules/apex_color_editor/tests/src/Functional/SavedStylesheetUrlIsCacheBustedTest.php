<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

/**
 * The save endpoint hands the browser the URL core itself would render.
 *
 * **The other half of the save path.** Its sibling,
 * RegionColorStylesheetAddressabilityTest, pins that the Live Editor can
 * *find* the persisted `<link>` it has to replace. This class pins that
 * replacing it actually repaints, which is a different failure mode with a
 * different cause: HTTP caching, not DOM addressability. Both have to hold or
 * a save appears to do nothing.
 *
 * **The defect this pins.** `RegionColorController::resolveCssUrl()` returned
 * `fileUrlGenerator->generateString($uri)` and nothing else, on the strength
 * of a docblock claiming *"cache busting still comes from the content hash in
 * the filename"*. There is no such hash — `CSS_FILE_URI` is a constant, and
 * `ApexCssFileManagerInterface`'s own docblock records that the `?v=<hash>`
 * convention was **removed** because a query string in the path made core
 * refuse to aggregate the file at all. So every save returned a byte-identical
 * URL for different bytes, and a browser holding the previous response is
 * entitled to serve it: the editor swaps the link, the network stays silent,
 * and the page keeps painting the colors the owner just changed away from.
 *
 * **Why the assertion is "equal to the rendered href" rather than "contains a
 * query string".** Core's `CssCollectionRenderer::render()` appends
 * `AssetQueryStringInterface::get()` to every non-aggregate file link, and the
 * JS writes its href into the same document. Equality is the stronger claim
 * and the one that matters twice over: it fails if the endpoint drops the
 * buster (the bug above), and it fails if the endpoint invents a *different*
 * one — a resurrected `?v=<hash>` would cache-bust correctly and still make
 * the next page load re-fetch a file the browser already had, because core
 * would render the other URL.
 *
 * **What is deliberately not asserted: that two saves differ.** Core derives
 * the buster from `getRequestTime()` in base 36, so two saves inside the same
 * wall-clock second share it. That is core's own granularity, inherited on
 * purpose rather than worked around — matching what core renders is the
 * contract, and a bespoke finer-grained token would break the equality above.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class SavedStylesheetUrlIsCacheBustedTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color_editor'];

  /**
   * The selector the Live Editor uses to find the sheet it swaps.
   *
   * Same handle as the addressability test, for the same reason: the href
   * this class compares against is the one on *that* element, not on some
   * other stylesheet that happens to sit nearby.
   */
  private const EDITOR_SELECTOR =
    'link[rel="stylesheet"][data-apex-generated="region-colors"]';

  /**
   * A color distinctive enough to be worth repainting for.
   */
  private const COLOR = '#123456';

  /**
   * The URL the save endpoint returns is the one the page renders.
   *
   * Drives the real HTTP endpoint rather than the controller method, because
   * `generateString()` needs a request to resolve a base path and the whole
   * point is the value that reaches the browser.
   */
  public function testTheSavedUrlMatchesTheHrefCoreRenders(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));

    $saved = $this->saveColor();
    $this->assertIsString(
      $saved,
      'The save endpoint returned no stylesheet URL, so the editor has '
      . 'nothing to swap the link for.',
    );

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSame(
      $this->renderedHref(),
      $saved,
      'The URL the save endpoint hands the Live Editor is not the URL core '
      . 'renders for the same stylesheet. If the endpoint dropped the cache '
      . 'buster, the browser may repaint from its cached copy of the old '
      . 'sheet and the save appears to do nothing.',
    );
  }

  /**
   * That URL carries core's current asset query string, not some other token.
   *
   * The equality above would also pass if *both* sides lost their buster — a
   * regression in `CssCollectionRenderer` usage, or the sheet rejoining an
   * aggregate. This names the value independently, so the two assertions
   * cannot fail in the same direction and stay green together.
   */
  public function testTheUrlCarriesCoresGlobalCacheBuster(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer themes']));

    $saved = (string) $this->saveColor();
    $buster = $this->container->get('asset.query_string')->get();

    $this->assertNotSame(
      '0',
      $buster,
      'Core has never reset its asset query string, so the write path never '
      . 'told it the stylesheet changed.',
    );
    $this->assertStringEndsWith(
      '?' . $buster,
      $saved,
      'The saved stylesheet URL does not end in core\'s global cache '
      . 'buster, so nothing guarantees the browser re-fetches it.',
    );
  }

  /**
   * Posts one region color through the real save endpoint.
   *
   * @return string|null
   *   The `cssUrl` the endpoint returned, or NULL when it returned none.
   */
  private function saveColor(): ?string {
    $region = (string) array_key_first(
      $this->container->get('apex.regions_provider')->getRegions(),
    );

    $response = $this->postSave([
      'theme' => 'apex_theme',
      'regions' => [$region => ['background' => self::COLOR]],
    ]);
    $this->assertSame(
      200,
      $response->getStatusCode(),
      'The save endpoint refused the request, so nothing below measures the '
      . 'URL it returns.',
    );

    $body = json_decode(
      (string) $response->getBody(),
      TRUE,
      512,
      JSON_THROW_ON_ERROR,
    );
    $this->assertIsArray($body);

    return isset($body['cssUrl']) ? (string) $body['cssUrl'] : NULL;
  }

  /**
   * Posts a JSON body to the save route the way the module's JavaScript does.
   *
   * @param array<string, mixed> $payload
   *   The request body.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The raw response.
   */
  private function postSave(array $payload): ResponseInterface {
    return $this->getHttpClient()->post(
      $this->buildUrl('admin/api/apex/region-colors/save'),
      [
        'headers' => [
          'Content-Type' => 'application/json',
          'X-CSRF-Token' => trim($this->drupalGet('session/token')),
        ],
        'body' => json_encode($payload, JSON_THROW_ON_ERROR),
        'cookies' => $this->getSessionCookies(),
        'http_errors' => FALSE,
      ],
    );
  }

  /**
   * The href core rendered for the persisted region-colors stylesheet.
   *
   * @return string
   *   The href of the one addressable sheet, or '' when the page has none.
   */
  private function renderedHref(): string {
    $links = $this->getSession()->getPage()->findAll(
      'css',
      self::EDITOR_SELECTOR,
    );
    $this->assertCount(
      1,
      $links,
      'Expected exactly one addressable region-colors stylesheet on the page.',
    );

    return (string) $links[0]->getAttribute('href');
  }

}
