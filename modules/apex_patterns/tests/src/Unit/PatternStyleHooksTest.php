<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_patterns\Hook\PatternStyleHooks;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\paragraphs\ParagraphInterface;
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
   * The library discovery stub knows the libraries apex_patterns.libraries.yml
   * declares, plus $generated: the names PatternLibraryHooks would build from
   * variant and tier files (none exist before batch 1 moves a family).
   *
   * @param string|null $classes
   *   The authored class string.
   * @param bool $apexTheme
   *   Whether the active theme is an APEX theme.
   * @param list<string> $generated
   *   Extra apex_patterns library names that exist.
   *
   * @return string[]
   *   The libraries the hook attached, in order.
   */
  private function attached(?string $classes, bool $apexTheme = TRUE, array $generated = []): array {
    $field = $this->createStub(FieldItemListInterface::class);
    $field->method('isEmpty')->willReturn($classes === NULL || $classes === '');
    $field->method('__get')->willReturnMap([['value', $classes]]);
    $paragraph = $this->createStub(ParagraphInterface::class);
    $paragraph->method('hasField')->willReturnCallback(
      static fn (string $name): bool => $name === 'pb_display_css_classes',
    );
    $paragraph->method('get')->willReturn($field);
    $variables = ['paragraph' => $paragraph];
    $themeDetection = $this->createStub(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn($apexTheme);
    $known = array_merge(array_keys($this->declaredLibraries()), $generated);
    $discovery = $this->createStub(LibraryDiscoveryInterface::class);
    $discovery->method('getLibraryByName')->willReturnCallback(
      static fn (string $extension, string $name): array|false => $extension === 'apex_patterns' && in_array($name, $known, TRUE)
        ? ['css' => []]
        : FALSE,
    );
    (new PatternStyleHooks(
      $this->createStub(ModuleHandlerInterface::class),
      $themeDetection,
      $discovery,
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
    $this->assertNotSame([], $this->attached('pb-sl pb-sl-two-col'));
    $this->assertSame([], $this->attached('pb-sl pb-sl-two-col', FALSE));
  }

  /**
   * A family class pulls base and its own file, and nothing else.
   */
  public function testOnlyThePlacedFamilyIsAttached(): void {
    $this->assertSame(
      ['apex_patterns/pb-sl-base', 'apex_patterns/pb-sl-two-col'],
      $this->attached('pb-sl pb-sl-two-col'),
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
   * The libraries apex_patterns.libraries.yml declares, keyed by name.
   *
   * @return array<string, mixed>
   *   The decoded YAML.
   */
  private function declaredLibraries(): array {
    // tests/src/Unit -> tests/src -> tests -> apex_patterns.
    $path = dirname(__DIR__, 3) . '/apex_patterns.libraries.yml';
    $this->assertFileExists($path);
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->assertIsArray($decoded);
    return $decoded;
  }

  /**
   * A variant token attaches base, its family's tiers and its own tiers.
   *
   * Order matters only through the libraries' own dependencies and `after:`
   * keys (PatternLibraryHooks), but the set must be exact: a missing tier
   * file drops rules silently, an extra one loads CSS the page never shows.
   */
  public function testVariantTokenAttachesFamilyVariantAndTheirTiers(): void {
    $generated = ['pb-sl-cards--trio', 'pb-sl-cards.t3', 'pb-sl-cards.t5', 'pb-sl-cards--trio.t4', 'pb-sl-cards--spine'];
    $this->assertSame(
      [
        'apex_patterns/pb-sl-base',
        'apex_patterns/pb-sl-cards',
        'apex_patterns/pb-sl-cards.t3',
        'apex_patterns/pb-sl-cards.t5',
        'apex_patterns/pb-sl-cards--trio',
        'apex_patterns/pb-sl-cards--trio.t4',
      ],
      $this->attached('pb-sl pb-sl-cards pb-sl-cards--trio', TRUE, $generated),
      'Another variant of the same family (spine) must not be attached.',
    );
  }

  /**
   * A variant with no file of its own (D5) attaches its family alone.
   */
  public function testVariantWithoutFileAttachesFamilyOnly(): void {
    $this->assertSame(
      ['apex_patterns/pb-sl-base', 'apex_patterns/pb-sl-widget'],
      $this->attached('pb-sl pb-sl-widget--counter'),
    );
  }

  /**
   * A missing tier is a gap, not an end: the tiers above it are attached.
   *
   * Plan 3.2: the split can leave a tier empty below a higher tier of the
   * same kind, so the lookup asks every tier up to the maximum. The token is
   * variant-only (no family token), which must still attach every family
   * tier.
   */
  public function testTierLookupSkipsGap(): void {
    $this->assertSame(
      [
        'apex_patterns/pb-sl-base',
        'apex_patterns/pb-sl-cards',
        'apex_patterns/pb-sl-cards.t5',
        'apex_patterns/pb-sl-cards--trio.t4',
      ],
      $this->attached('pb-sl-cards--trio', TRUE, ['pb-sl-cards.t5', 'pb-sl-cards--trio.t4']),
    );
  }

  /**
   * 📐 NO HAND LIST. Every family file on disk is reached through discovery.
   *
   * Replaces the pin on FAMILIES_WITH_CSS (removed 2026-12-12, plan "one
   * style file per APEX pattern" 3.3): the list stopped existing, so its job
   * moved to library discovery and to PatternCssPerPatternDriftTest. What
   * stays pinned here: a family file with a declared library is attached by
   * its family token, and the hand list does not come back.
   */
  public function testEveryFamilyFileIsAttachedByItsToken(): void {
    $this->assertFalse(
      (new \ReflectionClass(PatternStyleHooks::class))->hasConstant('FAMILIES_WITH_CSS'),
      'The hand list of families must not come back; library discovery answers.',
    );
    $dir = dirname(__DIR__, 3) . '/css';
    $this->assertDirectoryExists($dir);
    $declared = $this->declaredLibraries();
    $checked = 0;
    foreach (glob($dir . '/pb-sl-*.css') ?: [] as $path) {
      $name = basename($path, '.css');
      if ($name === 'pb-sl-base' || str_contains($name, '.')) {
        continue;
      }
      $this->assertArrayHasKey($name, $declared, "$name.css has no library in apex_patterns.libraries.yml.");
      $this->assertContains('apex_patterns/' . $name, $this->attached('pb-sl ' . $name));
      $checked++;
    }
    $this->assertGreaterThan(0, $checked, 'The scan must reach the family files.');
  }

}
