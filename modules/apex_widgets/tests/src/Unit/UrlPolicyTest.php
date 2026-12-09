<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\Service\Url\UrlPolicy;
use Drupal\Component\Utility\UrlHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Only absolute http(s) URLs pass the widget URL policy.
 *
 * Both directions are pinned: a policy that refused everything would pass
 * the refusals, and one that allowed everything would pass the allowances.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(UrlPolicy::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class UrlPolicyTest extends TestCase {

  /**
   * The protocol list core held before this test widened it.
   *
   * @var list<string>
   */
  private array $savedProtocols = [];

  /**
   * {@inheritdoc}
   *
   * Widens core's allowed protocols to what a real site allows
   * (filter.settings:filter_protocols lists ftp, mailto, tel and more).
   * With core's two-protocol default the module's own allowlist would be
   * untested, because stripDangerousProtocols() alone would refuse ftp.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->savedProtocols = array_values(UrlHelper::getAllowedProtocols());
    UrlHelper::setAllowedProtocols([
      'http', 'https', 'ftp', 'news', 'nntp', 'tel', 'telnet', 'mailto',
      'irc', 'ssh', 'sftp', 'webcal', 'rtsp',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    UrlHelper::setAllowedProtocols($this->savedProtocols);
    parent::tearDown();
  }

  /**
   * Allowed and refused external URLs.
   *
   * @param string $url
   *   The URL.
   * @param bool $allowed
   *   Whether it must pass.
   */
  #[DataProvider('externalUrls')]
  public function testExternal(string $url, bool $allowed): void {
    $this->assertSame($allowed, (new UrlPolicy())->isAllowedExternal($url));
  }

  /**
   * Allowed and refused link destinations (external or site path).
   *
   * @param string $uri
   *   The destination.
   * @param bool $allowed
   *   Whether it must pass.
   */
  #[DataProvider('linkDestinations')]
  public function testLink(string $uri, bool $allowed): void {
    $this->assertSame($allowed, (new UrlPolicy())->isAllowedLink($uri));
  }

  /**
   * Link destination cases.
   *
   * @return array<string, array{string, bool}>
   *   Destination and whether it is allowed.
   */
  public static function linkDestinations(): array {
    return [
      'site path' => ['/contact', TRUE],
      'site path with query' => ['/search?q=x', TRUE],
      'external' => ['https://www.example.com/', TRUE],
      'protocol-relative' => ['//evil.example.com/', FALSE],
      'javascript' => ['javascript:alert(1)', FALSE],
      'bare word' => ['contact', FALSE],
      'empty' => ['', FALSE],
      'ftp' => ['ftp://example.com/', FALSE],
    ];
  }

  /**
   * External URL cases.
   *
   * @return array<string, array{string, bool}>
   *   URL and whether it is allowed.
   */
  public static function externalUrls(): array {
    return [
      'https' => ['https://www.example.com/report?y=2026#t', TRUE],
      'http' => ['http://example.com', TRUE],
      'upper-case scheme' => ['HTTPS://example.com/', TRUE],
      'javascript' => ['javascript:alert(1)', FALSE],
      'javascript with slashes' => ['javascript://example.com/%0Aalert(1)', FALSE],
      'data' => ['data:text/html;base64,PHNjcmlwdD4=', FALSE],
      'ftp' => ['ftp://example.com/file', FALSE],
      'mailto' => ['mailto:someone@example.com', FALSE],
      'protocol-relative' => ['//example.com/x', FALSE],
      'relative path' => ['/node/1', FALSE],
      'empty' => ['', FALSE],
      'leading space' => [' https://example.com', FALSE],
      'not a url' => ['https://exa mple.com', FALSE],
    ];
  }

}
