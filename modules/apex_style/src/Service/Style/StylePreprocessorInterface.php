<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

/**
 * Interface for style preprocessing service.
 *
 * Encapsulates preprocess logic for page, HTML, and node templates
 * in the apex_style module. This separates preprocessing concerns
 * from hook registration in ApexStyleHooks.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface StylePreprocessorInterface {

  /**
   * Processes page template variables for style features.
   *
   * Passes CSS classes and alignment for all regions, header layout,
   * page title alignment, inner background, and centered login settings
   * to the page template.
   *
   * @param array<string, mixed> &$variables
   *   The page template variables array. Modified by reference to add:
   *   - attributes_{region}: Attribute object carrying the region's
   *     sanitized custom CSS classes, except `apex_page`.
   *   - classes_apex_page: Sanitized CSS classes for `apex_page`, a plain
   *     string because apex_studio's page.html.twig appends to it.
   *   - style__{region}_align: Horizontal alignment per region.
   *   - style__{region}_valign: Vertical alignment per region.
   *   - style__flip_header_menu_on: Whether header menu is flipped.
   *   - style__breadcrumb_before_title_on: Whether the breadcrumb renders
   *     before the page title.
   *   - header_layout_class: CSS class for header layout variant.
   *   - header_libraries: Array of header library names to attach.
   *   - site_pagetitle_center: Page title center class if enabled.
   *   - attributes_apex_page: Attribute object with inner-bg class.
   */
  public function processPageVariables(array &$variables): void;

  /**
   * Processes HTML template variables for body classes.
   *
   * Adds path-based body classes (login, register, password, profile,
   * edit, etc.), flip header menu class, page title alignment class,
   * and entity-aware body classes from BodyClassBuilder.
   *
   * @param array<string, mixed> &$variables
   *   The HTML template variables array. Modified by reference to add
   *   body classes to $variables['attributes']['class'].
   */
  public function processHtmlVariables(array &$variables): void;

  /**
   * Processes node template variables for reading mode.
   *
   * Adds reading mode class and library attachment if enabled for
   * the node's content type. Only applies in full view mode.
   *
   * @param array<string, mixed> &$variables
   *   The node template variables array. Modified by reference to add:
   *   - attributes.class[]: 'apex-style-reading-mode' class.
   *   - #attached.library[]: 'apex_style/reading-mode' library.
   */
  public function processNodeVariables(array &$variables): void;

}
