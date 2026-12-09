<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_icon\Unit;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_menu_icon\MenuIconManager;
use Drupal\apex_menu_icon\MenuIconManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the menu-icon data derivation (size/position/color) logic.
 *
 * Covers everything the SVG sanitizer delegation does not: the height/width
 * resolution with the legacy `size` fallback, integer coercion, the default
 * position, the color guard, and the NULL gates (menu not opted in, no SVG,
 * or an SVG the sanitizer strips to empty).
 *
 * The opt-in lives in ::buildIcon() so no caller can reach a payload without
 * it; it is asserted here as well as in the Functional class.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuIconManager::class)]
#[Group('apex_menu_icon')]
final class MenuIconManagerTest extends UnitTestCase {

  /**
   * A fully specified icon derives every field verbatim.
   */
  public function testFullIconDataIsDerived(): void {
    $result = $this->getIconData([
      'svg' => '<svg>x</svg>',
      'position' => 'after',
      'height' => 32,
      'width' => 24,
      'color' => '#ff0000',
    ]);

    $this->assertSame(
      [
        'svg' => '<svg>x</svg>',
        'position' => 'after',
        'height' => 32,
        'width' => 24,
        'color' => '#ff0000',
      ],
      $result,
    );
  }

  /**
   * Unspecified position/size/color fall back to the defaults.
   */
  public function testDefaultsAreApplied(): void {
    $result = $this->getIconData(['svg' => '<svg/>']);

    // DEFAULT_ICON_POSITION = 'before', DEFAULT_ICON_SIZE = 16, color ''.
    $this->assertSame(
      [
        'svg' => '<svg/>',
        'position' => 'before',
        'height' => 16,
        'width' => 16,
        'color' => '',
      ],
      $result,
    );
  }

  /**
   * The legacy `size` key feeds both height and width when neither is set.
   */
  public function testLegacySizeFallsBackToBothDimensions(): void {
    $result = $this->getIconData(['svg' => '<svg/>', 'size' => 48]);

    $this->assertSame(48, $result['height']);
    $this->assertSame(48, $result['width']);
  }

  /**
   * An explicit height wins; width still falls back to the legacy size.
   */
  public function testHeightWinsWidthFallsBackToSize(): void {
    $result = $this->getIconData([
      'svg' => '<svg/>',
      'height' => 20,
      'size' => 48,
    ]);

    $this->assertSame(20, $result['height']);
    $this->assertSame(48, $result['width']);
  }

  /**
   * String dimensions are coerced to integers.
   */
  public function testStringDimensionsAreCastToInt(): void {
    $result = $this->getIconData(['svg' => '<svg/>', 'height' => '28']);

    $this->assertSame(28, $result['height']);
    $this->assertSame(16, $result['width']);
  }

  /**
   * An empty SVG value yields NULL (no icon).
   */
  public function testEmptySvgReturnsNull(): void {
    $this->assertNull($this->getIconData(['position' => 'after']));
  }

  /**
   * An SVG the sanitizer reduces to empty yields NULL.
   */
  public function testSanitizerStrippedSvgReturnsNull(): void {
    $this->assertNull(
      $this->getIconData(['svg' => '<script>evil()</script>'], stripSvg: TRUE),
    );
  }

  /**
   * A menu that is not opted in yields NULL, however complete the payload.
   *
   * The gate is the module's whole product story — the install file ships
   * `enabled_menus` empty and the menu edit form documents un-ticking as
   * hiding icons without deleting them. It has to be checked on the way to
   * the payload, not by whoever happens to call.
   */
  public function testMenuThatIsNotOptedInReturnsNull(): void {
    $this->assertNull(
      $this->getIconData(['svg' => '<svg/>'], enabledMenus: []),
    );
  }

  /**
   * A different menu's opt-in does not enable this one.
   */
  public function testOptInIsPerMenu(): void {
    $this->assertNull(
      $this->getIconData(['svg' => '<svg/>'], enabledMenus: ['footer']),
    );
  }

  /**
   * The map form the settings form writes opts a menu in just as the list does.
   *
   * `SettingsForm` stores `array_filter($checkboxes)` — a map keyed by menu
   * name — while the menu edit form's submit stores a list. Both carry the
   * name as the value, which is why the reader takes `array_values()`.
   */
  public function testMapShapedOptInIsHonored(): void {
    $result = $this->getIconData(
      ['svg' => '<svg/>'],
      enabledMenus: ['main' => 'main', 'footer' => 'footer'],
    );

    $this->assertNotNull($result);
  }

  /**
   * Method ::buildIcon() needs no entity; the array contract stands alone.
   *
   * This is what `apex_menu` calls through MenuIconProviderInterface, so it
   * is tested at the shape the parent actually uses.
   */
  public function testBuildIconTakesRawLinkOptions(): void {
    $manager = $this->manager(['main']);

    $this->assertSame(
      [
        'svg' => '<svg/>',
        'position' => 'before',
        'height' => 16,
        'width' => 16,
        'color' => '',
      ],
      $manager->buildIcon(['apex_icon' => ['svg' => '<svg/>']], 'main'),
    );
  }

  /**
   * Stored dimensions outside the form's bounds are clamped on render.
   *
   * The form holds height and width to 8-128 px, but link options can arrive
   * with no form involved.
   */
  public function testStoredDimensionsAreClampedToTheFormBounds(): void {
    $result = $this->getIconData([
      'svg' => '<svg/>',
      'height' => 5000,
      'width' => 1,
    ]);

    self::assertSame(128, $result['height']);
    self::assertSame(8, $result['width']);
  }

  /**
   * A color written straight to link.options cannot inject a declaration.
   *
   * Anything writing `link.options['apex_icon']['color']` without the menu
   * link form (migration, config import, JSON:API, another module's presave)
   * reaches the render path raw. Drupal's Attribute object escapes the quote,
   * but the result is still a valid style attribute carrying an attacker
   * declaration, so the guard lives in the manager, the only writer of the
   * payload.
   */
  public function testABypassWriteCannotInjectADeclaration(): void {
    $result = $this->getIconData([
      'svg' => '<svg/>',
      'color' => 'red; background-image: url(https://evil.example/beacon)',
    ]);

    self::assertSame('', $result['color']);
  }

  /**
   * A bare hex is normalized on the read path, exactly as on write.
   *
   * One rule, one owner: ::sanitizeColor() is what the save boundary calls
   * too, so a bare `123abc` stored by a migration renders identically to one
   * typed into the form.
   */
  public function testBareHexIsPrefixedOnTheReadPath(): void {
    $result = $this->getIconData(['svg' => '<svg/>', 'color' => '123abc']);

    self::assertSame('#123abc', $result['color']);
  }

  /**
   * A `#`-prefixed value carrying a `;` is dropped, not passed through.
   */
  public function testHashPrefixedInjectionIsRejected(): void {
    $result = $this->getIconData([
      'svg' => '<svg/>',
      'color' => '#ff0000; } html { display: none }',
    ]);

    self::assertSame('', $result['color']);
  }

  /**
   * Link options with no `apex_icon` key at all yield NULL.
   */
  public function testLinkOptionsWithoutAnIconReturnNull(): void {
    $this->assertNull(
      $this->manager(['main'])->buildIcon(['attributes' => []], 'main'),
    );
  }

  /**
   * Runs getIconData() for the given stored icon options.
   *
   * @param array<string, mixed> $apexIcon
   *   The `apex_icon` link-option payload.
   * @param bool $stripSvg
   *   When TRUE, the sanitizer returns an empty string for any input.
   * @param array<mixed> $enabledMenus
   *   The stored `enabled_menus` value. Defaults to opting 'main' in, since
   *   every other assertion here is about the payload rather than the gate.
   *
   * @return array{svg: string, position: string, height: int, width: int, color: string}|null
   *   The derived icon data, or NULL.
   */
  private function getIconData(
    array $apexIcon,
    bool $stripSvg = FALSE,
    array $enabledMenus = ['main'],
  ): ?array {
    // The manager reads `$menuLink->link->options`, which a real entity
    // answers through its magic accessors. Stub those on the concrete class
    // rather than writing a dynamic property onto the mock (deprecated since
    // PHP 8.2). The `??` in the reader calls __isset() before __get().
    $menuLink = $this->createMock(MenuLinkContent::class);
    $menuLink->method('getMenuName')->willReturn('main');
    $menuLink->method('__isset')->willReturnCallback(
      static fn (string $name): bool => $name === 'link',
    );
    $menuLink->method('__get')->willReturnCallback(
      static fn (string $name): ?object => $name === 'link'
        ? (object) ['options' => ['apex_icon' => $apexIcon]]
        : NULL,
    );

    return $this->manager($enabledMenus, $stripSvg)->getIconData($menuLink);
  }

  /**
   * Builds a manager whose config answers with the given opt-in list.
   *
   * @param array<mixed> $enabledMenus
   *   The stored `enabled_menus` value.
   * @param bool $stripSvg
   *   When TRUE, the sanitizer returns an empty string for any input.
   *
   * @return \Drupal\apex_menu_icon\MenuIconManager
   *   The manager under test.
   */
  private function manager(
    array $enabledMenus,
    bool $stripSvg = FALSE,
  ): MenuIconManager {
    $sanitizer = $this->createMock(SvgSanitizerInterface::class);
    if ($stripSvg) {
      $sanitizer->method('sanitize')->willReturn('');
    }
    else {
      $sanitizer->method('sanitize')->willReturnArgument(0);
    }

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('enabled_menus')->willReturn($enabledMenus);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('apex_menu_icon.settings')
      ->willReturn($config);

    // The color guard is the real one, never a mock: these tests exist to
    // prove which payloads it refuses, and a mock would only prove that a
    // method was called.
    return new MenuIconManager(
      $configFactory,
      $sanitizer,
      new CssColorSanitizer(),
    );
  }

  /**
   * A position outside the vocabulary falls back, it does not vanish.
   *
   * `apex_menu`'s `components/item/item.twig` renders only 'before' (:119),
   * 'replace' (:130) and 'after' (:144), with no else, so any other stored
   * position (reachable via config import, migration or JSON:API) would render
   * no icon while the item still gets `--has-icon`.
   *
   * The fallback is deliberate: the icon is valid, only its placement was not.
   */
  public function testAnUnknownPositionFallsBackToTheDefault(): void {
    $result = $this->getIconData([
      'svg' => '<svg/>',
      'position' => 'diagonally-behind',
    ]);

    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_POSITION,
      $result['position'],
    );
  }

  /**
   * A non-string position is refused the same way.
   *
   * `link.options` is free-form storage; nothing casts this before it arrives.
   */
  public function testANonStringPositionFallsBackToTheDefault(): void {
    $result = $this->getIconData(['svg' => '<svg/>', 'position' => 42]);

    self::assertSame(
      MenuIconManagerInterface::DEFAULT_ICON_POSITION,
      $result['position'],
    );
  }

  /**
   * Every real position still survives unchanged.
   *
   * The control: the two tests above would pass equally against a guard that
   * forced every icon to the default.
   */
  public function testEveryOfferedPositionIsPreserved(): void {
    self::assertNotEmpty(
      MenuIconManagerInterface::ICON_POSITIONS,
      'The vocabulary is non-empty; otherwise this loop asserts nothing.',
    );

    foreach (MenuIconManagerInterface::ICON_POSITIONS as $position) {
      $result = $this->getIconData([
        'svg' => '<svg/>',
        'position' => $position,
      ]);

      self::assertSame($position, $result['position']);
    }
  }

}
