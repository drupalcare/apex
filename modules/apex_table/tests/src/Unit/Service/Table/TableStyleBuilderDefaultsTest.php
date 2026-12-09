<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit\Service\Table;

use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_table\ApexTableDefaults;
use Drupal\apex_table\Service\Table\TableStyleBuilder;
use Drupal\apex_table\Service\Table\TableStyleBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the READ path: an unstored key resolves to its owner constant.
 *
 * ApexTableDefaultsDriftTest proves the schema literal and the constant
 * agree, but not that the code reading them uses either. Every case here
 * reads with nothing stored, because core never applies a schema
 * default_value: ThemeSettingsProvider::getSetting() returns only what the
 * theme seeded, and apex_theme's install preset seeds neither responsive key.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TableStyleBuilder::class)]
#[Group('apex_table')]
final class TableStyleBuilderDefaultsTest extends UnitTestCase {

  /**
   * The theme name every case reads against.
   */
  private const THEME = 'apex_theme';

  /**
   * Responsive is TRUE with nothing stored, for every context.
   */
  public function testResponsiveDefaultsToItsConstantWhenUnstored(): void {
    $builder = $this->builder([]);

    self::assertTrue(
      $builder->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_VIEWS),
    );
    self::assertTrue(
      $builder->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_SYSTEM),
    );
  }

  /**
   * The premise: RESPONSIVE is TRUE, so a raw read would differ.
   *
   * A fallback test is meaningful only while the fallback differs from an
   * unguarded read (FALSE), so the premise is asserted.
   */
  public function testThePremiseHolds(): void {
    self::assertTrue(ApexTableDefaults::RESPONSIVE);
    self::assertFalse(ApexTableDefaults::OVERRIDE);
  }

  /**
   * With the override on and no system key, GLOBAL reaches the system context.
   *
   * `isResponsive()` falls through to the global key like every other
   * override field (`resolveSetting()`, via CONTEXT_INHERIT). The
   * global-FALSE fixture is the discriminator: with global TRUE, reading the
   * constant would agree.
   */
  public function testTheSystemContextInheritsGlobalWhenItHasNoKeyOfItsOwn(): void {
    $builder = $this->builder([
      'table__system_override_on' => TRUE,
      'table__responsive_on' => FALSE,
    ]);

    self::assertFalse(
      $builder->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_SYSTEM),
    );

    // Control: the constant is TRUE, so reading it would answer the other way.
    self::assertTrue(ApexTableDefaults::RESPONSIVE);
  }

  /**
   * A stored FALSE outranks the TRUE constant.
   */
  public function testStoredFalseBeatsTheConstant(): void {
    $builder = $this->builder(['table__responsive_on' => FALSE]);

    self::assertFalse(
      $builder->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_VIEWS),
    );
  }

  /**
   * The system context reads its own key only when its override is on.
   *
   * With the override off, a stored system value that differs from global
   * must be ignored; equal values would pass whichever key was read.
   */
  public function testSystemContextIgnoresItsOwnKeyUntilOverrideIsOn(): void {
    $stored = [
      'table__responsive_on' => TRUE,
      'table__system_responsive_on' => FALSE,
    ];

    $off = $this->builder($stored);
    self::assertTrue(
      $off->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_SYSTEM),
      'With the override off the system context must follow the global key.',
    );

    $on = $this->builder($stored + ['table__system_override_on' => TRUE]);
    self::assertFalse(
      $on->isResponsive(self::THEME, TableStyleBuilderInterface::CONTEXT_SYSTEM),
      'With the override on the system context must follow its own key.',
    );
  }

  /**
   * Nothing stored adds no style or padding MODIFIER to the base classes.
   *
   * A modifier is appended only for a preset differing from STYLE/PADDING; an
   * unstored read that failed to resolve would emit `apex-table--` with an
   * empty suffix. The base classes are asserted exactly, since a substring
   * check would also pass if buildClasses() returned early.
   */
  public function testUnstoredStyleAndPaddingAddNoModifier(): void {
    $classes = $this->builder([])->buildClasses(
      self::THEME, TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    self::assertSame(['apex-table', 'apex-table-views'], $classes);

    // Control: a stored non-default preset does add its modifier.
    $compact = $this->builder(['table__style_value' => 'compact'])->buildClasses(
      self::THEME, TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    self::assertSame(
      ['apex-table', 'apex-table-views', 'apex-table--compact'],
      $compact,
    );
  }

  /**
   * Builds the service with a stubbed settings provider.
   *
   * @param array<string, mixed> $stored
   *   Stored theme settings; anything absent resolves to NULL, which is what
   *   an unseeded key returns.
   *
   * @return \Drupal\apex_table\Service\Table\TableStyleBuilder
   *   The service under test.
   */
  private function builder(array $stored): TableStyleBuilder {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(static fn (string $key): mixed => $stored[$key] ?? NULL);

    $sanitizer = $this->createMock(CssColorSanitizerInterface::class);
    $sanitizer->method('sanitize')->willReturnArgument(0);

    return new TableStyleBuilder($provider, $sanitizer);
  }

}
