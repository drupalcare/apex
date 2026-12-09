<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Block;

/**
 * Maps regions of other themes to APEX regions.
 *
 * The synonym list is the one place region aliases live; add a theme's
 * region names here when a new theme is met.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionMapper implements RegionMapperInterface {

  /**
   * Other themes' region machine names, keyed by the APEX region they fill.
   *
   * @var array<string, list<string>>
   */
  public const SYNONYMS = [
    'header' => [
      'header_top', 'site_header', 'page_header', 'branding', 'secondary_menu',
      'top_header', 'header_first', 'header_second',
    ],
    'nav_primary' => [
      'primary_menu', 'main_menu', 'menu', 'navigation', 'nav', 'navbar',
      'main_navigation', 'primary_navigation', 'header_menu',
    ],
    'nav_offcanvas' => ['offcanvas', 'off_canvas', 'mobile_menu', 'drawer'],
    'highlight' => ['highlighted', 'featured', 'featured_top', 'alert', 'announcement'],
    'hero' => ['banner', 'slideshow', 'slider', 'hero_region', 'jumbotron'],
    'top_first' => ['preface', 'preface_first', 'top', 'top_1'],
    'top_second' => ['preface_second', 'top_2'],
    'top_third' => ['preface_third', 'top_3'],
    'messages' => ['status', 'status_messages'],
    'title' => ['page_title'],
    'breadcrumb' => ['breadcrumbs'],
    'content_above' => ['content_top', 'pre_content', 'before_content', 'content_prefix'],
    'content' => ['main', 'main_content'],
    'content_below' => ['content_bottom', 'post_content', 'after_content', 'content_suffix', 'featured_bottom_first'],
    'sidebar_first' => ['left', 'sidebar', 'sidebar_left', 'left_sidebar', 'sidebar_1', 'first_sidebar', 'aside_left'],
    'sidebar_second' => ['right', 'sidebar_right', 'right_sidebar', 'sidebar_2', 'second_sidebar', 'aside_right'],
    'bottom_first' => ['bottom', 'postscript', 'postscript_first', 'bottom_1'],
    'bottom_second' => ['postscript_second', 'bottom_2'],
    'bottom_third' => ['postscript_third', 'bottom_3'],
    'bottom_fourth' => ['postscript_fourth', 'bottom_4'],
    'footer_first' => ['footer', 'footer_top', 'footer_1', 'footer_left', 'footer_first_column'],
    'footer_second' => ['footer_2', 'footer_middle', 'footer_center'],
    'footer_third' => ['footer_3', 'footer_right'],
    'nav_footer' => ['footer_menu', 'footer_navigation'],
    'copyright' => ['footer_bottom', 'bottom_bar', 'site_info', 'credits'],
  ];

  /**
   * Label keyword rules, checked in order: all words must appear.
   *
   * @var list<array{0: list<string>, 1: string}>
   */
  private const LABEL_RULES = [
    [['sidebar', 'left'], 'sidebar_first'],
    [['sidebar', 'right'], 'sidebar_second'],
    [['sidebar', 'first'], 'sidebar_first'],
    [['sidebar', 'second'], 'sidebar_second'],
    [['sidebar'], 'sidebar_first'],
    [['breadcrumb'], 'breadcrumb'],
    [['copyright'], 'copyright'],
    [['footer', 'menu'], 'nav_footer'],
    [['footer', 'navigation'], 'nav_footer'],
    [['footer'], 'footer_first'],
    [['header'], 'header'],
    [['menu'], 'nav_primary'],
    [['navigation'], 'nav_primary'],
    [['highlight'], 'highlight'],
    [['featured'], 'highlight'],
    [['banner'], 'hero'],
    [['hero'], 'hero'],
    [['content', 'top'], 'content_above'],
    [['content', 'above'], 'content_above'],
    [['content', 'bottom'], 'content_below'],
    [['content', 'below'], 'content_below'],
    [['content'], 'content'],
  ];

  /**
   * {@inheritdoc}
   */
  public function map(string $sourceRegion, string $sourceLabel, array $targetRegions): ?string {
    $machine = strtolower($sourceRegion);
    if (isset($targetRegions[$machine])) {
      return $machine;
    }

    foreach (self::SYNONYMS as $target => $aliases) {
      if (in_array($machine, $aliases, TRUE) && isset($targetRegions[$target])) {
        return $target;
      }
    }

    $words = preg_split('/[^a-z0-9]+/', strtolower($sourceLabel), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach (self::LABEL_RULES as [$required, $target]) {
      if (array_diff($required, $words) === [] && isset($targetRegions[$target])) {
        return $target;
      }
    }

    return NULL;
  }

}
