<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Wireframe\WireframeBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Wireframes are derived from the tree and can only print known classes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(WireframeBuilder::class)]
#[Group('apex_patterns')]
final class WireframeBuilderTest extends TestCase {

  /**
   * Every shipped pattern draws, with nothing but class attributes.
   */
  public function testEveryShippedPatternDraws(): void {
    $builder = new WireframeBuilder();
    $patterns = $this->patterns();
    $kinds = [];
    foreach ($patterns as $id => $pattern) {
      $html = (string) $builder->build($pattern);
      $kinds[$pattern['wireframe']['kind']] = TRUE;

      self::assertStringStartsWith('<div class="apex-patterns-wf', $html, $id);
      self::assertStringNotContainsString('style=', $html, "$id carries an inline style.");
      self::assertStringNotContainsString('<script', $html, $id);
      self::assertSame(
        0,
        preg_match('/\s(?!class=)[a-z-]+=/', $html),
        "$id prints an attribute other than class."
      );
    }
    // Controls: the registry has all 17 kinds and exactly 161 patterns, so a
    // registry that lost a pattern or a loop that ran nothing cannot pass.
    self::assertCount(161, $patterns);
    self::assertGreaterThanOrEqual(17, count($kinds));
  }

  /**
   * The column ratio, hero position and tab direction come from the tree.
   */
  public function testTheDrawingFollowsTheTree(): void {
    $builder = new WireframeBuilder();
    $patterns = $this->patterns();

    $columns = $patterns['pbp.two-columns.photo-text'] ?? $this->firstOf($patterns, 'cols');
    $ratio = $columns['tree']['set']['pb_display_two_columns'] ?? $columns['tree']['set']['pb_display_three_columns']
      ?? $columns['tree']['set']['pb_display_card_layout_two'] ?? $columns['tree']['set']['pb_display_card_layout_three'];
    $expected = 'apex-patterns-wf--ratio-' . implode('-', array_map(static fn (string $part): string => ltrim($part, 'l'), explode('_', $ratio)));
    self::assertStringContainsString($expected, (string) $builder->build($columns));

    $vertical = $this->firstOf($patterns, 'tabs', static fn (array $p): bool => !empty($p['tree']['set']['pb_display_tab_vertical_tabs']));
    self::assertStringContainsString('apex-patterns-wf--tabs-v', (string) $builder->build($vertical));
    $horizontal = $this->firstOf($patterns, 'tabs', static fn (array $p): bool => empty($p['tree']['set']['pb_display_tab_vertical_tabs']));
    self::assertStringContainsString('apex-patterns-wf--tabs-h', (string) $builder->build($horizontal));

    $hero = $this->firstOf($patterns, 'hero', static fn (array $p): bool => ($p['tree']['set']['pb_display_hero'] ?? '') === 'pb__ds_bottom_left');
    self::assertStringContainsString('hero-box--bl', (string) $builder->build($hero));
  }

  /**
   * A grid draws at least its required cells, at most twice its columns.
   */
  public function testGridDrawsTheCellsItPromises(): void {
    $builder = new WireframeBuilder();
    $pattern = [
      'wireframe' => ['kind' => 'grid'],
      'classes' => ['variant' => []],
      'tree' => [
        'bundle' => 'grid_bundle',
        'set' => ['pb_display_grid_columns' => 4],
        'slots' => ['pb_content_grid_body' => ['min' => 3, 'max' => 12, 'item' => ['bundle' => 'image_bundle']]],
      ],
    ];

    $html = (string) $builder->build($pattern);
    self::assertStringContainsString('apex-patterns-wf--grid-4', $html);
    self::assertSame(4, substr_count($html, 'apex-patterns-wf__image"'));

    $pattern['tree']['slots']['pb_content_grid_body']['min'] = 99;
    self::assertSame(8, substr_count((string) $builder->build($pattern), 'apex-patterns-wf__image"'));
  }

  /**
   * A value the tables do not know falls back; it is never printed.
   */
  public function testUnknownTreeValuesFallBackAndAreNeverPrinted(): void {
    $builder = new WireframeBuilder();
    $hostile = '"><script>alert(1)</script>';

    $hero = (string) $builder->build([
      'wireframe' => ['kind' => 'hero'],
      'classes' => [],
      'tree' => ['bundle' => 'hero_bundle', 'set' => ['pb_display_hero' => $hostile]],
    ]);
    self::assertStringContainsString('hero-box--mc', $hero);
    self::assertStringNotContainsString('script', $hero);

    $cols = (string) $builder->build([
      'wireframe' => ['kind' => 'cols'],
      'classes' => [],
      'tree' => ['bundle' => 'two_columns_bundle', 'set' => ['pb_display_two_columns' => $hostile]],
    ]);
    self::assertStringContainsString('apex-patterns-wf--ratio-6-6', $cols);
    self::assertStringNotContainsString('script', $cols);

    $unknown = (string) $builder->build(['wireframe' => ['kind' => $hostile], 'classes' => [], 'tree' => []]);
    self::assertStringContainsString('apex-patterns-wf__text', $unknown);
    self::assertStringNotContainsString('script', $unknown);
  }

  /**
   * Every pattern in the shipped registry, keyed by id.
   *
   * @return array<string, array<string, mixed>>
   *   The patterns.
   */
  private function patterns(): array {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $patterns = [];
    foreach ($registry['patterns'] as $pattern) {
      $patterns[$pattern['id']] = $pattern;
    }
    return $patterns;
  }

  /**
   * The first pattern of a wireframe kind that passes an optional filter.
   *
   * @param array<string, array<string, mixed>> $patterns
   *   The patterns.
   * @param string $kind
   *   The wireframe kind.
   * @param callable|null $filter
   *   An extra condition.
   *
   * @return array<string, mixed>
   *   The pattern.
   */
  private function firstOf(array $patterns, string $kind, ?callable $filter = NULL): array {
    foreach ($patterns as $pattern) {
      if ($pattern['wireframe']['kind'] === $kind && ($filter === NULL || $filter($pattern))) {
        return $pattern;
      }
    }
    self::fail("No shipped pattern of kind $kind matches.");
  }

}
