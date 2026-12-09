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
