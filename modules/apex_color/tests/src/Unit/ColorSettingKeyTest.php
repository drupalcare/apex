<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit;

use Drupal\apex_color\ColorSettingKey;
use Drupal\apex_theme_settings\Service\Settings\SettingsKeyPrefix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the `color__{region}_{attribute}` settings-key shape to one owner.
 *
 * The writer, two readers and the schema generator all compose this key, so
 * a divergence does not crash: it produces a saved color that validates
 * against nothing and paints nothing while every gate stays green. That is
 * invisible to PHPCS, PHPStan and behavioral tests, hence this test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ColorSettingKey::class)]
#[Group('apex_color')]
final class ColorSettingKeyTest extends TestCase {

  /**
   * The composed key is prefix + region + separator + attribute.
   */
  public function testTheKeyShapeIsPrefixRegionAttribute(): void {
    self::assertSame(
      'color__header_background',
      ColorSettingKey::build('header', 'background'),
    );
    // A region name containing the separator still composes unambiguously.
    self::assertSame(
      'color__main_container_menu_link_bg_hover',
      ColorSettingKey::build('main_container', 'menu_link_bg_hover'),
    );
  }

  /**
   * The prefix is derived from the suite owner, not restated locally.
   *
   * `apex_{foo}` owns every `{foo}__*` settings key, and SettingsKeyPrefix is
   * where that derivation lives. A hardcoded prefix would let a change to the
   * convention move the ownership check without moving the keys written.
   */
  public function testThePrefixComesFromTheSuiteOwner(): void {
    self::assertSame(
      SettingsKeyPrefix::forModule('apex_color'),
      ColorSettingKey::prefix(),
    );
    self::assertStringStartsWith(
      (string) SettingsKeyPrefix::forModule('apex_color'),
      ColorSettingKey::build('footer', 'text'),
    );
  }

  /**
   * No file under `src/` reintroduces a quoted `color__` literal.
   *
   * Agreeing copies pass every behavioral test, so only checking the source
   * keeps them from coming back. ColorSettingKey itself is not exempt.
   * Docblocks are unaffected: they refer to the shape in backticks, not
   * quotes.
   */
  public function testNoFileUnderSrcDeclaresThePrefixItself(): void {
    $srcDir = dirname(__DIR__, 3) . '/src';
    self::assertDirectoryExists($srcDir);

    $offenders = [];
    $files = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(
        $srcDir,
        \RecursiveDirectoryIterator::SKIP_DOTS,
      ),
    );
    foreach ($files as $file) {
      if ($file->getExtension() !== 'php') {
        continue;
      }
      $contents = file_get_contents($file->getPathname());
      if ($contents === FALSE) {
        continue;
      }
      if (preg_match('/[\'"]color__/', $contents) === 1) {
        $offenders[] = substr($file->getPathname(), strlen($srcDir) + 1);
      }
    }

    self::assertSame(
      [],
      $offenders,
      'These files declare the color__ prefix as a string literal instead '
      . 'of calling ColorSettingKey: ' . implode(', ', $offenders),
    );
  }

}
