<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The preloader has an off switch, and it actually switches it off.
 *
 * ⭐ THE MODULE HAD NO SUCH SWITCH UNTIL 2026-09-09, AND THAT WAS THE DEFECT.
 * Twenty-nine settings and not one of them was "on": `preloader__visibility`
 * defaulted to `entire_site`, so INSTALLING the module was the only way to
 * turn the overlay on and UNINSTALLING it was the only way to turn it off. A
 * site builder who wanted to keep their configured colors, timings and
 * messages but stop the overlay had nowhere to click.
 *
 * The switch also matters beyond this module. `APEX-FEATURE-REGISTER.md` puts
 * five features in one job -- "what happens between the click and the next
 * page" -- and the other four already ship off. The preloader was the only one
 * that could not be turned off at all, which is why it was the one still
 * firing on a stock install.
 *
 * ⚠ AND IT IS PINNED IN BOTH DIRECTIONS. A test that only proves "off means
 * off" passes just as happily on a service that never shows the preloader at
 * all, so the ON case is asserted here as the control.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
final class PreloaderMasterSwitchTest extends TestCase {

  /**
   * Builds the service with every setting stubbed but the switch.
   *
   * @param bool|null $on
   *   The stored `preloader__on` value; NULL means the key is unset, which is
   *   the state of every site that has never opened the settings form.
   *
   * @return \Drupal\apex_preloader\Service\Preloader\PreloaderDecisionService
   *   The service under test.
   */
  private function service(?bool $on): PreloaderDecisionService {
    $settings = [
      'preloader__on' => $on,
      'preloader__disable_authenticated_on' => FALSE,
      'preloader__visibility' => 'entire_site',
      'preloader__path_rules' => '',
    ];

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $key) => $settings[$key] ?? NULL,
    );

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $currentUser = $this->createMock(AccountProxyInterface::class);
    $currentUser->method('isAuthenticated')->willReturn(FALSE);

    $pathMatcher = $this->createMock(PathMatcherInterface::class);
    $pathMatcher->method('isFrontPage')->willReturn(TRUE);

    $routeMatch = $this->createMock(RouteMatchInterface::class);
    $routeMatch->method('getRouteName')->willReturn('entity.node.canonical');

    return new PreloaderDecisionService(
      $themeDetection,
      $configFactory,
      $currentUser,
      $pathMatcher,
      $this->createMock(CurrentPathStack::class),
      $this->createMock(FileUrlGeneratorInterface::class),
      $this->createMock(RequestStack::class),
      $this->createMock(ThemeHandlerInterface::class),
      $routeMatch,
      $this->createMock(LoggerChannelInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
    );
  }

  /**
   * With the switch on, the preloader shows.
   *
   * The control. Every negative assertion below would also pass against a
   * service that had simply stopped working.
   */
  public function testItShowsWhenTheSwitchIsOn(): void {
    $decision = $this->service(TRUE)->getDecision();

    $this->assertTrue(
      $decision['show'],
      'The preloader does not show even with the switch ON and every other '
      . 'gate open, so the assertions below prove nothing.',
    );
    $this->assertNotSame([], $decision['config'], 'A shown preloader handed '
      . 'the render layer an empty configuration.');
  }

  /**
   * With the switch off, the preloader does not show.
   */
  public function testItDoesNotShowWhenTheSwitchIsOff(): void {
    $decision = $this->service(FALSE)->getDecision();

    $this->assertFalse($decision['show'], 'The preloader still shows with '
      . 'preloader__on stored as FALSE, so the switch is decorative.');
    $this->assertSame([], $decision['config'], 'A switched-off preloader '
      . 'still handed its configuration to the render layer.');
  }

  /**
   * An unset key falls back to the shipped default, which is off.
   *
   * ⚠ THIS IS THE CASE EVERY FRESH INSTALL IS IN. The key does not exist until
   * someone saves the settings form, so a service that read the raw value
   * without a default would decide "off" for the right reason today and the
   * wrong reason the day the default changes.
   */
  public function testAnUnsetSwitchUsesTheShippedDefault(): void {
    $this->assertFalse(
      PreloaderDefaults::ON,
      'The shipped default is no longer FALSE. If that was deliberate, this '
      . 'test needs rewriting rather than deleting -- a fresh install would '
      . 'now show the overlay with nothing in the UI saying so.',
    );
    $this->assertSame(
      PreloaderDefaults::ON,
      $this->service(NULL)->getDecision()['show'],
      'With preloader__on unset the decision does not match the shipped '
      . 'default, so a fresh install behaves differently from a saved one.',
    );
  }

}
