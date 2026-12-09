<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Unit\Service\Layout;

use Drupal\apex_layout\Service\Layout\LayoutOptionsProvider;
use Drupal\apex_layout\Service\Layout\LayoutOptionsProviderInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex_layout\Traits\LayoutSchemaTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the layout option lists to the config schema's allowed values.
 *
 * The schema `Choice` lists are the validation boundary: an option the form
 * offers that the schema rejects cannot be saved, and a schema choice the form
 * does not offer is unreachable. The expected keys are read from the schema,
 * never copied from the provider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LayoutOptionsProvider::class)]
#[Group('apex_layout')]
final class LayoutOptionsProviderTest extends UnitTestCase {

  use LayoutSchemaTrait;

  /**
   * Builds the provider under test with a pass-through translator.
   */
  private function provider(): LayoutOptionsProvider {
    return new LayoutOptionsProvider($this->getStringTranslationStub());
  }

  /**
   * Schema choices for a setting, without the empty "automatic" entry.
   *
   * @return list<string>
   *   The non-empty allowed values.
   */
  private function schemaChoices(string $setting): array {
    $choices = $this->layoutSchemaChoices();
    $this->assertArrayHasKey($setting, $choices, "Schema lacks {$setting}.");

    return array_values(array_filter($choices[$setting], static fn (string $c): bool => $c !== ''));
  }

  /**
   * Maps each option list to the schema setting that constrains it.
   *
   * @return array<string, array{0: string, 1: string, 2: int}>
   *   Provider method, schema setting, column count.
   */
  public static function columnListProvider(): array {
    return [
      'two columns' => ['getTwoColumnOptions', 'layout__bottom_2col', 2],
      'three columns' => ['getThreeColumnOptions', 'layout__bottom_3col', 3],
      'four columns' => ['getFourColumnOptions', 'layout__bottom_4col', 4],
    ];
  }

  /**
   * Each column list offers exactly the values the schema accepts, in order.
   */
  #[DataProvider('columnListProvider')]
  public function testColumnOptionKeysMatchSchemaChoices(string $method, string $setting, int $columns): void {
    $options = $this->provider()->$method();

    $this->assertSame($this->schemaChoices($setting), array_keys($options), "{$method} keys drifted from {$setting}.");
    $this->assertSame($options, array_filter($options, 'is_string'), "{$method} values must all be strings.");
  }

  /**
   * The main region accepts the same keys as the other regions' lists.
   */
  public function testMainRegionChoicesAreSubsetOfOfferedOptions(): void {
    $provider = $this->provider();
    $this->assertSame(array_keys($provider->getTwoColumnOptions()), $this->schemaChoices('layout__main_2col'));
    $this->assertSame(array_keys($provider->getThreeColumnOptions()), $this->schemaChoices('layout__main_3col'));
  }

  /**
   * A label states the percentages its class name encodes.
   *
   * 'apex-grid-1-2-1' is 25/50/25: the label must list that many numbers and
   * each must be within a rounding step (0.5) of the ratio.
   */
  #[DataProvider('columnListProvider')]
  public function testLabelPercentagesMatchRatioInKey(string $method, string $setting, int $columns): void {
    foreach ($this->provider()->$method() as $class => $label) {
      $ratio = array_map('intval', explode('-', substr($class, strlen('apex-grid-'))));
      $this->assertCount($columns, $ratio, "{$class} column count.");
      preg_match_all('/\d+(?:\.\d+)?(?=%)/', $label, $found);
      $this->assertCount($columns, $found[0], "Label '{$label}' for {$class}.");
      foreach ($ratio as $i => $part) {
        $expected = 100 * $part / array_sum($ratio);
        $this->assertEqualsWithDelta($expected, (float) $found[0][$i], 0.5, "Label '{$label}' disagrees with {$class} at column {$i}.");
      }
    }
  }

  /**
   * Every schema default for a column list is an option the form offers.
   */
  public function testSchemaDefaultsAreOffered(): void {
    $provider = $this->provider();
    $defaults = $this->layoutSchemaDefaults();
    $lists = [
      'layout__bottom_2col' => $provider->getTwoColumnOptions(),
      'layout__main_3col' => $provider->getThreeColumnOptions(),
      'layout__bottom_4col' => $provider->getFourColumnOptions(),
    ];
    foreach ($lists as $setting => $options) {
      $this->assertArrayHasKey($defaults[$setting], $options, "Default of {$setting} is not offered.");
    }
  }

  /**
   * The mobile order options are the schema's choices, and include the default.
   */
  public function testMobileLayoutOptionsMatchSchema(): void {
    $options = $this->provider()->getMobileLayoutOptions();
    $choices = $this->layoutSchemaChoices()['layout__mobile_order'];

    $this->assertSame($choices, array_keys($options));
    $this->assertSame(
      $this->layoutSchemaDefaults()['layout__mobile_order'],
      LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER,
    );
    $this->assertArrayHasKey(LayoutOptionsProviderInterface::DEFAULT_MOBILE_ORDER, $options);
    foreach ($options as $key => $label) {
      $this->assertNotSame('', trim($label), "Mobile option {$key} has an empty label.");
    }
    $this->assertCount(count($options), array_unique($options), 'Mobile labels must be distinct.');
  }

  /**
   * Automatic main layout: a lone sidebar gets the narrower column.
   *
   * Contract: LayoutOptionsProviderInterface::MAIN_TWO_COLUMNS_AUTO. Column
   * order is [first sidebar, main] for a left-only page and [main, second
   * sidebar] for a right-only page.
   */
  public function testSmartMainDefaultGivesLoneSidebarNarrowerColumn(): void {
    $provider = $this->provider();
    $allowed = $this->schemaChoices('layout__main_2col');

    $leftOnly = $provider->getSmartMainDefault(TRUE, FALSE);
    $rightOnly = $provider->getSmartMainDefault(FALSE, TRUE);
    foreach ([$leftOnly, $rightOnly] as $class) {
      $this->assertContains($class, $allowed, "{$class} is not a valid main layout.");
    }
    [$l1, $l2] = array_map('intval', explode('-', substr($leftOnly, strlen('apex-grid-'))));
    [$r1, $r2] = array_map('intval', explode('-', substr($rightOnly, strlen('apex-grid-'))));
    $this->assertLessThan($l2, $l1, 'Left-only: the first (sidebar) column must be narrower.');
    $this->assertGreaterThan($r2, $r1, 'Right-only: the second (sidebar) column must be narrower.');
  }

  /**
   * With both sidebars or none, the equal default applies.
   */
  public function testSmartMainDefaultFallsBackToTwoColumnDefault(): void {
    $provider = $this->provider();

    $this->assertSame(LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS, $provider->getSmartMainDefault(TRUE, TRUE));
    $this->assertSame(LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS, $provider->getSmartMainDefault(FALSE, FALSE));
    $this->assertSame(
      $this->layoutSchemaDefaults()['layout__bottom_2col'],
      LayoutOptionsProviderInterface::DEFAULT_TWO_COLUMNS,
    );
  }

}
