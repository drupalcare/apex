<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Service\Injector;

use Drupal\apex_injector\Service\Injector\InjectorSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every entry in the DANGEROUS_PATTERNS roster is exercised by a payload.
 *
 * `InjectorSanitizer::DANGEROUS_PATTERNS` is a security roster. Adding a
 * pattern with nothing behind it would be silent: nobody has checked the new
 * regex does what its comment says.
 *
 * The test carries its own payload per pattern, keyed by the pattern string
 * itself. Nothing is scanned or inferred from another test's structure, and a
 * new pattern makes the map miss a key and go red by name (one line of
 * maintenance per pattern). Comparing against
 * `InjectorSanitizerTest::breakoutPayloads()` was rejected: that is one
 * focused provider, not a mirror of the roster.
 *
 * The null-byte defense is deliberately absent from this map: `a{}<\0/style>`
 * trips no regex by design, since the sanitizer strips null bytes before
 * matching. It is covered by `InjectorSanitizerTest`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(InjectorSanitizer::class)]
#[Group('apex_injector')]
#[Group('apex')]
final class DangerousPatternRosterDriftTest extends TestCase {

  /**
   * One payload per pattern, keyed by the pattern itself.
   *
   * @return array<string, string>
   *   Pattern source => CSS that must trip it.
   */
  private function payloads(): array {
    return [
      '/javascript\s*:/i'   => 'a{background:url(javascript:alert(1))}',
      '/vbscript\s*:/i'     => 'a{background:url(vbscript:msgbox(1))}',
      '/expression\s*\(/i'  => 'a{width:expression(alert(1))}',
      '/behavior\s*:/i'     => 'a{behavior:url(evil.htc)}',
      '/-moz-binding\s*:/i' => 'a{-moz-binding:url(evil.xml)}',
      '/url\s*\(\s*["\']?\s*data\s*:\s*(?!image\/)/i'
        => 'a{background:url(data:text/html,<b>)}',
      '/@import\s+(?:url\s*\(\s*)?["\']?\s*(?:https?:)?\/\/[^;{}]*;?/i'
        => '@import url(https://evil.test/x.css);',
      '/<!--/i'             => 'a{}<!--',
      '/-->/i'              => 'a{}-->',
      '/<\s*script/i'       => 'a{}<script>',
      '/<\s*\/\s*script/i'  => 'a{}</script>',
      '/<\s*style/i'        => 'a{}<style>',
      '/<\s*\/\s*style/i'   => 'a{}</style>',
    ];
  }

  /**
   * Reads the private roster off the class.
   *
   * @return list<string>
   *   The patterns, in declaration order.
   */
  private function roster(): array {
    $constants = (new \ReflectionClass(InjectorSanitizer::class))->getConstants();

    // Control: reflection found the roster. A renamed constant would return
    // nothing, making "every pattern has a payload" vacuously true.
    $this->assertArrayHasKey(
      'DANGEROUS_PATTERNS',
      $constants,
      'DANGEROUS_PATTERNS was not found on InjectorSanitizer. The roster was '
      . 'renamed or moved, and this test can no longer see what it grades.',
    );
    $this->assertNotEmpty($constants['DANGEROUS_PATTERNS']);

    return $constants['DANGEROUS_PATTERNS'];
  }

  /**
   * Every pattern in the roster has a payload here, and none is orphaned.
   *
   * Both directions: a pattern with no payload is the gap, and a payload whose
   * pattern is gone means the roster shrank unreviewed.
   */
  public function testEveryPatternHasAPayloadAndEveryPayloadHasAPattern(): void {
    $roster = $this->roster();
    $payloads = $this->payloads();

    $withoutPayload = array_values(array_diff($roster, array_keys($payloads)));
    $withoutPattern = array_values(array_diff(array_keys($payloads), $roster));

    $this->assertSame(
      [],
      $withoutPayload,
      'A DANGEROUS_PATTERNS entry has no payload proving it fires. Add one to '
      . 'payloads(), keyed by the pattern source.',
    );
    $this->assertSame(
      [],
      $withoutPattern,
      'A payload names a pattern the roster no longer contains.',
    );
  }

  /**
   * Each payload actually trips the pattern it is filed under.
   *
   * Without this the map could be complete and worthless: keys whose values
   * match nothing.
   */
  public function testEachPayloadTripsItsOwnPattern(): void {
    $notTripped = [];
    foreach ($this->payloads() as $pattern => $payload) {
      if (preg_match($pattern, $payload) !== 1) {
        $notTripped[] = $pattern;
      }
    }

    $this->assertSame(
      [],
      $notTripped,
      'A payload does not match the pattern it is filed under, so that '
      . 'pattern is listed as covered while nothing exercises it.',
    );
  }

  /**
   * The sanitizer removes the dangerous token from every payload.
   *
   * The behavioral half. A regex matching is not the product; CSS coming back
   * without the token is. Asserted on the sanitizer's real entry point.
   */
  public function testTheSanitizerStripsEveryPayload(): void {
    $sanitizer = new InjectorSanitizer();
    $survived = [];

    foreach ($this->payloads() as $pattern => $payload) {
      if (preg_match($pattern, $sanitizer->sanitizeCss($payload)) === 1) {
        $survived[] = $pattern;
      }
    }

    $this->assertSame(
      [],
      $survived,
      'sanitizeCss() returned CSS that still trips a dangerous pattern.',
    );
  }

}
