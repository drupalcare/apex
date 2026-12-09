<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Layout Builder UI is not inside the form, so nothing may scope on it.
 *
 * Core builds the UI as `$form['layout_builder']`, but a `#pre_render`
 * renders it to markup, empties it out of the form array, and a
 * `#post_render` appends the markup after the form's HTML so block forms are
 * not nested `<form>` tags:
 *
 * - `LayoutBuilder.php:94-97` registers the pre/post render pair.
 * - `LayoutBuilder.php:119-126` renders the element out and blanks it.
 * - `LayoutBuilder.php:145-147` appends the saved markup to the form HTML.
 *
 * So `.layout-builder-form` is never an ancestor of `#layout-builder`, and
 * `.layout-builder-form .layout-builder__section` matches nothing. The
 * replacement scope is `.layout-builder`, the class core puts on that
 * container (`LayoutBuilder.php:196`), at the same (0,3,0) specificity.
 *
 * Still form-scoped by name: `.form-actions`, `#edit-actions` and
 * `.layout-builder__message` are children of the form, and the class keeps
 * `.form-actions` from matching a second element. The `.vertical-tabs` rules
 * match only on the overrides route, and `.layout-builder-discard-changes`
 * is a class because `FormBuilder.php:548` appends every form's id as one.
 *
 * Two of the tests prove the parse is alive, and one re-reads the core
 * mechanism the rule rests on.
 *
 * @see docs/planning/ADMIN-LAYOUT-CHECKUP.md
 * @see docs/requirements/css.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
#[Group('apex_layout_builder')]
final class LayoutUiSelectorScopeDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Selectors that keep `.layout-builder-form` because they are inside it.
   *
   * `.vertical-tabs` matches only on the overrides route:
   * `OverridesEntityForm` extends `ContentEntityForm`, so the node form's
   * `advanced` group renders as vertical tabs, while `DefaultsEntityForm`
   * builds no entity fields.
   *
   * `testEveryFormScopedExemptionIsPresent()` keeps this list honest.
   */
  private const FORM_SCOPED_TARGETS = [
    '.form-actions',
    '#edit-actions',
    '.layout-builder__message',
    '.vertical-tabs',
  ];

  /**
   * No Layout Builder UI rule is scoped on the form class.
   */
  public function testLayoutUiRulesAreNotScopedOnTheFormClass(): void {
    $offenders = [];

    foreach ($this->selectors() as $line => $selector) {
      if (!str_contains($selector, '.layout-builder-form')) {
        continue;
      }
      if ($this->isFormScoped($selector)) {
        continue;
      }
      $offenders[] = sprintf('%s:%d  %s', $this->relativePath(), $line, $selector);
    }

    $this->assertSame([], $offenders, sprintf(
      "%d selector(s) scope a Layout Builder UI rule on .layout-builder-form.\n"
      . "Core appends the UI AFTER the form markup, so that ancestor never\n"
      . "exists and the rule matches nothing. Scope on .layout-builder\n"
      . "instead -- same specificity, and it is the class core sets on the\n"
      . "container at LayoutBuilder.php:196.\n%s",
      count($offenders),
      implode("\n", $offenders)
    ));
  }

  /**
   * Control: the parse really does read the form-scoped selectors.
   */
  public function testInstrumentFindsTheFormScopedSelectors(): void {
    $found = array_filter(
      $this->selectors(),
      static fn (string $s): bool => str_contains($s, '.layout-builder-form')
    );

    $this->assertGreaterThanOrEqual(6, count($found), sprintf(
      'The selector parse found %d selector(s) carrying .layout-builder-form. '
      . 'The file deliberately keeps that class on its form-scoped rules, so '
      . 'a near-zero count means the parse is broken, not the file clean.',
      count($found)
    ));
  }

  /**
   * Control: the rescoped Layout Builder UI rules are present and counted.
   */
  public function testInstrumentFindsTheRescopedSelectors(): void {
    $found = array_filter(
      $this->selectors(),
      static fn (string $s): bool => str_contains($s, '.apex-page .layout-builder ')
    );

    $this->assertGreaterThanOrEqual(20, count($found), sprintf(
      'Only %d selector(s) use the .apex-page .layout-builder scope. The '
      . 'Layout Builder UI rules were rescoped onto it on 2026-09-01; a low '
      . 'count means they were removed or the parse stopped working.',
      count($found)
    ));
  }

  /**
   * The core mechanism this rescope rests on is still in place.
   */
  public function testCoreStillAppendsTheUiAfterTheForm(): void {
    $core = $this->repositoryRoot()
      . '/core/modules/layout_builder/src/Element/LayoutBuilder.php';

    if (!is_readable($core)) {
      $this->markTestSkipped(sprintf(
        'Drupal core is not present at %s, so the mechanism behind this '
        . 'file\'s scoping cannot be re-read here.',
        $core
      ));
    }

    $source = (string) file_get_contents($core);

    $this->assertStringContainsString(
      '$html .= $form[\'#layout_builder_markup\']',
      $source,
      'Core no longer appends the Layout Builder UI after the form markup. '
      . 'That is the only reason admin-layout-builder.css scopes on '
      . '.layout-builder rather than .layout-builder-form -- re-measure the '
      . 'real ancestor chain on a live layout route before changing either.'
    );

    $this->assertStringContainsString(
      "\$output['#attributes']['class'][] = 'layout-builder';",
      $source,
      'Core no longer puts the .layout-builder class on the UI container, '
      . 'which is the ancestor admin-layout-builder.css scopes on.'
    );
  }

  /**
   * Control: every form-scoped exemption is a selector the file really has.
   */
  public function testEveryFormScopedExemptionIsPresent(): void {
    $selectors = $this->selectors();
    $missing = [];

    foreach (self::FORM_SCOPED_TARGETS as $target) {
      $needle = '.layout-builder-form ' . $target;
      $present = array_filter(
        $selectors,
        static fn (string $s): bool => str_contains($s, $needle)
      );
      if ($present === []) {
        $missing[] = $needle;
      }
    }

    $this->assertSame([], $missing, sprintf(
      "%d exemption(s) in FORM_SCOPED_TARGETS name a selector this file no\n"
      . "longer contains, so they excuse nothing and hide the next one that\n"
      . "is added by mistake. Delete the exemption with the rule, or put the\n"
      . "rule back:\n%s",
      count($missing),
      implode("\n", $missing)
    ));
  }

  /**
   * The discard-changes rules rest on core adding the form id as a class.
   */
  public function testCoreStillGivesTheDiscardFormItsClass(): void {
    $root = $this->repositoryRoot();
    $builder = $root . '/core/lib/Drupal/Core/Form/FormBuilder.php';
    $form = $root
      . '/core/modules/layout_builder/src/Form/DiscardLayoutChangesForm.php';

    if (!is_readable($builder) || !is_readable($form)) {
      $this->markTestSkipped(
        'Drupal core is not present in this checkout, so the mechanism '
        . 'behind the .layout-builder-discard-changes selectors cannot be '
        . 're-read here.'
      );
    }

    $this->assertStringContainsString(
      "\$form['#attributes']['class'][] = Html::getClass(\$form_id);",
      (string) file_get_contents($builder),
      'Core no longer adds a form\'s id as a class on the form element. '
      . '.layout-builder-discard-changes LOOKS like an id selector written '
      . 'with a dot and it is not -- that class exists only because of this '
      . 'line, so without it the two discard-changes rules in '
      . 'admin-layout-builder.css die silently. Re-measure the discard route '
      . 'before changing either.'
    );

    $this->assertStringContainsString(
      "return 'layout_builder_discard_changes';",
      (string) file_get_contents($form),
      'The discard form id changed, so Html::getClass() now yields a '
      . 'different class and the .layout-builder-discard-changes rules in '
      . 'admin-layout-builder.css no longer match anything.'
    );
  }

  /**
   * Returns the stylesheet's selectors, keyed by 1-indexed line number.
   *
   * @return array<int, string>
   *   Selector text, keyed by the line it starts on.
   */
  private function selectors(): array {
    $css = (string) file_get_contents($this->stylesheet());
    // Strip comments so a selector quoted in prose is never graded.
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);

    $selectors = [];
    foreach (explode("\n", $css) as $index => $raw) {
      $line = trim($raw);
      if ($line === '' || !str_starts_with($line, '.')) {
        continue;
      }
      $line = rtrim($line, " \t{,");
      if ($line !== '') {
        $selectors[$index + 1] = $line;
      }
    }

    return $selectors;
  }

  /**
   * Whether the selector targets something that really is inside the form.
   *
   * @param string $selector
   *   The selector text.
   *
   * @return bool
   *   TRUE when the selector is exempt by name.
   */
  private function isFormScoped(string $selector): bool {
    foreach (self::FORM_SCOPED_TARGETS as $target) {
      if (str_contains($selector, '.layout-builder-form ' . $target)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Returns the absolute path to the graded stylesheet.
   *
   * @return string
   *   The path.
   */
  private function stylesheet(): string {
    return $this->moduleRoot() . '/css/admin/admin-layout-builder.css';
  }

  /**
   * Returns the stylesheet path relative to the repository root.
   *
   * @return string
   *   The relative path.
   */
  private function relativePath(): string {
    return str_replace($this->repositoryRoot() . '/', '', $this->stylesheet());
  }

  /**
   * Returns the module root directory.
   *
   * @return string
   *   The path.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * Returns the repository root directory.
   *
   * Outside the monorepo this is the module root: core is then not found
   * beside it, so the two core tests skip as they did before, and messages
   * name the stylesheet relative to the module.
   *
   * @return string
   *   The path.
   */
  private function repositoryRoot(): string {
    return self::monorepoRoot() ?? $this->moduleRoot();
  }

}
