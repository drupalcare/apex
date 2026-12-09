<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every browser and kernel test class carries #[RunTestsInSeparateProcesses].
 *
 * Drupal 11.3 deprecates Kernel and Functional test classes without the
 * attribute and Drupal 12.0 throws on them (change record
 * https://www.drupal.org/node/3548485); nothing fails on Drupal 11. Core's
 * own PHPStan rule (TestClassClassMetadata) is not in this project's PHPStan
 * configuration, so this is the gate.
 */
#[Group('apex')]
final class RunTestsInSeparateProcessesDriftTest extends UnitTestCase {

  /**
   * No concrete Kernel/Functional/FunctionalJavascript test lacks it.
   */
  public function testEveryProcessIsolatedTestCarriesTheAttribute(): void {
    $root = dirname(__DIR__, 3);
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        static fn (\SplFileInfo $file): bool => $file->getFilename() !== 'node_modules',
      ),
    );

    $checked = 0;
    $missing = [];
    foreach ($iterator as $file) {
      $path = $file->getPathname();
      if (!str_ends_with($path, 'Test.php')
        || preg_match('#/tests/src/(Kernel|Functional|FunctionalJavascript)/#', $path) !== 1) {
        continue;
      }
      $source = (string) file_get_contents($path);
      if (str_contains($source, 'abstract class')) {
        continue;
      }
      $checked++;
      if (!str_contains($source, '#[RunTestsInSeparateProcesses]')) {
        $missing[] = substr($path, strlen($root) + 1);
      }
    }

    // Control: a scan that found nothing would pass the assertion below.
    $this->assertGreaterThan(100, $checked, 'The scan found too few test classes.');
    $this->assertSame([], $missing, sprintf(
      "These test classes lack #[RunTestsInSeparateProcesses], which Drupal 12 requires:\n  %s",
      implode("\n  ", $missing),
    ));
  }

}
