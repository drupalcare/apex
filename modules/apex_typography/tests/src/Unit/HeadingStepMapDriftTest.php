<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_typography\Unit;

use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\apex\Hook\ApexTokenHooks;
use Drupal\apex\Service\FluidScale\FluidScaleCalculator;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_typography\Service\Typography\TypographyInlineCssBuilder;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The heading map has one owner, and every writer agrees with it.
 *
 * Brief: docs/planning/briefs/TYPOGRAPHY-HEADINGS-FOLLOW-SETTING-BRIEF.md
 * (Amendment 1). h1 = 4xl ... h5 = lg, h6 = base used to be restated in PHP
 * (ApexTokenHooks::HEADING_TOKEN_MAP in auto, FluidScaleCalculator's
 * HEADING_STEPS in fixed). It now lives once, in apex_theme's
 * apex-typography-base.css on `body, .apex-page`, and PHP writes only
 * the steps. This pins the derived facts to that owner:
 * - the map and the line-height formula in the stylesheet;
 * - every mapped step is a step of the scale, with a leading ratio;
 * - fixed mode writes every mapped step but the body (TEXT_STEPS), and auto
 *   writes them on body too (BODY_TOKENS);
 * - the page title and site name in auto follow h1 and h2
 *   (TITLE_AUTO_TOKEN, SITE_NAME_AUTO_TOKEN);
 * - no PHP writes a heading size or line height any more.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_typography')]
final class HeadingStepMapDriftTest extends UnitTestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * The owner of the heading map, relative to the repository root.
   */
  private const OWNER = 'themes/apex_theme/css/typography/apex-typography-base.css';

  /**
   * The approved map: heading => type scale step.
   */
  private const MAP = [
    'h1' => '4xl',
    'h2' => '3xl',
    'h3' => '2xl',
    'h4' => 'xl',
    'h5' => 'lg',
    'h6' => 'base',
  ];

  /**
   * The stylesheet declares the approved map and line-height formula.
   */
  public function testTheStylesheetDeclaresTheMap(): void {
    $declared = $this->mapRule((string) file_get_contents($this->root() . '/' . self::OWNER));

    foreach (self::MAP as $heading => $step) {
      $this->assertSame(
        'var(--apex-text-' . $step . ')',
        $declared['--apex-' . $heading . '-font-size'] ?? NULL,
        $heading . ' size',
      );
      $expected = $step === 'base'
        ? 'var(--apex-body-line-height)'
        : 'calc(var(--apex-body-line-height) * var(--apex-leading-' . $step . ') / var(--apex-leading-base))';
      $this->assertSame($expected, $declared['--apex-' . $heading . '-line-height'] ?? NULL, $heading . ' line height');
    }
  }

  /**
   * The reader sees a changed map: the negative control for the test above.
   */
  public function testTheReaderSeesDriftedMap(): void {
    $css = (string) file_get_contents($this->root() . '/' . self::OWNER);
    $drifted = str_replace('--apex-h1-font-size: var(--apex-text-4xl)', '--apex-h1-font-size: var(--apex-text-3xl)', $css);
    $this->assertNotSame($css, $drifted, 'The control could not plant the drift.');

    $this->assertSame('var(--apex-text-4xl)', $this->mapRule($css)['--apex-h1-font-size'] ?? NULL);
    $this->assertSame('var(--apex-text-3xl)', $this->mapRule($drifted)['--apex-h1-font-size'] ?? NULL);
  }

  /**
   * Every mapped step is a step of the scale and has a leading ratio.
   */
  public function testEveryStepIsScaleStep(): void {
    $labels = (new \ReflectionClassConstant(FluidScaleCalculator::class, 'TYPE_LABELS_ABOVE'))->getValue();
    $this->assertIsArray($labels);

    foreach (self::MAP as $heading => $step) {
      $this->assertContains($step, $labels, $heading);
      $this->assertArrayHasKey($step, FluidScaleCalculatorInterface::LEADING, $heading);
    }
  }

  /**
   * Both modes write every mapped step where the map is declared.
   *
   * Fixed mode writes the body once as the owner's size and every other step
   * per breakpoint; auto writes the steps on body as well as .apex-page.
   */
  public function testBothModesWriteEveryMappedStep(): void {
    $textSteps = $this->constant(TypographyInlineCssBuilder::class, 'TEXT_STEPS');
    $bodyTokens = $this->constant(ApexTokenHooks::class, 'BODY_TOKENS');

    foreach (self::MAP as $heading => $step) {
      $this->assertContains('--apex-text-' . $step, $bodyTokens, $heading . ' on body in auto');
      if ($step !== 'base') {
        $this->assertContains($step, $textSteps, $heading . ' in fixed mode');
      }
    }
  }

  /**
   * The page title and site name in auto follow h1 and h2.
   */
  public function testTitleAndSiteNameFollowTheirHeadings(): void {
    $this->assertSame(self::MAP['h1'], $this->constant(ApexTokenHooks::class, 'TITLE_AUTO_TOKEN'));
    $this->assertSame(self::MAP['h2'], $this->constant(ApexTokenHooks::class, 'SITE_NAME_AUTO_TOKEN'));
  }

  /**
   * No PHP writes a heading size or line height: the stylesheet owns them.
   *
   * Control: the same scan finds the heading margin, which PHP still writes.
   */
  public function testNoPhpWritesHeadingVariable(): void {
    $writers = [];
    $margin = 0;
    $base = $this->root() . '/modules/apex';
    $files = self::sourceTreeWalker($base);
    foreach ($files as $file) {
      if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/tests/')) {
        continue;
      }
      $code = (string) file_get_contents($file->getPathname());
      $margin += substr_count($code, "'--apex-heading-margin:'");
      if (preg_match("/'--apex-h[1-6]-(font-size|line-height)|'--apex-'\s*\.\s*\\$\w+\s*\.\s*'-(font-size|line-height)/", $code) === 1) {
        $writers[] = substr($file->getPathname(), strlen($base) + 1);
      }
    }

    $this->assertGreaterThan(0, $margin, 'The scan cannot see a known writer, so its empty result means nothing.');
    $this->assertSame([], $writers);
  }

  /**
   * The declarations of the `body, .apex-page` rule.
   *
   * @param string $css
   *   The stylesheet.
   *
   * @return array<string, string>
   *   Property => value, whitespace collapsed.
   */
  private function mapRule(string $css): array {
    $css = (string) preg_replace('!/\*.*?\*/!s', '', $css);
    $match = [];
    $this->assertSame(1, preg_match('/(?:^|[{}])\s*body,\s*\.apex-page\s*\{([^}]*)\}/', $css, $match), 'One map rule.');

    $declared = [];
    foreach (explode(';', $match[1]) as $declaration) {
      $parts = explode(':', $declaration, 2);
      if (count($parts) !== 2) {
        continue;
      }
      $value = (string) preg_replace('/\s+/', ' ', trim($parts[1]));
      $declared[trim($parts[0])] = str_replace(['( ', ' )'], ['(', ')'], $value);
    }
    return $declared;
  }

  /**
   * A private class constant, read by reflection.
   *
   * @param class-string $class
   *   The class.
   * @param string $name
   *   The constant.
   *
   * @return mixed
   *   Its value.
   */
  private function constant(string $class, string $name): mixed {
    return (new \ReflectionClassConstant($class, $name))->getValue();
  }

  /**
   * The repository root.
   *
   * @return string
   *   Absolute path.
   */
  private function root(): string {
    return self::requireMonorepoRoot();
  }

}
