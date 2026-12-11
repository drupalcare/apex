<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\file\Entity\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;

/**
 * The three AJAX endpoints: the scheme UI's only untrusted-input boundary.
 *
 * These controllers take a raw JSON body from a browser and turn it into a
 * scheme, an outbound AI call or a file read. Each guard is a property of an
 * HTTP request, unreachable from Unit or Kernel tests:
 * 1. /ajax/generate and /ajax/from-image need 'use ai color generation'
 *    because they spend the site owner's API budget; 'create color schemes'
 *    must not confer it.
 * 2. Both carry _csrf_request_header_token, which core enforces only for an
 *    authenticated request with a session cookie.
 * 3. generateFromImage() takes a file id from the body and must refuse
 *    anything but the requester's own local image.
 *
 * Runs on stark: no route gates on an APEX theme, so this also proves the
 * endpoints are not theme-dependent. Both modules are installed so the
 * "installed but unkeyed" 503 is reachable (the state of every stock site);
 * ColorSchemeCreationWithoutAiTest covers the other direction.
 * testTheSchemesUiIsWhereTheRoutingSaysItIs() requests the add form, which
 * catches a stale container service id that static tools cannot see.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeAiEndpointTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * `help` provides the `admin/help/{module}` route read by the last test.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'apex_ai_gateway', 'help'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The endpoint that generates a scheme from a text prompt, via a provider.
   */
  private const GENERATE = 'admin/config/apex/color-schemes/ajax/generate';

  /**
   * The endpoint that generates a scheme from an uploaded image.
   */
  private const FROM_IMAGE = 'admin/config/apex/color-schemes/ajax/from-image';

  /**
   * Each endpoint answers only to the permission its route declares.
   *
   * Asserted in both directions: 'create color schemes' must leave both AI
   * endpoints shut and 'use ai color generation' must open them. The CSRF
   * cell is last because it exists only over HTTP.
   */
  public function testEachEndpointAnswersOnlyToItsOwnPermission(): void {
    // Anonymous: no session, so the permission requirement is what answers.
    foreach ([self::GENERATE, self::FROM_IMAGE] as $path) {
      $this->assertSame(
        403,
        $this->postJson($path, [], NULL, FALSE)->getStatusCode(),
        sprintf('%s answered an anonymous request.', $path),
      );
    }

    // Authenticated with neither permission.
    $this->drupalLogin($this->drupalCreateUser());
    $token = $this->sessionToken();
    foreach ([self::GENERATE, self::FROM_IMAGE] as $path) {
      $this->assertSame(
        403,
        $this->postJson($path, [], $token)->getStatusCode(),
        sprintf('%s answered a user with no APEX permissions.', $path),
      );
    }

    // The scheme-authoring permission must not open the AI endpoints.
    $this->drupalLogin($this->drupalCreateUser(['create color schemes']));
    $token = $this->sessionToken();
    foreach ([self::GENERATE, self::FROM_IMAGE] as $path) {
      $this->assertSame(
        403,
        $this->postJson($path, ['prompt' => 'x', 'fid' => 1], $token)->getStatusCode(),
        sprintf('%s was opened by the scheme-authoring permission.', $path),
      );
    }

    $this->drupalLogin($this->drupalCreateUser(['use ai color generation']));
    $token = $this->sessionToken();
    // 400, not 403: the route is open and the controller's input check
    // answered.
    $this->assertSame(
      400,
      $this->postJson(self::GENERATE, [], $token)->getStatusCode(),
      "'use ai color generation' did not open the generate endpoint.",
    );

    // A permitted user with a session, but no CSRF header.
    $this->drupalLogin($this->drupalCreateUser([
      'create color schemes',
      'use ai color generation',
    ]));
    foreach ([self::GENERATE, self::FROM_IMAGE] as $path) {
      $this->assertSame(
        403,
        $this->postJson($path, [], NULL)->getStatusCode(),
        sprintf('%s accepted a session request with no CSRF token.', $path),
      );
    }
  }

  /**
   * With no provider configured, the AI endpoints refuse rather than call out.
   *
   * A stock site has no Key module, so ApiKeyManager returns NULL,
   * AiColorService::isAvailable() is FALSE and the controller must answer 503
   * with the manager's reason string. The 400s guard in front: an empty prompt
   * or missing file id is refused before availability is asked.
   */
  public function testAiEndpointsFailClosedWithNoProviderConfigured(): void {
    $this->assertFalse(
      $this->container->get('module_handler')->moduleExists('key'),
      'The Key module is installed, so the unconfigured path cannot be tested.',
    );

    $this->drupalLogin($this->drupalCreateUser(['use ai color generation']));
    $token = $this->sessionToken();

    $this->assertSame(
      400,
      $this->postJson(self::GENERATE, ['prompt' => ''], $token)->getStatusCode(),
      'An empty prompt was accepted.',
    );
    $this->assertSame(
      400,
      $this->postJson(self::FROM_IMAGE, [], $token)->getStatusCode(),
      'A missing file id was accepted.',
    );

    $response = $this->postJson(self::GENERATE, ['prompt' => 'a calm blue'], $token);
    $this->assertSame(
      503,
      $response->getStatusCode(),
      'The generate endpoint did not report the provider as unavailable.',
    );

    $body = $this->decode($response);
    $this->assertFalse($body['success'], 'An unavailable provider reported success.');
    $this->assertStringContainsString(
      'Key module',
      $body['error'],
      'The 503 did not say why the provider is unavailable.',
    );
  }

  /**
   * The image endpoint accepts only a local image the requester owns.
   *
   * The file id is request input; owner, local scheme and image mime type are
   * the only barrier to an arbitrary file. Each is asserted against a file
   * differing in one respect. The last case is the positive control: the
   * requester's own PNG reaches the availability check (503, not 403).
   */
  public function testImageEndpointRefusesFilesTheRequesterDoesNotOwn(): void {
    $owner = $this->drupalCreateUser(['use ai color generation']);
    $stranger = $this->drupalCreateUser();
    $this->drupalLogin($owner);
    $token = $this->sessionToken();

    $this->assertSame(
      404,
      $this->postJson(self::FROM_IMAGE, ['fid' => 987654], $token)->getStatusCode(),
      'An unknown file id was not reported as missing.',
    );

    $foreign = $this->createImageFile('foreign.png', (int) $stranger->id());
    $this->assertSame(
      403,
      $this->postJson(self::FROM_IMAGE, ['fid' => $foreign->id()], $token)->getStatusCode(),
      "Another user's image was accepted.",
    );

    $notAnImage = $this->createImageFile('notes.txt', (int) $owner->id(), 'text/plain');
    $this->assertSame(
      403,
      $this->postJson(self::FROM_IMAGE, ['fid' => $notAnImage->id()], $token)->getStatusCode(),
      'A non-image file was accepted.',
    );

    $own = $this->createImageFile('own.png', (int) $owner->id());
    $this->assertSame(
      503,
      $this->postJson(self::FROM_IMAGE, ['fid' => $own->id()], $token)->getStatusCode(),
      "The requester's own image did not get past the ownership guard.",
    );
  }

  /**
   * The schemes UI is at the path the routing file declares, and only there.
   *
   * The add form must render (a 200 would catch a white screen). The stale
   * /admin/config/apex/custom-schemes path is a 404, and the help page must
   * not link to it; links built with Url::fromRoute() cannot go stale.
   */
  public function testTheSchemesUiIsWhereTheRoutingSaysItIs(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'create color schemes',
      'edit color schemes',
      'use ai color generation',
      'administer color schemes',
      'access administration pages',
      // Help is a separate permission from the pages it documents.
      'access help pages',
    ]));

    $this->drupalGet('admin/config/apex/color-schemes/add');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/config/apex/custom-schemes');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('admin/help/apex_ai_gateway');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains(
      'admin/config/apex/custom-schemes',
    );
    // Built from Url::fromRoute().
    $this->assertSession()->linkByHrefExists(
      '/admin/config/apex/ai-settings',
    );
  }

  /**
   * Posts a JSON body to a path the way the module's own JavaScript does.
   *
   * @param string $path
   *   The internal path to post to.
   * @param array<string, mixed> $payload
   *   The request body, encoded as JSON.
   * @param string|null $token
   *   The CSRF token to send, or NULL to omit the header entirely.
   * @param bool $withSession
   *   Whether to send the current session cookies.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The raw response, with Guzzle's error throwing turned off so the status
   *   code is an assertion rather than an exception.
   */
  private function postJson(string $path, array $payload = [], ?string $token = NULL, bool $withSession = TRUE): ResponseInterface {
    $options = [
      'headers' => ['Content-Type' => 'application/json'],
      'body' => json_encode($payload, JSON_THROW_ON_ERROR),
      'http_errors' => FALSE,
    ];
    if ($token !== NULL) {
      $options['headers']['X-CSRF-Token'] = $token;
    }
    if ($withSession) {
      $options['cookies'] = $this->getSessionCookies();
    }

    return $this->getHttpClient()->post($this->buildUrl($path), $options);
  }

  /**
   * Reads the CSRF token for the currently logged-in session.
   *
   * @return string
   *   The token core will accept in the X-CSRF-Token header.
   */
  private function sessionToken(): string {
    return trim($this->drupalGet('session/token'));
  }

  /**
   * Decodes a JSON response body.
   *
   * @param \Psr\Http\Message\ResponseInterface $response
   *   The response to decode.
   *
   * @return array<string, mixed>
   *   The decoded body.
   */
  private function decode(ResponseInterface $response): array {
    $body = json_decode((string) $response->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($body, 'The endpoint did not return a JSON object.');

    return $body;
  }

  /**
   * Saves a small file owned by a given user.
   *
   * @param string $name
   *   The file name, used as-is in the public scheme.
   * @param int $uid
   *   The owner's user id.
   * @param string $mime
   *   The MIME type to record on the file entity.
   *
   * @return \Drupal\file\FileInterface
   *   The saved file entity.
   */
  private function createImageFile(string $name, int $uid, string $mime = 'image/png'): File {
    $uri = 'public://' . $name;
    // Real bytes: the controller resolves a realpath and stats it.
    file_put_contents($uri, 'apex-ai-test-fixture');

    $file = File::create([
      'uri' => $uri,
      'filename' => $name,
      'filemime' => $mime,
      'uid' => $uid,
      'status' => 1,
    ]);
    $file->save();

    return $file;
  }

}
