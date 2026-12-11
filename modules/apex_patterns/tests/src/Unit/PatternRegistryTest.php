<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Registry\PatternRegistry;
use Drupal\Component\Datetime\Time;
use Drupal\Core\Cache\MemoryBackend;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The registry serves the shipped file by id and family.
 *
 * It also fails loudly when the file is missing or broken.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PatternRegistry::class)]
#[Group('apex_patterns')]
final class PatternRegistryTest extends TestCase {

  /**
   * Temporary files made by a test, removed afterwards.
   *
   * @var list<string>
   */
  private array $temporary = [];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->temporary as $file) {
      if (is_file($file)) {
        unlink($file);
      }
    }
    parent::tearDown();
  }

  /**
   * The shipped file loads, in registry order, keyed by id.
   */
  public function testTheShippedRegistryLoads(): void {
    $registry = new PatternRegistry($this->cache());

    self::assertGreaterThanOrEqual(56, count($registry->patterns()));
    self::assertSame('pbp.alert.countdown', array_key_first($registry->patterns()));
    self::assertSame('alert', array_key_first($registry->families()));
    self::assertSame('Timed alert', $registry->pattern('pbp.alert.countdown')['name']);
    self::assertSame(
      ['pbp.alert.countdown', 'pbp.alert.bulletin', 'pbp.alert.strip', 'pbp.alert.console', 'pbp.alert.standing'],
      array_keys($registry->patternsOfFamily('alert'))
    );
    self::assertNotSame([], $registry->shapes());
    self::assertSame('0.4.0', $registry->meta()['version']);
    self::assertArrayHasKey('classes', $registry->conventions());
  }

  /**
   * The library groups come back by id in their order, and components by id.
   */
  public function testLibraryGroupsAndComponentsAreServed(): void {
    $registry = new PatternRegistry($this->cache());

    self::assertSame(
      ['foundations', 'chrome', 'text', 'actions', 'media', 'cards', 'sections', 'data-forms', 'page-layout'],
      array_keys($registry->libraryGroups())
    );
    self::assertSame('pbp.button.primary', $registry->libraryGroups()['actions']['items'][0]);
    self::assertContains('pbp.button-group', $registry->libraryGroups()['actions']['items']);
    self::assertArrayHasKey('pbp.breadcrumb', $registry->components());
    // cspell:ignore colour
    self::assertSame('Region color roles', $registry->foundation('pbp.foundation.colour-roles')['name']);
    self::assertCount(14, $registry->foundations());
    self::assertNull($registry->foundation('pbp.foundation.none'));
    self::assertSame('block', $registry->component('pbp.breadcrumb')['source']);
    self::assertSame('element', $registry->component('pbp.button.primary')['source']);
    self::assertNull($registry->component('pbp.no.such'));
  }

  /**
   * Groups are sorted by their `order`, not by file position.
   */
  public function testGroupsFollowTheirOrderField(): void {
    $reordered = $this->goodRegistry();
    $reordered['library']['groups'] = [
      ['id' => 'text', 'name' => 'T', 'order' => 2, 'items' => []],
      ['id' => 'chrome', 'name' => 'C', 'order' => 1, 'items' => []],
    ];
    $registry = new PatternRegistry($this->cache(), $this->temporaryFile((string) json_encode($reordered)));

    self::assertSame(['chrome', 'text'], array_keys($registry->libraryGroups()));
  }

  /**
   * A registry without library groups or components is refused.
   */
  public function testMissingLibraryFailsLoudly(): void {
    $noLibrary = $this->goodRegistry();
    unset($noLibrary['library']);
    try {
      (new PatternRegistry($this->cache(), $this->temporaryFile((string) json_encode($noLibrary))))->libraryGroups();
      self::fail('A registry without a library was accepted.');
    }
    catch (\RuntimeException $e) {
      self::assertStringContainsString('no "library" section', $e->getMessage());
    }

    $noComponents = $this->goodRegistry();
    unset($noComponents['components']);
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('no "components" section');
    (new PatternRegistry($this->cache(), $this->temporaryFile((string) json_encode($noComponents))))->components();
  }

  /**
   * An unknown id or family answers NULL or empty, never a guess.
   */
  public function testUnknownIdsAnswerNothing(): void {
    $registry = new PatternRegistry($this->cache());

    self::assertNull($registry->pattern('pbp.no.such'));
    self::assertSame([], $registry->patternsOfFamily('no-such-family'));
  }

  /**
   * A missing file is a loud failure, not an empty registry.
   */
  public function testMissingFileFailsLoudly(): void {
    $registry = new PatternRegistry($this->cache(), '/no/such/patterns.json');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('/no/such/patterns.json');
    $registry->patterns();
  }

  /**
   * A file that is not JSON, or lacks a section, is refused.
   */
  public function testBrokenFileFailsLoudly(): void {
    $notJson = $this->temporaryFile('not json');
    try {
      (new PatternRegistry($this->cache(), $notJson))->patterns();
      self::fail('A file that is not JSON was accepted.');
    }
    catch (\RuntimeException $e) {
      self::assertStringContainsString('no "registry" section', $e->getMessage());
    }

    $good = $this->goodRegistry();
    unset($good['shapes']);
    try {
      (new PatternRegistry($this->cache(), $this->temporaryFile((string) json_encode($good))))->patterns();
      self::fail('A registry without shapes was accepted.');
    }
    catch (\RuntimeException $e) {
      self::assertStringContainsString('no "shapes" section', $e->getMessage());
    }
  }

  /**
   * A registry with no patterns is refused rather than served as healthy.
   */
  public function testAnEmptyRegistryFailsLoudly(): void {
    $empty = $this->goodRegistry();
    $empty['patterns'] = [];

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('holds no patterns');
    (new PatternRegistry($this->cache(), $this->temporaryFile((string) json_encode($empty))))->patterns();
  }

  /**
   * A changed file is read again even when the old parse is cached.
   *
   * The cache id carries the file's modification time and size, so a deployed
   * update shows without a cache rebuild, and an unchanged file is parsed once.
   */
  public function testChangedFileIsReadAgain(): void {
    $cache = $this->cache();
    $file = $this->temporaryFile((string) json_encode($this->goodRegistry('First name')));
    touch($file, 1000000000);
    self::assertSame('First name', (new PatternRegistry($cache, $file))->pattern('pbp.a.b')['name']);

    file_put_contents($file, (string) json_encode($this->goodRegistry('Second name')));
    touch($file, 1000000100);
    self::assertSame('Second name', (new PatternRegistry($cache, $file))->pattern('pbp.a.b')['name']);

    // And the unchanged file really is served from the cache: rewrite the
    // bytes at the same length ('Fourth name' is as long as 'Second name',
    // since the cache id carries the size too) but restore the old time, and
    // the cached parse wins.
    file_put_contents($file, (string) json_encode($this->goodRegistry('Fourth name')));
    touch($file, 1000000100);
    self::assertSame('Second name', (new PatternRegistry($cache, $file))->pattern('pbp.a.b')['name']);
  }

  /**
   * A cache backend.
   */
  private function cache(): MemoryBackend {
    return new MemoryBackend(new Time());
  }

  /**
   * Writes a temporary file.
   *
   * @param string $contents
   *   The contents.
   *
   * @return string
   *   The absolute path.
   */
  private function temporaryFile(string $contents): string {
    $path = tempnam(sys_get_temp_dir(), 'apex_patterns_');
    self::assertIsString($path);
    file_put_contents($path, $contents);
    $this->temporary[] = $path;
    return $path;
  }

  /**
   * A minimal valid registry.
   *
   * @param string $name
   *   The one pattern's name.
   *
   * @return array<string, mixed>
   *   The registry.
   */
  private function goodRegistry(string $name = 'A pattern'): array {
    return [
      'registry' => ['name' => 'x', 'version' => '0.0.1', 'status' => 'agreed', 'updated' => '2026-01-01'],
      'conventions' => [],
      'families' => [['id' => 'a', 'name' => 'A', 'global_class' => 'pb-sl-a', 'summary' => 's']],
      'patterns' => [['id' => 'pbp.a.b', 'family' => 'a', 'name' => $name]],
      'shapes' => [],
      'library' => ['groups' => []],
      'components' => [],
      'foundations' => [],
    ];
  }

}
