<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Pins the region roster against the theme's own `.info.yml` declaration.
 *
 * `apex.regions.yml` owns region metadata, and Drupal requires regions to be
 * declared in `apex_theme.info.yml` before a block can be placed in them. The
 * other roster pins (`BlueprintRosterDriftTest`,
 * `BlueprintRegionRosterTest`) never read the theme's file.
 *
 * A `type: individual` region missing from the theme is not placeable though
 * it is listed, drawn and colored; a wrapper leaking into the theme offers a
 * builder a region that is only a layout div.
 *
 * The exception list is derived from the canonical `type` field, which splits
 * exactly: 27 `individual` regions all in `apex_theme.info.yml`, 5 `wrapper`
 * entries none. Core's conventional `hidden` region is tolerated, since it is
 * not APEX's fact to own.
 *
 * @group apex_blueprint
 */
#[Group('apex_blueprint')]
final class RegionRosterThemeContractDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Drupal core's conventional region for blocks that should not render.
   */
  private const CORE_HIDDEN_REGION = 'hidden';

  /**
   * Every placeable region is declared in the theme, so a block can reach it.
   */
  public function testEveryPlaceableRegionIsDeclaredInTheTheme(): void {
    $placeable = $this->canonicalByType('individual');
    $theme = $this->themeRegions();

    $this->assertNotEmpty(
      $placeable,
      'The canonical file declares at least one placeable region. An empty '
      . 'set would make every assertion below pass by asserting nothing.',
    );

    foreach ($placeable as $id) {
      $this->assertContains(
        $id,
        $theme,
        "'" . $id . "' is a type:individual region in apex.regions.yml but is "
        . 'not declared in apex_theme.info.yml. Drupal requires a region to be '
        . 'declared there before a block can be placed in it, so this region '
        . 'is documented, drawn and colored — and unreachable.',
      );
    }
  }

  /**
   * No wrapper is offered to a site builder as a placeable region.
   *
   * A `type: wrapper` entry is a layout container; leaking one into the
   * theme's `.info.yml` would put it in the block-layout UI.
   */
  public function testNoWrapperIsDeclaredAsAThemeRegion(): void {
    $wrappers = $this->canonicalByType('wrapper');
    $theme = $this->themeRegions();

    $this->assertNotEmpty($wrappers, 'The canonical file declares wrappers.');

    foreach ($wrappers as $id) {
      $this->assertNotContains(
        $id,
        $theme,
        "'" . $id . "' is a type:wrapper in apex.regions.yml but is declared "
        . 'as a region in apex_theme.info.yml. A wrapper is a layout div; '
        . 'offering it in block layout invites a builder to place a block '
        . 'somewhere the templates never render one.',
      );
    }
  }

  /**
   * The theme declares nothing the canonical file has never heard of.
   *
   * Core's `hidden` is the single named exception.
   */
  public function testTheThemeDeclaresNoRegionTheCanonicalFileDoesNotKnow(): void {
    $canonical = array_keys($this->canonical());

    foreach ($this->themeRegions() as $id) {
      if ($id === self::CORE_HIDDEN_REGION) {
        continue;
      }
      $this->assertContains(
        $id,
        $canonical,
        "apex_theme.info.yml declares '" . $id . "', which apex.regions.yml "
        . 'does not own. Region metadata has one canonical source; a region '
        . 'declared only in the theme has no CSS selector, no group and no '
        . 'color variables.',
      );
    }
  }

  /**
   * Every canonical entry carries a type the contract above understands.
   *
   * Otherwise the two directional tests could pass by classifying a new entry
   * as neither.
   */
  public function testEveryCanonicalEntryIsClassified(): void {
    foreach ($this->canonical() as $id => $definition) {
      $this->assertContains(
        $definition['type'] ?? NULL,
        ['individual', 'wrapper'],
        "'" . $id . "' has a type this contract does not understand. Add it "
        . 'to the vocabulary here and decide which side of the theme '
        . 'boundary it belongs on.',
      );
    }
  }

  /**
   * Returns the canonical region definitions.
   *
   * @return array<string, array<string, mixed>>
   *   Region id => definition.
   */
  private function canonical(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    $this->assertFileExists($path, 'The parent module ships apex.regions.yml.');

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertIsArray($decoded['regions'] ?? NULL, 'It declares regions.');
    $this->assertNotEmpty($decoded['regions'], 'The roster is not empty.');

    return $decoded['regions'];
  }

  /**
   * Returns the canonical region ids of one type.
   *
   * @param string $type
   *   The `type` value to filter on.
   *
   * @return list<string>
   *   Matching region ids.
   */
  private function canonicalByType(string $type): array {
    $ids = [];
    foreach ($this->canonical() as $id => $definition) {
      if (($definition['type'] ?? NULL) === $type) {
        $ids[] = (string) $id;
      }
    }
    return $ids;
  }

  /**
   * Returns the regions the theme declares to Drupal.
   *
   * Read from the theme's tree; the pin lives here because the fact is the
   * module's.
   *
   * @return list<string>
   *   Region ids declared in apex_theme.info.yml.
   */
  private function themeRegions(): array {
    $path = self::requireMonorepoRoot() . '/themes/apex_theme/apex_theme.info.yml';
    $this->assertFileExists(
      $path,
      'apex_theme ships an .info.yml. If this path is wrong the whole '
      . 'contract silently passes, which is the failure mode this message '
      . 'exists to prevent.',
    );

    $decoded = Yaml::parseFile($path);
    $this->assertIsArray($decoded);
    $this->assertIsArray($decoded['regions'] ?? NULL, 'It declares regions.');
    $this->assertNotEmpty($decoded['regions'], 'Its region list is not empty.');

    return array_map('strval', array_keys($decoded['regions']));
  }

}
