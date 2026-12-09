<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Breakpoint;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The COLLAPSE-breakpoint bounds are declared once, and everything derives.
 *
 * 320/1400 is declared once, in `SiteBreakpointServiceInterface`, owned by the
 * parent because the parent clamps with these bounds itself
 * (`SiteBreakpointService.php:45`) and may not depend on a sub-module (same
 * argument as `BreakpointLadder.php:30-33`).
 *
 * Three facts look like this one and are not:
 *
 * - The fixed ladder (`BreakpointLadder::PX = [576,768,992,1200,1400]`) is a
 *   set of sample widths for a type-scale ramp, pinned by `apex_menu`'s
 *   `BreakpointLadderDriftTest`. `1400` is in both systems, so the scanner
 *   never keys on a lone number.
 * - Per-module defaults (992, 768) are legitimately per-module
 *   (`apex_responsive_image` `LayoutContextResolver.php:52-54`).
 * - The theme's container-query ladder (`apex-container-queries.css`) is CSS
 *   and out of reach.
 *
 * `DimensionFieldRange` is untouched on purpose: it covers per-field
 * dimension domains, while a collapse breakpoint is a viewport fact with no
 * unit toggle.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[CoversClass(SiteBreakpointServiceInterface::class)]
final class BreakpointBoundsHaveOneOwnerTest extends TestCase {

  /**
   * The one PHP file allowed to declare the bounds.
   */
  private const OWNER = 'src/Service/Breakpoint/SiteBreakpointServiceInterface.php';

  /**
   * Constant names that mean "this is a collapse-breakpoint bound".
   *
   * Both spellings are in the tree: the parent and `apex_layout` use
   * `MIN_BREAKPOINT`, `apex_layout_builder` uses `BREAKPOINT_MIN`.
   *
   * @var array<int, string>
   */
  private const BOUND_NAMES = [
    'MIN_BREAKPOINT',
    'MAX_BREAKPOINT',
    'BREAKPOINT_MIN',
    'BREAKPOINT_MAX',
  ];

  /**
   * Files exempt from the BARE-LITERAL scan, each with its reason.
   *
   * A roster, not a blanket: testEveryExemptionStillEarnsItsPlace() proves
   * every entry still matches something.
   *
   * @var array<string, string>
   */
  private const BARE_LITERAL_EXEMPT = [
    'src/Service/FluidScale/FluidScaleCalculatorInterface.php' => 'MIN_VIEWPORT/MAX_VIEWPORT 320-1400 are the fluid type scale\'s interpolation endpoints, not a clamp on a user-typed setting.',
    'src/Hook/ApexTokenHooks.php' => 'DEFAULT_MIN_VIEWPORT/DEFAULT_MAX_VIEWPORT are the same fluid-scale endpoints as floats, consumed by clamp() in generated CSS.',
  ];

  /*
   * `BreakpointLadder` needs no exemption: its only bare number list is
   * `PX = [576, 768, 992, 1200, 1400]` and it never pairs 320 with 1400.
   */

  /**
   * The owner declares the real domain, not merely some pair of numbers.
   *
   * A test that only checked "everyone matches the owner" would pass if the
   * owner were changed to 0 and 99999.
   */
  public function testTheOwnerDeclaresTheDomain(): void {
    self::assertSame(
      320,
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      '320 is the narrowest device width still in real use.',
    );
    self::assertSame(
      1400,
      SiteBreakpointServiceInterface::MAX_BREAKPOINT,
      'Above 1400 a "collapsed" layout would be the desktop presentation.',
    );
    self::assertLessThan(
      SiteBreakpointServiceInterface::MAX_BREAKPOINT,
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      'A domain whose floor exceeds its ceiling clamps everything to nothing.',
    );
  }

  /**
   * No PHP file but the owner declares a bound CONSTANT with a literal.
   *
   * Source-level, not reflection-based: a `private const` is invisible to any
   * consumer (see `PxPerRemHasOneOwnerTest`).
   */
  public function testNoOtherPhpFileDeclaresABoundConstant(): void {
    $root = $this->apexRoot();
    $owner = $root . '/' . self::OWNER;

    self::assertFileExists(
      $owner,
      'The owner moved; this test would otherwise find nothing and pass.',
    );

    $offenders = [];
    $scanned = 0;

    foreach ($this->phpFiles($root) as $path) {
      $scanned++;
      if ($path === $owner) {
        continue;
      }
      if (preg_match($this->constantPattern(), (string) file_get_contents($path)) === 1) {
        $offenders[] = substr($path, strlen($root) + 1);
      }
    }

    self::assertGreaterThan(
      400,
      $scanned,
      'Far too few PHP files scanned -- the walk is wrong, not the tree.',
    );

    self::assertSame(
      [],
      $offenders,
      sprintf(
        "%d file(s) declare a collapse-breakpoint bound instead of deriving "
        . "it from SiteBreakpointServiceInterface::MIN_BREAKPOINT/"
        . "MAX_BREAKPOINT:\n  %s\n\nDerive, never delete: every constant keeps "
        . 'its name and value, only the right-hand side changes.',
        count($offenders),
        implode("\n  ", $offenders),
      ),
    );
  }

  /**
   * No shipped PHP pairs a bare 320 with a bare 1400.
   *
   * Catches inline numbers a constant-only scanner misses
   * (`'#min' => 320, '#max' => 1400`, `max(320, min(1400, …))`,
   * `if ($breakpoint < 320 || $breakpoint > 1400)`). Keys on the pair, never
   * a lone number, because 1400 is also the fixed ladder's top rung.
   * Comments are stripped first.
   */
  public function testNoShippedPhpPairsTheBareLiterals(): void {
    $root = $this->apexRoot();
    $offenders = [];
    $scanned = 0;

    foreach ($this->phpFiles($root) as $path) {
      $scanned++;
      $relative = substr($path, strlen($root) + 1);

      if ($relative === self::OWNER || isset(self::BARE_LITERAL_EXEMPT[$relative])) {
        continue;
      }
      if ($this->pairsBareBounds((string) file_get_contents($path))) {
        $offenders[] = $relative;
      }
    }

    self::assertGreaterThan(
      400,
      $scanned,
      'Far too few PHP files scanned -- the walk is wrong, not the tree.',
    );

    self::assertSame(
      [],
      $offenders,
      sprintf(
        "%d file(s) write the bounds as bare literals:\n  %s\n\n"
        . 'Reference the owning constant. A bare pair is the worst shape: it '
        . 'cannot be found by a consumer and no analyzer connects it to the '
        . 'fact it copies.',
        count($offenders),
        implode("\n  ", $offenders),
      ),
    );
  }

  /**
   * Both scanners can find a known positive, and neither fires on prose.
   *
   * Either assertion above passes vacuously if its pattern matches nothing;
   * the negative halves stop a scanner that flags everything.
   */
  public function testBothScannersDistinguishRealDeclarationsFromProse(): void {
    $ownerSource = (string) file_get_contents($this->apexRoot() . '/' . self::OWNER);

    self::assertSame(
      1,
      preg_match($this->constantPattern(), $ownerSource),
      'The constant scanner cannot match the owner, so it can match nothing.',
    );

    self::assertTrue(
      $this->pairsBareBounds('<?php $x = max(320, min(1400, $v));'),
      'The bare-literal scanner must see a real clamp.',
    );
    self::assertTrue(
      $this->pairsBareBounds("<?php \$f = ['#min' => 320, '#max' => 1400];"),
      'The bare-literal scanner must see a form bound.',
    );

    self::assertFalse(
      $this->pairsBareBounds('<?php $x = 320; // nothing about 1400 here'),
      'A comment mentioning the other bound is not a declaration.',
    );
    self::assertFalse(
      $this->pairsBareBounds(
        "<?php\n/** Clamped to 320-1400 px. */\n\$x = \$this->clamp(\$v);",
      ),
      'A docblock stating the range is prose, not a second owner.',
    );
    self::assertFalse(
      $this->pairsBareBounds('<?php $ladder = [576, 768, 992, 1200, 1400];'),
      'The fixed ladder contains 1400 and must never register.',
    );
  }

  /**
   * Every bare-literal exemption still matches something.
   *
   * A file that stopped containing the pair, or was renamed, would otherwise
   * leave a silent hole in the scan.
   */
  public function testEveryExemptionStillEarnsItsPlace(): void {
    $root = $this->apexRoot();
    $stale = [];

    foreach (self::BARE_LITERAL_EXEMPT as $relative => $reason) {
      $path = $root . '/' . $relative;

      if (!is_file($path)) {
        $stale[] = $relative . ' (file no longer exists)';
        continue;
      }
      if (!$this->pairsBareBounds((string) file_get_contents($path))) {
        $stale[] = $relative . ' (no longer pairs the literals)';
      }
    }

    self::assertSame(
      [],
      $stale,
      'These exemptions no longer match anything and are now silent holes: '
      . implode(', ', $stale),
    );
  }

  /**
   * The regex matching a bound constant declared with a numeric literal.
   *
   * @return string
   *   A PCRE pattern.
   */
  private function constantPattern(): string {
    return '/const\s+(' . implode('|', self::BOUND_NAMES) . ')\s*=\s*\d/';
  }

  /**
   * Whether source pairs a bare 320 with a bare 1400 outside comments.
   *
   * @param string $source
   *   PHP source.
   *
   * @return bool
   *   TRUE when both literals appear in real code.
   */
  private function pairsBareBounds(string $source): bool {
    $code = '';

    foreach (token_get_all($source) as $token) {
      if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], TRUE)) {
        continue;
      }
      $code .= is_array($token) ? $token[1] : $token;
    }

    // Word boundaries, and both literals required, so the fixed ladder's
    // lone 1400 never registers.
    return preg_match('/\b320\b/', $code) === 1
      && preg_match('/\b1400\b/', $code) === 1;
  }

  /**
   * The apex module root.
   *
   * @return string
   *   Absolute path to modules/apex.
   */
  private function apexRoot(): string {
    return dirname(__DIR__, 5);
  }

  /**
   * Walks every shipped PHP file under the apex tree.
   *
   * Tests are excluded: a fixture may hard-code a bound to prove a clamp.
   *
   * @param string $root
   *   The apex module root.
   *
   * @return array<int, string>
   *   Absolute file paths.
   */
  private function phpFiles(string $root): array {
    $found = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
      $path = (string) $file;

      if (!str_ends_with($path, '.php')) {
        continue;
      }
      if (str_contains($path, '/tests/') || str_contains($path, '/node_modules/')) {
        continue;
      }

      $found[] = $path;
    }

    return $found;
  }

}
