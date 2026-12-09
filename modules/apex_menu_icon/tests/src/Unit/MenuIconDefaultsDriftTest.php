<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Unit;

use Drupal\apex_menu_icon\MenuIconManagerInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the single-source-of-truth contract for icon defaults.
 *
 * The Hook, the settings form, and the install field defaults all derive
 * the per-item icon size/position fallback from the MenuIconManagerInterface
 * constants. The config/install YAML cannot reference PHP, so this test
 * asserts the shipped default_size / default_position equal those constants.
 * If either copy drifts, this fails.
 *
 * @group apex_menu_icon
 * @group apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu_icon')]
#[Group('apex')]
final class MenuIconDefaultsDriftTest extends UnitTestCase {

  /**
   * Returns the decoded config/install settings YAML.
   *
   * @return array<string, mixed>
   *   The decoded settings.
   */
  private function installDefaults(): array {
    $path = dirname(__DIR__, 3)
      . '/config/install/apex_menu_icon.settings.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    self::assertIsArray($decoded);

    return $decoded;
  }

  /**
   * The shipped config/install defaults match the canonical constants.
   */
  public function testInstallDefaultsMatchConstants(): void {
    $defaults = $this->installDefaults();

    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_SIZE,
      $defaults['default_size'],
      'config/install default_size drifted from DEFAULT_ICON_SIZE.',
    );
    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_POSITION,
      $defaults['default_position'],
      'config/install default_position drifted from '
      . 'DEFAULT_ICON_POSITION.',
    );
    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_GAP,
      $defaults['icon_gap'],
      'config/install icon_gap drifted from DEFAULT_ICON_GAP.',
    );
    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ENABLE_TRANSITIONS,
      $defaults['enable_transitions'],
      'config/install enable_transitions drifted from '
      . 'DEFAULT_ENABLE_TRANSITIONS.',
    );
  }

  /**
   * The stylesheet's gap default matches the constant PHP compares against.
   *
   * The rendered default is `--apex-menu-icon-gap: var(--apex-px6)` in
   * `components/icon/icon.css`; PHP needs the same number to decide
   * "unchanged, emit nothing". CSS cannot read a PHP constant, so the two are
   * pinned here. On drift the module would emit an override for a value the
   * owner never changed.
   */
  public function testStylesheetGapDefaultMatchesTheConstant(): void {
    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/components/icon/icon.css',
    );

    $matched = preg_match(
      '/--apex-menu-icon-gap:\s*var\(--apex-px(\d+)\)/',
      $css,
      $m,
    );
    self::assertSame(
      1,
      $matched,
      'icon.css no longer declares --apex-menu-icon-gap as an --apex-pxN '
      . 'token; the drift pin cannot read it and must be updated.',
    );
    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_GAP,
      (int) $m[1],
      'icon.css --apex-menu-icon-gap drifted from DEFAULT_ICON_GAP.',
    );
  }

  /**
   * Every icon position has a label, and every label has a position.
   *
   * `MenuIconManager::getAvailablePositions()` builds options as
   * `$labels[$position] ?? $position`, but PHPStan proves that branch
   * unreachable, so it cannot be the guard. The pairing is asserted in both
   * directions:
   *
   * - a key in `ICON_POSITIONS` with no label renders as the raw machine name;
   * - a label for a key the constant does not carry is never offered, which is
   *   invisible from the return value, so this reads the source.
   *
   * The count control stops a regex that matched nothing agreeing with an
   * emptied constant.
   */
  public function testEveryPositionHasALabelAndEveryLabelHasAPosition(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/src/MenuIconManager.php',
    );

    $matched = preg_match(
      '/\$labels = \[(.*?)\];/s',
      $source,
      $block,
    );
    self::assertSame(
      1,
      $matched,
      'MenuIconManager no longer declares a $labels array literal, so this '
      . 'pin cannot read it. Update the pattern rather than deleting the '
      . 'test -- an unreadable source and an agreeing one look identical '
      . 'from here.',
    );

    preg_match_all("/'([a-z_]+)' =>/", $block[1], $found);
    $labelKeys = $found[1];

    // The control guards the INSTRUMENT only: a scan that read nothing must
    // not be mistaken for agreement. It deliberately does NOT pin the count
    // at three -- an extra label is a real pairing failure and belongs to the
    // comparison below, where the message explains what it means, rather than
    // here where it would be reported as a broken parse.
    self::assertNotSame(
      [],
      $labelKeys,
      'The scan read no label keys at all. That is an unreadable source, not '
      . 'an empty label map, and it would agree with anything.',
    );

    $positions = MenuIconManagerInterface::ICON_POSITIONS;
    sort($positions);
    sort($labelKeys);

    self::assertSame(
      $positions,
      $labelKeys,
      'ICON_POSITIONS and the label map in getAvailablePositions() have '
      . 'stopped agreeing. A position with no label renders as its raw '
      . 'machine name; a label with no position is never offered at all. '
      . 'The `??` fallback in that method cannot catch either -- PHPStan '
      . 'proves it unreachable, which is why this test exists.',
    );
  }

  /**
   * The defaults are declared where a module override can outrank them.
   *
   * A default the owner can change must be losable: these three live in
   * `@layer apex.tokens`, one rank below the `apex.components` layer that
   * ApexMenuIconHooks injects into; in the same layer the setting's effect
   * would depend on stylesheet order. They are scoped to `.apex-menu__icon`,
   * not `:root`, because only the icon span reads them.
   */
  public function testDefaultsAreDeclaredInALosableLayerOnTheComponent(): void {
    $css = (string) file_get_contents(
      dirname(__DIR__, 3) . '/components/icon/icon.css',
    );

    $matched = preg_match(
      '/@layer\s+apex\.tokens\s*\{\s*\.apex-menu__icon\s*\{(.+?)\}/s',
      $css,
      $m,
    );
    self::assertSame(
      1,
      $matched,
      'icon.css must declare its defaults on .apex-menu__icon inside '
      . '@layer apex.tokens.',
    );

    foreach (['size', 'gap', 'transition'] as $property) {
      self::assertStringContainsString(
        '--apex-menu-icon-' . $property . ':',
        $m[1],
        'icon.css moved --apex-menu-icon-' . $property . ' out of the '
        . 'losable apex.tokens block.',
      );
    }

    // Comments are stripped first, because this rule is discussed in the
    // file's own docblocks - and a check that cannot tell prose from a
    // selector fails on the sentence explaining why it exists.
    $code = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    self::assertStringNotContainsString(
      ':root',
      $code,
      'icon.css hoisted a component-private property back to :root '
      . '(rule 35).',
    );
  }

}
