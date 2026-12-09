<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Kernel;

use Drupal\apex_patterns\Service\Availability\BundleModuleResolverInterface;
use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Availability and ownership against the real Paragraphs Bundles files.
 *
 * The unit tests fake the site. This one reads the real registry, the real
 * module files of Paragraphs Bundles and a real `paragraphs_type` entity
 * list, so it fails when the registry names a paragraph type that no module
 * ships (the registry and the suite have drifted apart).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternAvailabilityKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
    'apex_patterns',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('paragraphs_type');
    $this->installConfig(['system']);
  }

  /**
   * Every paragraph type the registry uses is shipped by some module.
   */
  public function testEveryRegistryBundleHasAnOwningModule(): void {
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $resolver = $this->container->get(BundleModuleResolverInterface::class);
    $registry = $this->container->get(PatternRegistryInterface::class);

    $bundles = [];
    foreach ($registry->patterns() as $pattern) {
      foreach ($availability->bundlesOf($pattern) as $bundle) {
        $bundles[$bundle] = $resolver->moduleFor($bundle);
      }
    }

    // Control: the registry uses 33 paragraph types. A resolver that found no
    // modules at all would also leave this list empty of owners.
    self::assertGreaterThanOrEqual(33, count($bundles));
    self::assertSame(
      [],
      array_keys(array_filter($bundles, static fn (?string $module): bool => $module === NULL)),
      'These paragraph types are in the registry but no module on the codebase ships them.'
    );
    self::assertSame('paragraph_bundle_hero', $bundles['hero_bundle']);
    self::assertSame('paragraphs_bundles', $bundles['simple_bundle']);
  }

  /**
   * A site with no paragraph types can use nothing, and is told what to enable.
   */
  public function testWithoutTypesAPatternNamesTheModulesToEnable(): void {
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $pattern = $this->container->get(PatternRegistryInterface::class)->pattern('pbp.alert.countdown');
    self::assertIsArray($pattern);
    self::assertSame(['alert_bundle', 'simple_bundle'], $availability->bundlesOf($pattern));

    $result = $availability->check($pattern);

    self::assertFalse($result['available']);
    self::assertSame(['alert_bundle', 'simple_bundle'], $result['missing_bundles']);
    self::assertSame(['paragraph_bundle_alert', 'paragraphs_bundles'], $result['missing_modules']);
  }

  /**
   * A pattern is available once its paragraph types exist on the site.
   */
  public function testAPatternIsAvailableWhenItsTypesExist(): void {
    ParagraphsType::create(['id' => 'alert_bundle', 'label' => 'Alert'])->save();
    ParagraphsType::create(['id' => 'simple_bundle', 'label' => 'Simple'])->save();
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $pattern = $this->container->get(PatternRegistryInterface::class)->pattern('pbp.alert.countdown');
    self::assertIsArray($pattern);

    $result = $availability->check($pattern);

    self::assertTrue($result['available']);
    self::assertSame([], $result['missing_bundles']);
    self::assertSame(['paragraph_bundle_alert', 'paragraphs_bundles'], $result['modules']);
  }

}
