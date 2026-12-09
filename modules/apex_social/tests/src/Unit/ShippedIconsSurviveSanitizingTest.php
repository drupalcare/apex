<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Unit;

use Drupal\apex\Service\Security\SvgSanitizer;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The 17 shipped social icons survive the PARENT's SVG sanitizer intact.
 *
 * All 17 shipped icons carry a `style` attribute using exactly four
 * properties (`fill`, `fill-opacity`, `fill-rule`, `stroke`) that
 * `SvgSanitizer::ALLOWED_STYLE_PROPERTIES` in `modules/apex` must keep
 * allowing. Tightening it strips the declarations silently and returns valid
 * SVG.
 *
 * The control is a hostile icon: a sanitizer that returned its input
 * unchanged would otherwise pass.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_social')]
final class ShippedIconsSurviveSanitizingTest extends TestCase {

  /**
   * Every shipped icon survives, keeping every style property it declares.
   */
  public function testEveryShippedIconSurvivesWithItsStyleIntact(): void {
    $sanitizer = new SvgSanitizer(new NullLogger());
    $icons = $this->shippedIcons();

    // Control: an empty parse would make the loop vacuous.
    self::assertGreaterThanOrEqual(
      17,
      count($icons),
      'Fewer shipped icons were parsed than the module ships, so this run '
      . 'graded a smaller set than it reports.',
    );

    $casualties = [];
    foreach ($icons as $id => $svg) {
      $clean = $sanitizer->sanitize($svg);

      if (trim($clean) === '') {
        $casualties[] = $id . ': rejected outright';
        continue;
      }

      foreach ($this->stylePropertiesIn($svg) as $property) {
        if (!str_contains($clean, $property)) {
          $casualties[] = sprintf('%s: lost style property "%s"', $id, $property);
        }
      }
    }

    self::assertSame(
      [],
      $casualties,
      "A shipped social icon does not survive the parent's sanitizer. The\n"
      . "strip is SILENT — valid SVG comes back, nothing errors, nothing logs,\n"
      . "and the icons simply stop being styled on every site.\n"
      . implode("\n", $casualties),
    );
  }

  /**
   * Every property the icons rely on is still on the parent's allowlist.
   *
   * Names the allowlist directly, so a failure points at the file to change.
   */
  public function testTheParentStillAllowsEveryPropertyTheIconsUse(): void {
    $used = [];
    foreach ($this->shippedIcons() as $svg) {
      foreach ($this->stylePropertiesIn($svg) as $property) {
        $used[$property] = TRUE;
      }
    }
    self::assertNotEmpty($used, 'No style properties were parsed at all.');

    $sanitizer = new SvgSanitizer(new NullLogger());
    foreach (array_keys($used) as $property) {
      $probe = sprintf(
        '<svg viewBox="0 0 1 1"><path d="M0 0h1v1H0z" style="%s:red"/></svg>',
        $property,
      );
      self::assertStringContainsString(
        $property,
        $sanitizer->sanitize($probe),
        sprintf(
          'SvgSanitizer no longer allows "%s", which the shipped social icons '
          . 'use. Restore it in ALLOWED_STYLE_PROPERTIES or re-author the '
          . 'icons — this is apex_social paying for a parent decision.',
          $property,
        ),
      );
    }
  }

  /**
   * A hostile icon is still rejected — the control for both tests above.
   */
  public function testTheSanitizerIsNotAPassthrough(): void {
    $sanitizer = new SvgSanitizer(new NullLogger());

    // The exact shape SvgSanitizer's docblock records as the measured attack.
    $hostile = '<svg viewBox="0 0 1 1"><rect width="1" height="1" '
      . 'style="position:fixed;inset:0"/></svg>';
    $clean = $sanitizer->sanitize($hostile);

    self::assertStringNotContainsString('position', $clean);
    self::assertStringNotContainsString('inset', $clean);
  }

  /**
   * The icons as shipped, keyed by platform id.
   *
   * Read from `config/platforms.yml`, as `PlatformRegistry.php:92` does. That
   * file ships with the code, not Drupal config storage, so the non-custom
   * icon path is trusted at render time.
   *
   * @return array<string, string>
   *   Platform id => raw SVG markup.
   */
  private function shippedIcons(): array {
    $file = dirname(__DIR__, 3) . '/config/platforms.yml';
    self::assertFileExists($file);

    $data = Yaml::decode((string) file_get_contents($file));
    $icons = [];
    foreach (($data['platforms'] ?? $data) as $id => $platform) {
      if (is_array($platform) && isset($platform['icon']) && is_string($platform['icon'])) {
        $icons[(string) $id] = $platform['icon'];
      }
    }

    return $icons;
  }

  /**
   * The distinct CSS property names inside an SVG's `style` attributes.
   *
   * @param string $svg
   *   Raw SVG markup.
   *
   * @return list<string>
   *   Property names, deduplicated.
   */
  private function stylePropertiesIn(string $svg): array {
    $properties = [];
    preg_match_all('/style="([^"]*)"/', $svg, $matches);
    foreach ($matches[1] as $declarations) {
      foreach (explode(';', $declarations) as $declaration) {
        if (str_contains($declaration, ':')) {
          $properties[] = trim(explode(':', $declaration)[0]);
        }
      }
    }

    return array_values(array_unique(array_filter($properties)));
  }

}
