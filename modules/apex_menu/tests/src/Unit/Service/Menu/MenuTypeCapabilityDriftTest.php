<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit\Service\Menu;

use Drupal\apex_menu\Service\Menu\MenuTypeManager;
use Drupal\apex_menu\Service\Menu\MenuTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the menu-type capability map to the CSS that actually implements it.
 *
 * The block form hides a setting when the selected menu type lacks its
 * capability. That is only honest while the map matches reality: claiming a
 * capability shows a control that does nothing, and dropping one hides a
 * control that works. Both are silent, so the two alignment/expand-direction
 * capabilities are checked against the stylesheets that consume the emitted
 * `apex-menu--align-*` / `apex-menu--expand-*` classes.
 *
 * @group apex_menu
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_menu')]
final class MenuTypeCapabilityDriftTest extends TestCase {

  /**
   * The stylesheets that implement each menu type, relative to the module.
   *
   * @var array<string, list<string>>
   */
  private const TYPE_STYLESHEETS = [
    'basic' => ['css/theme/apex-menu-basic.css'],
    'standard' => [
      'css/theme/apex-menu-standard.css',
      'css/breakpoints/standard',
    ],
    'sidebar' => [
      'css/theme/apex-menu-side-base.css',
      'css/breakpoints/sidebar',
    ],
    'mega' => [
      'css/theme/apex-menu-mega.css',
      'css/breakpoints/mega',
    ],
  ];

  /**
   * A declared capability is implemented, and an undeclared one is not.
   *
   * @param string $capability
   *   The capability under test.
   * @param string $classFragment
   *   The CSS class fragment its rules must use.
   */
  #[DataProvider('cssBackedCapabilities')]
  public function testCapabilityMatchesTheCss(
    string $capability,
    string $classFragment,
  ): void {
    $manager = new MenuTypeManager();
    $manager->setStringTranslation(
      $this->createMock(TranslationInterface::class),
    );

    foreach ($manager->getTypeCapabilities() as $type => $capabilities) {
      $declared = in_array($capability, $capabilities, TRUE);
      $implemented = $this->cssImplements($type, $classFragment);

      self::assertSame(
        $implemented,
        $declared,
        sprintf(
          '%s declares %s = %s, but its CSS %s rules for %s.',
          $type,
          $capability,
          $declared ? 'yes' : 'no',
          $implemented ? 'has' : 'has no',
          $classFragment,
        ),
      );
    }
  }

  /**
   * The capabilities whose truth is readable from CSS.
   *
   * @return list<array{0: string, 1: string}>
   *   Capability name and the class fragment implementing it.
   */
  public static function cssBackedCapabilities(): array {
    return [
      [MenuTypeManagerInterface::CAP_ALIGNMENT, 'apex-menu--align-'],
      [
        MenuTypeManagerInterface::CAP_EXPAND_DIRECTION,
        'apex-menu--expand-',
      ],
    ];
  }

  /**
   * Whether a menu type's stylesheets contain rules for a class fragment.
   *
   * @param string $type
   *   The menu type ID.
   * @param string $classFragment
   *   The CSS class fragment to look for.
   *
   * @return bool
   *   TRUE when at least one of the type's stylesheets uses the fragment.
   */
  private function cssImplements(string $type, string $classFragment): bool {
    $moduleRoot = dirname(__DIR__, 5);

    foreach (self::TYPE_STYLESHEETS[$type] as $path) {
      $full = $moduleRoot . '/' . $path;
      $files = is_dir($full) ? glob($full . '/*.css') : [$full];

      foreach ($files ?: [] as $file) {
        if (!is_file($file)) {
          continue;
        }
        $css = (string) file_get_contents($file);
        // Only a selector counts; a mention in a comment does not.
        if (preg_match('/^[^\/\n]*\.' . preg_quote($classFragment, '/') . '/m', $css) === 1) {
          return TRUE;
        }
      }
    }

    return FALSE;
  }

}
