<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every `--apex-border-*` a stylesheet reads is declared somewhere.
 *
 * A misspelt border token such as `var(--apex-border-width, 1px)` (declared
 * nowhere) renders only its inline fallback; the declared token is
 * `--apex-border-thin` (apex-variables.css). It fails here instead.
 */
#[Group('apex')]
final class BorderTokenReferenceDriftTest extends UnitTestCase {

  use MonorepoRootTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * No stylesheet reads an undeclared border token.
   */
  public function testEveryBorderTokenReadIsDeclared(): void {
    $root = self::requireMonorepoRoot();
    $declared = [];
    $reads = [];
    foreach (self::TREES as $tree) {
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
          new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS),
          static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['node_modules', 'tests'], TRUE),
        ),
      );
      foreach ($iterator as $file) {
        if (!str_ends_with($file->getFilename(), '.css')) {
          continue;
        }
        $css = (string) file_get_contents($file->getPathname());
        preg_match_all('/(--apex-border-[a-z0-9-]+)\s*:/', $css, $m);
        foreach ($m[1] as $name) {
          $declared[$name] = TRUE;
        }
        preg_match_all('/var\(\s*(--apex-border-[a-z0-9-]+)/', $css, $m);
        foreach ($m[1] as $name) {
          $reads[$name][] = substr($file->getPathname(), strlen($root) + 1);
        }
      }
    }

    // Control: the scan must see the declared scale and real readers.
    $this->assertArrayHasKey('--apex-border-thin', $declared);
    $this->assertArrayHasKey('--apex-border-thin', $reads);

    $undeclared = array_diff_key($reads, $declared);
    $this->assertSame([], $undeclared, 'Border tokens read but never declared.');
  }

}
