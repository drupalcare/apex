<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Functional;

use Drupal\apex_color_editor\Controller\RegionColorController;
use Drupal\Core\Url;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Routing\Route;

/**
 * The three JSON endpoints: this module's entire write surface.
 *
 * Apex_color_editor had five src/ files and no test of any kind, which made it
 * the worst-covered module in the tree; it is also the only one of the two
 * worst that declares routes. What it ships is a REST-shaped controller that
 * writes theme configuration from a browser request body, and every guard on
 * that path is a property of an HTTP request rather than of a method call:
 *
 *   1. Three routes, one permission, and two of them mutate config. Core
 *      only enforces `_csrf_request_header_token` for a request that arrives
 *      with a session cookie — which is to say, only for a real browser. A
 *      Unit test that calls the controller directly proves nothing about it,
 *      and a mutating route added without that requirement would pass every
 *      static gate we run.
 *   2. `validateThemeName()` is the module's trust boundary. Every endpoint
 *      takes a caller-supplied theme name and hands it to
 *      `$themeName . '.settings'` — a config object name — after an allowlist
 *      regex and an extension-list lookup. It answers three ways (default,
 *      accept, refuse) and only the HTTP status distinguishes them.
 *   3. Load, save and wipe are the same config store seen three ways. Their
 *      contract is not "the writer returned TRUE": it is that a subsequent
 *      loadAll — which deliberately resets the config cache first, because the
 *      editor must not trust the snapshot baked into the page — reads back
 *      what the browser just sent.
 *   4. Reset is global, and there is no per-region anything. Three endpoints
 *      were deleted on 2026-08-11 — a single-region read, a single-region
 *      reset and an active-region scan — because no shipped UI reached any of
 *      them, which left three unexercised config-writing and config-reading
 *      paths behind a permission. testResetIsGlobalOnly() is what keeps them
 *      from growing back by accident.
 *   5. There is one gate and it is core's `administer themes`. The module
 *      declares no permission of its own, because recoloring the site is
 *      deliberately not delegable — see
 *      testTheModuleDeclaresNoPermissionOfItsOwn().
 *
 * The route list is read from the router rather than restated here, so a route
 * added to the module without coverage fails this class rather than slipping
 * past it.
 *
 * Fixture rule, both clauses: the module stores through theme settings (its own
 * hook_config_schema_info_alter() merges `color_editor__on` into
 * apex_theme.settings, and the colors it writes are apex_color's
 * `color__{region}_{attribute}` keys in the same object), and its hooks are
 * gated on ThemeDetectionService::isApexTheme().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_color_editor')]
#[RunTestsInSeparateProcesses]
final class ColorEditorApiContractTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_color_editor'];

  /**
   * The one permission every route in the module actually requires.
   */
  private const PERMISSION = 'administer themes';

  /**
   * A region to paint, and the attribute to paint it with.
   *
   * A list of pairs rather than an attribute-keyed map: the Recursive Domain
   * Guard sniff cannot tell a literal class constant from a Form/Render array
   * and would demand an is_string() guard that is provably dead here.
   */
  private const COLORS = [
    ['background', '#123456'],
    ['link', '#abcdef'],
  ];

  /**
   * The account that holds the permission, shared by most test methods.
   */
  private ?UserInterface $administrator = NULL;

  /**
   * Every route the module declares answers an administrator.
   *
   * The cheapest assertion in the suite and the one that catches the most:
   * a `$container->get('some.string')` typo in ::create() is invisible to
   * PHPStan, to PHPCS and to a Unit test that constructs the controller
   * directly, and fatal on the first real request. Nine constructor
   * arguments make that a real risk here.
   *
   * Reading the routes from the router rather than listing them means a route
   * added later is covered the day it is added.
   */
  public function testEveryDeclaredRouteAnswersAnAdministrator(): void {
    $this->loginAsAdministrator();
    $token = $this->sessionToken();
    $routes = $this->apiRoutes();

    $this->assertNotEmpty(
      $routes,
      'No route resolves to RegionColorController; the routing file or the '
      . 'controller class was renamed without the other.',
    );

    foreach (array_keys($routes) as $name) {
      $route = $routes[$name];
      $response = $this->request($name, $route, $token);
      $this->assertSame(
        200,
        $response->getStatusCode(),
        sprintf('Route %s did not answer an administrator.', $name),
      );
    }
  }

  /**
   * No endpoint answers a caller without the permission its routes declare.
   *
   * Asserted for an anonymous request and for an authenticated one, because
   * the two fail through different code: anonymous has no session, so core's
   * CSRF check stands aside and the permission requirement is what answers.
   * The authenticated request carries a valid token precisely so that its 403
   * is attributable to the permission and not to the CSRF header.
   */
  public function testNoEndpointAnswersWithoutTheThemePermission(): void {
    $routes = $this->apiRoutes();

    foreach (array_keys($routes) as $name) {
      $route = $routes[$name];
      $this->assertSame(
        403,
        $this->request($name, $route, NULL, FALSE)->getStatusCode(),
        sprintf('Route %s answered an anonymous request.', $name),
      );
    }

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $token = $this->sessionToken();

    foreach (array_keys($routes) as $name) {
      $route = $routes[$name];
      $this->assertSame(
        403,
        $this->request($name, $route, $token)->getStatusCode(),
        sprintf('Route %s answered a user without %s.', $name, self::PERMISSION),
      );
    }
  }

  /**
   * Every mutating route is CSRF-protected, and the protection works.
   *
   * Two claims, and the first is the one that outlives this test run. The
   * routing file is the only place the pairing between "this route writes
   * config" and "this route needs a token" is expressed, and nothing else
   * checks that the pairing holds — so it is derived from the route's own
   * methods here rather than restated as a list. A POST route added without
   * the requirement turns this red on the day it is added.
   *
   * The second claim is behavioral and only exists over HTTP: a fully
   * permitted user, with a valid session, posting without the X-CSRF-Token
   * header, must be refused.
   */
  public function testEveryMutatingRouteRequiresCsrfHeader(): void {
    $this->loginAsAdministrator();
    $token = $this->sessionToken();
    $mutating = 0;

    $routes = $this->apiRoutes();
    foreach (array_keys($routes) as $name) {
      $route = $routes[$name];
      $writes = in_array('POST', $route->getMethods(), TRUE);
      $declares = $route->getRequirement('_csrf_request_header_token') !== NULL;

      $this->assertSame(
        $writes,
        $declares,
        sprintf(
          'Route %s declares methods [%s] but %s a CSRF requirement.',
          $name,
          implode(', ', $route->getMethods()),
          $declares ? 'also declares' : 'declares no',
        ),
      );

      if (!$writes) {
        continue;
      }

      $mutating++;
      $this->assertSame(
        403,
        $this->request($name, $route, NULL)->getStatusCode(),
        sprintf('Route %s accepted a POST with no CSRF token.', $name),
      );
      $this->assertSame(
        200,
        $this->request($name, $route, $token)->getStatusCode(),
        sprintf('Route %s refused a POST with a valid CSRF token.', $name),
      );
    }

    $this->assertSame(
      2,
      $mutating,
      'The module no longer declares exactly two write endpoints; the '
      . 'new one needs its own round-trip coverage below.',
    );
  }

  /**
   * Reset is global, and no route addresses a single region.
   *
   * The product rule, in the maintainer's words (2026-08-10): *"when someone
   * says reset it means they don't want colors any more in the region — we
   * should not have any CSS attached."* One confirmed action, every region
   * cleared, the generated stylesheet deleted rather than rewritten empty.
   *
   * So this asserts the shape of the surface rather than a behavior: no
   * route carries a `{region}` placeholder, and none of the three deleted
   * route names is back. Written as an invariant because the decision is the
   * kind a later session re-derives from first principles and gets wrong —
   * "surely a per-region reset is convenient" is exactly how the deleted
   * endpoints came to exist, and none of them was ever reachable from the
   * panel. The wipe endpoint is the reset; testWipeAllClearsEveryRegion()
   * covers what it does.
   */
  public function testResetIsGlobalOnly(): void {
    $routes = $this->apiRoutes();

    foreach (array_keys($routes) as $name) {
      $this->assertStringNotContainsString(
        '{region}',
        $routes[$name]->getPath(),
        sprintf(
          'Route %s addresses a single region; color operations are '
          . 'whole-site by product decision.',
          $name,
        ),
      );
    }

    foreach (['apex_color.get', 'apex_color.reset', 'apex_color.active_regions'] as $deleted) {
      $this->assertArrayNotHasKey($deleted, $routes);
    }
  }

  /**
   * The caller-supplied theme name is validated at every entry point.
   *
   * This is the module's trust boundary: the value reaches
   * `$themeName . '.settings'` and selects which config object gets written.
   * The guard answers three ways and each is asserted at every endpoint — one
   * reading it from the query string, two from a JSON body, which is two
   * separate code paths that happen to call the same private method.
   *
   * The absent case matters as much as the refused one: omitting the parameter
   * is not an error, it selects apex_theme, and an endpoint that started
   * refusing it would break the editor's own first request.
   */
  public function testTheThemeNameIsValidatedAtEveryEntryPoint(): void {
    $this->loginAsAdministrator();
    $token = $this->sessionToken();

    $routes = $this->apiRoutes();
    foreach (array_keys($routes) as $name) {
      $route = $routes[$name];

      // Refused: syntactically impossible as a machine name.
      $this->assertSame(
        400,
        $this->request($name, $route, $token, TRUE, 'Not A Theme')
          ->getStatusCode(),
        sprintf('Route %s accepted a malformed theme name.', $name),
      );

      // Refused: well-formed, but no such theme exists.
      $this->assertSame(
        400,
        $this->request($name, $route, $token, TRUE, 'no_such_theme_here')
          ->getStatusCode(),
        sprintf('Route %s accepted an unknown theme name.', $name),
      );

      // Accepted: absent means apex_theme.
      $this->assertSame(
        200,
        $this->request($name, $route, $token, TRUE, NULL)->getStatusCode(),
        sprintf('Route %s refused an omitted theme name.', $name),
      );
    }

    // The default is not merely "not an error" — it is apex_theme, and
    // loadAll is the one endpoint that says so in its response body.
    $body = $this->decode($this->getJson('admin/api/apex/region-colors'));
    $this->assertTrue($body['ok']);
    $this->assertSame('apex_theme', $body['themeName']);
  }

  /**
   * A theme value in a JSON body that is not a string is answered with 400.
   *
   * The save and wipe-all endpoints read the theme name out of the decoded JSON
   * body, where any JSON type can arrive. Each non-string value (an array, an
   * integer, a boolean) must get the same 400 an unknown theme name gets, and
   * must not reach the config store. A body without a theme still means the
   * default theme and answers 200. The query-string endpoint is checked for
   * contrast: core refuses a non-scalar there before the controller runs.
   *
   * @param string $label
   *   The JSON type under test, for the failure message.
   * @param array<string, mixed> $theme
   *   One body fragment: the theme key set to a value of the type under test,
   *   or empty when the key is omitted.
   * @param int $expected
   *   The HTTP status both endpoints must answer.
   */
  #[DataProvider('nonStringThemeProvider')]
  public function testNonStringThemeInBodyIsRefusedWith400(string $label, array $theme, int $expected): void {
    $this->loginAsAdministrator();
    $token = $this->sessionToken();
    $region = $this->firstRegion();

    $bodies = [
      'admin/api/apex/region-colors/save' => $theme + [
        'regions' => [$region => ['background' => '#123456']],
      ],
      'admin/api/apex/region-colors/wipe-all' => $theme,
    ];

    foreach ($bodies as $path => $body) {
      $this->assertSame(
        $expected,
        $this->postJson((string) $path, $body, $token)->getStatusCode(),
        sprintf('%s with a theme of type "%s" did not answer %d.', $path, $label, $expected),
      );
    }
  }

  /**
   * Theme values in a body: each non-string type is refused, omitted is fine.
   *
   * @return array<string, array{0: string, 1: array<string, mixed>, 2: int}>
   *   Label, body fragment, expected status.
   */
  public static function nonStringThemeProvider(): array {
    return [
      'array' => ['array', ['theme' => ['apex_theme']], 400],
      'integer' => ['integer', ['theme' => 7], 400],
      'boolean true' => ['boolean', ['theme' => TRUE], 400],
      'boolean false' => ['boolean', ['theme' => FALSE], 400],
      'omitted' => ['omitted', [], 200],
    ];
  }

  /**
   * The query-string endpoint refuses a non-scalar theme before the controller.
   */
  public function testNonScalarThemeInTheQueryStringIsRefusedWith400(): void {
    $this->loginAsAdministrator();

    $this->assertSame(
      400,
      $this->getJson(Url::fromRoute(
        'apex_color_editor.load_all',
        [],
        ['query' => ['theme' => ['apex_theme']]],
      ))->getStatusCode(),
    );
  }

  /**
   * A save round-trips: what the browser posted is what loadAll reads back.
   *
   * The endpoint's promise is not that the writer returned TRUE. It is that a
   * separate request, in a separate PHP process, reading through a config
   * cache that loadAll deliberately resets first, sees the same values — which
   * is the only reason the editor can trust the panel it opens. The response
   * also carries `cssUrl`, the cache-busted stylesheet the JS swaps the
   * <link> against; a save that regenerated no CSS would hand the browser a
   * NULL there and leave the page painted with the old colors.
   */
  public function testSavedColorRoundTripsThroughLoadAll(): void {
    $this->loginAsAdministrator();
    $region = $this->firstRegion();

    $saved = $this->decode($this->save($region, self::COLORS));
    $this->assertTrue($saved['ok'], 'The save endpoint reported failure.');
    $this->assertNotNull(
      $saved['cssUrl'],
      'A save with two colors published no stylesheet.',
    );

    $state = $this->decode(
      $this->getJson('admin/api/apex/region-colors'),
    )['regions'];

    foreach (self::COLORS as [$attribute, $value]) {
      $this->assertSame(
        $value,
        $state[$region][$attribute] ?? NULL,
        sprintf('%s.%s did not survive the round trip.', $region, $attribute),
      );
    }
  }

  /**
   * A value the writer rejects is named in the response, not called saved.
   *
   * The writer skips invalid entries by contract and still returns TRUE,
   * so the endpoint used to answer "Colors saved successfully." for a color
   * it threw away (DEFECTS.md W4-G-B3, verified 2026-09-27). The valid half
   * of the same request is still saved, which is the control that the save
   * itself worked.
   */
  public function testRejectedColorIsReportedNotCalledSaved(): void {
    $this->loginAsAdministrator();
    $region = $this->firstRegion();

    $saved = $this->decode($this->save($region, [
      ['background', '#123456'],
      ['link', 'not-a-color'],
    ]));

    $this->assertTrue($saved['ok']);
    $this->assertSame([$region . '.link'], $saved['rejected']);
    $this->assertStringNotContainsString(
      'successfully',
      (string) $saved['message'],
    );

    $state = $this->decode(
      $this->getJson('admin/api/apex/region-colors'),
    )['regions'];
    $this->assertSame('#123456', $state[$region]['background'] ?? NULL);

    $clean = $this->decode($this->save($region, self::COLORS));
    $this->assertSame([], $clean['rejected']);
  }

  /**
   * Wipe-all clears every region and deletes the stylesheet.
   *
   * This is the module's only reset, so the assertion that matters is blast
   * radius: two regions are painted first, and both must come back empty.
   * A wipe that cleared only the regions it happened to iterate would pass
   * an assertion that looked at one region.
   *
   * It also answers `cssUrl: NULL`, which is not a degenerate case of the
   * save response but a distinct instruction to the JS — remove the <link>
   * rather than swap it. Rewriting the file empty would leave a stylesheet
   * attached to a site that asked to have no colors at all.
   */
  public function testWipeAllClearsEveryRegion(): void {
    $this->loginAsAdministrator();
    [$first, $second] = $this->twoRegions();

    $this->save($first, self::COLORS);
    $this->save($second, self::COLORS);

    $wiped = $this->decode($this->postJson(
      'admin/api/apex/region-colors/wipe-all',
      ['theme' => 'apex_theme'],
      $this->sessionToken(),
    ));
    $this->assertTrue($wiped['ok']);
    $this->assertNull(
      $wiped['cssUrl'],
      'Wipe-all pointed the browser at a stylesheet it had just deleted.',
    );

    $state = $this->decode(
      $this->getJson('admin/api/apex/region-colors'),
    )['regions'];
    foreach ([$first, $second] as $region) {
      foreach (self::COLORS as [$attribute]) {
        $this->assertSame(
          '',
          $state[$region][$attribute],
          sprintf('%s.%s survived the wipe.', $region, $attribute),
        );
      }
    }
  }

  /**
   * The module declares no permission of its own; the gate is core's.
   *
   * Product rule, maintainer 2026-08-10: applying colors to the site is an
   * advanced operation and deliberately **not delegable**. Whoever administers
   * the theme is the only one who may recolor it, so there is no narrow
   * "designer may recolor" role and none is to be added later.
   *
   * `use live color editor` used to be declared with `restrict access: true`
   * and read by nothing — every route and every hook already hung off core's
   * `administer themes`, so granting it opened nothing while the permissions
   * page implied otherwise. It was deleted on 2026-08-11 rather than wired up,
   * because wiring it up would have created exactly the delegable role the
   * product rule forbids.
   *
   * Both halves are asserted, because either one alone can be satisfied by a
   * mistake: a module permission that gates nothing is the defect that was
   * just removed, and a route quietly moved onto a non-core permission is the
   * same defect arriving from the other direction.
   */
  public function testTheModuleDeclaresNoPermissionOfItsOwn(): void {
    $declared = (array) $this->container
      ->get('user.permissions')
      ->getPermissions();

    $mine = [];
    foreach ($declared as $name => $permission) {
      if (is_array($permission) && ($permission['provider'] ?? '') === 'apex_color_editor') {
        $mine[] = $name;
      }
    }
    $this->assertSame(
      [],
      $mine,
      'apex_color_editor declares a permission of its own. Recoloring the '
      . 'site is deliberately not delegable: the gate is administer themes.',
    );

    $routes = $this->apiRoutes();
    $this->assertNotEmpty($routes, 'No module route was found to check.');
    foreach ($routes as $name => $route) {
      if (!is_string($name)) {
        continue;
      }
      $this->assertSame(
        self::PERMISSION,
        $route->getRequirement('_permission'),
        sprintf('Route %s no longer requires %s.', $name, self::PERMISSION),
      );
    }
  }

  /**
   * Logs in an account holding the permission the routes require.
   */
  private function loginAsAdministrator(): void {
    $this->administrator ??= $this->drupalCreateUser([self::PERMISSION]);
    $this->drupalLogin($this->administrator);
  }

  /**
   * Reads every route that resolves to the module's controller.
   *
   * @return array<string, \Symfony\Component\Routing\Route>
   *   Route name => route, in router order.
   */
  private function apiRoutes(): array {
    $routes = [];
    foreach ($this->container->get('router.route_provider')->getAllRoutes() as $name => $route) {
      // The routing file writes the FQCN with a leading backslash, which
      // ::class does not; core normalizes it later, the route provider does
      // not.
      $controller = ltrim((string) $route->getDefault('_controller'), '\\');
      if (str_starts_with($controller, RegionColorController::class . '::')) {
        $routes[$name] = $route;
      }
    }

    return $routes;
  }

  /**
   * Issues the request a route declares, as the module's own JavaScript would.
   *
   * @param string $name
   *   The route name.
   * @param \Symfony\Component\Routing\Route $route
   *   The route, whose methods decide GET versus POST.
   * @param string|null $token
   *   The CSRF token to send on a POST, or NULL to omit the header.
   * @param bool $withSession
   *   Whether to send the current session cookies.
   * @param string|false|null $theme
   *   The theme name to send; FALSE means "send the default, apex_theme" and
   *   NULL means "send no theme name at all".
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The raw response.
   */
  private function request(
    string $name,
    Route $route,
    ?string $token,
    bool $withSession = TRUE,
    string|false|null $theme = FALSE,
  ): ResponseInterface {
    $themeName = $theme === FALSE ? 'apex_theme' : $theme;

    if (!in_array('POST', $route->getMethods(), TRUE)) {
      $options = $themeName === NULL
        ? []
        : ['query' => ['theme' => $themeName]];

      return $this->getJson(
        Url::fromRoute($name, [], $options),
        $withSession,
      );
    }

    $body = ['regions' => [$this->firstRegion() => ['background' => '#123456']]];
    if ($themeName !== NULL) {
      $body['theme'] = $themeName;
    }

    return $this->postJson(
      Url::fromRoute($name),
      $body,
      $token,
      $withSession,
    );
  }

  /**
   * Posts a color diff for one region through the save endpoint.
   *
   * @param string $region
   *   The region machine name.
   * @param array<int, array{0: string, 1: string}> $colors
   *   Attribute / value pairs.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The raw response.
   */
  private function save(string $region, array $colors): ResponseInterface {
    $diff = [];
    foreach ($colors as [$attribute, $value]) {
      $diff[$attribute] = $value;
    }

    return $this->postJson(
      'admin/api/apex/region-colors/save',
      ['theme' => 'apex_theme', 'regions' => [$region => $diff]],
      $this->sessionToken(),
    );
  }

  /**
   * The first canonical region, read from the source of truth.
   *
   * @return string
   *   A region machine name the state writer will accept.
   */
  private function firstRegion(): string {
    return $this->twoRegions()[0];
  }

  /**
   * Two distinct canonical regions.
   *
   * @return array{0: string, 1: string}
   *   Two region machine names.
   */
  private function twoRegions(): array {
    $regions = array_keys(
      $this->container->get('apex.regions_provider')->getRegions(),
    );
    $this->assertGreaterThan(1, count($regions));

    return [(string) $regions[0], (string) $regions[1]];
  }

  /**
   * Gets a path, without letting Mink follow it into a page assertion.
   *
   * @param string|\Drupal\Core\Url $path
   *   The internal path, or a Url object carrying its own query.
   * @param bool $withSession
   *   Whether to send the current session cookies.
   *
   * @return \Psr\Http\Message\ResponseInterface
   *   The raw response.
   */
  private function getJson(string|Url $path, bool $withSession = TRUE): ResponseInterface {
    $options = ['http_errors' => FALSE];
    if ($withSession) {
      $options['cookies'] = $this->getSessionCookies();
    }

    return $this->getHttpClient()->get($this->buildUrl($path), $options);
  }

  /**
   * Posts a JSON body to a path the way the module's own JavaScript does.
   *
   * @param string|\Drupal\Core\Url $path
   *   The internal path to post to, or a Url object.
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
  private function postJson(
    string|Url $path,
    array $payload = [],
    ?string $token = NULL,
    bool $withSession = TRUE,
  ): ResponseInterface {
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
    $body = json_decode(
      (string) $response->getBody(),
      TRUE,
      512,
      JSON_THROW_ON_ERROR,
    );
    $this->assertIsArray($body, 'The endpoint did not return a JSON object.');

    return $body;
  }

}
