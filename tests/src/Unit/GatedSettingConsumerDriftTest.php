<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every consumer of a gated setting also consults the gate.
 *
 * A setting pair like `width__region_padding_inline_{value,unit}` is gated by
 * `width__region_padding_inline_auto_on`: when auto is on, `apex_width`
 * deliberately does not emit the custom property, so the theme's fluid token
 * rules and the stored value is not in force. A consumer reading the stored
 * value without the gate (as `apex_responsive_image` once did for the `sizes`
 * attribute) describes a layout the page is not using.
 *
 * A source scan rather than a render test: the disagreement is between two
 * modules that never call each other, each individually correct, and the
 * wrong number is plausible (on a default install the stored value and the
 * gate's fallback are both 16).
 *
 * `testTheScanFindsAKnownPositive` feeds the scanner a synthetic offender; if
 * that does not trip, an empty result from the real tree means nothing.
 */
#[Group('apex')]
final class GatedSettingConsumerDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * Trees whose PHP may read theme settings.
   *
   * @var list<string>
   */
  private const ROOTS = [
    'modules/apex/modules',
    'modules/apex_builder/modules',
    'themes',
  ];

  /**
   * Matches `'<family>_auto_on'`.
   */
  private const GATE = "/'([a-z_]+__[a-z_]+)_auto_on'/";

  /**
   * Matches `'<family>_value'` and `'<family>_unit'`.
   */
  private const VALUE = "/'([a-z_]+__[a-z_]+)_(?:value|unit)'/";

  /**
   * The repository root.
   */
  private function repoRoot(): string {
    return self::requireMonorepoRoot();
  }

  /**
   * Collects, per setting family, which extensions read its gate and value.
   *
   * @param list<array{string, string}> $files
   *   Tuples of [extension name, file contents].
   *
   * @return array{gates: array<string, array<string, true>>, values: array<string, array<string, true>>}
   *   The gate readers and value readers, keyed by family then extension.
   */
  private function scan(array $files): array {
    $gates = [];
    $values = [];

    foreach ($files as [$extension, $contents]) {
      if (preg_match_all(self::GATE, $contents, $m) > 0) {
        foreach ($m[1] as $family) {
          $gates[$family][$extension] = TRUE;
        }
      }
      if (preg_match_all(self::VALUE, $contents, $m) > 0) {
        foreach ($m[1] as $family) {
          $values[$family][$extension] = TRUE;
        }
      }
    }

    return ['gates' => $gates, 'values' => $values];
  }

  /**
   * Families where some extension reads the value but never the gate.
   *
   * @param array{gates: array<string, array<string, true>>, values: array<string, array<string, true>>} $scan
   *   The scan result.
   *
   * @return array<string, list<string>>
   *   Offending extensions, keyed by setting family.
   */
  private function offenders(array $scan): array {
    $out = [];

    foreach (array_keys($scan['gates']) as $family) {
      $readers = array_keys($scan['values'][$family] ?? []);
      $aware = $scan['gates'][$family] ?? [];
      $missing = array_values(array_filter(
        $readers,
        static fn (string $e): bool => !isset($aware[$e]),
      ));
      if ($missing !== []) {
        $out[$family] = $missing;
      }
    }

    return $out;
  }

  /**
   * The control: a synthetic offender must be detected.
   *
   * Otherwise "no offenders" and "the scanner is broken" are the same output.
   */
  public function testTheScanFindsAKnownPositive(): void {
    $scan = $this->scan([
      ['owning_module', "'demo__thing_auto_on' 'demo__thing_value'"],
      ['other_module', "'demo__thing_value'"],
    ]);

    $this->assertSame(
      ['demo__thing' => ['other_module']],
      $this->offenders($scan),
      'The scanner failed to flag a module that reads a gated value without '
      . 'ever naming its gate. Every other result in this class is therefore '
      . 'meaningless.',
    );
  }

  /**
   * The negative control: an aware consumer is not flagged.
   */
  public function testAnAwareConsumerIsNotFlagged(): void {
    $scan = $this->scan([
      ['owning_module', "'demo__thing_auto_on' 'demo__thing_value'"],
      ['other_module', "'demo__thing_auto_on' 'demo__thing_value'"],
    ]);

    $this->assertSame([], $this->offenders($scan));
  }

  /**
   * No shipped extension reads a gated value without consulting its gate.
   */
  public function testEveryConsumerOfAGatedValueReadsItsGate(): void {
    $files = [];
    $root = $this->repoRoot();

    foreach (self::ROOTS as $relative) {
      $base = $root . '/' . $relative;
      if (!is_dir($base)) {
        continue;
      }
      $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
      );
      foreach ($iterator as $file) {
        if (!$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (!preg_match('/\.(php|theme|module)$/', $path)) {
          continue;
        }
        $trimmed = substr($path, strlen($root) + 1);
        $parts = explode('/', $trimmed);
        // modules/<suite>/modules/<extension>/... or themes/<extension>/...
        $extension = $parts[0] === 'themes' ? ($parts[1] ?? '?') : ($parts[3] ?? '?');
        $files[] = [$extension, (string) file_get_contents($path)];
      }
    }

    // Control on the corpus itself: a run that read nothing would pass.
    $this->assertGreaterThan(
      200,
      count($files),
      sprintf('Only %d files were scanned, so this test graded almost '
        . 'nothing. Check the ROOTS paths.', count($files)),
    );

    $scan = $this->scan($files);
    $this->assertNotSame(
      [],
      $scan['gates'],
      'No `*_auto_on` gate was found anywhere, so the pattern is wrong and a '
      . 'pass here describes this test rather than the code.',
    );

    $offenders = $this->offenders($scan);
    $message = '';
    foreach ($offenders as $family => $extensions) {
      $message .= sprintf(
        "\n  %s: read by %s, which never consults %s_auto_on",
        $family,
        implode(', ', $extensions),
        $family,
      );
    }

    $this->assertSame([], $offenders, sprintf(
      "%d setting family(ies) are read by an extension that ignores the gate:%s\n\n"
      . 'When the gate is on, the owning module deliberately does not apply '
      . 'the stored value, so a second consumer that reads it anyway is '
      . 'describing a state the page is not in. Consult the gate and fall '
      . 'back to the same default the owner falls back to.',
      count($offenders),
      $message,
    ));
  }

}
