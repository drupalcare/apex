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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that back-to-top color settings pass through the shared sanitizer.
 *
 * The background color originates in untrusted theme-settings config and is
 * handed to the template/CSS. BackToTopDecisionService routes it through the
 * canonical CssColorSanitizer; a hostile value must never reach the page,
 * while a valid color is accepted.
 *
 * **What a rejected color resolves to changed with CLAUDE.md rule 34.** It
 * used to be the module's own constant, which meant a hostile value produced a
 * declaration — a safe one, but a declaration. It is now NULL, and
 * `ApexBackToTopHooks::buildScopedCss()` omits the property entirely, so
 * `apex_theme`'s `@layer apex.tokens` default applies. The visitor sees the
 * same color, because the theme's declaration is pinned to these constants by
 * `BackToTopThemeDefaultsDriftTest` — but nothing the sanitizer refuses now
 * reaches the response in any form, which is the stricter of the two.
 *
 * The same NULL is also how "the site owner has no opinion" is expressed, and
 * that case is asserted here too: an unset key and a rejected value are the
 * same instruction to the caller, and both must stay that way or the theme's
 * default becomes unreachable.
 *
 * @group apex_back_to_top
 */
#[CoversClass(BackToTopDecisionService::class)]
#[Group('apex_back_to_top')]
final class BackToTopDecisionColorTest extends UnitTestCase {

  /**
   * Returns the resolved background color for a raw config value.
   *
   * @param string|null $rawColor
   *   The untrusted background color stored in theme settings, or NULL for a
   *   key that is absent from the theme's config object altogether.
   *
   * @return string|null
   *   The sanitized background color placed into the decision config, or NULL
   *   when the caller must omit the declaration.
   */
  private function resolveBackgroundColor(?string $rawColor): ?string {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $key): mixed => match ($key) {
        'back_to_top__background_color' => $rawColor,
        default => NULL,
      },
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

    $decision = $service->getDecision();
    return $decision['config']['background_color'];
  }

  /**
   * A hostile color value produces no declaration at all.
   *
   * @param string $payload
   *   The CSS-injection payload stored as the background color.
   */
  #[DataProvider('hostileColorProvider')]
  public function testHostileColorIsOmitted(string $payload): void {
    self::assertNull(
      $this->resolveBackgroundColor($payload),
      'A rejected color must resolve to NULL so the caller writes nothing, '
      . 'leaving apex_theme\'s @layer apex.tokens declaration to apply.',
    );
  }

  /**
   * An unset color resolves to NULL, so the theme's default is reachable.
   *
   * The rule-34 half of the same NULL. A key absent from the theme's config
   * object — what a sub-theme shipping no back-to-top preset produces — and a
   * key present but empty — what clearing the settings-form field stores —
   * both mean "no opinion", and both must omit rather than substitute
   * `BackToTopDefaults::BACKGROUND_COLOR`. Substituting is what made the
   * theme's declaration unreachable and gave the fact two owners in the render
   * path.
   *
   * The constant is named in the assertion message rather than asserted
   * against, on purpose: this test's subject is that the constant does NOT
   * appear here. `BackToTopThemeDefaultsDriftTest`, theme-side, is what keeps
   * the theme's declaration equal to it.
   *
   * @param string|null $stored
   *   The stored value standing for "unset".
   */
  #[DataProvider('unsetColorProvider')]
  public function testAnUnsetColorIsOmitted(?string $stored): void {
    self::assertNull(
      $this->resolveBackgroundColor($stored),
      sprintf(
        'An unset color must resolve to NULL, not to %s. Emitting the '
        . 'constant restates a default apex_theme already declares.',
        BackToTopDefaults::BACKGROUND_COLOR,
      ),
    );
  }

  /**
   * Provides the two ways a color setting can be unset.
   *
   * @return array<string, array{string|null}>
   *   Test cases keyed by description.
   */
  public static function unsetColorProvider(): array {
    return [
      'key absent from config' => [NULL],
      'field cleared in the settings form' => [''],
    ];
  }

  /**
   * Provides CSS-injection payloads that must be rejected.
   *
   * @return array<string, array{string}>
   *   Test cases keyed by description.
   */
  public static function hostileColorProvider(): array {
    return [
      'rule breakout' => ['#000;}html{display:none'],
      'url exfiltration' => ['url(javascript:alert(1))'],
      'expression' => ['expression(alert(1))'],
      'javascript scheme' => ['javascript:alert(1)'],
    ];
  }

  /**
   * A valid 6-digit hex passes through unchanged.
   */
  public function testValidHexPasses(): void {
    self::assertSame('#3498db', $this->resolveBackgroundColor('#3498db'));
  }

  /**
   * A bare hex missing its leading hash is normalized and accepted.
   */
  public function testBareHexIsNormalized(): void {
    self::assertSame('#3498db', $this->resolveBackgroundColor('3498db'));
  }

}
