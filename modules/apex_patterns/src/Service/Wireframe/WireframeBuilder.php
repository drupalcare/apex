<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Wireframe;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;

/**
 * Draws every pattern as a wireframe derived from the pattern's own tree.
 *
 * A wireframe is a picture of a promise, so it must not be able to disagree
 * with the spec it illustrates: ratios, column counts, hero positions and
 * vertical or horizontal tabs are all READ from the tree, never typed beside
 * it. This is a port of the pattern book generator's wireframe() so the page
 * shows what the HTML book showed.
 *
 * TRUST BOUNDARY. The markup is assembled by string, so nothing from the
 * registry is ever written into it. A tree value selects a class from the
 * fixed tables below (POSITIONS, RATIOS) or becomes a clamped integer; an
 * unknown value falls back to a default. Every class token also passes
 * TOKEN_PATTERN before it is printed, so a typo in this file fails loudly
 * instead of printing something odd.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WireframeBuilder implements WireframeBuilderInterface {

  /**
   * The block class every wireframe class starts from.
   */
  private const BLOCK = 'apex-patterns-wf';

  /**
   * A class token this builder may print.
   */
  private const TOKEN_PATTERN = '/^[a-z][a-z0-9-]*(__[a-z0-9-]+)?(--[a-z0-9-]+)?$/';

  /**
   * Hero text-box position (display setting) => position modifier.
   */
  private const POSITIONS = [
    'pb__ds_top_left' => 'tl',
    'pb__ds_top_middle' => 'tc',
    'pb__ds_top_right' => 'tr',
    'pb__ds_left' => 'ml',
    'pb__ds_middle' => 'mc',
    'pb__ds_right' => 'mr',
    'pb__ds_bottom_left' => 'bl',
    'pb__ds_bottom_middle' => 'bc',
    'pb__ds_bottom_right' => 'br',
  ];

  /**
   * Column layout (display setting) => the modifier that sets its ratio.
   */
  private const RATIOS = [
    'l6_l6' => 'ratio-6-6',
    'l4_l8' => 'ratio-4-8',
    'l8_l4' => 'ratio-8-4',
    'l3_l9' => 'ratio-3-9',
    'l9_l3' => 'ratio-9-3',
    'l4_l4_l4' => 'ratio-4-4-4',
    'l2_l8_l2' => 'ratio-2-8-2',
    'l2_l2_l8' => 'ratio-2-2-8',
    'l8_l2_l2' => 'ratio-8-2-2',
    'l3_l6_l3' => 'ratio-3-6-3',
    'l6_l3_l3' => 'ratio-6-3-3',
    'l3_l3_l6' => 'ratio-3-3-6',
  ];

  /**
   * The slots that hold a column's content, in column order.
   */
  private const COLUMN_SLOTS = [
    'pb_content_left_column',
    'pb_content_card_left',
    'pb_content_middle_column',
    'pb_content_card_middle',
    'pb_content_right_column',
    'pb_content_card_right',
  ];

  /**
   * The display settings that carry a column layout.
   */
  private const RATIO_SETTINGS = [
    'pb_display_two_columns',
    'pb_display_three_columns',
    'pb_display_card_layout_two',
    'pb_display_card_layout_three',
  ];

  /**
   * Bundle => the small picture that stands for it inside a wireframe.
   */
  private const BUNDLE_CELLS = [
    'image_bundle' => 'image',
    'simple_bundle' => 'text',
    'accordion_bundle' => 'accordion',
    'webform_bundle' => 'form',
    'carousel_bundle' => 'carousel',
    'link_bundle' => 'links',
    'card_image_section_bundle' => 'card-image',
    'card_text_section_bundle' => 'card-text',
    'views_bundle' => 'rows',
    'icon_bundle' => 'icon',
    '3d_flip_box_bundle' => 'flip',
    'node_reference_bundle' => 'teaser',
    'image_grid_section_bundle' => 'image',
  ];

  /**
   * The most columns a wireframe grid draws.
   */
  private const MAX_GRID_COLUMNS = 8;

  /**
   * {@inheritdoc}
   */
  public function build(array $pattern): MarkupInterface {
    $kind = (string) ($pattern['wireframe']['kind'] ?? 'text');
    $tree = is_array($pattern['tree'] ?? NULL) ? $pattern['tree'] : [];
    $settings = is_array($tree['set'] ?? NULL) ? $tree['set'] : [];
    $variants = $pattern['classes']['variant'] ?? [];

    $html = match ($kind) {
      'alert' => $this->alert(),
      'hero' => $this->heroFrame('', $this->position($settings['pb_display_hero'] ?? NULL)),
      'backdrop' => $this->heroFrame('dim', 'mc'),
      'overlay' => $this->overlay(),
      'slide' => $this->slide($tree),
      'c3d' => $this->coverflow($tree),
      'carousel' => $this->carousel($tree, $settings, $variants),
      'tabs' => $this->tabs($tree, $settings),
      'cols' => $this->columns($tree, $settings),
      'grid' => $this->grid($tree, $settings, $variants),
      'accordion' => $this->root('', $this->cell('accordion')),
      'modal' => $this->modal(),
      'parallax' => $this->parallax($tree),
      'gallery' => $this->gallery(),
      'list' => $this->root('list', $this->el('span', 'list-head') . $this->cell('rows')),
      'links' => $this->root('', $this->cell('links')),
      default => $this->root('', $this->cell('text')),
    };
    return Markup::create($html);
  }

  /**
   * The alert strip above a page.
   */
  private function alert(): string {
    $bar = $this->el('span', 'alert-bar',
      $this->el('i', 'alert-dot')
      . $this->el('span', 'alert-line')
      . $this->el('b', 'alert-count', '10')
    );
    return $this->root('page', $bar . $this->cell('image') . $this->cell('text'));
  }

  /**
   * A full-bleed frame with a hero text box.
   *
   * @param string $imageModifier
   *   The picture variant: an empty string, or 'dim' for a darkened picture.
   * @param string $position
   *   A position modifier from POSITIONS.
   */
  private function heroFrame(string $imageModifier, string $position): string {
    $image = $this->el('span', $imageModifier === '' ? 'image' : 'image image--' . $imageModifier);
    return $this->root('full', $image . $this->el('span', 'hero-box hero-box--' . $position));
  }

  /**
   * The image-overlay tile: a picture with a veil sliding over it.
   */
  private function overlay(): string {
    return $this->root('full overlay', $this->el('span', 'image')
      . $this->el('span', 'veil', $this->el('i', 'veil-line')));
  }

  /**
   * One slide with arrows and dots.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   */
  private function slide(array $tree): string {
    $inner = $this->first($this->first($tree, 'pb_content_slideshow_section'), 'pb_content_slideshow_body');
    return $this->root('slide',
      $this->cellFor($inner)
      . $this->el('span', 'arrow arrow--l')
      . $this->el('span', 'arrow arrow--r')
      . $this->dots()
    );
  }

  /**
   * Five slides in a 3D coverflow.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   */
  private function coverflow(array $tree): string {
    return $this->root('c3d', str_repeat($this->cellFor($this->first($tree, 'pb_content_3d_car_body')), 5));
  }

  /**
   * A carousel: marquee, vertical, hybrid or horizontal.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   * @param array<string, mixed> $settings
   *   The root display settings.
   * @param array<int, mixed> $variants
   *   The pattern's variant classes.
   */
  private function carousel(array $tree, array $settings, array $variants): string {
    $cell = $this->cellFor($this->first($tree, 'pb_content_carousel_body'));
    $mode = $settings['pb_display_vertical_carousel'] ?? 'horizontal';
    if (in_array('pb-sl-carousel--marquee', $variants, TRUE)) {
      return $this->root('marquee', str_repeat($this->el('span', 'logo'), 4));
    }
    if ($mode === 'vertical') {
      return $this->root('car-v', str_repeat($cell, 3) . $this->el('span', 'arrow arrow--u') . $this->el('span', 'arrow arrow--d'));
    }
    if ($mode === 'hybrid') {
      return $this->root('hybrid',
        $this->el('span', 'desk', str_repeat($cell, 3))
        . $this->el('span', 'phone', str_repeat($cell, 2))
      );
    }
    return $this->root('car-h', str_repeat($cell, 4) . $this->el('span', 'arrow arrow--l') . $this->dots());
  }

  /**
   * Tabs, horizontal or vertical, with the first tab's panel.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   * @param array<string, mixed> $settings
   *   The root display settings.
   */
  private function tabs(array $tree, array $settings): string {
    $section = $this->first($tree, 'pb_content_tab_section');
    $body = $this->kids($section['slots']['pb_content_tab_body'] ?? []);
    $cells = '';
    foreach ($body as $child) {
      $cells .= $this->cellFor($child);
    }
    $panelClass = count($body) === 1 ? 'panel panel--n1' : 'panel';
    $icons = !empty($section['set']['pb_content_tab_name_icon']);
    if (!empty($settings['pb_display_tab_vertical_tabs'])) {
      return $this->root('tabs-v',
        $this->el('span', $icons ? 'tab-column tab-column--icons' : 'tab-column', str_repeat('<i></i>', 5))
        . $this->el('span', $panelClass, $cells)
      );
    }
    return $this->root('tabs-h',
      $this->el('span', 'tab-row', str_repeat('<i></i>', 4))
      . $this->el('span', $panelClass, $cells)
    );
  }

  /**
   * Two or three columns at the ratio the tree sets.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   * @param array<string, mixed> $settings
   *   The root display settings.
   */
  private function columns(array $tree, array $settings): string {
    $ratio = 'ratio-6-6';
    foreach (self::RATIO_SETTINGS as $name) {
      if (!empty($settings[$name]) && isset(self::RATIOS[$settings[$name]])) {
        $ratio = self::RATIOS[$settings[$name]];
        break;
      }
    }
    $cells = '';
    foreach (self::COLUMN_SLOTS as $slot) {
      if (isset($tree['slots'][$slot])) {
        $cells .= $this->cellFor($this->first($tree, $slot));
      }
    }
    $modifiers = 'cols ' . $ratio
      . (!empty($settings['pb_display_2c_l_stk']) ? ' cols-sticky' : '')
      . (!empty($settings['pb_display_3c_r_tgl']) ? ' cols-fold' : '');
    return $this->root($modifiers, $cells);
  }

  /**
   * A grid of N columns, drawn with as many cells as the pattern requires.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   * @param array<string, mixed> $settings
   *   The root display settings.
   * @param array<int, mixed> $variants
   *   The pattern's variant classes.
   */
  private function grid(array $tree, array $settings, array $variants): string {
    // No bento case, deliberately: this must draw only what the registry
    // declares, and the module ships no cell-spanning mechanism.
    $columns = min(max((int) ($settings['pb_display_grid_columns'] ?? 3), 1), self::MAX_GRID_COLUMNS);
    $min = (int) ($tree['slots']['pb_content_grid_body']['min'] ?? $columns);
    $count = min(max($min, $columns), $columns * 2);
    $shaped = in_array('pb-sl-grid--shaped', $variants, TRUE) ? ' grid-shaped' : '';
    return $this->root('grid grid-' . $columns . $shaped,
      str_repeat($this->cellFor($this->first($tree, 'pb_content_grid_body')), $count)
    );
  }

  /**
   * A button with a dialog open over it.
   */
  private function modal(): string {
    return $this->root('modal',
      $this->cell('text')
      . $this->el('span', 'button')
      . $this->el('span', 'dialog', $this->cell('image'))
    );
  }

  /**
   * Parallax bands, one or several.
   *
   * @param array<string, mixed> $tree
   *   The pattern tree.
   */
  private function parallax(array $tree): string {
    $count = (int) ($tree['slots']['pb_content_parallax_section']['min'] ?? 1);
    $band = $this->el('span', 'band',
      $this->el('span', 'image') . $this->el('span', 'hero-box hero-box--mc')
    );
    if ($count <= 1) {
      return $this->root('para para-one', $this->cell('text') . $band . $this->cell('text'));
    }
    return $this->root('para', str_repeat($band, min($count, 6)));
  }

  /**
   * A gallery: a grid of eight pictures.
   */
  private function gallery(): string {
    return $this->root('grid grid-4 gallery', str_repeat($this->cell('image'), 8));
  }

  /**
   * Three pagination dots.
   */
  private function dots(): string {
    return $this->el('span', 'dots', str_repeat('<i></i>', 3));
  }

  /**
   * The small picture that stands for a tree node.
   *
   * @param array<string, mixed> $node
   *   A tree node.
   */
  private function cellFor(array $node): string {
    $bundle = (string) ($node['bundle'] ?? '');
    if ($bundle === 'hero_bundle') {
      $position = $this->position($node['set']['pb_display_hero'] ?? NULL);
      return $this->el('span', 'image image--hero',
        $this->el('span', 'hero-box hero-box--' . $position)
      );
    }
    return $this->cell(self::BUNDLE_CELLS[$bundle] ?? 'text');
  }

  /**
   * A named cell.
   *
   * @param string $name
   *   One of the cell names in BUNDLE_CELLS' values, plus 'text' and 'image'.
   */
  private function cell(string $name): string {
    return match ($name) {
      'image' => $this->el('span', 'image'),
      'accordion' => $this->el('span', 'accordion',
        '<i class="' . $this->token('accordion-open') . '"></i><i></i><i></i><i></i>'),
      'form' => $this->el('span', 'form', '<i></i><i></i><b></b>'),
      'carousel' => $this->el('span', 'mini-carousel', '<i></i><i></i><i></i>'),
      'links' => $this->el('span', 'links', '<i></i><i></i><i></i><i></i>'),
      'card-image', 'teaser' => $this->el('span', 'card', $this->el('span', 'image') . '<b></b>'),
      'card-text' => $this->el('span', 'card', $this->el('span', 'text')),
      'rows' => $this->el('span', 'rows', '<i></i><i></i><i></i>'),
      'icon' => $this->el('span', 'icon', '<i></i><b></b>'),
      'flip' => $this->el('span', 'flip', $this->el('span', 'image')),
      default => $this->el('span', 'text'),
    };
  }

  /**
   * The wireframe's root element.
   *
   * @param string $modifiers
   *   Space-separated modifier names, without the block prefix.
   * @param string $inner
   *   The already-built children.
   */
  private function root(string $modifiers, string $inner): string {
    $classes = [self::BLOCK];
    foreach (array_filter(explode(' ', $modifiers)) as $modifier) {
      $classes[] = self::BLOCK . '--' . $modifier;
    }
    return '<div class="' . implode(' ', array_map($this->checked(...), $classes)) . '">' . $inner . '</div>';
  }

  /**
   * An element with BEM element classes.
   *
   * @param string $tag
   *   The element name; one of span, i or b.
   * @param string $names
   *   Space-separated names. `name` becomes the element class, and
   *   `name--modifier` the element's modifier.
   * @param string $inner
   *   The already-built children.
   */
  private function el(string $tag, string $names, string $inner = ''): string {
    $classes = [];
    foreach (explode(' ', $names) as $name) {
      $classes[] = $this->checked(self::BLOCK . '__' . $name);
    }
    return '<' . $tag . ' class="' . implode(' ', $classes) . '">' . $inner . '</' . $tag . '>';
  }

  /**
   * A single element class token.
   *
   * @param string $name
   *   The element name.
   */
  private function token(string $name): string {
    return $this->checked(self::BLOCK . '__' . $name);
  }

  /**
   * Returns a class token only when it is a well-formed one.
   *
   * @param string $token
   *   The candidate class.
   *
   * @throws \LogicException
   *   When the token is not made of lowercase words, digits and hyphens.
   */
  private function checked(string $token): string {
    if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
      throw new \LogicException(sprintf('The wireframe built a class token that is not allowed: %s', $token));
    }
    return $token;
  }

  /**
   * Maps a hero position setting to its modifier.
   *
   * @param mixed $setting
   *   The `pb_display_hero` value, or NULL.
   */
  private function position(mixed $setting): string {
    return is_string($setting) && isset(self::POSITIONS[$setting]) ? self::POSITIONS[$setting] : 'mc';
  }

  /**
   * The children of a slot: its sequence, or its single item.
   *
   * @param array<string, mixed> $slot
   *   A slot.
   *
   * @return list<array<string, mixed>>
   *   The child nodes.
   */
  private function kids(array $slot): array {
    if (isset($slot['sequence']) && is_array($slot['sequence'])) {
      return array_values($slot['sequence']);
    }
    return isset($slot['item']) && is_array($slot['item']) ? [$slot['item']] : [];
  }

  /**
   * The first child in a node's slot, or an empty node when there is none.
   *
   * @param array<string, mixed> $node
   *   A tree node.
   * @param string $slot
   *   The slot name.
   *
   * @return array<string, mixed>
   *   The first child, or an empty array.
   */
  private function first(array $node, string $slot): array {
    $slotData = $node['slots'][$slot] ?? [];
    return $this->kids(is_array($slotData) ? $slotData : [])[0] ?? [];
  }

}
