<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The `--apex-search-*` namespace has ONE owner per property, across two trees.
 *
 * `--apex-search-meta-size` was once declared by both `apex_theme`'s
 * `search-result.css` and this module's `search-presentation.css` with
 * different values; the module's copy is now
 * `--apex-search-summary-meta-size`, and this test stops it coming back.
 *
 * This is not the PHP-CSS contract `CssVariableContractTrait` usually guards:
 * the module writes no custom property from PHP (`preprocessHtml()` emits
 * classes), so `CssVariableEmitterRosterDriftTest` rightly omits it. The
 * duplication is CSS-CSS across two trees; the trait's scanners are reused.
 *
 * A `var()` fallback is not a declaration (::declaredProperties() enforces
 * it), so a property appearing only as `var(--x, 1rem)` counts as read, not
 * owned, which lets ::testEveryPropertyThisModuleReadsHasAnOwner() fail.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchCustomPropertyOwnershipDriftTest extends UnitTestCase {

  use CssVariableContractTrait;

  /**
   * The namespace both trees write into.
   */
  private const PREFIX = '--apex-search-';

  /**
   * This module's stylesheets.
   *
   * @var list<string>
   */
  private const MODULE_CSS = ['modules/apex/modules/apex_search/css'];

  /**
   * The theme stylesheets that also write this namespace.
   *
   * The whole `components` directory, so a second stylesheet adopting the
   * namespace is caught.
   *
   * @var list<string>
   */
  private const THEME_CSS = ['themes/apex_theme/css/components'];

  /**
   * No `--apex-search-*` property is declared by both trees.
   *
   * Disjointness, not agreeing values: the remedy is one owner.
   */
  public function testTheModuleAndTheThemeDeclareDisjointProperties(): void {
    $module = $this->declaredProperties(
      $this->readStylesheets(self::MODULE_CSS),
      self::PREFIX,
    );
    $theme = $this->declaredProperties(
      $this->readStylesheets(self::THEME_CSS),
      self::PREFIX,
    );

    // Controls first: a scanner that read nothing satisfies any disjointness.
    self::assertNotEmpty(
      $module,
      'The module declares no --apex-search-* property at all. The scan found '
      . 'nothing, which is not the same as finding no conflict.',
    );
    self::assertNotEmpty(
      $theme,
      'apex_theme declares no --apex-search-* property at all. Same reason.',
    );

    self::assertSame(
      [],
      array_values(array_intersect($module, $theme)),
      sprintf(
        "A --apex-search-* property is declared in BOTH trees (rule 34: one "
        . "owner per fact).\nmodule: %s\ntheme:  %s\n"
        . 'Rename one side, as --apex-search-meta-size was renamed to '
        . '--apex-search-summary-meta-size on 2026-09-08.',
        implode(', ', $module),
        implode(', ', $theme),
      ),
    );
  }

  /**
   * Every property this module reads is declared by one of the two trees.
   *
   * An unmatched `var()` computes to nothing and the page still renders, so no
   * lint sees it; it is how a rename half-lands.
   */
  public function testEveryPropertyThisModuleReadsHasAnOwner(): void {
    $moduleCss = $this->readStylesheets(self::MODULE_CSS);
    $read = $this->consumedProperties($moduleCss, self::PREFIX);
    $owned = array_merge(
      $this->declaredProperties($moduleCss, self::PREFIX),
      $this->declaredProperties(
        $this->readStylesheets(self::THEME_CSS),
        self::PREFIX,
      ),
    );

    self::assertNotEmpty($read, 'The module reads no --apex-search-* property.');

    self::assertSame(
      [],
      array_values(array_diff($read, $owned)),
      'A --apex-search-* property is read but declared nowhere. It computes '
      . 'to nothing and the page still renders, so no gate but this one sees '
      . 'it.',
    );
  }

}
