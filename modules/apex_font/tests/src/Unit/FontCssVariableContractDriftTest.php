<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontDataProvider;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontTypographyBuilder;
use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\apex_font\Traits\FontTypographyOutputTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

/**
 * Pins the CSS custom-property names apex_font PRODUCES to the ones CSS READS.
 *
 * The owner is `FontTypographyBuilder`, which writes the typography settings
 * into a `<style>` tag: the spacing and line-height map (literal names in its
 * source) and each slot's family and fallback (names built at run time as
 * `--apex-font-<slot>` and `--apex-font-<slot>-fallback`). The copies are
 * every `var(--apex-font-*)` in `apex_font/assets/css/**`,
 * `apex_theme/css/**` and the builder's own utility-class rules (CSS cannot
 * read a PHP constant); registered in `SOURCE-OF-TRUTH.md`.
 *
 * `--apex-font-global` and `--apex-font-heading` are the channel by which
 * every vertical sub-theme feeds its typeface, so a rename here silently
 * disconnects all of them.
 *
 * Weights and the default family stacks are declared in CSS
 * (`assets/css/base/variables.css`); the builder overrides the family and
 * fallback of each selected slot. Both count as owners; an inline `var()`
 * fallback does not.
 *
 * @see \Drupal\Tests\apex\Traits\CssVariableContractTrait
 * @see \Drupal\Tests\apex_table\Unit\TableCssVariableContractDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
final class FontCssVariableContractDriftTest extends UnitTestCase {

  use CssVariableContractTrait;
  use FontTypographyOutputTrait;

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
   * Emitted on purpose and read nowhere; see the special-font test below.
   *
   * @var list<string>
   */
  private const ANNOUNCED_NOT_READ = ['--apex-font-special'];

  /**
   * Returns the first font of each slot, so every slot writes its variables.
   *
   * @return array<string, string>
   *   Font ids (without the 'apex-' prefix) keyed by slot.
   */
  private function oneFontPerSlot(): array {
    $provider = new FontDataProvider(new NullLogger());
    $choice = [];
    foreach (array_keys(FontDataProviderInterface::SLOT_LISTS) as $slot) {
      foreach ($provider->getSlotFonts($slot) as $fonts) {
        $first = array_key_first($fonts);
        if ($first !== NULL) {
          $choice[$slot] = (string) $first;
          break;
        }
      }
      self::assertArrayHasKey($slot, $choice, sprintf(
        'Slot %s has no font in data/fonts, so its variables cannot be built.',
        $slot,
      ));
    }
    return $choice;
  }

  /**
   * Returns the builder's output with every slot selected.
   */
  private function fullBuilderOutput(): string {
    $css = $this->buildTypography($this->oneFontPerSlot());
    self::assertNotSame('', $css, 'The builder wrote nothing for a full selection.');
    return $css;
  }

  /**
   * Returns every `--apex-font-*` name the builder emits.
   *
   * Two sources, because the builder names properties two ways: quoted
   * literals in its file (the spacing map and the line-height adjustment),
   * and the family and fallback names it builds from the slot at run time,
   * read from its output with every slot selected.
   *
   * @param string $output
   *   The builder's output.
   *
   * @return list<string>
   *   Sorted property names.
   */
  private function emittedProperties(string $output): array {
    $file = (new \ReflectionClass(FontTypographyBuilder::class))->getFileName();
    self::assertIsString($file, 'Could not locate FontTypographyBuilder.');

    preg_match_all(
      "/'(" . preg_quote(self::PREFIX, '/') . "[a-z0-9-]+)'/",
      (string) file_get_contents($file),
      $literal,
    );
    preg_match_all(
      '/(' . preg_quote(self::PREFIX, '/') . '[a-z0-9-]+)\s*:/',
      $output,
      $built,
    );
    // CONTROL: every slot writes a family variable, so an empty match means
    // the output format changed and the run-time names were not examined.
    self::assertContains(
      '--apex-font-' . FontDataProviderInterface::SLOT_GLOBAL,
      $built[1],
      'No family variable was parsed from the builder output.',
    );

    $found = array_values(array_unique(array_merge($literal[1], $built[1])));
    sort($found);
    return $found;
  }

  /**
   * The contract holds in both directions, and the scan can prove itself.
   */
  public function testThePropertyNameContractHolds(): void {
    $output = $this->fullBuilderOutput();
    // The builder's utility-class rules read the fallback variables, so its
    // output is scanned with the stylesheets.
    $css = $this->readStylesheets(self::CSS_ROOTS) . "\n" . $output;

    $emitted = $this->emittedProperties($output);
    foreach (self::ANNOUNCED_NOT_READ as $announced) {
      self::assertContains($announced, $emitted, sprintf(
        '%s is listed as announced but the builder no longer emits it; '
        . 'remove it from ANNOUNCED_NOT_READ.',
        $announced,
      ));
    }

    $this->assertPropertyContract(
      array_values(array_diff($emitted, self::ANNOUNCED_NOT_READ)),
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
   * The `--apex-font-special` token is emitted, read nowhere, on purpose.
   *
   * The builder writes it on `:root` for the selected special font, beside
   * `--apex-font-special-fallback`; `assets/css/base/variables.css` declares
   * the default. The control is the fallback, which the special font's
   * utility class reads.
   *
   * Deliberate: a special font is a per-element choice through a utility
   * class (`.rye`, `.megrim`), while the variable lives on `:root`, where only
   * one value survives. The class hard-codes its family and the variable is a
   * published read-only announcement for a site builder's own CSS, like
   * `apex_animation`'s `--apex-animation-speed`. This test stops a dead-code
   * sweep removing that extension point.
   */
  public function testTheSpecialFontVariableIsDeclaredAndReadNowhere(): void {
    $output = $this->fullBuilderOutput();
    $css = $this->readStylesheets(self::CSS_ROOTS) . "\n" . $output;

    $this->assertMatchesRegularExpression(
      '/--apex-font-special\s*:/',
      $output,
      'The builder no longer declares --apex-font-special for the selected '
      . 'special font. It is a published extension point, not dead weight; '
      . 'see this method\'s docblock.',
    );
    $this->assertMatchesRegularExpression(
      '/--apex-font-special-fallback\s*:/',
      $output,
      'The builder no longer declares --apex-font-special-fallback, which the '
      . 'special font\'s utility class reads.',
    );

    // CONTROL: the fallback IS read, by the same kind of pattern. If this
    // failed, the "reads nowhere" assertion below would prove nothing.
    $this->assertMatchesRegularExpression(
      '/var\(\s*--apex-font-special-fallback\s*[,)]/',
      $output,
      'The special font\'s utility class no longer reads '
      . '--apex-font-special-fallback, so the regex that finds no reads of '
      . '--apex-font-special cannot be trusted.',
    );

    $this->assertDoesNotMatchRegularExpression(
      '/var\(\s*--apex-font-special\s*[,)]/',
      $css,
      'Something now READS --apex-font-special. On :root only one value '
      . 'survives, so a page using two special fonts would render both in the '
      . 'selected one. The utility class must hard-code its family.',
    );
  }

}
