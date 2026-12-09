<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontTypographyBuilder;
use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the CSS custom-property names apex_font PRODUCES to the ones CSS READS.
 *
 * The owner is the letter-spacing / line-height map in `FontTypographyBuilder`,
 * which the typography settings write into a `<style>` tag. The copies are
 * every `var(--apex-font-*)` in `apex_font/css/**` and `apex_theme/css/**`
 * (CSS cannot read a PHP constant); registered in `SOURCE-OF-TRUTH.md`.
 *
 * `--apex-font-global` and `--apex-font-heading` are the channel by which
 * every vertical sub-theme feeds its typeface, so a rename here silently
 * disconnects all of them.
 *
 * The emitted set is much smaller than the read set: most `--apex-font-*`
 * properties are declared in CSS (weights, family stacks, fallbacks); the
 * builder owns only the spacing and line-height adjustments. Both count as
 * owners; an inline `var()` fallback does not.
 *
 * @see \Drupal\Tests\apex\Traits\CssVariableContractTrait
 * @see \Drupal\Tests\apex_table\Unit\TableCssVariableContractDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
final class FontCssVariableContractDriftTest extends UnitTestCase {

  use CssVariableContractTrait;

  /**
   * Stylesheet trees that consume this module's custom properties.
   *
   * @var list<string>
   */
  private const CSS_ROOTS = [
    'modules/apex/modules/apex_font/assets/css',
    'themes/apex_theme/css',
  ];

  /**
   * The property prefix this module owns.
   */
  private const PREFIX = '--apex-font-';

  /**
   * A property known to be both emitted and read — the scanner's control.
   */
  private const KNOWN_CONSUMED = '--apex-font-heading-spacing';

  /**
   * Returns every `--apex-font-*` name the builder emits, read from source.
   *
   * Read from the builder's own file so the test cannot drift from the names
   * the service writes. The class holds several maps, so the file is scanned.
   *
   * @return list<string>
   *   Sorted property names.
   */
  private function emittedProperties(): array {
    $file = (new \ReflectionClass(FontTypographyBuilder::class))->getFileName();
    self::assertIsString($file, 'Could not locate FontTypographyBuilder.');

    preg_match_all(
      "/'(" . preg_quote(self::PREFIX, '/') . "[a-z0-9-]+)'/",
      (string) file_get_contents($file),
      $matches,
    );
    $found = array_values(array_unique($matches[1]));
    sort($found);
    return $found;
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
   * The sub-theme identity channel is declared and read.
   *
   * `--apex-font-global` and `--apex-font-heading` are how a sub-theme feeds
   * its typeface into the parent; removing either would silently disconnect
   * every sub-theme.
   */
  public function testTheSubThemeIdentityChannelExists(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);
    $consumed = $this->consumedProperties($css, self::PREFIX);
    $declared = $this->declaredProperties($css, self::PREFIX);

    foreach (['--apex-font-global', '--apex-font-heading'] as $channel) {
      self::assertContains($channel, $declared, sprintf(
        '%s is not declared anywhere. CLAUDE.md rule 31 makes it the supported '
        . 'channel for a sub-theme to express its identity; without a '
        . 'declaration a sub-theme feeding it has nothing to feed.',
        $channel,
      ));
      self::assertContains($channel, $consumed, sprintf(
        '%s is declared but nothing reads it, so a sub-theme could set it and '
        . 'watch nothing happen.',
        $channel,
      ));
    }
  }

  /**
   * The `--apex-font-special` token is declared, read nowhere, on purpose.
   *
   * Declared in `assets/css/base/variables.css` and each special-font file,
   * but never read. The control is the sibling
   * `--apex-font-special-fallback`, which is read.
   *
   * Deliberate: a special font is a per-element choice through a utility
   * class (`.rye`, `.megrim`), while the variable lives on `:root`, where only
   * one value survives; reading it would render two special fonts in whichever
   * loaded last. Each class hard-codes its family and the variable is a
   * published read-only announcement for a site builder's own CSS, like
   * `apex_animation`'s `--apex-animation-speed`. This test stops a dead-code
   * sweep removing that extension point.
   */
  public function testTheSpecialFontVariableIsDeclaredEverywhereAndReadNowhere(): void {
    $dir = dirname(__DIR__, 3) . '/assets/css/special';
    $files = glob($dir . '/*.css') ?: [];

    // CONTROL: an empty directory would pass every loop below.
    $this->assertGreaterThan(
      20,
      count($files),
      'Special-font stylesheets were not found at ' . $dir . ', so nothing '
      . 'below was actually examined.',
    );

    $declares = 0;
    $readsFallback = 0;
    foreach ($files as $file) {
      $css = (string) file_get_contents($file);
      $name = basename($file);

      $this->assertMatchesRegularExpression(
        '/--apex-font-special\s*:/',
        $css,
        $name . ' no longer declares --apex-font-special. It is a published '
        . 'extension point, not dead weight — see this method\'s docblock.',
      );
      $declares++;

      $this->assertDoesNotMatchRegularExpression(
        '/var\(\s*--apex-font-special\s*[,)]/',
        $css,
        $name . ' now READS --apex-font-special. On :root only one value '
        . 'survives, so a page loading two special fonts would render both in '
        . 'whichever loaded last. The utility class must hard-code its family.',
      );

      if (preg_match('/var\(\s*--apex-font-special-fallback\s*[,)]/', $css) === 1) {
        $readsFallback++;
      }
    }

    // CONTROL: the fallback IS read, by the same kind of pattern. If this were
    // zero the "reads nowhere" assertions above would prove nothing.
    $this->assertGreaterThan(
      20,
      $readsFallback,
      'Almost no special-font file reads --apex-font-special-fallback, so the '
      . 'regex that found no reads of --apex-font-special cannot be trusted.',
    );
    $this->assertSame(count($files), $declares);
  }

}
