<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\GroundSet;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * APEX picks the palette; the site builder does not hand-assemble it.
 *
 * A scheme's identity is expressed in APEX's existing 15 color fields, so
 * they must not resolve to the same color. The rule held here: a hover is a
 * state of its base, not a different brand color. Picking hovers from the
 * palette made them collide, since on a light ground every brand color clears
 * 4.5:1 and the first candidate listed wins.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SemanticPaletteTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * A palette whose three brand colors are far apart.
   *
   * Not subtle: roles that collide here collide everywhere.
   *
   * @var array<string, string>
   */
  private const PALETTE = [
    'primary' => '#1d4ed8',
    'secondary' => '#0f766e',
    'accent' => '#b45309',
    'ink_light' => '#f8fafc',
    'ink_dark' => '#0f172a',
  ];

  /**
   * Hovers that are a STATE of their base: they hold its hue.
   *
   * @var list<array{string, string}>
   */
  private const STATE_PAIRS = [
    ['link', 'link_hover'],
    ['menu_link_bg', 'menu_link_bg_hover'],
    ['button_bg', 'button_bg_hover'],
  ];

  /**
   * Every hover and the field it is the hover of.
   *
   * `menu_link_text_hover` is here but not in STATE_PAIRS: a menu link is
   * neutral ink at rest, so a lightness step would be invisible on small
   * text. It takes the link role and must differ from its base without
   * holding its hue.
   *
   * @var list<array{string, string}>
   */
  private const HOVER_PAIRS = [
    ['link', 'link_hover'],
    ['menu_link_text', 'menu_link_text_hover'],
    ['menu_link_bg', 'menu_link_bg_hover'],
    ['button_bg', 'button_bg_hover'],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * Every hover differs from the color it is the hover of.
   *
   * A hover that equals its base is a state the user cannot see.
   */
  public function testNoHoverEqualsItsBase(): void {
    foreach ($this->everyScheme() as $label => $scheme) {
      foreach ($scheme as $region => $fields) {
        foreach (self::HOVER_PAIRS as [$base, $hover]) {
          self::assertNotSame(
            $fields[$base],
            $fields[$hover],
            sprintf('%s / %s: %s equals %s.', $label, $region, $hover, $base),
          );
        }
      }
    }
  }

  /**
   * A region's three interactive roles are three colors, not one.
   *
   * A scheme with fifteen fields and eight distinct values repeats its
   * palette instead of expressing it.
   */
  public function testTheInteractiveRolesAreDistinct(): void {
    foreach ($this->everyScheme() as $label => $scheme) {
      foreach ($scheme as $region => $fields) {
        $roles = [
          $fields['link'],
          $fields['button_bg'],
          $fields['heading'],
        ];
        self::assertCount(
          3,
          array_unique($roles),
          sprintf(
            '%s / %s: link, button_bg and heading are not three colors (%s).',
            $label,
            $region,
            implode(', ', $roles),
          ),
        );
      }
    }
  }

  /**
   * A hover keeps its base's hue — it is the same color, in another state.
   *
   * A hover merely different from its base could be a second brand color;
   * holding the hue makes it read as the same control responding.
   */
  public function testAHoverKeepsItsBaseHue(): void {
    $oklch = $this->container->get('apex_schemes.oklch_converter');

    foreach ($this->everyScheme() as $label => $scheme) {
      foreach ($scheme as $region => $fields) {
        foreach (self::STATE_PAIRS as [$base, $hover]) {
          $from = $oklch->hexToOklch($fields[$base]);
          $to = $oklch->hexToOklch($fields[$hover]);

          // Below the chroma noise floor the recorded angle is rounding
          // error, so a near-gray base has no hue to hold.
          if ($from['c'] < 0.01 || $to['c'] < 0.01) {
            continue;
          }

          $delta = abs(fmod(abs($from['h'] - $to['h']) + 180, 360) - 180);
          self::assertLessThan(
            12.0,
            $delta,
            sprintf(
              '%s / %s: %s is %.1f degrees off %s — that is a different '
              . 'color, not a hover state.',
              $label,
              $region,
              $hover,
              $delta,
              $base,
            ),
          );
        }
      }
    }
  }

  /**
   * Every hover still clears WCAG AA against what it sits on.
   *
   * Distinctness must not be bought with contrast; this catches a step in the
   * wrong direction on a dark band.
   */
  public function testEveryHoverStillClearsAa(): void {
    $utility = $this->container->get('apex_color.utility');
    $pairs = [
      ['link_hover', 'background'],
      ['menu_link_text_hover', 'menu_link_bg_hover'],
      ['button_text_hover', 'button_bg_hover'],
    ];

    foreach ($this->everyScheme() as $label => $scheme) {
      foreach ($scheme as $region => $fields) {
        foreach ($pairs as [$foreground, $background]) {
          self::assertGreaterThanOrEqual(
            4.5,
            $utility->calculateContrastRatio(
              $fields[$foreground],
              $fields[$background],
            ),
            sprintf('%s / %s: %s fails AA.', $label, $region, $foreground),
          );
        }
      }
    }
  }

  /**
   * Every mode and both ground sets, keyed for readable failures.
   *
   * Six schemes, since a role collision depends on the ground: the light band
   * collapses brand colors onto the first candidate, and the dark band is
   * where a wrong-direction step stops clearing AA.
   *
   * @return array<string, array<string, array<string, string>>>
   *   Label => region => field => hex.
   */
  private function everyScheme(): array {
    $generator = $this->container->get('apex_schemes.scheme_generator');
    $out = [];

    foreach (['light', 'dark', 'mixed'] as $mode) {
      foreach (GroundSet::cases() as $set) {
        $result = $generator->generate(
          [
            'schema_version' => 3,
            'id' => 'semantic-palette-test',
            'name' => 'Semantic palette test',
            'category' => 'enterprise',
            'curator' => ['palette' => self::PALETTE],
          ],
          $mode,
          $set,
        );
        self::assertTrue($result->success, implode('; ', $result->errors));
        $out[$mode . '/' . $set->value] = $result->scheme;
      }
    }

    return $out;
  }

}
