<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

/**
 * Builds typography inline CSS for injection into the page head.
 *
 * Generates the CSS in two parts, because the two halves need opposite
 * cascade positions:
 * - buildCss(): base font-size and line-height on .apex-page, the custom
 *   property declarations, and the manual-mode type scale steps. These are
 *   layered, so the APEX layer order governs them.
 * - buildElementCss(): the site name and page title font-size rules. These
 *   are UN-LAYERED, because they have to beat an un-layered theme rule.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface TypographyInlineCssBuilderInterface {

  /**
   * Builds the complete typography CSS for injection into the page head.
   *
   * In both modes the admin's base font size is applied to .apex-page. Auto
   * takes line-height from the fluid scale (--apex-body-line-height); manual
   * takes it from the user's input and generates the type scale steps per
   * breakpoint (apex_theme maps the headings onto them). Site name and page
   * title rules are in buildElementCss().
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string
   *   The layered CSS string, or empty string if no typography settings exist.
   */
  public function buildCss(string $themeName): string;

  /**
   * Builds the site name and page title font-size rules, to inject UN-LAYERED.
   *
   * Separated from buildCss() because these compete with an un-layered rule:
   * `apex_theme/css/typography/apex-typography-base.css` declares
   * `h1 { font-size: var(--apex-h1-font-size) }` with no `@layer`, and
   * un-layered CSS beats every layered rule at any specificity. The page title
   * (and on the front page the site name) is that h1, so layered output would
   * be inert. Un-layered, `h1.title-text` (0,1,1) and `.site-name` (0,1,0)
   * out-specify the theme's (0,0,1) without `!important` and stay overridable.
   *
   * @param string $themeName
   *   The active theme machine name.
   *
   * @return string
   *   The un-layered CSS string, or empty string when there is nothing to emit.
   */
  public function buildElementCss(string $themeName): string;

}
