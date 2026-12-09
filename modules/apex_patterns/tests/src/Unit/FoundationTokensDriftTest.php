<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_patterns\Service\Library\FoundationSampleBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Foundations list and the theme's CSS name the same design tokens.
 *
 * ONE SOURCE. The registry lists the CSS-only families once; the scale
 * families derive their names from the fluid scale constants. This test reads
 * the base theme's CSS (comments stripped, so a commented-out name does not
 * count) and checks BOTH ways: every listed name is declared, and every
 * declared name under a family's prefixes is listed or deliberately ignored.
 * Adding or removing a token in the CSS without the registry goes red here.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FoundationSampleBuilder::class)]
#[Group('apex_patterns')]
final class FoundationTokensDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The monorepo root, where the theme CSS lives; skips outside it.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * The shipped registry's foundations.
   *
   * @return list<array<string, mixed>>
   *   The foundations.
   */
  private function foundations(): array {
    $registry = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/patterns.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    return $registry['foundations'];
  }

  /**
   * Every custom property the base theme's CSS declares.
   *
   * @return list<string>
   *   Names such as `--apex-radius-md`, once each.
   */
  private function declared(): array {
    $dir = $this->root() . '/themes/apex_theme/css';
    self::assertDirectoryExists($dir, 'The base theme CSS must be found, or this test proves nothing.');
    $names = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if ($file->getExtension() !== 'css') {
        continue;
      }
      $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file->getPathname()));
      preg_match_all('/(?<![\w-])(--[a-z0-9-]+)\s*:/', $css, $matches);
      foreach ($matches[1] as $name) {
        $names[$name] = $name;
      }
    }
    return array_values($names);
  }

  /**
   * The builder, over a regions provider that is not needed for these names.
   */
  private function builder(): FoundationSampleBuilder {
    $regions = $this->createStub(RegionsProviderInterface::class);
    $regions->method('getColorAttributes')->willReturn([]);
    return new FoundationSampleBuilder($regions);
  }

  /**
   * What differs between the registry's lists and the declared names.
   *
   * @param list<array<string, mixed>> $foundations
   *   The foundations.
   * @param list<string> $declared
   *   The declared custom property names.
   *
   * @return list<string>
   *   One line per difference; empty when they agree.
   */
  private function problems(array $foundations, array $declared): array {
    $problems = [];
    foreach ($foundations as $foundation) {
      if (empty($foundation['prefixes'])) {
        continue;
      }
      $listed = $this->builder()->tokenNames($foundation);
      foreach ($listed as $name) {
        if (!in_array($name, $declared, TRUE)) {
          $problems[] = $foundation['id'] . ' lists ' . $name . ', which the theme CSS does not declare.';
        }
      }
      foreach ($declared as $name) {
        if (!$this->belongs($foundation, $name) || in_array($name, $listed, TRUE)) {
          continue;
        }
        $problems[] = $foundation['id'] . ' misses ' . $name . ', which the theme CSS declares.';
      }
    }
    return $problems;
  }

  /**
   * Whether a declared name falls under a foundation's prefixes and not its ignore list.
   *
   * @param array<string, mixed> $foundation
   *   A foundation.
   * @param string $name
   *   A declared custom property name.
   */
  private function belongs(array $foundation, string $name): bool {
    $under = FALSE;
    foreach ($foundation['prefixes'] as $prefix) {
      $under = $under || str_starts_with($name, $prefix);
    }
    foreach ($foundation['ignore'] ?? [] as $pattern) {
      if (preg_match('/' . $pattern . '/', $name) === 1) {
        return FALSE;
      }
    }
    return $under;
  }

  /**
   * The registry and the theme CSS agree, both ways.
   */
  public function testTheListsAndTheCssAgree(): void {
    $foundations = $this->foundations();
    $declared = $this->declared();
    // Floors: a scan that read nothing must not pass as agreement.
    self::assertCount(14, $foundations);
    self::assertGreaterThan(100, count($declared));
    self::assertSame([], $this->problems($foundations, $declared));
  }

  /**
   * Control: a name removed from a list, and one added to the CSS, go red.
   */
  public function testDriftInEitherDirectionIsCaught(): void {
    $foundations = $this->foundations();
    $declared = $this->declared();
    self::assertSame([], $this->problems($foundations, $declared), 'The control must start clean.');

    // A token dropped from the registry copy (radius).
    $short = $foundations;
    foreach ($short as $key => $foundation) {
      if ($foundation['id'] === 'pbp.foundation.radius') {
        array_pop($short[$key]['tokens']);
      }
    }
    self::assertNotSame([], $this->problems($short, $declared), 'A token missing from the list was not caught.');

    // A token the CSS declares that no list has (a new z-index layer).
    self::assertNotSame([], $this->problems($foundations, [...$declared, '--apex-z-new-layer']), 'A new declared token was not caught.');

    // A listed token the CSS no longer declares.
    $gone = array_values(array_diff($declared, ['--apex-radius-md']));
    self::assertNotSame([], $this->problems($foundations, $gone), 'A token removed from the CSS was not caught.');

    // A scale family (type): a step dropped from the CSS side is caught too.
    $noStep = array_values(array_diff($declared, ['--apex-text-3xl']));
    self::assertNotSame([], $this->problems($foundations, $noStep), 'A derived family dropping a declared step was not caught.');
  }

  /**
   * Every token name is a valid custom property before it reaches markup.
   */
  public function testEveryNameIsValid(): void {
    foreach ($this->foundations() as $foundation) {
      foreach ($this->builder()->tokenNames($foundation) as $name) {
        self::assertMatchesRegularExpression(FoundationSampleBuilder::NAME_PATTERN, $name);
      }
    }
  }

}
