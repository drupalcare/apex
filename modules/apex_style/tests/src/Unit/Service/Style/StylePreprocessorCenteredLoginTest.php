<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit\Service\Style;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Service\Style\BodyClassBuilderInterface;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\apex_style\Service\Style\StylePreprocessor;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The centered login drops the sidebars when its key was never stored.
 *
 * `style__login_centered_on` defaults to TRUE, the twelve verticals seed no
 * value for it, and the default dropper keeps an untouched save from storing
 * one. The preprocessor half of the feature therefore has to read an unset key
 * as its owner default (rule 34), just as `ApexStyleHooks` does for the
 * stylesheet. StyleRenderTest pins the stylesheet half only; this pins the
 * sidebar half.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StylePreprocessor::class)]
#[Group('apex_style')]
final class StylePreprocessorCenteredLoginTest extends UnitTestCase {

  /**
   * An unset key on the login page removes both sidebars.
   */
  public function testAnUnsetKeyDropsTheSidebarsOnTheLoginPage(): void {
    self::assertTrue(ApexStyleDefaults::LOGIN_CENTERED);

    $variables = $this->pageVariables();
    $this->preprocessor(NULL, '/user/login')->processPageVariables($variables);

    self::assertArrayNotHasKey('sidebar_first', $variables['page']);
    self::assertArrayNotHasKey('sidebar_second', $variables['page']);
    self::assertArrayHasKey('content', $variables['page']);
  }

  /**
   * Control: an unset key leaves the sidebars on a page that is not auth.
   */
  public function testAnUnsetKeyKeepsTheSidebarsOffTheAuthPages(): void {
    $variables = $this->pageVariables();
    $this->preprocessor(NULL, '/node/1')->processPageVariables($variables);

    self::assertArrayHasKey('sidebar_first', $variables['page']);
    self::assertArrayHasKey('sidebar_second', $variables['page']);
  }

  /**
   * A stored FALSE is a real choice: the login page keeps its sidebars.
   */
  public function testAStoredFalseKeepsTheSidebarsOnTheLoginPage(): void {
    $variables = $this->pageVariables();
    $this->preprocessor(FALSE, '/user/login')->processPageVariables($variables);

    self::assertArrayHasKey('sidebar_first', $variables['page']);
    self::assertArrayHasKey('sidebar_second', $variables['page']);
  }

  /**
   * Page variables carrying both sidebars and the content region.
   *
   * @return array<string, mixed>
   *   The variables passed to processPageVariables().
   */
  private function pageVariables(): array {
    return [
      'page' => [
        'sidebar_first' => ['#markup' => 'first'],
        'content' => ['#markup' => 'content'],
        'sidebar_second' => ['#markup' => 'second'],
      ],
    ];
  }

  /**
   * Builds the service with only the centered-login setting and path live.
   *
   * @param bool|null $loginCentered
   *   The stored `style__login_centered_on`, or NULL for an unset key.
   * @param string $path
   *   The current path.
   *
   * @return \Drupal\apex_style\Service\Style\StylePreprocessor
   *   The service under test.
   */
  private function preprocessor(?bool $loginCentered, string $path): StylePreprocessor {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $regionStyle = $this->createMock(RegionStyleInterface::class);
    $regionStyle->method('getSiteRegions')->willReturn([]);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn (string $key): ?bool => $key === 'style__login_centered_on'
        ? $loginCentered
        : NULL,
    );

    $currentPath = $this->createMock(CurrentPathStack::class);
    $currentPath->method('getPath')->willReturn($path);

    return new StylePreprocessor(
      $regionStyle,
      $themeDetection,
      $currentPath,
      $this->createMock(CssClassValidatorInterface::class),
      $this->createMock(BodyClassBuilderInterface::class),
      $provider,
    );
  }

}
