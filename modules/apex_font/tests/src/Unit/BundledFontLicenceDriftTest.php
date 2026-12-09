<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every bundled font family ships the licence text its licence requires.
 *
 * `assets/font-files/` bundles the font binaries so a site can self-host them
 * (`font__global_local_on`, `font__heading_local_on`) instead of using
 * Google's CDN. All are GPL-compatible, but OFL 1.1 § 2 and the MIT licence
 * require the copyright notice and licence text to be distributed with the
 * files. Each family's OFL.txt carries its own copyright line and Reserved Font
 * Name, so one shared copy would not satisfy the licence; there is one file per
 * family, taken from its own upstream directory.
 *
 * This is a test because a family added by copying a directory would otherwise
 * arrive without a licence and no code gate can see a missing text file.
 *
 * @see https://openfontlicense.org/documents/OFL.txt
 */
#[Group('apex')]
#[Group('apex_font')]
final class BundledFontLicenceDriftTest extends TestCase {

  /**
   * Licence file names, keyed by a string the file's body must contain.
   *
   * The body check separates a real licence from an empty file or a saved 404
   * page.
   */
  private const LICENCE_FILES = [
    'OFL.txt' => ['SIL OPEN FONT LICENSE Version 1.1'],
    'UFL.txt' => ['UBUNTU FONT LICENCE Version 1.0'],
    // Font Awesome 7 has two licences (icons, code); both needles are required
    // so a file missing either half fails. Neither appears in any OFL file.
    'LICENSE.txt' => [
      '# Icons: CC BY 4.0 License',
      '# Code: MIT License',
    ],
    // Material Symbols ships one Apache 2.0 file; the version line is the
    // needle because 'Apache License' alone would match a NOTICE quoting it.
    'LICENSE-APACHE.txt' => [
      'Apache License',
      'Version 2.0, January 2004',
    ],
  ];

  /**
   * Third-party files that are licensed here but do not live in a family dir.
   *
   * These vendored stylesheets sit one directory above the tree the other
   * tests scan. Keyed by path relative to `assets/`, valued by the licence
   * file covering it, so a failure says which licence lost its subject.
   */
  private const LICENSED_STRAYS = [
    'font-awesome-7.0.1.css' => 'font-files/fontawesome-7/LICENSE.txt',
    'material-symbols-outlined.css' => 'font-files/material-symbols/LICENSE-APACHE.txt',
    'material-symbols-rounded.css' => 'font-files/material-symbols/LICENSE-APACHE.txt',
    'material-symbols-sharp.css' => 'font-files/material-symbols/LICENSE-APACHE.txt',
  ];

  /**
   * Every bundled family directory carries a valid licence file.
   */
  public function testEveryBundledFamilyShipsItsLicence(): void {
    $families = $this->bundledFamilies();

    // Control: a scan that found no directories would pass everything below.
    $this->assertGreaterThanOrEqual(70, count($families), sprintf(
      'Expected at least 70 bundled font families under assets/font-files/, '
      . 'found %d. That means this scan is looking in the wrong place, not '
      . 'that the module shed its fonts.',
      count($families),
    ));

    $missing = [];
    $empty = [];
    foreach ($families as $name => $dir) {
      $found = FALSE;
      foreach (self::LICENCE_FILES as $file => $needles) {
        $path = $dir . '/' . $file;
        if (!is_file($path)) {
          continue;
        }
        $found = TRUE;
        $contents = (string) file_get_contents($path);
        foreach ($needles as $needle) {
          if (!str_contains($contents, $needle)) {
            $empty[] = $name . '/' . $file . ' (no "' . $needle . '" in it)';
          }
        }
      }
      if (!$found) {
        $missing[] = $name;
      }
    }

    $this->assertSame([], $missing, sprintf(
      "%d bundled font families ship no licence text:\n  %s\n"
      . 'OFL 1.1 and MIT both require the licence to travel with the files. '
      . 'Fetch that family\'s own licence from its upstream directory - '
      . 'google/fonts keeps them at ofl/<family>/OFL.txt - and commit it '
      . 'beside the binaries.',
      count($missing),
      implode("\n  ", $missing),
    ));

    $this->assertSame([], $empty, sprintf(
      "%d licence file(s) exist but do not contain the licence:\n  %s",
      count($empty),
      implode("\n  ", $empty),
    ));
  }

  /**
   * Each OFL licence opens with a copyright notice.
   *
   * OFL 1.1 § 2 requires the copyright notice, not merely the licence body.
   * This does not prove the notice is the right family's (it only checks the
   * first line starts with "Copyright"); the checksum test below does.
   */
  public function testEachOflOpensWithACopyrightNotice(): void {
    $bad = [];
    $checked = 0;

    foreach ($this->bundledFamilies() as $name => $dir) {
      $path = $dir . '/OFL.txt';
      if (!is_file($path)) {
        continue;
      }
      $checked++;
      $first = '';
      foreach (explode("\n", (string) file_get_contents($path)) as $line) {
        if (trim($line) !== '') {
          $first = trim($line);
          break;
        }
      }
      if (stripos($first, 'copyright') !== 0) {
        $bad[] = $name . ': ' . substr($first, 0, 60);
      }
    }

    $this->assertGreaterThanOrEqual(70, $checked, sprintf(
      'Only %d OFL.txt files were read. Expected the great majority of the '
      . 'bundle; a smaller number means the scan missed them.',
      $checked,
    ));

    $this->assertSame([], $bad, sprintf(
      "%d OFL.txt file(s) do not open with a copyright notice:\n  %s\n"
      . 'A generic OFL body satisfies a filename check and satisfies the '
      . 'licence for nobody - each family\'s own notice is the point.',
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * The attribution index and the directories agree, in both directions.
   *
   * `LICENSES.md` is derived from the licence files beside the binaries. A
   * family missing from it is unattributed; one listed but no longer bundled
   * is an attribution for a file that is not there.
   */
  public function testTheAttributionIndexMatchesWhatIsBundled(): void {
    $index = dirname(__DIR__, 3) . '/LICENSES.md';
    $this->assertFileExists($index, 'LICENSES.md is the attribution index a '
      . 'drupal.org reviewer is pointed at from README.md § License.');

    $contents = (string) file_get_contents($index);
    $families = $this->bundledFamilies();

    $unlisted = [];
    foreach (array_keys($families) as $name) {
      if (!str_contains($contents, '`' . $name . '`')) {
        $unlisted[] = $name;
      }
    }

    preg_match_all('/^\| `([a-z0-9-]+)` \|/m', $contents, $matches);
    $listed = $matches[1];
    $phantom = array_values(array_diff($listed, array_keys($families)));

    // Control: a regex that matched nothing would report zero phantoms.
    $this->assertGreaterThanOrEqual(70, count($listed), sprintf(
      'Only %d table rows were parsed out of LICENSES.md. The table format '
      . 'has changed and this check is now reading nothing.',
      count($listed),
    ));

    $this->assertSame([], $unlisted, sprintf(
      "%d bundled famil(ies) are missing from LICENSES.md:\n  %s",
      count($unlisted),
      implode("\n  ", $unlisted),
    ));

    $this->assertSame([], $phantom, sprintf(
      "%d famil(ies) are listed in LICENSES.md but no longer bundled:\n  %s",
      count($phantom),
      implode("\n  ", $phantom),
    ));
  }

  /**
   * No bundled licence file has changed since it was verified.
   *
   * "Family X ships X's licence" is about the file's identity, which no shape
   * check reaches: family names legitimately disagree with directories
   * (`roboto` and `roboto-condensed` share one notice), so a checksum is the
   * only pin. It proves a file has not changed, not where it came from.
   *
   * Two pins, `fontawesome-7/LICENSE.txt` and
   * `material-symbols/LICENSE-APACHE.txt`, open with an APEX-authored
   * provenance header because those directories ship a curated subset;
   * testTheCuratedLicencesQuoteUpstreamVerbatim() pins that exception.
   *
   * `LICENCE-CHECKSUMS.txt` holds the manifest and its regeneration procedure.
   * A red result means a licence file changed; never rebuild the manifest just
   * to go green. Hashes are LF-normalized because git stores LF, so raw bytes
   * would fail on a fresh clone.
   */
  public function testNoBundledLicenceHasChangedSinceItWasVerified(): void {
    $root = dirname(__DIR__, 3) . '/assets/font-files';
    $manifest = $root . '/LICENCE-CHECKSUMS.txt';
    $this->assertFileExists($manifest);

    $expected = [];
    foreach (explode("\n", (string) file_get_contents($manifest)) as $line) {
      if ($line === '' || str_starts_with($line, '#')) {
        continue;
      }
      [$hash, $path] = array_pad(preg_split('/\s+/', trim($line), 2) ?: [], 2, '');
      if ($hash !== '' && $path !== '') {
        $expected[$path] = $hash;
      }
    }

    // Control: a manifest that failed to parse would agree with everything.
    $this->assertGreaterThanOrEqual(70, count($expected), sprintf(
      'Only %d checksums parsed out of LICENCE-CHECKSUMS.txt.',
      count($expected),
    ));

    $wrong = [];
    $absent = [];
    foreach ($expected as $path => $hash) {
      $file = $root . '/' . $path;
      if (!is_file($file)) {
        $absent[] = $path;
        continue;
      }
      $bytes = str_replace("\r\n", "\n", (string) file_get_contents($file));
      $actual = hash('sha256', $bytes);
      if ($actual !== $hash) {
        $wrong[] = $path . ' (expected ' . substr($hash, 0, 12)
          . ', got ' . substr($actual, 0, 12) . ')';
      }
    }

    // Both directions: a licence listed but gone is as bad as one altered.
    $unlisted = [];
    foreach ($this->bundledFamilies() as $name => $dir) {
      foreach (array_keys(self::LICENCE_FILES) as $file) {
        if (is_file($dir . '/' . $file)
          && !isset($expected[$name . '/' . $file])) {
          $unlisted[] = $name . '/' . $file;
        }
      }
    }

    $this->assertSame([], $wrong, sprintf(
      "%d licence file(s) are not what upstream publishes for that family:\n"
      . "  %s\n"
      . 'Do NOT regenerate the manifest to clear this. Find out which file '
      . 'changed and why - a cross-family copy looks exactly like this.',
      count($wrong),
      implode("\n  ", $wrong),
    ));

    $this->assertSame([], $absent, sprintf(
      "%d licence file(s) in the manifest no longer exist:\n  %s",
      count($absent),
      implode("\n  ", $absent),
    ));

    $this->assertSame([], $unlisted, sprintf(
      "%d licence file(s) are shipped but unpinned:\n  %s",
      count($unlisted),
      implode("\n  ", $unlisted),
    ));
  }

  /**
   * The two curated licences carry an APEX header AND the upstream text.
   *
   * All licences are upstream's verbatim except these two, which ship a
   * curated subset (woff2 only) and so open with an APEX provenance header
   * above the upstream text after a marker line.
   *
   * Asserted in both directions: a third file growing a header would quietly
   * make a licence ours instead of upstream's.
   */
  public function testTheCuratedLicencesQuoteUpstreamVerbatim(): void {
    $root = dirname(__DIR__, 3) . '/assets/font-files';
    $marker = 'UPSTREAM LICENCE FILE, quoted verbatim below.';

    // Anchored on a phrase from the licence body, so a header edit cannot
    // satisfy it.
    $curated = [
      'fontawesome-7/LICENSE.txt' => 'Fonticons, Inc.',
      'material-symbols/LICENSE-APACHE.txt' => 'Apache License',
    ];

    $found = [];
    foreach ($this->bundledFamilies() as $name => $dir) {
      foreach (array_keys(self::LICENCE_FILES) as $file) {
        $path = $dir . '/' . $file;
        if (!is_file($path)) {
          continue;
        }
        $body = (string) file_get_contents($path);
        if (str_contains($body, $marker)) {
          $found[] = $name . '/' . $file;
        }
      }
    }
    sort($found);

    $expected = array_keys($curated);
    sort($expected);

    // Exact set, both directions at once.
    $this->assertSame($expected, $found, sprintf(
      "The set of licence files carrying an APEX provenance header changed.\n"
      . "  expected: %s\n"
      . "  found:    %s\n"
      . 'A file that GAINED one is the serious direction: an upstream notice '
      . 'with our words on top of it is no longer upstream\'s notice. A file '
      . 'that LOST one means a curated directory now ships a licence that '
      . 'does not say which files it covers.',
      implode(', ', $expected),
      implode(', ', $found),
    ));

    foreach ($curated as $rel => $anchor) {
      $body = (string) file_get_contents($root . '/' . $rel);
      $at = strpos($body, $marker);
      $this->assertNotFalse($at, $rel . ' lost its verbatim marker.');
      $this->assertStringContainsString(
        $anchor,
        substr($body, $at),
        $rel . ' no longer quotes the upstream licence below its header; '
        . 'the header is not a substitute for the notice.',
      );
    }
  }

  /**
   * Third-party files outside the family tree still have a licence.
   *
   * The vendored stylesheets sit one directory above the family scan root, so
   * they are checked separately.
   */
  public function testLicensedStraysStillHaveTheirLicence(): void {
    $assets = dirname(__DIR__, 3) . '/assets';

    foreach (self::LICENSED_STRAYS as $stray => $licence) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($stray)) {
        continue;
      }
      $this->assertFileExists($assets . '/' . $stray, sprintf(
        'The vendored file %s is gone. If it was removed deliberately, '
        . 'remove it from LICENSED_STRAYS too - an entry guarding nothing '
        . 'reads as a rule nobody broke.',
        $stray,
      ));
      $this->assertFileExists($assets . '/' . $licence, sprintf(
        '%s is licensed by %s, which does not exist.', $stray, $licence,
      ));
      $this->assertStringContainsString(
        basename($stray),
        (string) file_get_contents($assets . '/' . $licence),
        sprintf(
          '%s does not name %s, so nothing connects the file to its licence '
          . 'for a reviewer reading either one.',
          $licence,
          basename($stray),
        ),
      );
    }
  }

  /**
   * Every bundled family directory, keyed by name.
   *
   * @return array<string, string>
   *   Directory name => absolute path.
   */
  private function bundledFamilies(): array {
    $root = dirname(__DIR__, 3) . '/assets/font-files';
    $found = [];

    foreach ((array) scandir($root) as $entry) {
      if (!is_string($entry) || $entry === '.' || $entry === '..') {
        continue;
      }
      $path = $root . '/' . $entry;
      if (is_dir($path)) {
        $found[$entry] = $path;
      }
    }

    ksort($found);

    return $found;
  }

}
