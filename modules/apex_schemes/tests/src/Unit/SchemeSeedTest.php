<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit;

use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\SchemeSeed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the handoff every scheme-creation method makes.
 *
 * An invalid SchemeSeed cannot exist, so these tests are mostly about what it
 * refuses: each rejection replaces a failure a loose `array $palette, string
 * $mode` pair would have surfaced far from its cause.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeSeed::class)]
#[Group('apex_schemes')]
final class SchemeSeedTest extends TestCase {

  /**
   * A valid five-role palette.
   *
   * @return array<string, string>
   *   Role => hex.
   */
  private function palette(): array {
    return [
      'primary' => '#1D4ED8',
      'secondary' => '#0EA5E9',
      'accent' => '#F97316',
      'ink_light' => '#F8FAFC',
      'ink_dark' => '#0F172A',
    ];
  }

  /**
   * A seed keeps its colors and mode.
   */
  public function testAValidSeedRoundTrips(): void {
    $seed = SchemeSeed::create($this->palette(), SchemeMode::Dark);

    self::assertSame(SchemeMode::Dark, $seed->mode);
    self::assertCount(PaletteRole::COUNT, $seed->palette);
    self::assertSame('#1d4ed8', $seed->palette['primary']);
  }

  /**
   * Colors are normalized so equal seeds look equal.
   */
  public function testColorsAreLowercasedAndOrdered(): void {
    $shuffled = array_reverse($this->palette());
    $seed = SchemeSeed::create($shuffled, SchemeMode::Light);

    self::assertSame(PaletteRole::keys(), array_keys($seed->palette));
    self::assertSame(
      strtolower($this->palette()['accent']),
      $seed->palette['accent'],
    );
  }

  /**
   * Four colors is not a scheme — the engine expands exactly five ramps.
   */
  public function testAShortPaletteIsRefused(): void {
    $short = $this->palette();
    unset($short['accent']);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('exactly the 5 roles');
    SchemeSeed::create($short, SchemeMode::Mixed);
  }

  /**
   * A sixth color is refused rather than silently ignored.
   */
  public function testALongPaletteIsRefused(): void {
    $long = $this->palette() + ['tertiary' => '#123456'];

    $this->expectException(\InvalidArgumentException::class);
    SchemeSeed::create($long, SchemeMode::Mixed);
  }

  /**
   * A malformed color fails at the producer, not at render time.
   */
  public function testANonHexColorIsRefused(): void {
    $bad = $this->palette();
    $bad['primary'] = 'rebeccapurple';

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('6-digit hex');
    SchemeSeed::create($bad, SchemeMode::Mixed);
  }

  /**
   * Untrusted input gets NULL, not an exception.
   *
   * An AI returning nonsense is an expected outcome the caller handles, not
   * a bug in the caller's code.
   */
  public function testTryCreateReturnsNullOnUnusableInput(): void {
    self::assertNull(SchemeSeed::tryCreate('not an array', 'light'));
    self::assertNull(SchemeSeed::tryCreate($this->palette(), 'chartreuse'));
    self::assertNull(SchemeSeed::tryCreate(['primary' => '#fff'], 'light'));
    self::assertNull(
      SchemeSeed::tryCreate(['primary' => 123] + $this->palette(), 'light'),
    );
  }

  /**
   * Untrusted input that is usable makes a seed.
   */
  public function testTryCreateAcceptsAWellFormedResponse(): void {
    $seed = SchemeSeed::tryCreate($this->palette(), '  DARK ');

    self::assertInstanceOf(SchemeSeed::class, $seed);
    self::assertSame(SchemeMode::Dark, $seed->mode);
  }

  /**
   * The template shape is built in one place, not per producer.
   */
  public function testToTemplateProducesTheV3Shape(): void {
    $template = SchemeSeed::create($this->palette(), SchemeMode::Mixed)
      ->toTemplate(['id' => 'walk_test', 'name' => 'Walk Test']);

    self::assertSame(3, $template['schema_version']);
    self::assertSame('walk_test', $template['id']);
    self::assertArrayNotHasKey(
      'palette',
      $template,
      'The palette belongs under curator, never at the top level.',
    );
    self::assertSame(
      PaletteRole::keys(),
      array_keys($template['curator']['palette']),
    );
  }

}
