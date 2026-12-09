<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_back_to_top\Unit;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_back_to_top\BackToTopDefaults;
use Drupal\apex_back_to_top\Service\BackToTop\BackToTopDecisionService;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the progress ring default: ON, and the service falls back to it.
 *
 * A sub-theme that does not ship `back_to_top__progress_on` in its settings
 * stores no value, and the service used to read that as OFF whatever
 * `BackToTopDefaults::PROGRESS_ON` said. The unstored case resolves to the
 * constant now; a stored FALSE is the control and must stay FALSE.
 *
 * @package Drupal\apex_back_to_top
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(BackToTopDecisionService::class)]
#[Group('apex_back_to_top')]
final class BackToTopDecisionProgressDefaultTest extends UnitTestCase {

  /**
   * The owner declares the ring on.
   */
  public function testTheOwnerDeclaresTheRingOn(): void {
    self::assertTrue(BackToTopDefaults::PROGRESS_ON);
  }

  /**
   * An unstored key resolves to the owner's default.
   */
  public function testAnUnstoredKeyFallsBackToTheDefault(): void {
    self::assertSame(
      BackToTopDefaults::PROGRESS_ON,
      $this->resolveProgress(NULL),
    );
    self::assertTrue($this->resolveProgress(NULL));
  }

  /**
   * A stored FALSE still turns the ring off (the control).
   */
  public function testAStoredFalseStaysOff(): void {
    self::assertFalse($this->resolveProgress(FALSE));
  }

  /**
   * A stored TRUE keeps the ring on.
   */
  public function testAStoredTrueStaysOn(): void {
    self::assertTrue($this->resolveProgress(TRUE));
  }

  /**
   * Returns progress_on for a raw stored value (NULL = key not stored).
   */
  private function resolveProgress(?bool $stored): bool {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $requested): mixed => $requested === 'back_to_top__progress_on' ? $stored : NULL,
    );

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    $currentUser = $this->createMock(AccountProxyInterface::class);
    $currentUser->method('isAuthenticated')->willReturn(FALSE);

    $service = new BackToTopDecisionService(
      $themeDetection,
      $configFactory,
      $currentUser,
      new CssColorSanitizer(),
    );

    return $service->getDecision()['config']['progress_on'];
  }

}
