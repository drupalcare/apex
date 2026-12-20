<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Anything that attaches from config declares what it read — or is exempt.
 *
 * `docs/architecture/caching.md` requires cache metadata whenever
 * `theme_get_setting()` feeds an attachment. Plumbing services whose caller
 * applies the metadata to the same by-reference `$attachments` array are on a
 * roster:
 *
 * | attacher | its caller, and where the metadata lands |
 * |---|---|
 * | `AnimationAttacher` | `ApexAnimationHooks:138` → `:203-206 applyTo` |
 * | `FontAttacher` | `ApexFontHooks:113-124` |
 * | `InjectorAttacher` | `ApexInjectorHooks:75-78` |
 * | `RegionColorCssService` | `ApexColorHooks:121` attach → `:148 applyTo` |
 * | `RegionBackgroundCssService` | `ApexRegionBackgroundsHooks:111` |
 *
 * Others need no metadata: `ApexHooks::pageAttachments` and
 * `ApexLayoutBuilderHooks::pageAttachments` gate on the active theme and a
 * route prefix and read no config; `ApexResponsiveImageHooks` gates on
 * `State`; `BlueprintRenderer` is embedded in the theme-settings form;
 * `ApexInlineCssInjector` is the shared `html_head` helper whose callers own
 * the metadata.
 *
 * The positive control is the pre-fix shape of
 * `StylePreprocessor::processNodeVariables()`, which attached a class and a
 * library to a node's render array with no metadata.
 * `testTheScannerAllowsBothFormsAndComments()` pins the scanner's past false
 * positives (the `'#cache' => [` literal form, and `#attached` inside a
 * comment).
 *
 * It reads a file, not a call graph: metadata anywhere in the same file
 * satisfies it, and a service whose caller applies it trips it (hence the
 * roster). That is a false-positive risk only; it cannot give a clean verdict
 * to a file that attaches from config and declares nothing.
 */
#[Group('apex')]
final class AttachmentCacheMetadataDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded. All three are this lane's; `apex_author` is not.
   *
   * @var list<string>
   */
  private const TREES = ['modules/apex', 'modules/apex_builder', 'themes'];

  /**
   * Files allowed to attach without declaring metadata, each with its reason.
   *
   * A roster, never a blanket: the reason is asserted to be non-empty, and
   * `testEveryExemptionStillMatchesFile()` fails when an entry stops matching
   * anything, so a stale exemption cannot quietly widen into a hole.
   *
   * @var array<string, string>
   */
  private const EXEMPT = [
    // Admin settings forms and form alters are not cached render output: the
    // form API rebuilds them per request and Drupal marks them uncacheable.
    'EventSubscriber/ThemeSettingsSubscriber.php' => 'theme-settings form',
    'Service/MenuBadge/MenuBadgeFormBuilder.php' => 'form builder',
    'Service/Width/WidthFormBuilder.php' => 'form builder',
    'Service/Settings/ThemeSettingsBuilder.php' => 'form builder',
    'Service/Config/ThemeSettingsResetService.php' => 'form submit path',
    'Form/ColorSchemeEditForm.php' => 'entity form',
    'Hook/ApexThemeSettingsFormAlterHooks.php' => 'form alter',
    'Hook/ApexBuilderAssistHooks.php' => 'node form alter',
    'Hook/ApexBuilderComposeHooks.php' => 'node form alter',
    'Hook/ApexBuilderAdminFormsHooks.php' => 'node form alter',
    // An Ajax callback: it copies the attachments of a form the renderer
    // already built into an AjaxResponse. It reads no config, and an Ajax
    // response is not cached render output.
    'Service/Insert/PatternInsertForm.php' => 'Ajax callback, copies attachments of a built form',
    'Hook/ApexBuilderCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    'apex_builder_person/src/Hook/ApexBuilderPersonCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    'apex_builder_case_study/src/Hook/ApexBuilderCaseStudyCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    'apex_builder_service/src/Hook/ApexBuilderServiceCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    'apex_builder_page/src/Hook/ApexBuilderPageCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    'apex_builder_testimonial/src/Hook/ApexBuilderTestimonialCtHooks.php'
      => 'Static library attach gated on bundle and view mode; reads no config, so no config cache tag or context applies (Adam verified 2026-12-10).',
    // Plumbing: the caller applies metadata (call sites in the class
    // docblock table).
    'Service/Animation/AnimationAttacher.php' => 'caller applies metadata',
    'Service/Font/FontAttacher.php' => 'caller applies metadata',
    'Service/Injector/InjectorAttacher.php' => 'caller applies metadata',
    'Service/Color/RegionColorCssService.php' => 'caller applies metadata',
    'Service/RegionBackground/RegionBackgroundCssService.php'
      => 'caller applies metadata',
    'Service/Css/ApexInlineCssInjector.php' => 'shared html_head helper',
    // Attach from something other than config, so there is no config to tag.
    'Hook/ApexHooks.php' => 'gates on active theme only, reads no config',
    'Hook/ApexLayoutBuilderHooks.php' => 'gates on a route prefix',
    'Hook/ApexResponsiveImageHooks.php' => 'gates on State, not config',
    'Service/Blueprint/BlueprintRenderer.php' => 'embedded in settings form',
  ];

  /**
   * Every file that attaches from config declares its cache metadata.
   */
  public function testAttachmentsFromConfigDeclareTheirCacheMetadata(): void {
    $offenders = [];
    $scanned = 0;

    foreach (self::TREES as $tree) {
      foreach ($this->phpFiles($this->root() . '/' . $tree) as $file) {
        $scanned++;
        $relative = substr($file, strlen($this->root()) + 1);
        if ($this->isExempt($relative)) {
          continue;
        }
        $body = (string) file_get_contents($file);
        if ($this->attachesInCode($body) && !$this->declaresMetadata($body)) {
          $offenders[] = $relative;
        }
      }
    }

    // An empty scan and a clean tree look identical.
    self::assertGreaterThan(
      400,
      $scanned,
      'The scan read ' . $scanned . ' PHP files, too few to be a real sweep of '
      . 'three trees. Fix the traversal before trusting a PASS.'
    );

    self::assertSame(
      [],
      $offenders,
      "These files attach something and declare no cache metadata.\n"
      . "Either add it (CacheableMetadata + applyTo, or a '#cache' key), or "
      . "add the file to self::EXEMPT WITH A REASON if its caller owns the\n"
      . "metadata or it attaches from something other than config.\n\n"
      . implode("\n", $offenders)
    );
  }

  /**
   * The scanner still catches the defect this audit actually found.
   *
   * Positive control: the pre-fix shape of `processNodeVariables()`.
   */
  public function testTheScannerCatchesAnUndeclaredAttachment(): void {
    $preFix = <<<'PHP'
    <?php
    if (in_array($contentType, $list, TRUE)) {
      $variables['attributes']['class'][] = 'apex-style-reading-mode';
      $variables['#attached']['library'][] = 'apex_style/reading-mode';
    }
    PHP;

    self::assertTrue(
      $this->attachesInCode($preFix),
      'The scanner did not see an attachment at all, so a PASS means nothing.'
    );
    self::assertFalse(
      $this->declaresMetadata($preFix),
      'The scanner claimed metadata was present when none is.'
    );
  }

  /**
   * The scanner accepts BOTH metadata forms, and ignores comments.
   *
   * The negative half: a scanner that flags everything would pass the control
   * above and still be useless.
   */
  public function testTheScannerAllowsBothFormsAndComments(): void {
    // The array-literal form.
    self::assertTrue(
      $this->declaresMetadata(
        "<?php\n\$b = ['#attached' => [], '#cache' => ['tags' => \$t]];\n"
      ),
      "The '#cache' => [] literal form was not recognized."
    );

    // The subscript form.
    self::assertTrue(
      $this->declaresMetadata("<?php\n\$v['#cache']['tags'][] = \$tag;\n"),
      "The \$v['#cache'] subscript form was not recognized."
    );

    // The service form.
    self::assertTrue(
      $this->declaresMetadata(
        "<?php\n\$m = new CacheableMetadata();\n\$m->applyTo(\$attachments);\n"
      ),
      'The CacheableMetadata + applyTo form was not recognized.'
    );

    // A block's own override.
    self::assertTrue(
      $this->declaresMetadata("<?php\npublic function getCacheTags(): array\n"),
      'A getCacheTags() override was not recognized.'
    );

    // Comments are prose, not attachments.
    self::assertFalse(
      $this->attachesInCode(
        "<?php\n// Gate 2: transport nodes (#type, #attached...).\n"
      ),
      'A comment mentioning #attached was counted as an attachment.'
    );
    self::assertFalse(
      $this->attachesInCode("<?php\n/* builds #attached for the bar */\n"),
      'A block comment mentioning #attached was counted as an attachment.'
    );
  }

  /**
   * Every exemption still matches a real file, and carries a reason.
   *
   * Otherwise an exemption outlives its file and the roster becomes a
   * blanket.
   */
  public function testEveryExemptionStillMatchesFile(): void {
    $unmatched = [];

    foreach (self::EXEMPT as $needle => $reason) {
      self::assertNotSame('', trim($reason), "Exemption {$needle} has no reason.");
      $found = FALSE;
      foreach (self::TREES as $tree) {
        foreach ($this->phpFiles($this->root() . '/' . $tree) as $file) {
          if (str_contains($file, $needle)) {
            $found = TRUE;
            break 2;
          }
        }
      }
      if (!$found) {
        $unmatched[] = $needle;
      }
    }

    self::assertSame(
      [],
      $unmatched,
      "These exemptions match no file any more. Delete them -- a stale "
      . "exemption is a hole nobody can see.\n" . implode("\n", $unmatched)
    );
  }

  /**
   * Does this body attach something, ignoring comments?
   *
   * @param string $body
   *   The PHP source.
   *
   * @return bool
   *   TRUE when `#attached` appears outside a comment.
   */
  private function attachesInCode(string $body): bool {
    $code = preg_replace('#/\*.*?\*/#s', '', $body) ?? $body;
    $code = preg_replace('#^\s*(//|\*).*$#m', '', $code) ?? $code;

    return str_contains($code, '#attached');
  }

  /**
   * Does this body declare cache metadata in any supported form?
   *
   * @param string $body
   *   The PHP source.
   *
   * @return bool
   *   TRUE when metadata is declared.
   */
  private function declaresMetadata(string $body): bool {
    return (bool) preg_match(
      '#\[\'\#cache\'\]|\["\#cache"\]|[\'"]\#cache[\'"]\s*=>'
      . '|CacheableMetadata|CacheableDependency'
      . '|addCacheTags|addCacheContexts|setCacheMaxAge|addCacheableDependency'
      . '|->applyTo\(|function getCacheTags|function getCacheContexts'
      . '|function getCacheMaxAge#',
      $body
    );
  }

  /**
   * Is this path on the exemption roster?
   *
   * @param string $relative
   *   Repo-relative path.
   *
   * @return bool
   *   TRUE when exempt.
   */
  private function isExempt(string $relative): bool {
    foreach (array_keys(self::EXEMPT) as $needle) {
      if (str_contains($relative, $needle)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Every shipped PHP file under a directory, tests excluded.
   *
   * @param string $dir
   *   Directory to walk.
   *
   * @return list<string>
   *   Absolute file paths.
   */
  private function phpFiles(string $dir): array {
    if (!is_dir($dir)) {
      return [];
    }

    $out = [];
    foreach (self::sourceTreeWalker($dir) as $file) {
      $path = (string) $file;
      if (substr($path, -4) !== '.php' || str_contains($path, '/tests/')) {
        continue;
      }
      $out[] = $path;
    }
    sort($out);

    return $out;
  }

  /**
   * The repository root, derived from this file's own depth.
   *
   * @return string
   *   Absolute path to the repository root.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
