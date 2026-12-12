<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Unit;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex_menu_badge\AutoBadgeServiceInterface;
use Drupal\apex_menu_badge\MenuBadgeManager;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Url;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The manager's two jobs: expiry, and being the only source of a badge.
 *
 * The normalizer persists the expiry as `expires_date` plus optional
 * `expires_time`; the manager must read those exact keys. The manager is also
 * `apex_menu`'s MenuBadgeProviderInterface, so ::buildBadge() is the one place
 * the per-menu opt-in, the expiry and the manual-versus-automatic decision
 * live.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuBadgeManager::class)]
#[Group('apex_menu_badge')]
final class MenuBadgeManagerTest extends UnitTestCase {

  /**
   * Fixed "now" used as the request time: 2026-07-26 12:00:00 UTC.
   */
  private const NOW = 1785067200;

  /**
   * A badge whose date is in the past (no time) is expired after end of day.
   */
  public function testPastDateWithoutTimeIsExpired(): void {
    $manager = $this->manager();
    $link = $this->menuLink([
      'type' => 'new',
      'expires_date' => '2020-01-01',
    ]);

    self::assertTrue($manager->isBadgeExpired($link));
    self::assertNull($manager->getBadgeData($link, new CacheableMetadata()));
  }

  /**
   * A badge whose date is in the future is not expired and still renders.
   */
  public function testFutureDateIsNotExpired(): void {
    $manager = $this->manager();
    $link = $this->menuLink([
      'type' => 'new',
      'expires_date' => '2099-01-01',
    ]);

    self::assertFalse($manager->isBadgeExpired($link));
    self::assertIsArray($manager->getBadgeData($link, new CacheableMetadata()));
  }

  /**
   * Today's date without a time lives until 23:59:59 (end of day default).
   */
  public function testTodayWithoutTimeSurvivesUntilEndOfDay(): void {
    $manager = $this->manager();
    // "now" is 12:00, so a same-day badge with no explicit time is not yet
    // expired: it lives until the day's 23:59:59.
    $link = $this->menuLink([
      'type' => 'new',
      'expires_date' => '2026-07-26',
    ]);

    self::assertFalse($manager->isBadgeExpired($link));
  }

  /**
   * An explicit time earlier today makes the badge already expired.
   */
  public function testExplicitEarlierTimeTodayIsExpired(): void {
    $manager = $this->manager();
    // "now" is 12:00; an 08:00 expiry today has already passed.
    $link = $this->menuLink([
      'type' => 'new',
      'expires_date' => '2026-07-26',
      'expires_time' => '08:00',
    ]);

    self::assertTrue($manager->isBadgeExpired($link));
  }

  /**
   * No expiry date means the badge never expires.
   */
  public function testNoExpiryDateNeverExpires(): void {
    $manager = $this->manager();
    $link = $this->menuLink(['type' => 'new']);

    self::assertFalse($manager->isBadgeExpired($link));
    self::assertIsArray($manager->getBadgeData($link, new CacheableMetadata()));
  }

  /**
   * The pre-split `expires` key still expires a badge.
   *
   * Links saved before the date/time split carry it and nothing migrates
   * them, so both readers accept it.
   */
  public function testLegacyExpiresKeyStillExpires(): void {
    $manager = $this->manager();
    $link = $this->menuLink([
      'type' => 'new',
      'expires' => '2020-01-01',
    ]);

    self::assertTrue($manager->isBadgeExpired($link));
    self::assertNull($manager->getBadgeData($link, new CacheableMetadata()));
  }

  /**
   * The expiry is evaluated in the site's timezone, not PHP's ambient one.
   *
   * Drupal sets the ambient timezone per viewing user, so `strtotime()` would
   * expire the same badge at different moments for different readers. "Now"
   * is 12:00 UTC; a badge expiring at 13:00 in a zone 2 hours ahead of UTC
   * has already passed, while the same wall-clock time read as UTC has not.
   */
  public function testExpiryUsesTheSiteTimezone(): void {
    $manager = $this->manager(timezone: 'Europe/Kyiv');
    $link = $this->menuLink([
      'type' => 'new',
      'expires_date' => '2026-07-26',
      'expires_time' => '13:00',
    ]);

    self::assertTrue($manager->isBadgeExpired($link));
    self::assertFalse(
      $this->manager()->isBadgeExpired($link),
      'The same badge is still live when the site runs on UTC.',
    );
  }

  /**
   * An opted-out menu gets no badge, however complete the stored payload is.
   *
   * `enabled_menus` must gate the badge itself, not only the admin UI and the
   * stylesheet; `apex_menu` snapshots the payload into `item.props` before
   * this module is otherwise consulted.
   */
  public function testTheOptInGatesTheBadge(): void {
    $manager = $this->manager(enabledMenus: []);

    self::assertNull($manager->buildBadge(
      ['apex_badge' => ['type' => 'new']],
      'main',
      NULL,
      new CacheableMetadata(),
    ));
  }

  /**
   * An opted-in menu gets the full SDC prop set.
   *
   * The shape is the contract MenuBadgeProviderInterface declares and the
   * `apex_menu_badge:badge` component reads; a missing key is a Twig error
   * under `strict_variables`, and a string text_size gives
   * `--apex-menu-badge-font-size: mdpx`.
   */
  public function testAnOptedInMenuGetsTheFullPropSet(): void {
    $badge = $this->manager()->buildBadge(
      ['apex_badge' => ['type' => 'sale', 'style' => 'pill']],
      'main',
      NULL,
      new CacheableMetadata(),
    );

    self::assertIsArray($badge);
    self::assertSame([
      'type',
      'text',
      'style',
      'text_size',
      'bg_color',
      'text_color',
      'css_class',
    ], array_keys($badge));
    self::assertSame('sale', $badge['type']);
    self::assertSame('Sale', $badge['text']);
    self::assertIsInt($badge['text_size']);
    self::assertSame(
      'apex-menu__badge apex-menu__badge--sale apex-menu__badge--style-pill',
      $badge['css_class'],
    );
  }

  /**
   * A link with no stored badge and no automatic one gets nothing.
   */
  public function testNoBadgeDataYieldsNull(): void {
    self::assertNull($this->manager()->buildBadge([], 'main', NULL, new CacheableMetadata()));
  }

  /**
   * The automatic badge fills a link that has no manual one.
   *
   * It arrives from the auto-badge service without text_size or colors and is
   * normalized to the same prop set, since templates read those keys
   * unconditionally.
   */
  public function testTheAutomaticBadgeIsNormalizedToThePropSet(): void {
    $badge = $this->manager(autoBadges: TRUE, auto: $this->autoPayload())
      ->buildBadge([], 'main', $this->url(), new CacheableMetadata());

    self::assertIsArray($badge);
    self::assertSame('updated', $badge['type']);
    self::assertSame(11, $badge['text_size']);
    self::assertSame('', $badge['bg_color']);
    self::assertStringContainsString('--auto', $badge['css_class']);
  }

  /**
   * With the feature off, an automatic badge is never asked for.
   */
  public function testAutomaticBadgesAreOffByDefault(): void {
    self::assertNull(
      $this->manager(auto: $this->autoPayload())
        ->buildBadge([], 'main', $this->url(), new CacheableMetadata()),
    );
  }

  /**
   * The `auto_badge_priority` key decides when both badges apply.
   *
   * "Automatic badges override manual" must be able to override a live manual
   * badge.
   */
  public function testPriorityArbitratesBetweenBothBadges(): void {
    $stored = ['apex_badge' => ['type' => 'sale']];

    $manual = $this->manager(
      autoBadges: TRUE,
      auto: $this->autoPayload(),
    )->buildBadge($stored, 'main', $this->url(), new CacheableMetadata());
    self::assertIsArray($manual);
    self::assertSame('sale', $manual['type'], 'Manual wins by default.');

    $automatic = $this->manager(
      autoBadges: TRUE,
      priority: 'auto',
      auto: $this->autoPayload(),
    )->buildBadge($stored, 'main', $this->url(), new CacheableMetadata());
    self::assertIsArray($automatic);
    self::assertSame('updated', $automatic['type']);
  }

  /**
   * An expired manual badge is not one that "could apply".
   *
   * The automatic badge fills the link under either priority, since nothing
   * live is overridden.
   */
  public function testAnExpiredManualBadgeLetsTheAutomaticOneThrough(): void {
    $badge = $this->manager(autoBadges: TRUE, auto: $this->autoPayload())
      ->buildBadge(
        ['apex_badge' => ['type' => 'sale', 'expires_date' => '2020-01-01']],
        'main',
        $this->url(),
        new CacheableMetadata(),
      );

    self::assertIsArray($badge);
    self::assertSame('updated', $badge['type']);
  }

  /**
   * An unexpired expiry bounds the max-age to the badge's last live second.
   *
   * "Now" is 12:00:00 UTC; expiry 12:30:00 leaves 1800 s. The tag is there
   * because the site timezone was read to compute the expiry.
   */
  public function testAnUnexpiredExpiryBoundsTheMaxAge(): void {
    $cacheability = new CacheableMetadata();
    $badge = $this->manager()->buildBadge(
      ['apex_badge' => ['type' => 'sale', 'expires_date' => '2026-07-26', 'expires_time' => '12:30:00']],
      'main',
      NULL,
      $cacheability,
    );

    self::assertIsArray($badge);
    self::assertSame(1800, $cacheability->getCacheMaxAge());
    self::assertContains('config:system.date', $cacheability->getCacheTags());
  }

  /**
   * At the expiry second itself the badge still shows, with max-age 0.
   *
   * Core serves an entry through its expire second, and the badge flips only
   * when the request time is greater than the expiry.
   */
  public function testTheExpirySecondIsLiveWithMaxAgeZero(): void {
    $cacheability = new CacheableMetadata();
    $badge = $this->manager()->buildBadge(
      ['apex_badge' => ['type' => 'sale', 'expires_date' => '2026-07-26', 'expires_time' => '12:00:00']],
      'main',
      NULL,
      $cacheability,
    );

    self::assertIsArray($badge);
    self::assertSame(0, $cacheability->getCacheMaxAge());
  }

  /**
   * An expired badge, and one with no expiry, add no max-age.
   */
  public function testExpiredAndNonExpiringBadgesStayPermanent(): void {
    $expired = new CacheableMetadata();
    self::assertNull($this->manager()->buildBadge(
      ['apex_badge' => ['type' => 'sale', 'expires_date' => '2020-01-01']],
      'main',
      NULL,
      $expired,
    ));
    self::assertSame(Cache::PERMANENT, $expired->getCacheMaxAge());

    $forever = new CacheableMetadata();
    $this->manager()->buildBadge(
      ['apex_badge' => ['type' => 'sale']],
      'main',
      NULL,
      $forever,
    );
    self::assertSame(Cache::PERMANENT, $forever->getCacheMaxAge());
    self::assertNotContains('config:system.date', $forever->getCacheTags());
  }

  /**
   * With a manual and an automatic badge, the nearer change bounds the render.
   *
   * The candidate that loses the priority contest counts too.
   */
  public function testTheNearerOfManualAndAutomaticWins(): void {
    $stored = ['apex_badge' => ['type' => 'sale', 'expires_date' => '2026-07-26', 'expires_time' => '12:30:00']];

    $autoNearer = new CacheableMetadata();
    $this->manager(autoBadges: TRUE, auto: $this->autoPayload(), autoMaxAge: 600)
      ->buildBadge($stored, 'main', $this->url(), $autoNearer);
    self::assertSame(600, $autoNearer->getCacheMaxAge());

    $manualNearer = new CacheableMetadata();
    $this->manager(autoBadges: TRUE, auto: $this->autoPayload(), autoMaxAge: 3600)
      ->buildBadge($stored, 'main', $this->url(), $manualNearer);
    self::assertSame(1800, $manualNearer->getCacheMaxAge());
  }

  /**
   * The provider declares what a menu render varies by.
   *
   * Every APEX menu merges this, including the renders that produce no badge,
   * so opting a menu in takes effect without a cache clear.
   */
  public function testCacheabilityNamesTheSettings(): void {
    $manager = $this->manager();

    self::assertSame(
      ['config:apex_menu_badge.settings'],
      $manager->getCacheTags(),
    );
    self::assertSame([], $manager->getCacheContexts());
  }

  /**
   * Builds a manager with the request time fixed at self::NOW.
   *
   * @param list<string>|null $enabledMenus
   *   Menus opted in to badges; defaults to `main`.
   * @param bool $autoBadges
   *   Whether the automatic-badge feature is on.
   * @param string $priority
   *   Which badge wins when both could apply.
   * @param array<string, mixed>|null $auto
   *   What the auto-badge service returns for any URL.
   * @param string $timezone
   *   The site's default timezone.
   * @param int|null $autoMaxAge
   *   A max-age the auto-badge service reports to the collector, if any.
   *
   * @return \Drupal\apex_menu_badge\MenuBadgeManager
   *   The manager under test.
   */
  private function manager(
    ?array $enabledMenus = NULL,
    bool $autoBadges = FALSE,
    string $priority = 'manual',
    ?array $auto = NULL,
    string $timezone = 'UTC',
    ?int $autoMaxAge = NULL,
  ): MenuBadgeManager {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(self::NOW);

    $configFactory = $this->getConfigFactoryStub([
      'apex_menu_badge.settings' => [
        'enabled_menus' => $enabledMenus ?? ['main'],
        'enable_auto_badges' => $autoBadges,
        'auto_badge_priority' => $priority,
      ],
      'system.date' => ['timezone' => ['default' => $timezone]],
    ]);

    $autoService = $this->createMock(AutoBadgeServiceInterface::class);
    $autoService->method('getAutoBadgeForUrl')->willReturnCallback(
      static function (Url $url, RefinableCacheableDependencyInterface $cacheability) use ($auto, $autoMaxAge): ?array {
        if ($autoMaxAge !== NULL) {
          $cacheability->mergeCacheMaxAge($autoMaxAge);
        }
        return $auto;
      },
    );

    // The color guard is the real one, not a mock: the tests prove which
    // payloads it refuses (as in the sibling MenuIconManagerTest).
    $manager = new MenuBadgeManager(
      $time,
      $configFactory,
      $autoService,
      new CssColorSanitizer(),
    );
    $manager->setStringTranslation($this->getStringTranslationStub());

    return $manager;
  }

  /**
   * The array the auto-badge service returns for a recently changed node.
   *
   * @return array<string, mixed>
   *   An automatic badge payload, in the service's own shorter shape.
   */
  private function autoPayload(): array {
    return [
      'type' => 'updated',
      'text' => 'Updated',
      'style' => 'default',
      'css_class' => 'apex-menu__badge apex-menu__badge--updated '
        . 'apex-menu__badge--style-default apex-menu__badge--auto',
      'auto' => TRUE,
    ];
  }

  /**
   * A link target the auto-badge service can be asked about.
   *
   * @return \Drupal\Core\Url
   *   A stubbed URL.
   */
  private function url(): Url {
    $url = $this->getMockBuilder(Url::class)
      ->disableOriginalConstructor()
      ->getMock();

    return $url;
  }

  /**
   * Builds a menu link whose stored options carry the given badge data.
   *
   * @param array<string, mixed> $badge
   *   The `apex_badge` option payload.
   *
   * @return \Drupal\menu_link_content\MenuLinkContentInterface
   *   The stubbed menu link content entity.
   */
  private function menuLink(array $badge): MenuLinkContentInterface {
    $item = $this->createMock(FieldItemInterface::class);
    $item->method('getValue')
      ->willReturn(['options' => ['apex_badge' => $badge]]);

    $list = $this->createMock(FieldItemListInterface::class);
    $list->method('first')->willReturn($item);

    $link = $this->createMock(MenuLinkContentInterface::class);
    $link->method('get')->with('link')->willReturn($list);
    $link->method('getMenuName')->willReturn('main');

    return $link;
  }

  /**
   * A color written straight to link.options cannot inject a declaration.
   *
   * Anything writing `link.options['apex_badge']['bg_color']` without the menu
   * link form (migration, config import, JSON:API, presave) reaches the
   * render path raw, and `badge.twig:20-24` interpolates it into
   * `style="--apex-menu-badge-bg: {value}"`. Attribute escaping stops quote
   * break-out, but the result is a valid style attribute carrying an attacker
   * declaration. The sibling apex_menu_icon guards the same path
   * (`MenuIconManager.php:113-117`, pinned by
   * `MenuIconManagerTest::testABypassWriteCannotInjectADeclaration`).
   */
  public function testABypassWriteCannotInjectADeclaration(): void {
    $badge = $this->buildBadgeFrom([
      'type' => 'new',
      'bg_color' => 'red; position: fixed; inset: 0; z-index: 9999',
    ]);

    self::assertSame('', $badge['bg_color']);
  }

  /**
   * The text color is guarded on the same path, not only the background.
   *
   * Both are emitted by `badge.twig`; guarding one would leave the other
   * exploitable.
   */
  public function testTheTextColorIsGuardedToo(): void {
    $badge = $this->buildBadgeFrom([
      'type' => 'new',
      'text_color' => '#fff; background-image: url(https://example.com/x)',
    ]);

    self::assertSame('', $badge['text_color']);
  }

  /**
   * A bare hex is normalized on the read path, exactly as on write.
   *
   * The control: the tests above would pass against a guard that refused
   * everything. ::sanitizeColor() applies what the save boundary applies, so a
   * bare `123abc` from a migration renders like one typed into the form.
   */
  public function testBareHexIsPrefixedOnTheReadPath(): void {
    $badge = $this->buildBadgeFrom([
      'type' => 'new',
      'bg_color' => '123abc',
      'text_color' => '#ffffff',
    ]);

    self::assertSame('#123abc', $badge['bg_color']);
    self::assertSame('#ffffff', $badge['text_color']);
  }

  /**
   * Builds a badge payload from raw link options, as a bypass writer would.
   *
   * @param array<string, mixed> $badgeData
   *   The raw stored payload.
   *
   * @return array<string, mixed>
   *   The built badge.
   */
  private function buildBadgeFrom(array $badgeData): array {
    $badge = $this->manager()->buildBadge(
      ['apex_badge' => $badgeData],
      'main',
      NULL,
      new CacheableMetadata(),
    );
    // Without this the assertions above would run on NULL.
    self::assertIsArray($badge, 'The payload builds; otherwise nothing above '
      . 'is being measured.');

    return $badge;
  }

}
