<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every apex_widgets component has a recorded reuse verdict (rule 30).
 *
 * SuiteCapabilityDriftTest globs only `themes/apex_* /components`
 * (SuiteCapabilityDriftTest.php:255-257), so module SDCs are otherwise
 * ungated. A component added here without a verdict naming what was checked
 * fails; a verdict for a component that no longer exists fails too, so the
 * roster cannot rot into a blanket exemption.
 *
 * Verdicts: docs/mockups/APEX-WIDGETS-PLAN.md section 1 (apex_sites repo),
 * measured 2026-10-07 against paragraphs_bundles (PB), the VVJ display
 * formats and core.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[Group('apex')]
final class WidgetReuseVerdictTest extends TestCase {

  /**
   * Component => what was checked and why none fit.
   */
  private const VERDICTS = [
    'compare' => 'PB, VVJ, core: 0 compare or before-after renderers (148 regex hits, all tests or comments). Built on the same wg_figure field type as figure.',
    'definition-list' => 'PB, VVJ: no <dl> anywhere. APEX: only a vertical-only credits block (SuiteCapabilityDriftTest.php:61). core: only hand-typed Source Editing HTML with no structure, rejected.',
    'on-this-page' => 'PB, VVJ, core: aria-current="location" has 0 hits; every "on this page" hit is a PB AI form string; core ships no table of contents. Anchors come from PB PbDynamicCssBuilder::outerElementId().',
    'timeline' => 'PB, VVJ, core: no dated list; the wg_definition term is a plain string, so a row cannot carry a machine date (WIDGET-CATALOGUE.md W03).',
    'date-status' => 'PB, VVJ: nothing. core: datetime formatters print a date or a time difference, never open/closing/ended wording; the events countdown SDC has no data source (WIDGET-CATALOGUE.md W02).',
    'menu-pager' => 'PB, VVJ, apex: 0 pagers. core: Book, which had previous/next, is gone from 11.4; built on core menu.link_tree and menu.active_trail (WIDGET-CATALOGUE.md W04).',
    'figure' => 'PB, VVJ, core: no structured figure anywhere; stat strips are icon-bundle titles and case-study metrics are text_long. The ROW stays PB grid_bundle (SuiteCapabilityDriftTest.php:59).',
    'bars' => 'PB, VVJ, core: no chart or proportion renderer (regex bar-chart|chart|<meter|<progress: PB 2 and VVJ 1 hits, all comments or demo alt text). core progress-bar.html.twig is the batch progress indicator with an inline width style. Rows reuse wg_figure (PLAN-new-parts W5).',
    'date-strip' => 'PB, VVJ: aria-current="true" hits are carousel dots and accordion chips (vvjc views-view-vvjc.html.twig:171), never date links. core: Views FullDate/DayDate arguments list days that HAVE content, not a rolling Today/Tomorrow strip; no core block makes one. Built as block wg_date_strip (PLAN-new-parts B1; catalogue C01 said Views config).',
    'date-tiles' => 'PB, VVJ: 0 date or day tile hits. core: DateRange Default/Plain/Custom formatters print start and end as text, no tiles. APEX: apex_builder_event EventTileBuilder draws one start-date tile for event nodes only; wg_date_tiles works on any date or daterange field (PLAN-new-parts W7).',
    'frame' => 'PB, VVJ: 0 window-chrome or product-frame renderers (the only PB hit is the image_overlay "title bar" hover effect). core: titlebar hits are jQuery UI dialog CSS only. Record rows reuse wg_definition (PLAN-new-parts W6; catalogue I02 said an image style).',
    'links' => 'PB: link_section_bundle has title and a REQUIRED url, no note (paragraph_bundle_link field.field.paragraph.link_section_bundle.pb_content_link_section_url.yml:15). VVJ: lists Views rows, not authored entries. core: links.html.twig takes text and an optional url, no note; the glossary view indexes nodes, not entries. Shape from EntryPropsBuilder (PLAN-new-parts W1; catalogue L01 said THEME).',
    'opening-hours' => 'PB, VVJ: 0 hours models (PB hits are AI brief sample text). core: 0 (one comment in AccessPolicyInterface). APEX: apex_builder_location hours is free text_long. Store is one apex_widgets config object, owner answer Q1 2026-11-04 (PLAN-new-parts B2; WIDGET-CATALOGUE.md W01).',
    'quote' => 'PB: simple_bundle pull_quote pattern prints Body as the quote and Title as the name, with no blockquote (0 blockquote hits in PB). VVJ: blockquote only in demo views config. core: blockquote via CKEditor 5 only, no attribution structure. APEX: pbp.simple.quote (blockquote in Body) and the apex_testimonial quote view mode overlap; wg_quote adds structured name, role, picture and monogram (PLAN-new-parts W4; catalogue Q01/Q02 said THEME).',
    'search' => 'PB, VVJ: 0 GET forms (search_get pattern 0 hits). core: SearchBlockForm (keys only, to the search page) and the Views exposed-filter block (GET to the view path, keyword and select filters) cover most of the job; neither has chip submit buttons or targets a non-Views page. APEX: apex_search is keywords only. wg_search stores nothing (PLAN-new-parts W8; catalogue X04 said EXISTS).',
    'steps' => 'PB: card_three_columns route pattern is exactly three steps in divs, no <ol>. VVJ: counter-increment only numbers Views rows by CSS. core: CKEditor 5 numbered list gives a real <ol> (ckeditor5.ckeditor5.yml:419-438) but no per-step title, text and link structure. Entries from EntryPropsBuilder (PLAN-new-parts W2; catalogue S03 said THEME).',
    'tier' => 'PB: grid plans pattern puts name and price as typed text in 3D Flip Box Simple paragraphs, no price or fact fields. VVJ: 0 price hits outside comments. core: nothing. APEX: apex_builder_service and apex_event carry a single price on a node, not a tier to compare. A row of tiers is grid_bundle with pbp.grid.tiers (PLAN-new-parts W3; catalogue K02 said THEME).',
  ];

  /**
   * The words a verdict must name, so it records what was checked.
   */
  private const CHECKED = ['PB', 'VVJ', 'core'];

  /**
   * Roster and components/ agree, both ways.
   */
  public function testEveryComponentHasAVerdict(): void {
    $dirs = glob(dirname(__DIR__, 3) . '/components/*', GLOB_ONLYDIR);
    $components = array_map('basename', is_array($dirs) ? $dirs : []);
    sort($components);
    $roster = array_keys(self::VERDICTS);
    sort($roster);

    $this->assertNotEmpty($components, 'No component found; the glob is wrong.');
    $this->assertSame($roster, $components);
  }

  /**
   * Each verdict names every source it had to check.
   */
  public function testEveryVerdictNamesWhatItChecked(): void {
    foreach (self::VERDICTS as $component => $verdict) {
      foreach (self::CHECKED as $source) {
        $this->assertStringContainsString($source, $verdict, $component);
      }
    }
  }

}
