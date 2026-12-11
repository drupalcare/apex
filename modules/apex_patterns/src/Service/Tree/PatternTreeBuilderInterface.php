<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\paragraphs\ParagraphInterface;

/**
 * Turns a registry pattern into a paragraph tree: the ONE walk.
 *
 * The library sample, an editor's insert and apex_author's pages all build
 * through this, so they cannot disagree about structure, settings or classes
 * (plan PLAN-PI1-pattern-insert-2026-10-24, section 3.1).
 *
 * Field rule (owner, 2026-10-25): a pattern tree sets NO Paragraphs Bundles
 * display field that carries a look. Core fills every field's default_value
 * on create, so "not set" is not "empty": the builder writes every banned
 * field EMPTY on every paragraph it creates, refuses any banned key in a
 * tree's `set` or `content`, and writes the pattern's registry classes into
 * the one display field that is allowed, CLASS_FIELD. Functional settings in
 * `set` (column ratios, counts, behavior) are kept.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternTreeBuilderInterface {

  /**
   * The field that carries the pattern's registry classes.
   *
   * The one display field a pattern writes; it sets no look of its own.
   */
  public const CLASS_FIELD = 'pb_display_css_classes';

  /**
   * The classes a pattern's `stage` adds to its root, by width then ground.
   *
   * The ONE place the stage-to-class map lives (rule 9, owner decisions
   * 2026-11-07). The order of the keys is also the library's order: open
   * before boxed, and dark, accent, tint, light inside each. Grounds are the
   * four pb-sl-ground--* classes in css/pb-sl-base.css, built from the
   * region's own color roles (never a literal color): navy is "dark"
   * (inverted: the heading color as the ground), teal is "accent", light is
   * "tint", paper is "light". An open ground reaches both screen edges; a
   * boxed one adds pb-sl-stage--boxed and stays a panel in the column. Boxed
   * on a light ground adds nothing: that is the section as it always was.
   * scripts/check-stage.py fails when a class here is missing from the CSS.
   */
  public const STAGE_CLASSES = [
    'open' => [
      'dark' => 'pb-sl-ground--navy',
      'accent' => 'pb-sl-ground--teal',
      'tint' => 'pb-sl-ground--light',
      'light' => 'pb-sl-ground--paper',
    ],
    'boxed' => [
      'dark' => 'pb-sl-ground--navy pb-sl-stage--boxed',
      'accent' => 'pb-sl-ground--teal pb-sl-stage--boxed',
      'tint' => 'pb-sl-ground--light pb-sl-stage--boxed',
      'light' => '',
    ],
  ];

  /**
   * The stage of a pattern that declares none: boxed on a light ground.
   */
  public const DEFAULT_STAGE = ['width' => 'boxed', 'ground' => 'light'];

  /**
   * Fields a pattern never sets, whatever form group they sit in.
   *
   * Paragraphs Bundles works these out from the bundle's own measurements, so
   * a value typed by a pattern replaces a correct default with a guess.
   * pb_display_3d_car_perspective: PB sets the 3D depth from the ring's
   * measured width (owner, 2026-11-04); a fixed 1000 left five-card rings
   * with their side cards hidden. An editor may still type one on a node.
   */
  public const DERIVED_FIELDS = [
    'pb_display_3d_car_perspective',
  ];

  /**
   * The form groups whose fields a pattern never sets: the GLOBAL look.
   *
   * Owner decision 2026-10-25: only the fields under the Global groups are
   * off limits to a pattern. The Additional and Advanced groups are left
   * alone and are not banned. Every Paragraphs Bundles bundle files its display
   * fields in the same groups on its default form display: these four hold the
   * 16 global style fields (colors, border and radius, spacing, size and
   * effects); "Additional" (group_pb_display_extra: breakpoints, columns, gaps,
   * behavior) and "Advanced" (group_pb_display_advanced: the class field) are
   * the pattern's to set. Read from the bundle's own form, so a new PB global
   * field is banned without a list to update; the 16 style fields
   * (SampleTreeBuilderInterface::STYLE_FIELDS) are banned on every bundle as
   * well, even where PB files one under Additional (the 3D carousel's width),
   * per PB-NO-STYLE-FIELDS.
   */
  public const GLOBAL_GROUPS = [
    'group_pb_display_colors',
    'group_pb_display_border',
    'group_pb_display_spacing',
    'group_pb_display_size',
  ];

  /**
   * Builds one pattern as a paragraph tree.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern (PatternRegistryInterface::pattern()).
   * @param \Drupal\apex_patterns\Service\Tree\PatternContentSourceInterface $source
   *   Fills the content fields.
   * @param \Drupal\apex_patterns\Service\Tree\PatternBuildMode $mode
   *   Preview (never saveable) or Persist (saved with the host entity).
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The unsaved root paragraph, children attached in memory.
   *
   * @throws \InvalidArgumentException
   *   When the pattern has no tree, or names a paragraph type this site lacks.
   */
  public function build(array $pattern, PatternContentSourceInterface $source, PatternBuildMode $mode): ParagraphInterface;

  /**
   * Whether a pattern may never write this field on this bundle.
   *
   * @param string $bundle
   *   A paragraph type id.
   * @param string $field
   *   A paragraph field name.
   *
   * @return bool
   *   TRUE when the bundle's default form files the field in one of
   *   GLOBAL_GROUPS, or the field is one of
   *   SampleTreeBuilderInterface::STYLE_FIELDS; FALSE for CLASS_FIELD and
   *   every other Additional or Advanced field.
   */
  public function isBanned(string $bundle, string $field): bool;

}
