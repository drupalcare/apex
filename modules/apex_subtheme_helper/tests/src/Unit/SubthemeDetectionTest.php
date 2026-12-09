<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_subtheme_helper\Unit;

use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_subtheme_helper\SubthemeDetection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which APEX sub-themes count as in use, and which of them are served.
 *
 * SubthemeDetection asks apex.theme_detection for the active hierarchy and
 * whether it is APEX-based, and reads each theme's info.yml dependencies to
 * know whether the helper serves it. Both collaborators are mocked here.
 *
 * The hierarchies below follow ThemeDetectionService's code (active theme
 * first, then core's base_themes keys, root first), not its docblock: plan
 * question Q2. inUse() is compared without order for the same reason; the
 * plan fixes base-to-active, but no case here has two handlers in one chain.
 */
#[CoversClass(SubthemeDetection::class)]
#[Group('apex_subtheme_helper')]
final class SubthemeDetectionTest extends UnitTestCase {

  /**
   * The dependency line that makes a theme require this module.
   */
  private const DEPENDENCY = 'apex:apex_subtheme_helper';

  /**
   * Info dependencies per theme known to the mocked theme handler.
   *
   * Apex_theme is given the helper dependency on purpose: the plan excludes
   * it from "served" by name, so the exclusion must hold even then.
   *
   * @var array<string, list<string>>
   */
  private const DEPENDENCIES = [
    'apex_theme' => ['apex', self::DEPENDENCY],
    'apex_government' => [self::DEPENDENCY],
    'apex_saas' => [self::DEPENDENCY],
    'my_gov' => [],
    'my_site' => [],
    'olivero' => [],
  ];

  /**
   * Builds the service over a mocked hierarchy.
   *
   * @param list<string> $hierarchy
   *   What getThemeHierarchy() returns.
   * @param bool $apex
   *   What isApexTheme() returns.
   */
  private function detection(array $hierarchy, bool $apex): SubthemeDetection {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getThemeHierarchy')->willReturn($hierarchy);
    $themeDetection->method('isApexTheme')->willReturn($apex);
    $themeDetection->method('getActiveThemeName')->willReturn($hierarchy[0] ?? '');

    $themeHandler = $this->createMock(ThemeHandlerInterface::class);
    $themeHandler->method('themeExists')
      ->willReturnCallback(static fn (string $name): bool => array_key_exists($name, self::DEPENDENCIES));
    $themeHandler->method('getTheme')
      ->willReturnCallback(function (string $name): Extension {
        if (!array_key_exists($name, self::DEPENDENCIES)) {
          throw new UnknownExtensionException(sprintf('The theme %s does not exist.', $name));
        }
        $extension = $this->createMock(Extension::class);
        $extension->info = [
          'name' => $name,
          'type' => 'theme',
          'dependencies' => self::DEPENDENCIES[$name],
        ];
        return $extension;
      });

    return new SubthemeDetection($themeDetection, $themeHandler);
  }

  /**
   * The active sub-theme and its base are in use; other sub-themes are not.
   */
  public function testActiveSubtheme(): void {
    $detection = $this->detection(['apex_government', 'apex_theme'], TRUE);

    $this->assertTrue($detection->isInUse('apex_government'));
    $this->assertTrue($detection->isInUse('apex_theme'));
    $this->assertFalse($detection->isInUse('apex_saas'), 'Installed elsewhere is not in use.');
    $this->assertFalse($detection->isInUse('olivero'));
    $this->assertTrue(array_is_list($detection->inUse()));
    $this->assertEqualsCanonicalizing(['apex_government', 'apex_theme'], $detection->inUse());
    $this->assertTrue($detection->isServedSubthemeInUse());
  }

  /**
   * A theme built on a sub-theme puts that sub-theme in use (G1).
   */
  public function testSubSubtheme(): void {
    $detection = $this->detection(['my_gov', 'apex_theme', 'apex_government'], TRUE);

    $this->assertTrue($detection->isInUse('apex_government'), 'G1: the base sub-theme is in use.');
    $this->assertTrue($detection->isInUse('my_gov'));
    $this->assertFalse($detection->isInUse('apex_saas'));
    $this->assertEqualsCanonicalizing(['my_gov', 'apex_theme', 'apex_government'], $detection->inUse());
    $this->assertTrue($detection->isServedSubthemeInUse(), 'Served through apex_government, not my_gov.');
  }

  /**
   * A custom theme built straight on apex_theme is in use but not served.
   */
  public function testCustomThemeOnApexThemeIsNotServed(): void {
    $detection = $this->detection(['my_site', 'apex_theme'], TRUE);

    $this->assertTrue($detection->isInUse('my_site'));
    $this->assertFalse($detection->isServedSubthemeInUse());
  }

  /**
   * A non-APEX active theme puts nothing in use.
   */
  public function testNonApexTheme(): void {
    $detection = $this->detection(['olivero'], FALSE);

    $this->assertFalse($detection->isInUse('olivero'));
    $this->assertFalse($detection->isInUse('apex_government'));
    $this->assertSame([], $detection->inUse());
    $this->assertFalse($detection->isServedSubthemeInUse());
  }

  /**
   * APEX's own answer wins: a sub-theme name APEX rejects is not in use.
   */
  public function testApexSaysNotApexBased(): void {
    $detection = $this->detection(['apex_government', 'apex_theme'], FALSE);

    $this->assertFalse($detection->isInUse('apex_government'));
    $this->assertSame([], $detection->inUse());
    $this->assertFalse($detection->isServedSubthemeInUse());
  }

  /**
   * Apex_theme alone is in use, but serves nothing even if it declared it.
   */
  public function testApexThemeAlone(): void {
    $detection = $this->detection(['apex_theme'], TRUE);

    $this->assertTrue($detection->isInUse('apex_theme'));
    $this->assertFalse($detection->isInUse('apex_government'));
    $this->assertSame(['apex_theme'], $detection->inUse());
    $this->assertFalse($detection->isServedSubthemeInUse(), 'Apex_theme is never a served sub-theme.');
  }

}
