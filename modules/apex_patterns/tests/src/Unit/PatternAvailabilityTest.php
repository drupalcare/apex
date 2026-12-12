<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Availability\BundleModuleResolverInterface;
use Drupal\apex_patterns\Service\Availability\PatternAvailability;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A pattern is available exactly when its tree's paragraph types all exist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PatternAvailability::class)]
#[Group('apex_patterns')]
final class PatternAvailabilityTest extends TestCase {

  /**
   * Which module ships which bundle, in these tests.
   */
  private const OWNERS = [
    'hero_bundle' => 'paragraph_bundle_hero',
    'simple_bundle' => 'paragraphs_bundles',
    'slideshow_bundle' => 'paragraph_bundle_slideshow',
    'slideshow_section_bundle' => 'paragraph_bundle_slideshow',
    'image_bundle' => 'paragraph_bundle_image',
  ];

  /**
   * Every bundle present: available, and the modules are listed anyway.
   */
  public function testEverythingPresentIsAvailable(): void {
    $availability = $this->service(array_keys(self::OWNERS));

    $result = $availability->check($this->slideshow());

    self::assertTrue($result['available']);
    self::assertSame([], $result['missing_bundles']);
    self::assertSame([], $result['missing_modules']);
    self::assertSame(
      ['paragraph_bundle_slideshow', 'paragraph_bundle_image', 'paragraphs_bundles'],
      $result['modules']
    );
  }

  /**
   * A bundle in a nested slot is found, and its module is named.
   */
  public function testAMissingNestedBundleNamesItsModule(): void {
    $availability = $this->service(['slideshow_bundle', 'slideshow_section_bundle', 'simple_bundle']);

    $result = $availability->check($this->slideshow());

    self::assertFalse($result['available']);
    self::assertSame(['image_bundle'], $result['missing_bundles']);
    self::assertSame(['paragraph_bundle_image'], $result['missing_modules']);
  }

  /**
   * Bundles are collected through items and sequences, once each, in order.
   */
  public function testBundlesAreCollectedOnceThroughItemsAndSequences(): void {
    $availability = $this->service([]);

    self::assertSame(
      ['slideshow_bundle', 'slideshow_section_bundle', 'image_bundle', 'simple_bundle'],
      $availability->bundlesOf($this->slideshow())
    );
  }

  /**
   * A bundle that no module ships is missing, with no module to enable.
   */
  public function testAnUnownedBundleIsMissingWithoutAModule(): void {
    $availability = $this->service(['hero_bundle']);
    $pattern = [
      'tree' => [
        'bundle' => 'hero_bundle',
        'slots' => [
          's' => ['min' => 1, 'max' => 1, 'item' => ['bundle' => 'mystery_bundle']],
        ],
      ],
    ];

    $result = $availability->check($pattern);

    self::assertFalse($result['available']);
    self::assertSame(['mystery_bundle'], $result['missing_bundles']);
    self::assertSame([], $result['missing_modules']);
  }

  /**
   * A module the pattern names beyond its tree must be enabled too.
   */
  public function testARequiredModuleMustBeEnabled(): void {
    $availability = $this->service(['hero_bundle'], ['views']);
    $pattern = ['tree' => ['bundle' => 'hero_bundle'], 'requires' => ['modules' => ['webform']]];

    $result = $availability->check($pattern);

    self::assertFalse($result['available']);
    self::assertSame(['webform'], $result['missing_modules']);
    self::assertSame(['paragraph_bundle_hero', 'webform'], $result['modules']);

    $enabled = $this->service(['hero_bundle'], ['webform']);
    self::assertTrue($enabled->check($pattern)['available']);
  }

  /**
   * Without the paragraphs_type entity type nothing is available.
   */
  public function testWithoutParagraphsNothingIsAvailable(): void {
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('hasDefinition')->with('paragraphs_type')->willReturn(FALSE);
    $availability = new PatternAvailability($manager, $this->resolver(), $this->createMock(ModuleHandlerInterface::class));

    self::assertFalse($availability->check($this->slideshow())['available']);
    self::assertSame(['config:core.extension'], $availability->cacheTags());
  }

  /**
   * The answer depends on the module list and on the paragraph type list.
   */
  public function testCacheTagsNameBothDependencies(): void {
    self::assertSame(
      ['config:core.extension', 'config:paragraphs_type_list'],
      $this->service([])->cacheTags()
    );
  }

  /**
   * A pattern.
   *
   * @return array<string, mixed>
   *   A slideshow-shaped pattern with a nested image and a sequence.
   */
  private function slideshow(): array {
    return [
      'tree' => [
        'bundle' => 'slideshow_bundle',
        'slots' => [
          'sections' => [
            'min' => 3,
            'max' => 6,
            'item' => [
              'bundle' => 'slideshow_section_bundle',
              'slots' => [
                'body' => [
                  'min' => 1,
                  'max' => 2,
                  'sequence' => [
                    ['bundle' => 'image_bundle'],
                    ['bundle' => 'simple_bundle'],
                    ['bundle' => 'image_bundle'],
                  ],
                ],
              ],
            ],
          ],
        ],
      ],
    ];
  }

  /**
   * The bundle resolver.
   */
  private function resolver(): BundleModuleResolverInterface {
    $resolver = $this->createMock(BundleModuleResolverInterface::class);
    $resolver->method('moduleFor')->willReturnCallback(
      static fn (string $bundle): ?string => self::OWNERS[$bundle] ?? NULL
    );
    return $resolver;
  }

  /**
   * The service under test, over a fake site.
   *
   * @param list<string> $installedBundles
   *   The paragraph types the site has.
   * @param list<string> $enabledModules
   *   The modules the site has enabled.
   */
  private function service(array $installedBundles, array $enabledModules = []): PatternAvailability {
    $query = $this->createMock(QueryInterface::class);
    $query->method('accessCheck')->willReturnSelf();
    $query->method('execute')->willReturn(array_combine($installedBundles, $installedBundles));
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('getQuery')->willReturn($query);
    $type = $this->createMock(EntityTypeInterface::class);
    $type->method('getListCacheTags')->willReturn(['config:paragraphs_type_list']);
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('hasDefinition')->with('paragraphs_type')->willReturn(TRUE);
    $manager->method('getStorage')->with('paragraphs_type')->willReturn($storage);
    $manager->method('getDefinition')->with('paragraphs_type')->willReturn($type);
    $handler = $this->createMock(ModuleHandlerInterface::class);
    $handler->method('moduleExists')->willReturnCallback(
      static fn (string $module): bool => in_array($module, $enabledModules, TRUE)
    );
    return new PatternAvailability($manager, $this->resolver(), $handler);
  }

}
