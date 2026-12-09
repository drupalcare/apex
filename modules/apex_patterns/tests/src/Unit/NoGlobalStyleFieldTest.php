<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No pattern tree sets one of the 16 global Paragraphs Bundles style fields.
 *
 * A style field is content stored per paragraph in one site's database, so it
 * never ships; a pattern's look lives in family CSS on its registry class. The
 * 16 fields are the ones whose storage sits in the Paragraphs Bundles parent
 * module. Bundle-specific `pb_display_*` fields (alert state, image sizing)
 * are allowed. A shape's `preset` is checked too: it is a recipe of field
 * values, so it cannot set one of the 16 either.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class NoGlobalStyleFieldTest extends TestCase {

  /**
   * The 16 global style fields.
   */
  private const FIELDS = [
    'pb_display_bg',
    'pb_display_bg_hover',
    'pb_display_bg_opacity',
    'pb_display_text',
    'pb_display_text_hover',
    'pb_display_link',
    'pb_display_link_hover',
    'pb_display_border',
    'pb_display_border_color',
    'pb_display_border_hover',
    'pb_display_border_radius',
    'pb_display_margin',
    'pb_display_padding',
    'pb_display_shadow',
    'pb_display_width',
    'pb_display_css_classes',
  ];

  /**
   * No shipped tree sets a global style field.
   */
  public function testNoShippedTreeSetsAGlobalStyleField(): void {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    // Control: the walk reached the trees (dozens of patterns).
    self::assertGreaterThanOrEqual(56, count($registry['patterns']));
    $found = [];
    foreach ($registry['patterns'] as $pattern) {
      $this->walk($pattern['tree'], $pattern['id'], $found);
    }
    self::assertSame([], $found, "Trees set global style fields:\n" . implode("\n", $found));
  }

  /**
   * No shipped shape preset sets a global style field.
   */
  public function testNoShippedShapePresetSetsAGlobalStyleField(): void {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    // Control: the walk reached the shapes.
    self::assertGreaterThanOrEqual(15, count($registry['shapes']));
    $found = [];
    $this->walkShapes($registry['shapes'], $found);
    self::assertSame([], $found, "Shape presets set global style fields:\n" . implode("\n", $found));
  }

  /**
   * The shape check can fail: a planted preset key is found.
   */
  public function testAPlantedShapePresetKeyIsFound(): void {
    $found = [];
    $this->walkShapes([
      ['id' => 'pbs.ok', 'preset' => ['pb_display_alert_state' => 'info']],
      ['id' => 'pbs.bad', 'preset' => ['pb_display_border_radius' => 'pb__circle']],
    ], $found);
    self::assertCount(1, $found);
    self::assertStringContainsString('pbs.bad', $found[0]);
  }

  /**
   * The check can fail: a planted field, at any depth, is found.
   */
  public function testAPlantedFieldIsFoundAtAnyDepth(): void {
    $tree = [
      'bundle' => 'a',
      'slots' => [
        's' => [
          'min' => 1,
          'max' => 1,
          'sequence' => [
            ['bundle' => 'b', 'set' => ['pb_display_shadow' => 'x', 'pb_display_alert_state' => 'info']],
          ],
        ],
      ],
    ];
    $found = [];
    $this->walk($tree, 'pbp.x.y', $found);
    self::assertCount(1, $found);
    self::assertStringContainsString('pb_display_shadow', $found[0]);
  }

  /**
   * Collects style fields set in the presets of shapes.
   *
   * @param list<array<string, mixed>> $shapes
   *   The shapes.
   * @param list<string> $found
   *   One line per offence.
   */
  private function walkShapes(array $shapes, array &$found): void {
    foreach ($shapes as $shape) {
      foreach (array_keys($shape['preset'] ?? []) as $key) {
        if (in_array($key, self::FIELDS, TRUE)) {
          $found[] = sprintf('%s preset sets %s', $shape['id'], $key);
        }
      }
    }
  }

  /**
   * Collects style fields set in a node and its slots.
   *
   * @param array<string, mixed> $node
   *   A tree node.
   * @param string $id
   *   The pattern id.
   * @param list<string> $found
   *   One line per offence.
   */
  private function walk(array $node, string $id, array &$found): void {
    foreach (array_keys($node['set'] ?? []) as $key) {
      if (in_array($key, self::FIELDS, TRUE)) {
        $found[] = sprintf('%s sets %s on %s', $id, $key, $node['bundle']);
      }
    }
    foreach ($node['slots'] ?? [] as $slot) {
      $children = isset($slot['item']) ? [$slot['item']] : ($slot['sequence'] ?? []);
      foreach ($children as $child) {
        $this->walk($child, $id, $found);
      }
    }
  }

}
