<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_share\Unit;

use Drupal\apex_share\ApexShareDefaults;
use Drupal\apex_social\ApexSocialDefaults;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The share bar and the social bar offer one vocabulary, not two.
 *
 * ⭐ THE TWO MODULES RENDER THE SAME ICON SET, so icon size, shape and fill
 * are one fact each. They were declared twice and drifted: share's fill was
 * 'solid' against social's 'none', and share had no `none` mode at all, so a
 * site placing both bars could not make them match by any setting. The
 * maintainer saw exactly that on d12b, 2026-09-08.
 *
 * The PHP constants are now DERIVED (ApexShareDefaults::FILL is literally
 * ApexSocialDefaults::FILL), so asserting those equal would be tautological
 * and would pass even if everything else diverged. What this file pins is the
 * part that can still drift: the YAML. Component enums and the schema
 * default are hand-written literals in four separate files.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_share')]
final class IconPresentationParityDriftTest extends TestCase {

  /**
   * Reads a component's prop enum and default.
   *
   * @param string $file
   *   Absolute path to a *.component.yml.
   * @param string $prop
   *   The prop name.
   *
   * @return array{enum: list<string>, default: string}
   *   The declared vocabulary.
   */
  private static function prop(string $file, string $prop): array {
    self::assertFileExists($file, 'Control: component file must exist.');
    $yaml = (string) file_get_contents($file);
    $m = [];
    preg_match(
      '/^    ' . preg_quote($prop, '/') . ':\s*$(.*?)(?=^    \w|\z)/ms',
      $yaml,
      $m,
    );
    self::assertNotEmpty($m, sprintf('Prop "%s" not found in %s', $prop, basename($file)));
    $body = $m[1];

    $e = [];
    preg_match('/enum:\s*\[([^\]]*)\]/', $body, $e);
    $enum = $e ? array_map('trim', explode(',', $e[1])) : [];

    $d = [];
    preg_match('/default:\s*(\S+)/', $body, $d);

    return ['enum' => $enum, 'default' => $d[1] ?? ''];
  }

  /**
   * The share bar's component file.
   */
  private static function shareComponent(): string {
    return dirname(__DIR__, 3) . '/components/bar/bar.component.yml';
  }

  /**
   * The social icons component file.
   */
  private static function socialComponent(): string {
    return dirname(__DIR__, 4) . '/apex_social/components/icons/icons.component.yml';
  }

  /**
   * CONTROL: the parser reads real vocabularies, not empty ones.
   *
   * Every comparison below would pass on two empty arrays.
   */
  public function testTheParserReadsBothComponents(): void {
    foreach (['size', 'shape', 'fill'] as $prop) {
      $share = self::prop(self::shareComponent(), $prop);
      $social = self::prop(self::socialComponent(), $prop);
      $this->assertGreaterThanOrEqual(2, count($share['enum']), sprintf(
        'share "%s" parsed %d options. The parser is broken and the parity '
        . 'assertions below are comparing nothing.',
        $prop,
        count($share['enum']),
      ));
      $this->assertGreaterThanOrEqual(2, count($social['enum']), sprintf(
        'social "%s" parsed %d options.', $prop, count($social['enum']),
      ));
    }
  }

  /**
   * Both modules offer the same options for all three shared features.
   */
  public function testTheOptionSetsAreIdentical(): void {
    foreach (['size', 'shape', 'fill'] as $prop) {
      $share = self::prop(self::shareComponent(), $prop)['enum'];
      $social = self::prop(self::socialComponent(), $prop)['enum'];
      sort($share);
      sort($social);

      $this->assertSame($social, $share, sprintf(
        "The two modules offer different \"%s\" options:\n  share : %s\n"
        . "  social: %s\nThey render the SAME icon set, so a site cannot make "
        . 'the two bars match when one offers a mode the other lacks. That is '
        . 'exactly how share ended up with no `none` mode while social had one.',
        $prop,
        implode(', ', $share),
        implode(', ', $social),
      ));
    }
  }

  /**
   * Both modules default to the same look.
   */
  public function testTheDefaultsAreIdentical(): void {
    $map = [
      'size' => [ApexShareDefaults::SIZE, ApexSocialDefaults::SIZE],
      'shape' => [ApexShareDefaults::SHAPE, ApexSocialDefaults::SHAPE],
      'fill' => [ApexShareDefaults::FILL, ApexSocialDefaults::FILL],
    ];
    foreach ($map as $prop => [$shareConst, $socialConst]) {
      $this->assertSame($socialConst, $shareConst, sprintf(
        'Default "%s" differs: share %s, social %s.', $prop, $shareConst, $socialConst,
      ));

      // And the component YAML must agree with the constants -- this is the
      // copy that drifts, because it is a literal in a different file.
      $this->assertSame($socialConst, self::prop(self::shareComponent(), $prop)['default'], sprintf(
        'share bar.component.yml declares a different "%s" default from the '
        . 'constants. A component rendered directly would then not match a '
        . 'component rendered through the theme settings.',
        $prop,
      ));
      $this->assertSame($socialConst, self::prop(self::socialComponent(), $prop)['default'], sprintf(
        'social icons.component.yml drifted from ApexSocialDefaults on "%s".',
        $prop,
      ));
    }
  }

}
