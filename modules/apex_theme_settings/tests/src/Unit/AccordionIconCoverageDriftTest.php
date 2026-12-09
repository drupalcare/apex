<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit;

use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Every region with its own accordion carries an icon.
 *
 * THE DEFECT THIS PINS, reported by the maintainer 2026-09-16. The Hero
 * accordion rendered with no icon while every other region had one:
 *
 * @code
 *   <summary …><span class="apex-admin-accordion__left">…Hero…</span>
 *     <span class="claro-details__summary-summary"></span></summary>
 *
 *   <summary …><span class="apex-admin-accordion__left">…Off-Canvas…</span>
 *     <span class="apex-admin-accordion__icon info">…svg…</span>
 *     <span class="claro-details__summary-summary"></span></summary>
 * @endcode
 *
 * The cause was a single missing entry in AccordionIconRegistry::ICONS.
 *
 * WHY IT NEEDED A TEST RATHER THAN A FIX. ::getIcon() returns an EMPTY
 * STRING for an id it does not know, so an unmapped section produces
 * perfectly valid markup that is simply missing one span. Nothing throws,
 * nothing logs, no gate notices, and the page looks almost right — the
 * failure is visible only to someone comparing two accordions side by side.
 * That is the same silent shape as a CSS selector matching nothing, and it
 * is the shape a drift test exists for.
 *
 * ONLY STANDALONE REGIONS ARE GRADED, and the distinction is real rather
 * than a convenience. A region whose `group` is set — the thirteen grid
 * slots — is rendered by RegionFormStructureBuilder::buildContainerSection()
 * as a vertical TAB inside its parent container's accordion, so it has no
 * summary of its own and needs no icon. Only the nineteen regions with no
 * group reach ::buildSingleRegion(), which builds a top-level accordion.
 * Grading all thirty-two would demand thirteen icons nothing can display.
 *
 * @group apex_theme_settings
 */
#[CoversClass(AccordionIconRegistry::class)]
#[Group('apex_theme_settings')]
final class AccordionIconCoverageDriftTest extends UnitTestCase {

  /**
   * Regions that get their own top-level accordion.
   *
   * @return array<int, string>
   *   Region ids with no `group`, read from the file that owns them.
   */
  private function standaloneRegions(): array {
    $file = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    self::assertFileExists($file, 'The canonical region file must exist.');

    $parsed = Yaml::parseFile($file);
    $regions = is_array($parsed['regions'] ?? NULL)
      ? $parsed['regions']
      : $parsed;
    self::assertIsArray($regions);

    $standalone = [];
    foreach ($regions as $id => $config) {
      if (!is_string($id) || !is_array($config)) {
        continue;
      }
      // A wrapper is a container and gets its own accordion; an individual
      // region gets one only when it is not inside a group.
      $group = $config['group'] ?? NULL;
      if (is_string($group) && $group !== '' && $group !== 'null') {
        continue;
      }
      $standalone[] = $id;
    }

    return $standalone;
  }

  /**
   * No region renders an accordion without an icon.
   */
  public function testEveryStandaloneRegionHasAnIcon(): void {
    $missing = [];
    foreach ($this->standaloneRegions() as $region) {
      if (AccordionIconRegistry::getIcon($region, 'info') === '') {
        $missing[] = $region;
      }
    }

    self::assertSame(
      [],
      $missing,
      'These regions render a top-level accordion with no icon, because '
      . 'AccordionIconRegistry::ICONS has no entry for them. ::getIcon() '
      . "returns '' for an unmapped id, so the summary renders without its "
      . "icon span and nothing else reports it: "
      . implode(', ', $missing),
    );
  }

  /**
   * The roster is real, so an empty scan cannot pass by accident.
   *
   * The control. A bug that made standaloneRegions() return nothing would
   * make the assertion above unfalsifiable — no regions, therefore none
   * missing, therefore green for ever.
   */
  public function testTheStandaloneRosterIsPopulated(): void {
    $standalone = $this->standaloneRegions();

    self::assertGreaterThanOrEqual(15, count($standalone));
    self::assertContains('hero', $standalone);
    self::assertContains('header', $standalone);
    self::assertContains('nav_offcanvas', $standalone);

    // And a grouped region is NOT graded: it is a tab inside its parent,
    // with no summary of its own to carry an icon.
    self::assertNotContains('sidebar_first', $standalone);
    self::assertNotContains('top_first', $standalone);
  }

  /**
   * An unknown id still yields nothing, which is what made this invisible.
   *
   * Pins the behavior the test above exists to compensate for, so nobody
   * later "fixes" ::getIcon() to throw and breaks every caller that asks
   * about a section with no icon by design.
   */
  public function testAnUnmappedIdYieldsAnEmptyString(): void {
    self::assertSame('', AccordionIconRegistry::getIcon('not_a_section', 'info'));
  }

}
