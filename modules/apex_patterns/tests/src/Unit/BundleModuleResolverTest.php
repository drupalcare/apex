<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Availability\BundleModuleResolver;
use Drupal\Component\Datetime\Time;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\Core\Extension\ModuleExtensionList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The resolver finds a paragraph type's module from the files on disk.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BundleModuleResolver::class)]
#[Group('apex_patterns')]
final class BundleModuleResolverTest extends TestCase {

  /**
   * The temporary Drupal root, or NULL until made.
   */
  private ?string $root = NULL;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->root !== NULL) {
      $this->removeTree($this->root);
    }
    parent::tearDown();
  }

  /**
   * A bundle is found in config/optional and config/install, and cached.
   */
  public function testBundlesAreFoundInTheFilesOfTheModulesThatShipThem(): void {
    $root = $this->makeRoot([
      'paragraph_bundle_hero/config/optional/paragraphs.paragraphs_type.hero_bundle.yml',
      'paragraph_bundle_card/config/install/paragraphs.paragraphs_type.card_text_section_bundle.yml',
      'paragraph_bundle_card/config/install/paragraphs.paragraphs_type.card_image_section_bundle.yml',
      'paragraphs_bundles/config/optional/paragraphs.paragraphs_type.simple_bundle.yml',
      // Any module can ship a paragraph type, whatever it is called.
      'widgets_kit/config/optional/paragraphs.paragraphs_type.wg_bundle.yml',
      // A type shipped twice goes to the first module in name order.
      'zz_second/config/optional/paragraphs.paragraphs_type.hero_bundle.yml',
      // Config that is not a paragraph type is ignored.
      'paragraph_bundle_hero/config/optional/field.field.paragraph.hero_bundle.x.yml',
    ]);
    $cache = new MemoryBackend(new Time());
    $resolver = $this->resolver($root, $cache);

    self::assertSame('paragraph_bundle_hero', $resolver->moduleFor('hero_bundle'));
    self::assertSame('paragraph_bundle_card', $resolver->moduleFor('card_text_section_bundle'));
    self::assertSame('paragraph_bundle_card', $resolver->moduleFor('card_image_section_bundle'));
    self::assertSame('paragraphs_bundles', $resolver->moduleFor('simple_bundle'));
    self::assertSame('widgets_kit', $resolver->moduleFor('wg_bundle'));
    self::assertNull($resolver->moduleFor('field'));
    self::assertNull($resolver->moduleFor('nothing_bundle'));

    // A second resolver over the same cache answers without the files.
    $this->removeTree($root . '/modules');
    self::assertSame('paragraph_bundle_hero', $this->resolver($root, $cache)->moduleFor('hero_bundle'));
  }

  /**
   * A resolver for the temporary root.
   *
   * @param string $root
   *   The temporary Drupal root.
   * @param \Drupal\Core\Cache\MemoryBackend $cache
   *   The cache.
   */
  private function resolver(string $root, MemoryBackend $cache): BundleModuleResolver {
    $names = array_map('basename', glob($root . '/modules/*', GLOB_ONLYDIR) ?: []);
    if ($names === []) {
      $names = ['paragraph_bundle_hero'];
    }
    $list = $this->createMock(ModuleExtensionList::class);
    $list->method('getList')->willReturn(array_fill_keys($names, new \stdClass()));
    $list->method('getPath')->willReturnCallback(static fn (string $name): string => 'modules/' . $name);
    return new BundleModuleResolver($list, $root, $cache);
  }

  /**
   * Makes a Drupal root holding empty files at the given paths.
   *
   * @param list<string> $files
   *   Paths under `modules/`.
   */
  private function makeRoot(array $files): string {
    $root = sys_get_temp_dir() . '/apex_patterns_' . bin2hex(random_bytes(4));
    $this->root = $root;
    foreach ($files as $file) {
      $path = $root . '/modules/' . $file;
      if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, TRUE);
      }
      file_put_contents($path, "id: x\n");
    }
    return $root;
  }

  /**
   * Removes a directory tree.
   *
   * @param string $path
   *   The directory.
   */
  private function removeTree(string $path): void {
    if (!is_dir($path)) {
      return;
    }
    foreach (scandir($path) ?: [] as $entry) {
      if ($entry === '.' || $entry === '..') {
        continue;
      }
      is_dir($path . '/' . $entry) ? $this->removeTree($path . '/' . $entry) : unlink($path . '/' . $entry);
    }
    rmdir($path);
  }

}
