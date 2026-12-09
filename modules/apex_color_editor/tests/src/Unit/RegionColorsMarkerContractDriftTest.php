<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color_editor\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the `region-colors` marker across a MODULE boundary.
 *
 * **A cross-module contract with nothing comparing its two ends.** The chain,
 * read end to end rather than inferred from the shared word:
 *
 * 1. `apex_color`'s `ApexColorHooks::…` passes `marker: 'region-colors'` to
 *    `ApexCssFileManager::pin()`.
 * 2. `ApexCssFileManager.php:257` turns that into
 *    `$css[$key]['attributes']['data-apex-generated'] = $marker`, so the
 *    stylesheet renders as
 *    `<link rel="stylesheet" data-apex-generated="region-colors">`.
 * 3. `apex_color_editor`'s `live-editor.js` finds that link by the selector
 *    `link[rel="stylesheet"][data-apex-generated="region-colors"]` and swaps
 *    it for the freshly generated one after a save.
 *
 * **Two modules, two hand-typed copies of one string, and nothing bridges
 * them** — the marker is not passed through `drupalSettings`, so the JS cannot
 * derive it.
 *
 * **What breaks, and why it is the worst kind of silent.** Rename the marker in
 * `apex_color` and `swapRegionColorsLink()` matches nothing. The save still
 * succeeds, the server still writes correct CSS, the UI still says it worked —
 * and the page goes on painting the **old** colors until a full reload. This
 * module is a *live* editor; showing the change immediately is the entire
 * feature. It would look like a caching problem for a long time.
 *
 * **The JS already knows this matters.** `live-editor.js` carries the comment
 * *"The replacement has to be findable by the same selector, or the next save
 * leaves two sheets painting."* — the author understood the constraint and had
 * no way to enforce it across the boundary. This test is that enforcement.
 *
 * **Why a source-reading test rather than a constant.** The producer could hold
 * the marker in a PHP constant, but the consumer is JavaScript and cannot read
 * one. Removing the duplication properly means shipping the marker through
 * `drupalSettings` and having the JS derive it — a runtime change in two
 * modules, filed as a DEFER with that design named. Until then the copies are
 * structural, so they are pinned. Reading the two files is the only instrument
 * that can see both ends.
 *
 * @group apex_color_editor
 */
#[Group('apex_color_editor')]
final class RegionColorsMarkerContractDriftTest extends TestCase {

  /**
   * The attribute `ApexCssFileManager` writes onto a pinned stylesheet.
   */
  private const ATTRIBUTE = 'data-apex-generated';

  /**
   * The producer and the consumer name the same marker.
   */
  public function testTheProducerAndConsumerAgreeOnTheMarker(): void {
    $produced = $this->producedMarkers();
    $consumed = $this->consumedMarkers();

    $this->assertNotEmpty(
      $produced,
      'apex_color still pins a stylesheet with a marker. If this is empty the '
      . 'pattern is wrong, not the codebase — every assertion below would '
      . 'then pass by comparing nothing.',
    );
    $this->assertNotEmpty(
      $consumed,
      'live-editor.js still queries for a marked stylesheet.',
    );

    foreach ($consumed as $marker) {
      $this->assertContains(
        $marker,
        $produced,
        "live-editor.js looks for a stylesheet marked '" . $marker . "', but "
        . 'apex_color does not pin one with that marker. The editor will find '
        . 'nothing to swap: the save succeeds and the page keeps painting the '
        . 'old colors until a full reload.',
      );
    }
  }

  /**
   * The attribute name itself still matches on both sides.
   *
   * The marker is only half the selector. `ApexCssFileManager` owns the
   * attribute name, and the JS hard-codes it; renaming it there would break
   * the same feature the same silent way.
   */
  public function testTheAttributeNameMatchesOnBothSides(): void {
    $manager = $this->read(
      dirname(__DIR__, 5) . '/src/Service/Css/ApexCssFileManager.php',
    );
    $this->assertStringContainsString(
      "'" . self::ATTRIBUTE . "'",
      $manager,
      'ApexCssFileManager no longer writes ' . self::ATTRIBUTE . '. The JS '
      . 'selector in live-editor.js still expects it.',
    );

    $this->assertStringContainsString(
      self::ATTRIBUTE,
      $this->editorJs(),
      'live-editor.js no longer queries ' . self::ATTRIBUTE . '.',
    );
  }

  /**
   * Returns every marker `apex_color` pins a stylesheet with.
   *
   * @return list<string>
   *   Marker strings.
   */
  private function producedMarkers(): array {
    $source = $this->read(
      dirname(__DIR__, 4) . '/apex_color/src/Hook/ApexColorHooks.php',
    );
    preg_match_all("/marker:\s*'([^']+)'/", $source, $matches);

    return array_values(array_unique($matches[1] ?? []));
  }

  /**
   * Returns every marker `live-editor.js` selects a stylesheet by.
   *
   * @return list<string>
   *   Marker strings.
   */
  private function consumedMarkers(): array {
    preg_match_all(
      '/' . preg_quote(self::ATTRIBUTE, '/') . '="([^"]+)"/',
      $this->editorJs(),
      $matches,
    );

    return array_values(array_unique($matches[1] ?? []));
  }

  /**
   * Returns the live editor's JavaScript source.
   *
   * @return string
   *   File contents.
   */
  private function editorJs(): string {
    return $this->read(dirname(__DIR__, 3) . '/js/live-editor.js');
  }

  /**
   * Reads a file, failing loudly when it is not where it is expected.
   *
   * A path that has moved would otherwise make every assertion in this class
   * pass against an empty string — the silent-pass shape this suite keeps
   * finding.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path, 'Expected file at ' . $path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    $this->assertNotSame('', $contents, $path . ' is empty.');

    return $contents;
  }

}
