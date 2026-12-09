<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

use Drupal\paragraphs\ParagraphInterface;

/**
 * Turns a registry pattern into an UNSAVED paragraph tree filled with samples.
 *
 * Nothing it builds is ever saved: every paragraph carries a temporary
 * negative id and isNew() TRUE, and the apex_patterns presave guard refuses to
 * save one. It never writes a Paragraphs Bundles global style field; the
 * pattern's registry classes go into `pb_display_css_classes` on the root.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SampleTreeBuilderInterface {

  /**
   * The 16 global Paragraphs Bundles style fields, never written from a tree.
   *
   * `pb_display_css_classes` is among them: a tree's `set` never writes it;
   * only the pattern's own registry classes go there. Source:
   * docs/PB-NO-STYLE-FIELDS.md; the Unit test NoGlobalStyleFieldTest holds the
   * same list and SampleStyleFieldsDriftTest keeps the two equal.
   */
  public const STYLE_FIELDS = [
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
   * The field that carries the pattern's registry classes.
   */
  public const CLASS_FIELD = 'pb_display_css_classes';

  /**
   * Builds one pattern as an unsaved paragraph tree.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern (PatternRegistryInterface::pattern()).
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The unsaved root paragraph, children attached in memory.
   *
   * @throws \InvalidArgumentException
   *   When the pattern has no tree, or names a paragraph type this site lacks.
   */
  public function build(array $pattern): ParagraphInterface;

}
