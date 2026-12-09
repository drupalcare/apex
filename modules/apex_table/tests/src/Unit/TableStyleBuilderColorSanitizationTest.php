<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_table\Unit;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex_table\Service\Table\TableStyleBuilder;
use Drupal\apex_table\Service\Table\TableStyleBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that TableStyleBuilder sanitizes color values before emitting CSS.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(TableStyleBuilder::class)]
#[Group('apex_table')]
final class TableStyleBuilderColorSanitizationTest extends UnitTestCase {

  /**
   * Builds a TableStyleBuilder whose settings return the given color map.
   *
   * @param array<string, string> $settings
   *   Map of theme-setting key to stored value.
   *
   * @return \Drupal\apex_table\Service\Table\TableStyleBuilder
   *   The builder under test, wired to the real color sanitizer.
   */
  private function builderReturning(array $settings): TableStyleBuilder {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $settings[$key] ?? NULL,
      );

    return new TableStyleBuilder($provider, new CssColorSanitizer());
  }

  /**
   * A hostile, semicolon-bearing value is dropped from the CSS rule.
   */
  public function testHostileColorIsDropped(): void {
    $builder = $this->builderReturning([
      'table__bg_odd' => '#fff;} body{display:none}',
    ]);

    $css = $builder->buildCssVariables(
      'apex_theme',
      TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    // The malicious declaration produced no valid variable, so the rule is
    // empty and nothing is emitted.
    $this->assertSame('', $css);
    $this->assertStringNotContainsString('display:none', $css);
  }

  /**
   * A valid hex color passes through into the CSS rule.
   */
  public function testValidHexColorPasses(): void {
    $builder = $this->builderReturning([
      'table__bg_odd' => '#ff0000',
    ]);

    $css = $builder->buildCssVariables(
      'apex_theme',
      TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    $this->assertStringContainsString('--apex-table-bg-odd: #ff0000', $css);
  }

  /**
   * A hostile value is dropped while a sibling valid value survives.
   */
  public function testMixedValuesDropOnlyTheHostileOne(): void {
    $builder = $this->builderReturning([
      'table__bg_odd' => 'url(javascript:alert(1))',
      'table__bg_even' => '#00ff00',
    ]);

    $css = $builder->buildCssVariables(
      'apex_theme',
      TableStyleBuilderInterface::CONTEXT_VIEWS,
    );

    $this->assertStringNotContainsString('javascript', $css);
    $this->assertStringNotContainsString('--apex-table-bg-odd', $css);
    $this->assertStringContainsString('--apex-table-bg-even: #00ff00', $css);
  }

}
