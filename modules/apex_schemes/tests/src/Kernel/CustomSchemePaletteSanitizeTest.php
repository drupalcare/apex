<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A custom scheme's swatch colors are hex, whatever its config holds.
 *
 * The picker prints each swatch into `style="background-color: …"`
 * (picker.twig). Twig escapes the value for HTML, not for CSS, so a stored
 * `red;background:url(//x)` would reach the style attribute as a second
 * declaration. CustomColorSchemeProvider::resolvePalette() therefore keeps
 * only '#' plus six hex digits, the check SignatureSchemeProvider uses for
 * its own swatches (HexColorInterface::isStoredHex()).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class CustomSchemePaletteSanitizeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * The injected value.
   */
  private const INJECTED = 'red;background:url(//x)';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * An injected seed color never reaches the picker row.
   */
  public function testAnInjectedSeedColorIsDropped(): void {
    ColorScheme::create([
      'id' => 'seeded',
      'label' => 'Seeded',
      'engine_palette' => [
        'primary' => self::INJECTED,
        'secondary' => '#0ea5e9',
        'accent' => '#f97316',
        'ink_light' => '#f8fafc',
        'ink_dark' => '#0f172a',
      ],
    ])->save();

    $this->assertEveryColorIsHex('seeded');
  }

  /**
   * An injected region color never reaches the picker row either.
   */
  public function testAnInjectedRegionColorIsDropped(): void {
    ColorScheme::create([
      'id' => 'regioned',
      'label' => 'Regioned',
      'regions' => [
        'apex_page' => ['background' => self::INJECTED, 'text' => self::INJECTED],
        'header' => ['background' => self::INJECTED, 'link' => self::INJECTED],
      ],
    ])->save();

    $this->assertEveryColorIsHex('regioned');
  }

  /**
   * Asserts a custom scheme's registry palette holds only hex colors.
   *
   * @param string $id
   *   The custom scheme id.
   */
  private function assertEveryColorIsHex(string $id): void {
    $registry = $this->container->get('apex_schemes.registry');
    $registry->clearCache();
    $scheme = $registry->getScheme('custom:' . $id);
    self::assertIsArray($scheme, 'The custom scheme is not in the registry.');

    $palette = $scheme['palette'] ?? [];
    self::assertIsArray($palette);
    foreach ($palette as $role => $value) {
      self::assertMatchesRegularExpression(
        '/^#[0-9a-fA-F]{6}$/',
        (string) $value,
        sprintf('Swatch "%s" is not a hex color.', $role),
      );
    }
  }

}
