<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * An `--apex-*` read WITH a fallback still names something real.
 *
 * CssVariableConsumerDriftTest guards reads with no fallback, because those
 * compute to `unset`. A read with a fallback never breaks, so a misspelt or
 * never-declared name (`--apex-radius` for `--apex-radius-md`, `--apex-text-m`)
 * hides behind its fallback and renders only that.
 *
 * A name passes if a stylesheet declares it, if code emits it (any mention
 * in PHP, JS, Twig or YAML), or if it is a named override
 * point below. Comments are stripped first: `--apex-form-x` appears only in
 * prose explaining a rejected alias.
 */
#[Group('apex')]
final class ApexFallbackReadDriftTest extends UnitTestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Deliberately undeclared names a site or sub-theme may set, with reasons.
   *
   * @var array<string, string>
   */
  private const OVERRIDE_POINTS = [
    '--apex-animation-speed' => 'Duration knob for site-builder markup using animate-apex-* (AnimationCssVariableContractDriftTest); the 10s fallback is the default.',
    '--apex-color-border' => 'Second-level fallback under --r-border for exposed filters; a site may set it, --r-border wins in practice.',
    '--apex-menu-sidebar-white-space' => 'Site override for the sidebar menu label wrapping (apex-menu-side-base.css); the nowrap fallback is the default.',
    '--apex-form-error-color' => 'Per-site override for form error states; falls back to the real --apex-msg-error.',
  ];

  /**
   * Names emitted by code under a built (not quoted) name.
   *
   * @var array<string, string>
   */
  private const BUILT_NAMES = [
    '--apex-live-editor-cat-' => 'live-editor.js applyCategoryColors(): setProperty(`--apex-live-editor-cat-${groupKey}`) from config.',
    '--apex-social-' => 'icons.twig, bar.twig and button.twig write --apex-social-override / --apex-social-glyph inline.',
  ];

  /**
   * Every fallback read names a declared, emitted or named property.
   */
  public function testEveryFallbackReadNamesSomethingReal(): void {
    $root = self::requireMonorepoRoot();
    $known = [];
    $reads = [];
    foreach (self::TREES as $tree) {
      $iterator = self::sourceTreeWalker(
        $root . '/' . $tree,
        static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['node_modules', 'tests'], TRUE),
      );
      foreach ($iterator as $file) {
        $name = $file->getFilename();
        $source = (string) file_get_contents($file->getPathname());
        if (str_ends_with($name, '.css')) {
          $css = (string) preg_replace('#/\*.*?\*/#s', '', $source);
          preg_match_all('/(--apex-[a-z0-9-]+)\s*:/', $css, $m);
          foreach ($m[1] as $property) {
            $known[$property] = TRUE;
          }
          preg_match_all('/var\(\s*(--apex-[a-z0-9-]+)\s*,/', $css, $m);
          foreach ($m[1] as $property) {
            $reads[$property][] = substr($file->getPathname(), strlen($root) + 1);
          }
        }
        elseif (preg_match('/\.(php|module|theme|js|twig|yml)$/', $name) === 1) {
          // Any mention counts: an inline style attribute sets several
          // properties after one opening quote, and PHP builds values by
          // concatenation, so a quote-anchored match misses real emitters.
          preg_match_all('/(--apex-[a-z0-9-]+)/', $source, $m);
          foreach ($m[1] as $property) {
            $known[$property] = TRUE;
          }
        }
      }
    }

    // Control: the scan must see a known declaration and a known fallback read.
    $this->assertArrayHasKey('--apex-border-thin', $known);
    $this->assertArrayHasKey('--apex-form-error-color', $reads);

    $unknown = [];
    foreach ($reads as $property => $files) {
      if (isset($known[$property]) || isset(self::OVERRIDE_POINTS[$property])) {
        continue;
      }
      foreach (array_keys(self::BUILT_NAMES) as $prefix) {
        if (str_starts_with($property, $prefix)) {
          continue 2;
        }
      }
      $unknown[$property] = array_values(array_unique($files));
    }

    $this->assertSame([], $unknown, 'Fallback reads of properties nothing declares, emits or names.');
  }

}
