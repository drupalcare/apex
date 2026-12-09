<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\apex_blueprint\Service\Blueprint\BlueprintModel;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins BlueprintModel::PAGE_ORDER to the order `page.html.twig` renders.
 *
 * The template owns the order; the model's list is a derived copy, so this
 * test is what keeps it honest. It reads the `slot_*` blocks in source order
 * and expands each paired slot (`slot_header_nav`, `slot_title_breadcrumb`)
 * to the includes of its default (not swapped) branch.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BlueprintModel::class)]
#[Group('apex_blueprint')]
final class BlueprintPageOrderDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * The slots that hold two regions, in an order a setting can swap.
   */
  private const PAIRED_SLOTS = ['header_nav', 'title_breadcrumb'];

  /**
   * The template's top-level region order.
   *
   * @return list<string>
   *   Region machine names, in rendered order.
   */
  private function templateOrder(): array {
    $path = self::requireMonorepoRoot() . '/themes/apex_theme/templates/layout/page.html.twig';
    $this->assertFileExists($path);
    $twig = (string) file_get_contents($path);

    preg_match_all('/\{%\s*block slot_([a-z_]+)\s*%\}/', $twig, $matches);
    $this->assertGreaterThan(10, count($matches[1]), 'The slot pattern found the slots.');

    $order = [];
    foreach ($matches[1] as $slot) {
      if (!in_array($slot, self::PAIRED_SLOTS, TRUE)) {
        $order[] = $slot;
        continue;
      }
      $order = [...$order, ...$this->pairedSlotDefaultOrder($twig, $slot)];
    }

    return $order;
  }

  /**
   * The regions of the paired slot, in its default branch order.
   *
   * @param string $twig
   *   The page template source.
   * @param string $slot
   *   The paired slot name, without the `slot_` prefix.
   *
   * @return list<string>
   *   Region machine names, from the partial file names.
   */
  private function pairedSlotDefaultOrder(string $twig, string $slot): array {
    $found = preg_match(
      '/\{%\s*block slot_' . $slot . '\s*%\}(.*?)\{%\s*endblock\s*%\}/s',
      $twig,
      $block,
    );
    $this->assertSame(1, $found, "The paired slot {$slot} was found.");

    $default = explode('{% else %}', $block[1])[1] ?? '';
    preg_match_all('/partials\/_([a-z-]+)\.html\.twig/', $default, $partials);
    $this->assertCount(2, $partials[1], 'The default branch includes two regions.');

    return array_map(
      static fn(string $name): string => str_replace('-', '_', $name),
      $partials[1],
    );
  }

  /**
   * The model's order is the template's order.
   */
  public function testPageOrderMatchesTheTemplate(): void {
    $this->assertSame(
      $this->templateOrder(),
      BlueprintModel::PAGE_ORDER,
      'page.html.twig and BlueprintModel::PAGE_ORDER disagree; the template '
      . 'is the owner, update the model.',
    );
  }

}
