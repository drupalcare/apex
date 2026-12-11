<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_patterns\Hook\PatternStyleHooks;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A paragraph pulls only the families it actually places.
 *
 * WHY THIS TEST EXISTS. Until 2026-09-22 there was ONE library holding the
 * whole design layer, and this hook attached it on the first `pb-sl` token it
 * saw. A page carrying nothing but a two-column widget therefore downloaded
 * the carousel, the slideshow, the 3D ring, fifteen shapes and the accordion.
 * The hook had no test at all, which is why the behavior could be rewritten
 * without anything going red.
 *
 * ⚠ THE FAILURE MODE IS SILENT IN BOTH DIRECTIONS. Drupal does not throw on an
 * undefined library -- it logs and renders on -- so attaching
 * `apex_patterns/pb-sl-two-col`, which does not exist, produces an unstyled
 * page and no error a visitor or a gate would notice. And forgetting to attach
 * a family that DOES exist produces exactly the same unstyled page. Neither is
 * visible without a test that names the expected libraries.
 */
#[Group('apex_patterns')]
final class PatternStyleHooksTest extends UnitTestCase {

  /**
   * Runs the hook against a paragraph carrying one class string.
   *
   * @return string[]
   *   The libraries the hook attached, in order.
   */
  private function attached(?string $classes, bool $apexTheme = TRUE): array {
    $paragraph = new class($classes) {

      /**
       * Holds the class string the stub paragraph reports.
       */
      public function __construct(private readonly ?string $classes) {}

      /**
       * Reports the one field the hook reads.
       */
      public function hasField(string $name): bool {
        return $name === 'pb_display_css_classes';
      }

      /**
       * Returns a stub field item list holding the class string.
       */
      public function get(string $name): object {
        return new class($this->classes) {

          /**
           * Holds the field value.
           */
          public function __construct(public readonly ?string $value) {}

          /**
           * Reports whether the field holds no classes.
           */
          public function isEmpty(): bool {
            return $this->value === NULL || $this->value === '';
          }

        };
      }

    };
    $variables = ['paragraph' => $paragraph];
    $themeDetection = $this->createStub(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn($apexTheme);
    (new PatternStyleHooks(
      $this->createStub(ModuleHandlerInterface::class),
      $themeDetection,
    ))->preprocessParagraph($variables);
    return $variables['#attached']['library'] ?? [];
  }

  /**
   * Under a non-APEX theme the hook attaches nothing (rule 12b).
   *
   * Positive control: the same class string attaches libraries under an APEX
   * theme, so the empty answer can only come from the theme switch.
   */
  public function testUnderNonApexThemeNothingIsAttached(): void {
    $this->assertNotSame([], $this->attached('pb-sl pb-sl-split'));
    $this->assertSame([], $this->attached('pb-sl pb-sl-split', FALSE));
  }

  /**
   * A family class pulls base and its own file, and nothing else.
   */
  public function testOnlyThePlacedFamilyIsAttached(): void {
    $this->assertSame(
      ['apex_patterns/pb-sl-base', 'apex_patterns/pb-sl-split'],
      $this->attached('pb-sl pb-sl-split'),
      'A two-column widget must not drag the carousel and the shapes with it.',
    );
  }

  /**
   * THE REGRESSION THIS REPLACES. The whole design layer is never attached.
   */
  public function testTheMonolithicLibraryIsNeverAttached(): void {
    foreach (['pb-sl', 'pb-sl pb-sl-cards', 'pb-sl pb-sl-grid--tasks'] as $classes) {
      $this->assertNotContains(
        'apex_author/widgets',
        $this->attached($classes),
        "The one-file library must not come back for '$classes'.",
      );
    }
  }

  /**
   * A modifier belongs to its block, and a hyphenated family keeps its name.
   */
  public function testFamilyIsReadBeforeTheModifierNotTheFirstHyphen(): void {
    $this->assertContains('apex_patterns/pb-sl-grid',
      $this->attached('pb-sl pb-sl-grid--tasks'));
    $this->assertContains('apex_patterns/pb-sl-shape',
      $this->attached('pb-sl pb-sl-grid--shaped pb-sl-shape--circle'));
    // `carousel-3d` is ONE family whose name carries a hyphen: splitting on the
    // first `-` would ask for `apex_patterns/pb-sl-carousel`, a different
    // family that really exists -- so this would load the wrong stylesheet
    // rather than none, which is the harder kind to notice.
    $this->assertContains('apex_patterns/pb-sl-carousel-3d',
      $this->attached('pb-sl pb-sl-carousel-3d'));
    $this->assertNotContains('apex_patterns/pb-sl-carousel',
      $this->attached('pb-sl pb-sl-carousel-3d'));
  }

  /**
   * Several families on one paragraph each attach once.
   */
  public function testEachFamilyAttachesOnceAndBaseIsNotRepeated(): void {
    $got = $this->attached('pb-sl pb-sl-cards pb-sl-cards--trio pb-sl-shape--oval');
    $this->assertSame($got, array_values(array_unique($got)), 'No duplicates.');
    $this->assertContains('apex_patterns/pb-sl-cards', $got);
    $this->assertContains('apex_patterns/pb-sl-shape', $got);
  }

  /**
   * A family with no stylesheet attaches base and asks for nothing missing.
   *
   * ⚠ THE SUBJECT MOVED 2026-09-23, AND THE PIN WAS NOT DELETED. This method
   * used to assert on `pb-sl-two-col`, chosen because that family had no CSS.
   * Writing `pb-sl-two-col.css` spent the pin: the hook then correctly attached
   * the new library and this went red on a CHANGE THAT WAS CORRECT. A test
   * asserting a state that has since been fixed becomes an inverted pin --
   * re-aimed at a family that is still genuinely unstyled -- rather than a
   * deletion, because the guarantee it protects has not gone anywhere.
   *
   * `alert` was the subject until it gained a stylesheet; the subject is now
   * `empty-state`, a class token the registry uses (data/patterns.json) that
   * has no css/pb-sl-empty-state.css. When it gains CSS, move this to another
   * registry class with no stylesheet rather than removing the method.
   *
   * 📐 And note the class, not the family id: the hook reads the CLASS token,
   * and for five families the two differ (`image-grid` wears `pb-sl-gallery`,
   * `views` wears `pb-sl-listing`). `empty-state` is one where they agree.
   */
  public function testFamilyWithoutCssDoesNotAttachMissingLibrary(): void {
    $got = $this->attached('pb-sl pb-sl-empty-state pb-sl-empty-state--wide');
    $this->assertSame(['apex_patterns/pb-sl-base'], $got,
      'An undefined library is logged and ignored by Drupal, so asking for one '
      . 'renders an unstyled page with nothing saying why.');
  }

  /**
   * The bare marker attaches base alone.
   */
  public function testBareMarkerAttachesBaseOnly(): void {
    $this->assertSame(['apex_patterns/pb-sl-base'], $this->attached('pb-sl'));
  }

  /**
   * A class that merely looks like the namespace attaches nothing.
   */
  public function testLookalikeClassAttachesNothing(): void {
    $this->assertSame([], $this->attached('not-pb-sl-widget'));
    $this->assertSame([], $this->attached('pb-slideshow__stage'));
    $this->assertSame([], $this->attached(''));
    $this->assertSame([], $this->attached(NULL));
  }

  /**
   * 📐 THE DRIFT TEST. The list in the hook IS the set of files on disk.
   *
   * Without this, adding `pb-sl-gallery.css` and forgetting to list it ships a
   * family that never loads, and deleting a file leaves the hook asking for a
   * library that no longer exists. Both render an unstyled page in silence.
   */
  public function testTheFamilyListMatchesTheStylesheetsOnDisk(): void {
    // tests/src/Unit -> tests/src -> tests -> apex_author. Three, not four:
    // four lands on the repository root and the test fails on a directory that
    // was never going to exist.
    $dir = dirname(__DIR__, 3) . '/css';
    $this->assertDirectoryExists($dir);

    $onDisk = [];
    foreach (glob($dir . '/pb-sl-*.css') ?: [] as $path) {
      $name = basename($path, '.css');
      $family = substr($name, strlen('pb-sl-'));
      if ($family !== 'base') {
        $onDisk[] = $family;
      }
    }
    sort($onDisk);

    $reflection = new \ReflectionClass(PatternStyleHooks::class);
    $declared = $reflection->getConstant('FAMILIES_WITH_CSS');
    $this->assertIsArray($declared);
    sort($declared);

    $this->assertSame($onDisk, $declared,
      'FAMILIES_WITH_CSS must name exactly the pb-sl-*.css files that exist.');
  }

}
