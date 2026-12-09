<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit;

use Drupal\apex\Service\RegionsProvider;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards container membership against apex.regions.yml drift.
 *
 * **This test changed target on 2026-08-18 (row 35 FAIL 4) and the reason is
 * the whole point of it.** It used to bind
 * `ThemeSettingsHelper::getRegionGroups()` to the canonical roster — and that
 * method has no production consumer. The method that actually drove the
 * settings form, `getOrganizedRegions()`, carried its own independent copy of
 * the container map, and so did the parent's region dashboard and
 * `apex_style`'s alignment scan. Four hand-written copies, and the one pin
 * pointed at the copy nobody ran: change a container's membership in the live
 * path and the form silently disagreed with `apex.regions.yml` while this test
 * stayed green. **A pin aimed at dead code is worse than no pin, because it
 * reports safety.**
 *
 * Container membership is now derived from the roster by
 * `RegionsProvider::getContainerRegions()`, and all four call sites consume it,
 * so the old drift is structurally impossible rather than merely tested. What
 * remains worth pinning is the derivation itself and the one thing that is
 * still hand-written next to it: the form's container LABEL map, which is
 * form-owned UI text but must cover every container the roster declares.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionsProvider::class)]
#[Group('apex_theme_settings')]
final class RegionRosterDriftTest extends UnitTestCase {

  /**
   * Container labels hand-written in ThemeSettingsHelper::getOrganizedRegions().
   *
   * Kept in sync by testEveryContainerGroupHasALabel() below.
   */
  private const FORM_CONTAINER_LABELS = ['top', 'main', 'bottom', 'footer'];

  /**
   * The derived container map equals what the roster declares.
   */
  public function testContainerRegionsAreDerivedFromTheRoster(): void {
    $expected = [];
    foreach ($this->canonicalRegions() as $id => $definition) {
      $group = $definition['group'] ?? NULL;
      if (is_string($group) && $group !== '') {
        $expected[$group][] = $id;
      }
    }

    $this->assertNotEmpty(
      $expected,
      'Parsed no grouped regions out of apex.regions.yml, so this test could '
      . 'not fail even if the provider returned nothing. Fix the parser '
      . 'before trusting the assertion below.',
    );

    $this->assertSame(
      $expected,
      $this->provider()->getContainerRegions(),
      'Container membership drifted from apex.regions.yml. The roster owns '
      . 'this fact; nothing may re-declare it.',
    );
  }

  /**
   * A region with no group belongs to no container.
   *
   * The control for the test above: without it, a provider that returned every
   * region under every group would still pass an equality check written the
   * same way the provider builds its answer.
   */
  public function testUngroupedRegionsAreInNoContainer(): void {
    $ungrouped = [];
    foreach ($this->canonicalRegions() as $id => $definition) {
      if (($definition['group'] ?? NULL) === NULL) {
        $ungrouped[] = $id;
      }
    }

    $this->assertNotEmpty(
      $ungrouped,
      'apex.regions.yml declares no ungrouped regions, so this control '
      . 'cannot discriminate. Re-check the roster.',
    );

    $contained = array_merge(...array_values($this->provider()->getContainerRegions()));
    foreach ($ungrouped as $id) {
      $this->assertNotContains(
        $id,
        $contained,
        sprintf('Standalone region "%s" was placed inside a container.', $id),
      );
    }
  }

  /**
   * The derived standalone set equals what the roster declares.
   *
   * The counterpart of testContainerRegionsAreDerivedFromTheRoster(). Added
   * with row 32 finding J, which found `apex_style`'s settings subscriber
   * hand-writing the same fourteen region names, mapped to one constant tab.
   */
  public function testStandaloneRegionsAreDerivedFromTheRoster(): void {
    $expected = [];
    foreach ($this->canonicalRegions() as $id => $definition) {
      if (($definition['type'] ?? NULL) !== 'individual') {
        continue;
      }
      $group = $definition['group'] ?? NULL;
      if (is_string($group) && $group !== '') {
        continue;
      }
      $expected[] = $id;
    }

    $this->assertNotEmpty(
      $expected,
      'Parsed no standalone regions out of apex.regions.yml, so this test '
      . 'could not fail even if the provider returned nothing. Fix the '
      . 'parser before trusting the assertion below.',
    );

    $this->assertSame(
      $expected,
      $this->provider()->getStandaloneRegions(),
      'The standalone region set drifted from apex.regions.yml. The roster '
      . 'owns this fact; nothing may re-declare it.',
    );
  }

  /**
   * Standalone and contained regions are disjoint, and jointly complete.
   *
   * The control for the test above: an implementation that simply returned
   * every individual region would satisfy a "not empty, all strings" check
   * but fails here, because it would also list the thirteen that sit inside
   * containers.
   */
  public function testStandaloneAndContainedRegionsPartitionTheIndividuals(): void {
    $provider = $this->provider();
    $standalone = $provider->getStandaloneRegions();
    $contained = array_merge(...array_values($provider->getContainerRegions()));

    $this->assertNotEmpty($contained, 'No contained regions to discriminate against.');
    $this->assertSame(
      [],
      array_values(array_intersect($standalone, $contained)),
      'A region was reported both standalone and inside a container.',
    );

    $union = $standalone;
    foreach ($contained as $id) {
      $union[] = $id;
    }
    sort($union);
    $individual = $provider->getIndividualRegions();
    sort($individual);

    $this->assertSame(
      $individual,
      $union,
      'Standalone plus contained does not account for every individual '
      . 'region, so one of the two derivations is dropping regions.',
    );
  }

  /**
   * Every container the roster declares has a hand-written form label.
   *
   * `getOrganizedRegions()` falls back to a generated English label for an
   * unknown group, which is safe but not translated by a human. This fails
   * loudly instead, at the moment a container is added.
   */
  public function testEveryContainerGroupHasALabel(): void {
    $declared = array_keys($this->provider()->getContainerRegions());
    sort($declared);
    $labeled = self::FORM_CONTAINER_LABELS;
    sort($labeled);

    $this->assertSame(
      $labeled,
      $declared,
      'apex.regions.yml declares a container group with no label in '
      . 'ThemeSettingsHelper::getOrganizedRegions(), or the label map names a '
      . 'container that no longer exists.',
    );
  }

  /**
   * Builds a RegionsProvider backed by the on-disk canonical roster.
   *
   * @return \Drupal\apex\Service\RegionsProvider
   *   The provider, reading the same YAML the module installs.
   */
  private function provider(): RegionsProvider {
    $decoded = $this->canonicalYaml();

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(?string $key = NULL) => $key === NULL
        ? $decoded
        : ($decoded[$key] ?? NULL),
    );

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    return new RegionsProvider($configFactory);
  }

  /**
   * Decodes the canonical region roster from the parent apex module.
   *
   * @return array<string, array<string, mixed>>
   *   Region ID => region definition.
   */
  private function canonicalRegions(): array {
    return $this->canonicalYaml()['regions'] ?? [];
  }

  /**
   * Decodes the whole canonical roster file.
   *
   * @return array<string, mixed>
   *   The decoded apex.regions.yml.
   */
  private function canonicalYaml(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    $this->assertFileExists(
      $path,
      'The canonical roster moved; this test is measuring nothing.',
    );

    return Yaml::decode((string) file_get_contents($path)) ?? [];
  }

}
