<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Path rules must match a URL alias, not only the internal system path.
 *
 * THE DEFECT. `ThemeSettingsSubscriber` invites rules written against an
 * alias -- the field description's own example is `card/*` -- but
 * `pathMatchesRules()` compared every rule against
 * `CurrentPathStack::getPath()` alone. That returns the INTERNAL path
 * (`node/5`) on any real request, because
 * `RouteProvider::getRouteCollectionForRequest()` resolves the alias and
 * calls `$this->currentPath->setPath($path, $request)`
 * (core/lib/Drupal/Core/Routing/RouteProvider.php:212-213) during routing,
 * before this service ever runs. So a site builder who wrote `card/*`,
 * exactly as invited, watched every rule using it do nothing.
 *
 * Core's own block-visibility condition
 * (`system.Plugin.Condition.RequestPath::evaluate()`) matches BOTH the
 * alias and the internal path for this exact reason. This fix reaches the
 * same two-path contract, sourcing the alias from the raw request path
 * (`Request::getPathInfo()`, already available via the RequestStack this
 * service already injects) rather than a new `path_alias.manager`
 * dependency -- see `PreloaderDecisionService::currentRequestPaths()`'s
 * docblock for why a 12th constructor argument was not the fix.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
final class PreloaderPathAliasRuleTest extends TestCase {

  /**
   * Builds the service with the path stack and request stubbed.
   *
   * @param string $pathRules
   *   The stored `preloader__path_rules` value.
   * @param string $internalPath
   *   What `CurrentPathStack::getPath()` returns -- the post-routing
   *   internal system path, e.g. 'node/5'.
   * @param string $rawRequestPath
   *   What the browser actually requested, e.g. '/card/123'. May equal the
   *   internal path when the visited URL carries no alias.
   *
   * @return \Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService
   *   The service under test.
   */
  private function service(
    string $pathRules,
    string $internalPath,
    string $rawRequestPath,
  ): PreloaderDecisionService {
    $settings = [
      'preloader__on' => TRUE,
      'preloader__disable_authenticated_on' => FALSE,
      'preloader__visibility' => 'entire_site',
      'preloader__path_rules' => $pathRules,
    ];

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $key) => $settings[$key] ?? NULL,
    );

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $currentUser = $this->createMock(AccountProxyInterface::class);
    $currentUser->method('isAuthenticated')->willReturn(FALSE);

    $pathMatcher = $this->createMock(PathMatcherInterface::class);
    $pathMatcher->method('isFrontPage')->willReturn(FALSE);

    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn('entity.node.canonical');

    $currentPath = $this->createMock(CurrentPathStack::class);
    $currentPath->method('getPath')->willReturn($internalPath);

    $requestStack = $this->createMock(RequestStack::class);
    $requestStack->method('getCurrentRequest')->willReturn(
      Request::create($rawRequestPath),
    );

    return new PreloaderDecisionService(
      $themeDetection,
      $configFactory,
      $currentUser,
      $pathMatcher,
      $currentPath,
      $this->createMock(FileUrlGeneratorInterface::class),
      $requestStack,
      $this->createMock(ThemeHandlerInterface::class),
      $routeMatch,
      $this->createMock(LoggerChannelInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

  /**
   * An include rule written against the alias now matches the alias.
   *
   * THE RED-PROOF CASE. The internal path is 'node/5'; the rule is written
   * against the alias 'card/123', exactly as the settings form's own
   * example invites ('card/*'). Before the fix this returned FALSE --
   * `pathMatchesRules()` only ever saw 'node/5'.
   */
  public function testAnAliasOnlyIncludeRuleMatchesTheAliasedPath(): void {
    $decision = $this->service('card/*', 'node/5', '/card/123')
      ->getDecision();

    self::assertTrue(
      $decision['show'],
      'An include rule written against the alias (card/*) did not match '
      . 'the aliased request (/card/123, internal node/5), so path rules '
      . 'invite a shape they cannot ever match.',
    );
  }

  /**
   * An exclude rule written against the alias now hides that aliased path.
   */
  public function testAnAliasOnlyExcludeRuleHidesTheAliasedPath(): void {
    $decision = $this->service('-/card/*', 'node/5', '/card/123')
      ->getDecision();

    self::assertFalse(
      $decision['show'],
      'An exclude rule written against the alias (-/card/*) did not hide '
      . 'the aliased request (/card/123, internal node/5).',
    );
  }

  /**
   * The internal path still matches when a rule is written against it.
   *
   * The control: the fix adds a second candidate path, and must not have
   * broken the case that already worked -- a rule written against the
   * internal system path, on a request with no alias at all.
   */
  public function testAnInternalPathRuleStillMatchesWithNoAliasInPlay(): void {
    $decision = $this->service('node/*', 'node/5', '/node/5')->getDecision();

    self::assertTrue(
      $decision['show'],
      'A rule written against the internal path (node/*) stopped matching '
      . 'a request with no alias, so the fix broke the case that already '
      . 'worked.',
    );
  }

  /**
   * A rule matching neither the alias nor the internal path still hides it.
   *
   * The other control: matching against two candidate paths must not turn
   * into matching against anything.
   */
  public function testAnUnrelatedIncludeRuleStillHidesTheOverlay(): void {
    $decision = $this->service('gallery/*', 'node/5', '/card/123')
      ->getDecision();

    self::assertFalse(
      $decision['show'],
      'A rule matching neither the alias (card/123) nor the internal path '
      . '(node/5) still showed the overlay.',
    );
  }

}
