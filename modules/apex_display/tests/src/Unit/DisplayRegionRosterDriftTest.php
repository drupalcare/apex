<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Traits\CssVariableContractTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the region names apex_display hard-codes to the parent's roster.
 *
 * THE OWNER is `modules/apex/config/install/apex.regions.yml`, exposed through
 * `RegionsProviderInterface`. It is the first row of
 * `docs/architecture/SOURCE-OF-TRUTH.md`, whose drift guard reads: *"any module
 * that lists regions must equal RegionsProvider output."*
 *
 * THE COPIES are five string literals in
 * `RegionVisibility::getHiddenRegions()`, and they are of **two different
 * kinds** — which is the part worth reading before changing anything here:
 *
 * - `'top'`, `'bottom'`, `'footer'` are **container GROUPS**, passed to
 *   `getRegionsByGroup()`. They must exist in the roster's `group:` vocabulary.
 * - `'highlight'` and `'hero'` are **individual REGION IDS**, appended
 *   directly. They must exist as region keys.
 *
 * The hero setting was called `display__welcome_visibility` until
 * 2026-09-27, when the maintainer had it renamed so every visibility setting
 * names the region or group it hides. This pin still reads the code's
 * literals rather than deriving names from the settings keys.
 *
 * WHY IT IS NOT ALREADY COVERED: `RegionVisibilityTest` **mocks**
 * `RegionsProviderInterface` with `willReturnMap()`. That is the right way to
 * unit-test the visibility *logic*, and it is precisely why it cannot see this:
 * a mock answers whatever the test tells it to, so renaming a group or a region
 * in the real roster leaves the mock — and the test — perfectly green.
 *
 * WHAT BREAKS IF IT DRIFTS: `getRegionsByGroup('top')` on a renamed group
 * returns an empty array and the "hide top regions" setting hides nothing;
 * `$hidden[] = 'hero'` for a renamed region hides nothing. In both cases the
 * checkbox saves, the page renders, and the region stays visible — a control a
 * site builder can set and watch do nothing, which is this project's signature
 * defect.
 *
 * @see \Drupal\Tests\apex_display\Unit\Service\Display\RegionVisibilityTest
 * @see \Drupal\apex\Service\RegionsProviderInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_display')]
final class DisplayRegionRosterDriftTest extends UnitTestCase {

  // Used only for its depth-independent repositoryRoot(); a hardcoded
  // dirname() depth was wrong here on the first attempt.
  use CssVariableContractTrait;

  /**
   * The service file whose literals are being pinned.
   */
  private const SERVICE = 'src/Service/Display/RegionVisibility.php';

  /**
   * Repo-relative path to the canonical roster.
   */
  private const ROSTER = 'modules/apex/config/install/apex.regions.yml';

  /**
   * Region ids declared by the roster.
   *
   * @var list<string>
   */
  private array $regionIds;

  /**
   * Container groups declared by the roster.
   *
   * @var list<string>
   */
  private array $groups;

  /**
   * The service's source text.
   */
  private string $source;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $root = $this->repositoryRoot();
    /** @var array<string, mixed> $roster */
    $roster = Yaml::decode((string) file_get_contents($root . '/' . self::ROSTER));

    /** @var array<string, array<string, mixed>> $regions */
    $regions = $roster['regions'] ?? [];
    $this->regionIds = array_keys($regions);

    $groups = [];
    foreach ($regions as $region) {
      if (isset($region['group']) && is_string($region['group'])) {
        $groups[] = $region['group'];
      }
    }
    $this->groups = array_values(array_unique($groups));

    $this->source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/' . self::SERVICE,
    );
  }

  /**
   * The roster and the service were both actually read.
   *
   * Every assertion below is a membership check against these lists, and an
   * empty list would make some of them vacuous. CLAUDE.md rule 33 clause 3.
   */
  public function testTheRosterAndTheServiceWereRead(): void {
    self::assertGreaterThan(
      20,
      count($this->regionIds),
      'The region roster parsed to fewer ids than APEX is known to declare, '
      . 'so the membership checks below prove little.',
    );
    self::assertNotEmpty($this->groups, 'No container groups were parsed.');
    self::assertStringContainsString(
      'getRegionsByGroup',
      $this->source,
      'RegionVisibility.php was not read, or no longer calls the provider.',
    );
  }

  /**
   * Every group the service asks for exists in the roster's vocabulary.
   */
  public function testEveryGroupTheServiceAsksForExists(): void {
    preg_match_all(
      "/getRegionsByGroup\(\s*'([a-z0-9_]+)'\s*\)/",
      $this->source,
      $matches,
    );
    $asked = array_values(array_unique($matches[1]));
    sort($asked);

    self::assertNotEmpty(
      $asked,
      'No literal group argument was found. Either the calls now pass '
      . 'variables — in which case this test needs rewriting rather than '
      . 'deleting — or the pattern is wrong and its empty result means nothing.',
    );

    $missing = array_values(array_diff($asked, $this->groups));
    self::assertSame([], $missing, sprintf(
      'RegionVisibility asks for container group(s) [%s] that %s does not '
      . 'declare. getRegionsByGroup() returns an empty array for an unknown '
      . 'group, so the matching visibility setting hides nothing while still '
      . 'saving and still rendering.',
      implode(', ', $missing),
      self::ROSTER,
    ));
  }

  /**
   * Every region id the service hides directly exists in the roster.
   *
   * The two are hard-coded rather than derived because they are single regions,
   * not groups.
   */
  public function testEveryDirectlyHiddenRegionExists(): void {
    foreach (['highlight', 'hero'] as $regionId) {
      self::assertStringContainsString(
        "'" . $regionId . "'",
        $this->source,
        sprintf(
          'RegionVisibility no longer mentions %s. If the feature moved, this '
          . 'test should move with it — but a silent disappearance means the '
          . 'setting that hid it now hides nothing.',
          $regionId,
        ),
      );
      self::assertContains($regionId, $this->regionIds, sprintf(
        'RegionVisibility hides the region "%s" directly, but %s declares no '
        . 'such region. The setting will save and hide nothing.',
        $regionId,
        self::ROSTER,
      ));
    }
  }

  /**
   * The hero setting names the region it hides, and the old name is gone.
   */
  public function testTheHeroSettingNamesTheRegionItHides(): void {
    self::assertContains('hero', $this->regionIds);

    $schema = (string) file_get_contents(
      dirname(__DIR__, 3) . '/config/schema/apex_display.schema.yml',
    );
    self::assertStringContainsString('display__hero_visibility:', $schema);
    self::assertStringNotContainsString('welcome', $schema);
  }

}
