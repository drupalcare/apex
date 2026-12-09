<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The skip links must keep receiving the page palette, from BOTH halves.
 *
 * The `--r-*` color palette is scoped to `.apex-page`, and apex_theme emits
 * its four skip links as direct children of `<body>`, outside that subtree,
 * so a skip link would get a transparent background and the browser's default
 * link blue. Two halves fix it and either alone looks right and is not:
 *
 *   RegionsProvider::CASCADE_ROOT_COMPANIONS -- puts `.apex-skip-link` in the
 *     generated scheme CSS, where the live colors come from.
 *   apex-variables-regions.css -- the base declaration, which applies before
 *     any scheme has been generated (a fresh install).
 *
 * The test reads source, so it proves the selectors are declared, not that a
 * browser computed the right color. The runtime proof is that
 * `--r-button-background` read off `.apex-skip-link` equals the value on
 * `.apex-page`; do not verify it by focusing the link from automation
 * (`document.hidden` means `:focus` will not match).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class SkipLinkPaletteDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The class the skip links carry, and that both halves must name.
   */
  private const SKIP_LINK_SELECTOR = '.apex-skip-link';

  /**
   * The module half: the scheme generator's cascade-root companion list.
   */
  private const PROVIDER = 'modules/apex/src/Service/RegionsProvider.php';

  /**
   * The theme half: the pre-scheme base declaration.
   */
  private const BASE_CSS = 'themes/apex_theme/css/base/apex-variables-regions.css';

  /**
   * The generated scheme CSS names the skip link alongside the page.
   */
  public function testTheSchemeGeneratorCarriesTheSkipLink(): void {
    $src = $this->read(self::PROVIDER);

    $this->assertMatchesRegularExpression(
      '/CASCADE_ROOT_COMPANIONS\s*=\s*\[[^\]]*' . preg_quote(self::SKIP_LINK_SELECTOR, '/') . '/',
      $this->stripComments($src),
      'RegionsProvider no longer lists `.apex-skip-link` as a cascade-root '
      . 'companion, so generated scheme CSS will stop painting the skip links '
      . 'and they will fall back to the browser default link color.',
    );

    $this->assertStringContainsString(
      'array_merge([$selector], self::CASCADE_ROOT_COMPANIONS)',
      $this->stripComments($src),
      'The cascade-root branch no longer merges the companions, so the '
      . 'constant is declared and unused — the bug is back with the fix still '
      . 'visible in the file.',
    );
  }

  /**
   * The theme's base declaration also names it, for pre-scheme installs.
   */
  public function testTheBaseDeclarationCarriesTheSkipLink(): void {
    $css = $this->stripComments($this->read(self::BASE_CSS));

    $this->assertStringContainsString(
      self::SKIP_LINK_SELECTOR,
      $css,
      'The theme base palette no longer names `.apex-skip-link`, so a site '
      . 'with no generated scheme leaves the skip links unpainted.',
    );
  }

  /**
   * Comments are stripped, so documentation alone cannot satisfy this test.
   *
   * Both files explain the fix in comments that contain the asserted string;
   * without stripping, deleting the code while keeping the comment would leave
   * this test green.
   */
  public function testCommentsAloneDoNotSatisfyIt(): void {
    $onlyAComment = "/* we used to list .apex-skip-link here */\n.apex-page {}";
    $this->assertStringNotContainsString(
      self::SKIP_LINK_SELECTOR,
      $this->stripComments($onlyAComment),
      'The comment stripper let a commented-out mention through, so every '
      . 'assertion in this file could pass on documentation alone.',
    );

    $realCode = ".apex-page,\n.apex-skip-link { --r-text: red; }";
    $this->assertStringContainsString(
      self::SKIP_LINK_SELECTOR,
      $this->stripComments($realCode),
      'The stripper ate a real declaration, so it would report a false '
      . 'failure on correct code.',
    );
  }

  /**
   * Removes block and line comments.
   *
   * @param string $source
   *   PHP or CSS source.
   *
   * @return string
   *   The source with comments blanked.
   */
  private function stripComments(string $source): string {
    $source = (string) preg_replace('#/\*.*?\*/#s', ' ', $source);

    return (string) preg_replace('#^\s*//[^\n]*#m', ' ', $source);
  }

  /**
   * Reads a repo-relative file.
   *
   * @param string $relative
   *   Path from the repository root.
   *
   * @return string
   *   File contents.
   */
  private function read(string $relative): string {
    $path = self::requireMonorepoRoot() . '/' . $relative;
    $this->assertFileExists($path, 'Expected to grade ' . $relative);

    return (string) file_get_contents($path);
  }

}
