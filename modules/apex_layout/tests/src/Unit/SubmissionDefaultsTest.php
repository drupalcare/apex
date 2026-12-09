<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit;

use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\apex_layout\Service\Layout\LayoutCssGeneratorInterface;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the map that keeps this module's defaults out of THEME.settings.
 *
 * Every layout field renders `stored ?? <default>` and core's
 * ThemeSettingsForm::submitForm() saves every value it rendered
 * (ThemeSettingsForm.php:482-484, :533), so one save by someone who typed
 * nothing would write every default into `apex_theme.settings`.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexLayoutDefaults::class)]
#[Group('apex_layout')]
final class SubmissionDefaultsTest extends UnitTestCase {

  /**
   * A submission where every global sits at its own constant.
   *
   * @return array<string, mixed>
   *   Submitted form values.
   */
  private function cleanSubmission(): array {
    $values = [];
    foreach (LayoutOptionsProviderInterface::CONTAINER_REGIONS as $region) {
      foreach (ApexLayoutDefaults::columnCountsFor($region) as $count) {
        $values["layout__{$region}_{$count}col"] =
          ApexLayoutDefaults::layoutFor($region, $count);
        $values["layout__{$region}_{$count}col_article"] =
          ApexLayoutDefaults::layoutFor($region, $count);
      }
    }

    return $values;
  }

  /**
   * The main two-column default is "automatic", and "automatic" is droppable.
   *
   * The key's default is '' so LayoutCalculator::calculateLayout() can reach
   * getSmartMainDefault() (LayoutCalculator.php:73-78); a save that leaves it
   * on "automatic" must drop it like its siblings.
   *
   * The sibling keys are the control: asserting only this one would pass if
   * every key were mapped to ''.
   */
  public function testTheMainTwoColumnDefaultIsAutomaticAndDroppable(): void {
    $defaults = ApexLayoutDefaults::submissionDefaults($this->cleanSubmission());

    self::assertArrayHasKey('layout__main_2col', $defaults);
    self::assertSame(
      LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO,
      $defaults['layout__main_2col'],
    );

    foreach (['layout__main_3col', 'layout__top_2col', 'layout__bottom_4col'] as $key) {
      self::assertArrayHasKey($key, $defaults, "{$key} must still be droppable.");
      self::assertNotSame('', $defaults[$key], "{$key} keeps a real layout default.");
    }
  }

  /**
   * A per-type override's no-information value is the GLOBAL, not the constant.
   *
   * LayoutCalculator::getConfiguredLayout():114-129 consults the per-type key
   * first and falls through to `layout__{region}_{n}col` when it is empty, so
   * comparing against `layoutFor()` would delete a real choice whenever the
   * global has moved.
   *
   * The stored global is used, not the submitted one: the field rendered the
   * stored value, and the submitted one would pin every per-type override to
   * the value being replaced.
   *
   * The fixture moves the global away from the constant: with the two equal
   * this test cannot fail.
   */
  public function testAPerTypeOverrideInheritsTheStoredGlobal(): void {
    $moved = 'apex-grid-2-1-1';
    self::assertNotSame(
      $moved,
      ApexLayoutDefaults::layoutFor('top', 3),
      'The premise: the fixture global must differ from the constant.',
    );

    $submitted = $this->cleanSubmission();
    $stored = ['layout__top_3col' => $moved];

    $defaults = ApexLayoutDefaults::submissionDefaults($submitted, $stored);

    self::assertSame($moved, $defaults['layout__top_3col_article']);
    self::assertSame(
      ApexLayoutDefaults::layoutFor('main', 3),
      $defaults['layout__main_3col_article'],
      'A region whose global was not moved still inherits its constant.',
    );
  }

  /**
   * An unset global falls through to the constant, both ways.
   */
  public function testInheritedPerTypeLayoutFallsBackToTheConstant(): void {
    $constant = ApexLayoutDefaults::layoutFor('top', 3);

    self::assertSame($constant, ApexLayoutDefaults::inheritedPerTypeLayout('top', 3, NULL));
    self::assertSame($constant, ApexLayoutDefaults::inheritedPerTypeLayout('top', 3, ''));
    self::assertSame(
      'apex-grid-2-1-1',
      ApexLayoutDefaults::inheritedPerTypeLayout('top', 3, 'apex-grid-2-1-1'),
    );
  }

  /**
   * Only `bottom` offers a four-column layout.
   */
  public function testOnlyTheBottomRegionHasFourColumns(): void {
    self::assertSame([2, 3, 4], ApexLayoutDefaults::columnCountsFor('bottom'));

    foreach (['top', 'main', 'footer'] as $region) {
      self::assertSame([2, 3], ApexLayoutDefaults::columnCountsFor($region), $region);
    }
  }

  /**
   * The map covers the fixed keys a save would otherwise seed.
   *
   * Not exhaustive: each family must be represented, so a refactor that
   * dropped a whole group (the breakpoints, say) fails here.
   */
  public function testEveryFixedKeyFamilyIsRepresented(): void {
    $defaults = ApexLayoutDefaults::submissionDefaults([]);

    self::assertSame(
      ApexLayoutDefaults::COLLAPSE_ON,
      $defaults['layout__collapse_on'],
    );
    self::assertSame(
      LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER,
      $defaults['layout__mobile_order'],
    );
    self::assertSame(
      ApexLayoutDefaults::PER_TYPE_ON,
      $defaults['layout__per_type_main_on'],
    );

    foreach (LayoutCssGeneratorInterface::DEFAULT_BREAKPOINTS as $region => $breakpoint) {
      // Scalar gate on a keyed traversal.
      if (!is_string($region)) {
        continue;
      }
      self::assertSame(
        $breakpoint,
        $defaults["layout__{$region}_collapse_breakpoint"],
        "Breakpoint default missing for {$region}.",
      );
    }
  }

  /**
   * With nothing submitted, no per-type key is invented.
   *
   * Per-type keys are matched in the submitted values, so a map built from an
   * empty submission must carry only the fixed keys; this shows the matcher
   * matches rather than generates.
   */
  public function testAnEmptySubmissionYieldsNoPerTypeKeys(): void {
    $defaults = ApexLayoutDefaults::submissionDefaults([]);

    $perType = array_filter(
      array_keys($defaults),
      static fn (string $key): bool =>
        preg_match('/^layout__(top|main|bottom|footer)_\d+col_/', $key) === 1,
    );

    self::assertSame([], $perType);
  }

}
