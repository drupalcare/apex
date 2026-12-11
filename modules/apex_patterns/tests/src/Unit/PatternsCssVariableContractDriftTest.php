<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the custom properties apex_patterns produces to those CSS reads.
 *
 * The owner is `FoundationSampleBuilder`, which writes `--apex-patterns-token`,
 * `--apex-patterns-fg` and `--apex-patterns-bg` into inline `style` strings on
 * the Foundations specimens. Unlike apex_table it keeps no constant to read by
 * reflection: the names are written inside those strings, so the emitted set
 * is read from that one source file. The copies are every
 * `var(--apex-patterns-*)` in `apex_patterns/css/**` and the base theme's
 * `apex_theme/css/**`.
 *
 * Scanning and the two-direction assertion live in `CssVariableContractTrait`;
 * this class supplies its owner, prefix and stylesheet roots. The emitter
 * roster is owned by `SOURCE-OF-TRUTH.md` and derived by
 * `CssVariableEmitterRosterDriftTest`.
 *
 * A property DECLARED in CSS counts as owned (the `--apex-patterns-wf-*`
 * family is declared in `patterns-book.css`). One merely used with an inline
 * fallback does not.
 *
 * @see \Drupal\Tests\apex\Traits\CssVariableContractTrait
 * @see \Drupal\Tests\apex\Unit\CssVariableEmitterRosterDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class PatternsCssVariableContractDriftTest extends UnitTestCase {

  use CssVariableContractTrait;

  /**
   * Stylesheet trees that consume this module's custom properties.
   *
   * @var list<string>
   */
  private const CSS_ROOTS = [
    'modules/apex/modules/apex_patterns/css',
    'themes/apex_theme/css',
  ];

  /**
   * The PHP file that writes the properties, repo-relative.
   */
  private const EMITTER = 'modules/apex/modules/apex_patterns/src/Service/Library/FoundationSampleBuilder.php';

  /**
   * The property prefix this module owns.
   */
  private const PREFIX = '--apex-patterns-';

  /**
   * A property known to be both emitted and read, the scanner's control.
   */
  private const KNOWN_CONSUMED = '--apex-patterns-token';

  /**
   * Returns the property names the builder writes, read from its source.
   *
   * A name counts only where it is assigned inside a string (`--name:`), so
   * a class name such as `apex-patterns-token__value` is never matched.
   *
   * @return list<string>
   *   Sorted property names.
   */
  private function emittedProperties(): array {
    $path = $this->repositoryRoot() . '/' . self::EMITTER;
    self::assertFileExists($path, 'The emitting file moved; update EMITTER.');
    $php = (string) file_get_contents($path);
    preg_match_all(
      '/' . preg_quote(self::PREFIX, '/') . '[a-z0-9-]+(?=\s*:)/',
      $php,
      $matches,
    );
    $produced = array_values(array_unique($matches[0]));
    sort($produced);
    return $produced;
  }

  /**
   * The contract holds in both directions, and the scan can prove itself.
   */
  public function testThePropertyNameContractHolds(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    $this->assertPropertyContract(
      $this->emittedProperties(),
      $this->consumedProperties($css, self::PREFIX),
      $this->declaredProperties($css, self::PREFIX),
      self::KNOWN_CONSUMED,
    );
  }

  /**
   * The emitter scan finds the three names the builder is known to write.
   *
   * A scan that matched nothing would satisfy both contract directions, so
   * the emitted set is pinned to a minimum.
   */
  public function testTheEmitterScanFindsTheKnownNames(): void {
    $emitted = $this->emittedProperties();

    foreach (['--apex-patterns-token', '--apex-patterns-fg', '--apex-patterns-bg'] as $name) {
      self::assertContains($name, $emitted, sprintf(
        'The emitter scan did not find %s in %s.',
        $name,
        self::EMITTER,
      ));
    }
  }

}
