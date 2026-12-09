<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The old machine name `apex_ai` does not come back.
 *
 * `apex_ai` is the machine name of an unrelated drupal.org project
 * (drupal/apex_ai), and Drupal machine names are global, so a site with theirs
 * could not enable ours; the module is `apex_ai_gateway`. A reference to the
 * old name (dependency, service id, namespace, config name, recipe entry)
 * would point at the other project or at nothing. See
 * docs/planning/APEX-AI-GATEWAY-RENAME-PLAN.md.
 *
 * CHANGELOG.md files, docs/planning/, docs/audits/ and docs/stages/ are
 * skipped as history. The root composer.json is read too, for its PSR-4 map.
 * `apex_ai_bridge` is a different module and must not be counted.
 */
#[Group('apex')]
final class ApexAiGatewayNameDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes', 'docs'];

  /**
   * Dated records under docs/ that keep the name they were written with.
   *
   * @var list<string>
   */
  private const HISTORY = ['docs/planning/', 'docs/audits/', 'docs/stages/'];

  /**
   * Root files that map module paths (the dev harness autoloader).
   *
   * @var list<string>
   */
  private const ROOT_FILES = ['composer.json'];

  /**
   * No shipped file names `apex_ai` as a whole word.
   */
  public function testTheOldMachineNameIsGone(): void {
    $root = self::requireMonorepoRoot();
    $old = [];
    $bridgeSeen = FALSE;
    $scanned = 0;
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
          new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS),
          static fn (\SplFileInfo $file): bool => $file->getFilename() !== 'node_modules'
            && !in_array(substr($file->getPathname(), strlen($root) + 1) . '/', self::HISTORY, TRUE),
        ),
      );
      foreach ($iterator as $file) {
        $name = $file->getFilename();
        // This file names the old module to explain itself.
        if ($file->getPathname() === __FILE__) {
          continue;
        }
        if ($name === 'CHANGELOG.md' || preg_match('/\.(php|module|install|theme|yml|twig|js|css|md|json|neon|html|sh)$/', $name) !== 1) {
          continue;
        }
        $scanned++;
        $source = (string) file_get_contents($file->getPathname());
        if (str_contains($source, 'apex_ai_bridge')) {
          $bridgeSeen = TRUE;
        }
        if ($this->namesOldModule($source)) {
          $old[] = substr($file->getPathname(), strlen($root) + 1);
        }
      }
    }
    foreach (self::ROOT_FILES as $rootFile) {
      if ($this->namesOldModule((string) file_get_contents($root . '/' . $rootFile))) {
        $old[] = $rootFile;
      }
    }

    // Control: the scan read the trees and saw the neighbour it must ignore.
    $this->assertGreaterThan(1000, $scanned, 'Too few files scanned.');
    $this->assertTrue($bridgeSeen, 'The scan never saw apex_ai_bridge, so it cannot prove it ignores it.');
    $this->assertSame([], $old, "Files still naming the old module apex_ai:\n  " . implode("\n  ", $old));
  }

  /**
   * Whether text names the old module as a whole word.
   *
   * Not apex_ai_bridge or apex_ai_gateway, not part of a longer identifier,
   * and not the dated audit file AUDIT-apex_ai.md that history links to.
   *
   * @param string $source
   *   File contents.
   *
   * @return bool
   *   TRUE when the old machine name appears.
   */
  private function namesOldModule(string $source): bool {
    return preg_match('/(?<![A-Za-z0-9_])apex_ai(?![A-Za-z0-9_])(?!\.md)/', $source) === 1;
  }

}
