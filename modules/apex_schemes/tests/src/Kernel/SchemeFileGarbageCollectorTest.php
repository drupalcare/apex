<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollector;
use Drupal\apex_schemes\Service\ColorScheme\SchemeSelection;
use Drupal\apex_schemes\Service\ColorScheme\SchemeStylesheetsInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins the unused-stylesheet garbage collection (owner ruling Q1).
 *
 * A generated file nothing uses is recorded when first seen unused and
 * deleted only once core's `aggregate_gc_threshold` has passed: a cached
 * page can still link it until then. A file in use is never deleted,
 * however old its record. Only the two places the generators write are
 * looked at; another module's file in `public://apex/` and the module's own
 * signature stylesheets are never touched.
 *
 * The used set is stubbed here, so this grades the collector alone; what is
 * "used" is pinned by ColorSchemeNegotiatorTest's drift test and, on a real
 * page, by SchemeOnDemandGenerationTest.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeFileGarbageCollectorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * Core's default grace for aggregates.
   */
  private const THRESHOLD = 86400 * 45;

  /**
   * A predefined stylesheet a rule uses, until the rule is deleted.
   */
  private const RULE_FILE = 'public://apex/schemes/government-civic-dark--dark--saturated--1a2b3c4d.css';

  /**
   * The site's own stylesheet, always in use.
   */
  private const SITE_FILE = 'public://apex/schemes/enterprise-corporate-blue--light--neutral--5e6f7a8b.css';

  /**
   * A custom scheme's stylesheet nothing uses.
   */
  private const CUSTOM_FILE = 'public://apex/custom-harbor--light--neutral.css';

  /**
   * Another module's file in the shared directory: the control.
   */
  private const OTHER_FILE = 'public://apex/region-colors.css';

  /**
   * The used URIs the stub reports.
   *
   * @var list<string>
   */
  private array $used = [];

  /**
   * Successive answers the stub gives, overriding $used while any remain.
   *
   * @var list<list<string>>
   */
  private array $usedSequence = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $fileSystem = $this->container->get('file_system');
    foreach ([self::RULE_FILE, self::SITE_FILE, self::CUSTOM_FILE, self::OTHER_FILE] as $uri) {
      $directory = dirname($uri);
      $fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
      file_put_contents($uri, '/* fixture */');
    }
  }

  /**
   * A deleted rule's file waits out the threshold, then goes.
   */
  public function testAnUnusedFileIsDeletedOnlyAfterTheThreshold(): void {
    $this->used = [self::SITE_FILE, self::RULE_FILE];
    $now = 1_000_000_000;

    $result = $this->collector()->collect($now);
    self::assertSame([], $result['deleted']);
    self::assertFileExists(self::RULE_FILE);

    // The rule is deleted: its file is no longer used.
    $this->used = [self::SITE_FILE];
    $result = $this->collector()->collect($now);
    self::assertContains(self::RULE_FILE, $result['tombstoned']);
    self::assertFileExists(self::RULE_FILE);

    $result = $this->collector()->collect($now + self::THRESHOLD);
    self::assertSame([], $result['deleted'], 'Deleted inside the grace period.');
    self::assertFileExists(self::RULE_FILE);

    $result = $this->collector()->collect($now + self::THRESHOLD + 1);
    self::assertContains(self::RULE_FILE, $result['deleted']);
    self::assertFileDoesNotExist(self::RULE_FILE);
    self::assertFileDoesNotExist(self::CUSTOM_FILE, 'An unused custom file is collected too.');

    // In use all along, and the control: never touched.
    self::assertFileExists(self::SITE_FILE);
    self::assertFileExists(self::OTHER_FILE);
    $signature = glob($this->container->get('extension.list.module')->getPath('apex_schemes') . '/signature_schemes/*/*.css');
    self::assertNotEmpty($signature);
    foreach ($signature as $file) {
      self::assertFileExists($file);
    }
  }

  /**
   * A file in use again loses its record, and is never deleted while used.
   */
  public function testAFileInUseIsNeverDeleted(): void {
    $now = 1_000_000_000;
    $this->used = [self::SITE_FILE];
    $this->collector()->collect($now);

    // Back in use long after it was first seen unused.
    $this->used = [self::SITE_FILE, self::RULE_FILE];
    $result = $this->collector()->collect($now + 10 * self::THRESHOLD);
    self::assertNotContains(self::RULE_FILE, $result['deleted']);
    self::assertNotContains(self::RULE_FILE, $result['tombstoned']);
    self::assertFileExists(self::RULE_FILE);

    // Unused again: the clock starts over, so it survives the next pass.
    $this->used = [self::SITE_FILE];
    $result = $this->collector()->collect($now + 10 * self::THRESHOLD + 1);
    self::assertContains(self::RULE_FILE, $result['tombstoned']);
    self::assertFileExists(self::RULE_FILE);
  }

  /**
   * A file back in use while the pass runs is not deleted.
   *
   * The used set is asked again right before deleting: a rule saved during
   * cron must not lose its stylesheet.
   */
  public function testAFileUsedAgainBeforeDeletionSurvives(): void {
    $now = 1_000_000_000;
    $this->used = [self::SITE_FILE];
    $this->collector()->collect($now);

    // First answer: unused (so expired); the re-check: in use.
    $this->usedSequence = [[self::SITE_FILE], [self::SITE_FILE, self::RULE_FILE]];
    $result = $this->collector()->collect($now + self::THRESHOLD + 1);
    self::assertNotContains(self::RULE_FILE, $result['deleted']);
    self::assertFileExists(self::RULE_FILE);
  }

  /**
   * The collector, with the used set stubbed.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\SchemeFileGarbageCollector
   *   The collector under test.
   */
  private function collector(): SchemeFileGarbageCollector {
    $answers = $this->usedSequence !== [] ? $this->usedSequence : [$this->used];
    $stylesheets = new class ($answers) implements SchemeStylesheetsInterface {

      /**
       * Constructs the stub.
       *
       * @param list<list<string>> $answers
       *   The used URIs per call; the last repeats.
       */
      public function __construct(private array $answers) {}

      /**
       * {@inheritdoc}
       */
      public function uriFor(SchemeSelection $selection, bool $regenerate = FALSE): ?string {
        return NULL;
      }

      /**
       * {@inheritdoc}
       */
      public function usedUris(bool $regenerate = FALSE): array {
        $used = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];

        return array_combine($used, $used);
      }

    };

    return new SchemeFileGarbageCollector(
      $stylesheets,
      $this->container->get('file_system'),
      $this->container->get('state'),
    );
  }

}
