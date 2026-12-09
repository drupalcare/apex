<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Security;

use Drupal\apex\Service\Css\ApexInlineCssInjector;
use Drupal\apex\Service\Security\CssClassValidator;
use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex\Service\Security\CssUrlEscaper;
use Drupal\apex\Service\Security\SvgSanitizer;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

/**
 * Every guard in Service/Security is graded against one hostile corpus.
 *
 * Per-class tests grade each guard against its own idea of itself; this asks
 * the one question that spans them: does every guard refuse what guards exist
 * to refuse? (`CssColorSanitizer` once accepted `rgb(</style><script>` because
 * it matched a function prefix and never checked the rest.)
 *
 * The contract is one universal property: a guard's output must never contain
 * the hostile marker its input carried, whatever its return shape (NULL, an
 * empty string, a fallback or a cleaned copy). The roster is enforced both
 * ways: a new class in `src/Service/Security/` that nobody enrols here turns
 * this test red.
 *
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class SecurityGuardContractTest extends UnitTestCase {

  /**
   * Guards that must never echo a hostile marker back to their caller.
   *
   * @var array<int, string>
   */
  private const ENROLLED = [
    'CssClassValidator',
    'CssColorSanitizer',
    'CssDimensionSanitizer',
    'CssKeywordSanitizer',
    'SvgSanitizer',
  ];

  /**
   * Guards deliberately exempt, each with the reason it is safe.
   *
   * `CssUrlEscaper` escapes for a CSS **string token** and says so in its
   * interface: "Assumed already validated as a URL; this method guards the
   * CSS context only." It therefore passes `<` and `>` through by design --
   * correct for CSS, insufficient for the HTML element the CSS lands in,
   * because the HTML tokenizer does not respect CSS strings.
   *
   * Safe because both callers validate upstream:
   * `PreloaderDecisionService::resolvePathOrUriToUrl()` rejects
   * `/[\s"'()<>\\]/` on the attacker-controllable http(s) branch and
   * core-encodes every other branch, and `RegionBackgroundCssService` writes
   * to a generated .css file, which is never HTML-parsed.
   *
   * ::testExemptionsKeepTheirCompensatingControl() pins the backstop, so this
   * exemption cannot quietly become untrue.
   *
   * @var array<int, string>
   */
  private const EXEMPT = [
    'CssUrlEscaper',
  ];

  /**
   * Substrings that must never survive a guard.
   *
   * @var array<int, string>
   */
  private const MARKERS = [
    '</style',
    '<script',
    'javascript:',
    'expression(',
  ];

  /**
   * Builds one invoker per guard, each taking a raw value.
   *
   * @return array<string, callable(mixed): string>
   *   Guard short name to a callable returning its output as a string.
   */
  private function invokers(): array {
    $log = new NullLogger();

    return [
      'CssClassValidator' => static fn (mixed $v): string
      => (new CssClassValidator($log))->sanitize((string) $v),
      'CssColorSanitizer' => static fn (mixed $v): string
      => (string) ((new CssColorSanitizer())->sanitize((string) $v) ?? ''),
      'CssDimensionSanitizer' => static fn (mixed $v): string
      => (new CssDimensionSanitizer($log))
        ->sanitizeLength($v, ['px', 'rem'], 0.0, 100.0, '1px'),
      'CssKeywordSanitizer' => static fn (mixed $v): string
      => (new CssKeywordSanitizer())
        ->sanitize($v, ['solid', 'dashed'], 'solid'),
      'CssUrlEscaper' => static fn (mixed $v): string
      => (new CssUrlEscaper())->escape((string) $v),
      'SvgSanitizer' => static fn (mixed $v): string
      => (new SvgSanitizer($log))->sanitize((string) $v),
    ];
  }

  /**
   * Tests that every guard on disk is either enrolled or exempted.
   *
   * The anti-rot half: a guard nobody grades survives a green suite.
   */
  public function testEveryGuardOnDiskIsAccountedFor(): void {
    $dir = dirname(__DIR__, 5) . '/src/Service/Security';

    self::assertDirectoryExists(
      $dir,
      'The guard directory moved; this test would otherwise scan nothing '
      . 'and pass.',
    );

    $found = [];
    foreach ((array) glob($dir . '/*.php') as $file) {
      $name = basename((string) $file, '.php');
      if (!str_ends_with($name, 'Interface')) {
        $found[] = $name;
      }
    }

    self::assertGreaterThanOrEqual(
      6,
      count($found),
      'Fewer guards than expected -- the scan is probably wrong, not the tree.',
    );

    $accounted = array_merge(self::ENROLLED, self::EXEMPT);
    sort($found);
    sort($accounted);

    self::assertSame(
      $accounted,
      $found,
      'A guard is unenrolled or the roster names one that no longer exists. '
      . 'Enroll it in ENROLLED, or add it to EXEMPT with the reason it is safe.',
    );
  }

  /**
   * Tests that no enrolled guard echoes a hostile marker back.
   *
   * @param string $guard
   *   The guard short name.
   * @param string $payload
   *   The hostile input.
   */
  #[DataProvider('hostileProvider')]
  public function testEnrolledGuardsNeverEchoHostileInput(
    string $guard,
    string $payload,
  ): void {
    $output = $this->invokers()[$guard]($payload);

    foreach (self::MARKERS as $marker) {
      self::assertStringNotContainsStringIgnoringCase(
        $marker,
        $output,
        sprintf('%s returned "%s" carrying %s.', $guard, $output, $marker),
      );
    }
  }

  /**
   * Provides every enrolled guard crossed with every hostile payload.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function hostileProvider(): array {
    $payloads = [
      'close style' => '</style><script>alert(1)</script>',
      'inside url' => 'url("</style>")',
      'js scheme' => 'javascript:alert(1)',
      'expression' => 'expression(alert(1))',
      'unclosed fn' => 'rgb(</style>',
    ];

    $cases = [];
    foreach (self::ENROLLED as $guard) {
      foreach ($payloads as $label => $payload) {
        $cases[$guard . ' / ' . $label] = [$guard, $payload];
      }
    }

    return $cases;
  }

  /**
   * Tests that each guard still accepts a legitimate value.
   *
   * The negative control: a guard that rejected everything would satisfy the
   * test above, so each must still pass its own ordinary input through.
   *
   * @param string $guard
   *   The guard short name.
   * @param string $benign
   *   A value that guard must accept.
   */
  #[DataProvider('benignProvider')]
  public function testGuardsStillAcceptLegitimateInput(
    string $guard,
    string $benign,
  ): void {
    self::assertNotSame(
      '',
      $this->invokers()[$guard]($benign),
      $guard . ' rejected its own ordinary input; the guard is too strict.',
    );
  }

  /**
   * Provides one legitimate value per guard.
   *
   * @return array<string, array{string, string}>
   *   Test cases.
   */
  public static function benignProvider(): array {
    return [
      'class' => ['CssClassValidator', 'hero-band'],
      'color' => ['CssColorSanitizer', '#ff0000'],
      'length' => ['CssDimensionSanitizer', '10px'],
      'keyword' => ['CssKeywordSanitizer', 'dashed'],
      'url' => ['CssUrlEscaper', 'https://example.com/a.png'],
      'svg' => [
        'SvgSanitizer',
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
        . '<path d="M4 4h16v16H4z"/></svg>',
      ],
    ];
  }

  /**
   * Tests that the exemption's backstop still exists.
   *
   * `CssUrlEscaper` is exempt only because the HTML context is guarded one
   * layer out, at the single choke point where inline CSS is emitted.
   */
  public function testExemptionsKeepTheirCompensatingControl(): void {
    $attachments = [];

    $this->expectException(\InvalidArgumentException::class);

    (new ApexInlineCssInjector())->inject(
      $attachments,
      '.a{background:url("</style><script>alert(1)</script>")}',
      'apex_test',
      'guard_contract',
    );
  }

}
