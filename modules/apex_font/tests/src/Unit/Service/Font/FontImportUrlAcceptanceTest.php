<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit\Service\Font;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontAttacher;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The one acceptance rule for a custom font import URL.
 *
 * `FontAttacherInterface::isAllowedFontImportUrl()` exposes `FontAttacher`'s
 * private `validateGoogleFontsUrl()`, the rule `attachImportFont()` uses to
 * decide whether to attach a saved URL. The settings form validator calls the
 * same method; this file proves the rule, and the form-side test proves the
 * form reads it rather than reimplementing it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FontAttacher::class)]
#[Group('apex_font')]
final class FontImportUrlAcceptanceTest extends TestCase {

  /**
   * Builds the service; the acceptance rule reads no theme setting.
   */
  private function attacher(): FontAttacher {
    return new FontAttacher(
      $this->createMock(FontDataProviderInterface::class),
      $this->createMock(ThemeDetectionServiceInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

  /**
   * URLs that must be accepted.
   *
   * @return list<array{0: string}>
   *   One URL per case.
   */
  public static function acceptedUrlProvider(): array {
    return [
      ['https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap'],
      ['https://fonts.gstatic.com/s/roboto/v30/font.woff2'],
    ];
  }

  /**
   * URLs that must be rejected, and why.
   *
   * @return list<array{0: string, 1: string}>
   *   URL, then a one-line reason (used only for the failure message).
   */
  public static function rejectedUrlProvider(): array {
    return [
      ['http://fonts.googleapis.com/css2?family=Roboto', 'not HTTPS'],
      ['https://evil.example.com/css2?family=Roboto', 'wrong host'],
      ['https://fonts.googleapis.com.evil.example.com/x', 'prefix-only host match'],
      ['javascript:alert(1)', 'dangerous scheme'],
      ['https://fonts.googleapis.com/x?a=javascript:alert(1)', 'dangerous pattern in query'],
      ['data:text/css,body{}', 'data URI'],
      ['', 'empty'],
      ['   ', 'whitespace only'],
    ];
  }

  /**
   * Every accepted URL is accepted.
   */
  #[DataProvider('acceptedUrlProvider')]
  public function testAnAcceptedUrlIsAllowed(string $url): void {
    self::assertTrue(
      $this->attacher()->isAllowedFontImportUrl($url),
      "{$url} should be an allowed font import URL.",
    );
  }

  /**
   * Every rejected URL is rejected, and the render path would drop it too.
   *
   * THE RED-PROOF: before `isAllowedFontImportUrl()` existed, there was no
   * public way to ask this question at all, so a form validator could not
   * have been written against it -- the method call itself is what the
   * fix adds.
   */
  #[DataProvider('rejectedUrlProvider')]
  public function testARejectedUrlIsNotAllowed(string $url, string $reason): void {
    self::assertFalse(
      $this->attacher()->isAllowedFontImportUrl($url),
      "{$url} should be rejected ({$reason}).",
    );
  }

}
