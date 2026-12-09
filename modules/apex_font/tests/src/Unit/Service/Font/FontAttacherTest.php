<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit\Service\Font;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_font\Service\Font\FontAttacher;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests FontAttacher::getActiveCdnDomains() — the preconnect privacy fix.
 *
 * The attacher is the single source of truth for which CDN origins the
 * current configuration actually connects to, so preconnect hints are only
 * emitted for domains genuinely in use. Setting keys mirror
 * FontAttacherInterface constants.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FontAttacher::class)]
#[Group('apex_font')]
final class FontAttacherTest extends UnitTestCase {

  /**
   * Builds an attacher over the given theme settings.
   *
   * @param array<string, mixed> $settings
   *   Stored values keyed by setting key.
   *
   * @return \Drupal\apex_font\Service\Font\FontAttacher
   *   The attacher under test.
   */
  private function attacher(array $settings): FontAttacher {
    $dataProvider = $this->createMock(FontDataProviderInterface::class);
    $dataProvider->method('hasLocalSupport')->willReturn(TRUE);
    // getActiveCdnDomains() now validates the stored value against these, so
    // an unstubbed mock returns [] and every host assertion below would pass
    // for the wrong reason -- the shape of green test that measures nothing.
    $dataProvider->method('getFontAwesomeVersions')->willReturn([
      'fa7' => ['label' => 'Font Awesome 7', 'version' => '7.0.1'],
    ]);
    $dataProvider->method('getMaterialSymbolsStyles')->willReturn([
      'outlined' => ['label' => 'Material Symbols Outlined'],
      'rounded' => ['label' => 'Material Symbols Rounded'],
      'sharp' => ['label' => 'Material Symbols Sharp'],
    ]);

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key): mixed => $settings[$key] ?? NULL,
    );

    return new FontAttacher($dataProvider, $themeDetection, $provider);
  }

  /**
   * Nothing external configured means no CDN origins are advertised.
   */
  public function testNoActiveCdnDomains(): void {
    $this->assertSame([], $this->attacher([])->getActiveCdnDomains());
  }

  /**
   * A locally-loaded Google font advertises no origins.
   */
  public function testLocalGoogleFontNoDomains(): void {
    $attacher = $this->attacher([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => 1,
    ]);

    $this->assertSame([], $attacher->getActiveCdnDomains());
  }

  /**
   * An externally-loaded Google font advertises the Google origins.
   */
  public function testExternalGoogleFont(): void {
    $attacher = $this->attacher([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => 0,
    ]);

    $this->assertSame(
      ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
      $attacher->getActiveCdnDomains(),
    );
  }

  /**
   * A custom import URL advertises the Google origins.
   */
  public function testImportUrlAddsGoogle(): void {
    $attacher = $this->attacher([
      'font__import_url_1' => 'https://fonts.googleapis.com/css2?family=Roboto',
    ]);

    $this->assertSame(
      ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
      $attacher->getActiveCdnDomains(),
    );
  }

  /**
   * Font Awesome advertises cdnjs only when it is actually fetched from there.
   *
   * The local case is the one worth pinning: a preconnect to a host the page
   * never contacts is a wasted connection AND a privacy hint that is untrue,
   * and nothing on the rendered page would reveal it.
   */
  public function testFontAwesomeDomains(): void {
    $this->assertSame(
      ['https://cdnjs.cloudflare.com'],
      $this->attacher(['font__awesome' => 'fa7'])->getActiveCdnDomains(),
    );

    $this->assertSame(
      [],
      $this->attacher([
        'font__awesome' => 'fa7',
        'font__awesome_local_on' => 1,
      ])->getActiveCdnDomains(),
      'Serving Font Awesome locally still advertised cdnjs.',
    );

    // A value left behind by a removed version must advertise nothing.
    $this->assertSame(
      [],
      $this->attacher(['font__awesome' => 'fa4-cdn'])->getActiveCdnDomains(),
      'An unknown Font Awesome version advertised a host anyway.',
    );
  }

  /**
   * The local/CDN switch selects the library it names, both ways, both sets.
   *
   * Swapping the `-in` and `-ex` suffixes in `attachFontAwesome()` and
   * `attachMaterialSymbols()` would invert the feature (local serves the CDN
   * library), so the pairing is pinned here at the Unit tier.
   */
  public function testTheLocalSwitchSelectsTheLibraryItNames(): void {
    $cases = [
      ['font__awesome', 'fa7', 'font__awesome_local_on', 'apex_font/font-awesome-fa7'],
      ['font__material_symbols', 'outlined', 'font__material_symbols_local_on', 'apex_font/material-symbols-outlined'],
    ];

    foreach ($cases as [$key, $value, $localKey, $base]) {
      foreach ([TRUE => '-in', FALSE => '-ex'] as $local => $suffix) {
        $attachments = [];
        $this->attacher([$key => $value, $localKey => $local ? 1 : 0])
          ->attachFonts($attachments);

        $this->assertContains(
          $base . $suffix,
          $attachments['#attached']['library'] ?? [],
          sprintf(
            '%s with local=%s attached %s, not %s. A swapped suffix serves the '
            . 'CDN copy to a site that asked for the local one.',
            $key,
            $local ? 'ON' : 'OFF',
            implode(', ', $attachments['#attached']['library'] ?? ['nothing']),
            $base . $suffix,
          ),
        );

        $this->assertNotContains(
          $base . ($local ? '-ex' : '-in'),
          $attachments['#attached']['library'] ?? [],
          'Both variants were attached at once.',
        );
      }
    }
  }

  /**
   * A setting left at its default attaches no icon library at all.
   */
  public function testNoIconLibraryIsAttachedByDefault(): void {
    $attachments = [];
    $this->attacher([])->attachFonts($attachments);
    $libraries = array_map(
      'strval',
      $attachments['#attached']['library'] ?? [],
    );

    // Asserted on the filtered list, not inside a foreach: with no settings
    // the array is empty and a loop body would never run.
    $icons = array_values(array_filter(
      $libraries,
      static fn (string $l): bool =>
        str_contains($l, 'font-awesome-') || str_contains($l, 'material-symbols-'),
    ));

    $this->assertSame([], $icons, sprintf(
      'A default install attached an icon library: %s',
      implode(', ', $icons),
    ));
  }

  /**
   * Material Symbols advertises the Google hosts, and only when external.
   */
  public function testMaterialSymbolsDomains(): void {
    $this->assertSame(
      ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
      $this->attacher(['font__material_symbols' => 'outlined'])->getActiveCdnDomains(),
    );

    $this->assertSame(
      [],
      $this->attacher([
        'font__material_symbols' => 'rounded',
        'font__material_symbols_local_on' => 1,
      ])->getActiveCdnDomains(),
      'Serving Material Symbols locally still advertised Google.',
    );

    $this->assertSame(
      [],
      $this->attacher(['font__material_symbols' => 'nonsense'])->getActiveCdnDomains(),
      'An unknown Material Symbols style advertised a host anyway.',
    );
  }

  /**
   * A "none" selection is not treated as active.
   */
  public function testNoneSelectionInactive(): void {
    $attacher = $this->attacher([
      'font__awesome' => 'none',
    ]);

    $this->assertSame([], $attacher->getActiveCdnDomains());
  }

  /**
   * A `_local_on` left behind by a "none" selection reaches nothing.
   *
   * `font__awesome_local_on` and `font__material_symbols_local_on` are
   * `#states`-hidden at "none" and deliberately not reset: the attach methods
   * return at the "none" check before reading the flag, and
   * `getActiveCdnDomains()` gates on the version/style map, which has no
   * "none" key. So the stale value has no reachable consumer.
   *
   * Resetting it would be wrong: the flag is a site policy ("contact no
   * third-party host"), and zeroing it would silently put a GDPR-conscious
   * site back on cdnjs and Google the next time an icon set is enabled.
   */
  public function testAStaleLocalFlagUnderNoneReachesNothing(): void {
    $cases = [
      ['font__awesome', 'font__awesome_local_on', 'font-awesome-'],
      ['font__material_symbols', 'font__material_symbols_local_on', 'material-symbols-'],
    ];

    foreach ($cases as [$key, $localKey, $needle]) {
      // The stale state: the feature was switched off, the flag was not.
      $attacher = $this->attacher([$key => 'none', $localKey => 1]);

      $attachments = [];
      $attacher->attachFonts($attachments);
      $libraries = array_map(
        'strval',
        $attachments['#attached']['library'] ?? [],
      );
      // Filtered, not looped: an empty array would skip a foreach body.
      $leaked = array_values(array_filter(
        $libraries,
        static fn (string $l): bool => str_contains($l, $needle),
      ));

      $this->assertSame([], $leaked, sprintf(
        '%s is "none" but %s=1 still attached: %s. A flag whose feature is '
        . 'off must reach nothing.',
        $key,
        $localKey,
        implode(', ', $leaked),
      ));

      $this->assertSame([], $attacher->getActiveCdnDomains(), sprintf(
        '%s is "none" but %s=1 still advertised a host to preconnect to.',
        $key,
        $localKey,
      ));
    }

    // The control, and it is the half that makes the loop above mean
    // something. The same flag WITH a real selection must reach the local
    // library - otherwise this test would pass just as happily against an
    // attacher that had been broken to attach nothing at all.
    $attachments = [];
    $this->attacher([
      'font__awesome' => 'fa7',
      'font__awesome_local_on' => 1,
    ])->attachFonts($attachments);

    $this->assertContains(
      'apex_font/font-awesome-fa7-in',
      $attachments['#attached']['library'] ?? [],
      'The control failed: the local flag reaches nothing even with a real '
      . 'selection, so the assertions above prove nothing.',
    );
  }

  /**
   * The special/site-name/title toggles reuse shouldLoadLocally() exactly.
   *
   * B9-F: each gets its own local-loading toggle, never a second mechanism.
   * Both the library selected and the advertised CDN origin must follow the
   * toggle for all three slots.
   */
  public function testSpecialSiteNameAndTitleLocalSwitch(): void {
    $cases = [
      [
        'font__special', 'apex-akronim', 'font__special_local_on',
        'apex_font/gfin-special-akronim', 'apex_font/gfex-special-akronim',
      ],
      [
        'font__site_name', 'apex-kaushan-script', 'font__site_name_local_on',
        'apex_font/gfin-sitename-kaushan-script',
        'apex_font/gfex-sitename-kaushan-script',
      ],
      [
        'font__title', 'apex-yeseva-one', 'font__title_local_on',
        'apex_font/gfin-title-yeseva-one', 'apex_font/gfex-title-yeseva-one',
      ],
    ];

    foreach ($cases as [$key, $value, $localKey, $localLib, $externalLib]) {
      // Toggle ON: the local library is attached and no Google host is
      // advertised for this slot.
      $attachments = [];
      $onAttacher = $this->attacher([$key => $value, $localKey => 1]);
      $onAttacher->attachFonts($attachments);
      $this->assertContains(
        $localLib,
        $attachments['#attached']['library'] ?? [],
        sprintf('%s=1 did not attach %s.', $localKey, $localLib),
      );
      $this->assertSame(
        [],
        $onAttacher->getActiveCdnDomains(),
        sprintf('%s=1 still advertised a Google host for %s.', $localKey, $key),
      );

      // Toggle OFF (the existing default): the CDN library is attached and
      // the Google hosts are advertised, unchanged from before this task.
      $attachments = [];
      $offAttacher = $this->attacher([$key => $value, $localKey => 0]);
      $offAttacher->attachFonts($attachments);
      $this->assertContains(
        $externalLib,
        $attachments['#attached']['library'] ?? [],
        sprintf('%s=0 did not attach %s.', $localKey, $externalLib),
      );
      $this->assertSame(
        ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
        $offAttacher->getActiveCdnDomains(),
        sprintf('%s=0 did not advertise the Google hosts for %s.', $localKey, $key),
      );
    }
  }

  /**
   * Combined configuration advertises every used origin, once each.
   */
  public function testCombinedConfiguration(): void {
    $attacher = $this->attacher([
      'font__global' => 'apex-roboto',
      'font__global_local_on' => 0,
      'font__awesome' => 'fa7',
    ]);

    $this->assertSame(
      [
        'https://fonts.googleapis.com',
        'https://fonts.gstatic.com',
        'https://cdnjs.cloudflare.com',
      ],
      $attacher->getActiveCdnDomains(),
    );
  }

}
