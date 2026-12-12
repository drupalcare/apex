<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the `--apex-animation-*` property-name contract, in both directions.
 *
 * THE FACT AND ITS OWNER are recorded in `docs/architecture/SOURCE-OF-TRUTH.md`
 * under *"The NAME of a custom property a module emits"*. That row names
 * `apex_animation` among the fourteen emitting modules and prescribes a
 * `<Module>CssVariableContractDriftTest` per module; measured 2026-08-21, only
 * `apex_table` and `apex_font` had one, so this closes `apex_animation`'s half
 * during its Stage 2 walk.
 *
 * WHAT WAS ALREADY COVERED, AND WHAT WAS NOT. The sibling
 * {@see
 * \Drupal\Tests\apex_animation\Unit\AnimatedBorderVariableConsumptionTest}
 * guards the `--apex-animated-border*` family — a different prefix, one
 * direction (emitted to read), one stylesheet, and its own
 * `UNREAD_PENDING_DECISION` exemption for the composite shorthand. The four
 * `--apex-animation-*` properties the speed block emits had **no pin at all**,
 * and neither did the reverse direction.
 *
 * WHY IT MATTERS HERE SPECIFICALLY, measured rather than argued. This exact
 * contract has already failed in this module: on 2026-08-13 both `border`
 * shorthands in `region-border.css` hardcoded `solid` while the hook emitted
 * `--apex-animated-border-style:dashed`, so the four-option select stored,
 * saved and appeared in the page source while the border painted solid. Every
 * gate was green, because every gate measured the emission.
 *
 * WHY THE OWNER IS THE HOOK'S SOURCE RATHER THAN A CONSTANT. `apex_table`
 * reads its names from `TableStyleBuilder::COLOR_VARIABLE_MAP` by reflection,
 * which is the shape the registry row describes. `apex_animation` has **no
 * such constant**: `ApexAnimationHooks::pageAttachments()` concatenates the
 * four names as string literals. Introducing a constant and rewiring the hook
 * to build its CSS from it would be a runtime change, which in Stage 2 makes
 * the module's live proof stale — so this test derives the set from the
 * declaration literals instead, exactly as the border sibling already does,
 * and the missing constant is filed in `stage2/apex_animation.md` rather than
 * quietly added here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_animation')]
final class AnimationCssVariableContractDriftTest extends UnitTestCase {

  use CssVariableContractTrait;

  /**
   * Stylesheet trees that consume this module's custom properties.
   *
   * The theme is included deliberately: it is the second party to this
   * contract, and a rename here would break it there. It reads none of these
   * four today, which is a fact worth having a test notice if it changes.
   *
   * @var list<string>
   */
  private const CSS_ROOTS = [
    'modules/apex/modules/apex_animation/assets/css',
    'themes/apex_theme/css',
  ];

  /**
   * The property prefix this test covers.
   */
  private const PREFIX = '--apex-animation-';

  /**
   * A property known to be both emitted and read — the scanner's control.
   */
  private const KNOWN_CONSUMED = '--apex-animation-site-name-speed';

  /**
   * The hook file that emits the properties.
   */
  private const HOOK = __DIR__ . '/../../../src/Hook/ApexAnimationHooks.php';

  /**
   * A documented extension point that is read but deliberately never emitted.
   *
   * `text-animation-base.css:43-48` styles `[class*="animate-apex-"]`, the
   * third member of the gradient family: every one of the 24 gradient files
   * declares `.animate-apex-<slug>` beside its `.animate-site-` and
   * `.animate-title-` siblings, and the file's own comment says the family is
   * "for custom usage". Nothing in APEX writes an `animate-apex-` class — a
   * site builder does, on their own markup — so no PHP path emits
   * `--apex-animation-speed` and none should.
   *
   * That makes its `var()` fallback **load-bearing**, which is the one case
   * CLAUDE.md rule 34 clause 3 does not cover: the fallback is the only
   * statement of the value, not a second copy of one. The exemption is
   * therefore about a name with no writer, not about a name with two.
   *
   * `testTheExemptedPropertyIsNeverReadBare()` keeps the exemption honest:
   * the moment it is read without a fallback, an unset property makes the
   * whole declaration invalid at computed-value time and the exemption stops
   * being safe.
   */
  private const READ_WITHOUT_EMITTER = '--apex-animation-speed';

  /**
   * The contract holds in both directions, and the scan can prove itself.
   */
  public function testThePropertyNameContractHolds(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    $consumed = array_values(array_filter(
      $this->consumedProperties($css, self::PREFIX),
      static fn (string $name): bool => $name !== self::READ_WITHOUT_EMITTER,
    ));

    $this->assertPropertyContract(
      $this->emittedProperties(),
      $consumed,
      $this->declaredProperties($css, self::PREFIX),
      self::KNOWN_CONSUMED,
    );
  }

  /**
   * The exempted property is only ever read WITH a fallback.
   *
   * A bare `var(--apex-animation-speed)` would resolve to the guaranteed
   * invalid value and take the whole `animation` shorthand with it, so the
   * exemption above is only safe while a fallback is present. Written as its
   * own assertion because the exemption is the part of a contract test that
   * silently grows: a name on an exemption list stops being measured.
   */
  public function testTheExemptedPropertyIsNeverReadBare(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    // The control: prove the search finds the read it is reasoning about
    // before trusting it to find no bare one.
    self::assertStringContainsString(
      'var(' . self::READ_WITHOUT_EMITTER . ',',
      $css,
      'The exempted property is no longer read with a fallback anywhere. '
      . 'Either it was removed — in which case delete the exemption — or the '
      . 'scan is broken and the assertion below proves nothing.',
    );

    self::assertDoesNotMatchRegularExpression(
      '/var\(\s*' . preg_quote(self::READ_WITHOUT_EMITTER, '/') . '\s*\)/',
      $css,
      sprintf(
        '%s is read without a fallback. Nothing emits it, so that read is '
        . 'invalid at computed-value time and takes its whole declaration '
        . 'with it.',
        self::READ_WITHOUT_EMITTER,
      ),
    );
  }

  /**
   * The emitted and read sets differ, so the contract is not a tautology.
   *
   * Four properties are emitted and five are read — the fifth being the
   * exempted extension point. A change that collapsed the two sets into one
   * would make the first test compare a set with itself and pass forever.
   */
  public function testTheEmittedAndReadSetsAreDeliberatelyDifferentSizes(): void {
    $css = $this->readStylesheets(self::CSS_ROOTS);

    self::assertNotSame(
      count($this->emittedProperties()),
      count($this->consumedProperties($css, self::PREFIX)),
      'The emitted and read sets are the same size, so the contract test may '
      . 'have degenerated into comparing a set with itself.',
    );
  }

  /**
   * Returns the property names the hook emits, read from its declarations.
   *
   * Only the left-hand side of a declaration counts: the file's docblocks
   * mention three of these names in prose, and counting those would make a
   * comment look like an emission. Anchoring on the closing quote of the PHP
   * string literal — `'--apex-animation-x:'` — matches a declaration and
   * nothing else.
   *
   * @return list<string>
   *   Sorted unique property names.
   */
  private function emittedProperties(): array {
    self::assertFileExists(
      self::HOOK,
      'The emitting hook moved. Every assertion here would otherwise pass by '
      . 'scanning nothing.',
    );
    $php = (string) file_get_contents(self::HOOK);

    preg_match_all(
      '/(' . preg_quote(self::PREFIX, '/') . '[a-z0-9-]+)\s*:\s*\'/',
      $php,
      $matches,
    );
    $produced = array_values(array_unique($matches[1]));
    sort($produced);

    // The control for the producer side, mirroring the trait's control for
    // the consumer side: a regex that matched nothing would otherwise leave
    // the contract assertion comparing an empty list against everything.
    self::assertContains(
      self::KNOWN_CONSUMED,
      $produced,
      'The emission scan did not find a property known to be emitted, so the '
      . 'producer side of the contract is being read wrong.',
    );

    return $produced;
  }

}
