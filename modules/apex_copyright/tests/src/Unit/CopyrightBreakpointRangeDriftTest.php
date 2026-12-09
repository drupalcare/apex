<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit;

use Drupal\apex\Service\Breakpoint\SiteBreakpointServiceInterface;
use Drupal\apex_copyright\CopyrightDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the schema's Range to the constants that own the breakpoint bounds.
 *
 * WHY. Rule 29 requires four layers to agree on a dimension field: the owning
 * constants, the form's `#min`/`#max`, the render-time clamp, and the schema.
 * Three of the four agreed; the schema declared a bare `type: integer`, so a
 * value outside 320-1400 was schema-legal. Stage 1 measured the consequence
 * and fixed the SYMPTOM — the form's `#default_value` now clamps, so a stored
 * 5000 no longer makes the whole block form unsubmittable — and left the
 * declared contract wrong. This closes it.
 *
 * WHAT THIS IS AND IS NOT. Nothing in this tree is `FullyValidatable`, so
 * Drupal does not enforce the constraint on every save; per
 * `SOURCE-OF-TRUTH.md` a schema constraint here is the DECLARED contract plus
 * the import-time half, not a runtime guard. That is exactly why it needs a
 * test: an unenforced declaration is the kind of thing that drifts silently,
 * because nothing at runtime ever disagrees with it out loud.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_copyright')]
final class CopyrightBreakpointRangeDriftTest extends UnitTestCase {

  /**
   * The schema's Range is exactly the owner's MIN/MAX constants.
   */
  public function testSchemaRangeMatchesTheOwningConstants(): void {
    $file = dirname(__DIR__, 3)
      . '/config/schema/apex_copyright.schema.yml';
    $this->assertFileExists($file);

    $schema = Yaml::decode((string) file_get_contents($file));

    // These are BLOCK settings, so the top-level key is core's block-settings
    // key rather than a `*.settings` one -- and note it carries NO `:*`
    // derivative wildcard, where the sibling `apex_menu` schema does. The two
    // sister modules genuinely differ here.
    //
    // Read off disk, not assumed. Three schema keys were guessed wrong across
    // this session's two drift tests and the assertArrayHasKey/assertIsArray
    // controls caught every one; a bare comparison would have reported a
    // confident NULL-vs-int failure and sent the next reader after the wrong
    // thing.
    $key = 'block.settings.apex_copyright_block';
    $this->assertArrayHasKey(
      $key,
      $schema,
      'The block settings schema key moved. Everything below reads through it, '
      . 'so a rename here would make this test assert nothing.',
    );

    $range = $schema[$key]['mapping']['copyright__collapse_breakpoint']['constraints']['Range'] ?? NULL;

    // CONTROL. Without it, a deleted constraint yields NULL and the two
    // comparisons below would both be checking against nothing.
    $this->assertIsArray(
      $range,
      'copyright__collapse_breakpoint declares no Range constraint. That is the '
      . 'state this test was written to end: a bare `type: integer` lets 5000 '
      . 'through as schema-legal while three other layers clamp to 1400.',
    );

    $this->assertSame(
      CopyrightDefaults::MIN_BREAKPOINT,
      $range['min'] ?? NULL,
      'Schema Range min has drifted from CopyrightDefaults::MIN_BREAKPOINT.',
    );
    $this->assertSame(
      CopyrightDefaults::MAX_BREAKPOINT,
      $range['max'] ?? NULL,
      'Schema Range max has drifted from CopyrightDefaults::MAX_BREAKPOINT.',
    );

    // And the default must sit inside its own declared bounds -- a contract
    // that excludes the value the module ships is worse than no contract.
    $this->assertGreaterThanOrEqual(
      CopyrightDefaults::MIN_BREAKPOINT,
      CopyrightDefaults::DEFAULT_BREAKPOINT,
    );
    $this->assertLessThanOrEqual(
      CopyrightDefaults::MAX_BREAKPOINT,
      CopyrightDefaults::DEFAULT_BREAKPOINT,
    );
  }

  /**
   * The bounds are the parent's fact; only the default is this module's own.
   *
   * READ THIS AS INTENT, NOT ARITHMETIC. Both constants are declared as
   * `SiteBreakpointServiceInterface::MIN_BREAKPOINT`/`MAX_BREAKPOINT`, so the
   * comparison cannot fail while the derivation stands — and that is what it
   * guards: it goes red the moment someone puts a literal `320`/`1400` back,
   * which is how these two numbers came to be declared in seven places across
   * the suite before they were consolidated onto one owner.
   *
   * `DEFAULT_BREAKPOINT` stays 768 and is deliberately NOT pinned to the
   * parent: a copyright bar may legitimately collapse earlier than the main
   * layout. The BOUNDS are shared; the default inside them is not.
   */
  public function testTheBoundsDeriveFromTheParent(): void {
    $this->assertSame(
      SiteBreakpointServiceInterface::MIN_BREAKPOINT,
      CopyrightDefaults::MIN_BREAKPOINT,
      'The minimum must DERIVE from the parent, never restate it.',
    );
    $this->assertSame(
      SiteBreakpointServiceInterface::MAX_BREAKPOINT,
      CopyrightDefaults::MAX_BREAKPOINT,
      'The maximum must DERIVE from the parent, never restate it.',
    );
  }

}
