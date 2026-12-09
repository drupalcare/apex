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
 * Tests the keyword trust boundary: only a vocabulary member reaches the page.
 *
 * The sibling of `BackToTopDecisionColorTest`, for the other half of this
 * service's untrusted input. The colors had a hostile-value test from the
 * start; the four keyword settings had none, and they are the half that
 * becomes **a CSS class in the rendered markup** —
 * `button.twig:24-27` composes `apex-back-to-top--{{ position }}` and three
 * more from these exact values.
 *
 * **Why config is untrusted here even though a select produced it.** It
 * usually did not. `<theme>.settings` is reached by config import, drush and
 * recipes, none of which touch the form or its `#options`, and the config
 * schema's `Choice` constraint is validated on *typed* config writes, not on
 * every read. So `BackToTopDecisionService::sanitizeKeyword()` is the last
 * word before a stored string becomes markup, and this class is what says so.
 *
 * **The two directions are asserted together on purpose.** A filter exercised
 * only with input it passes through unchanged proves nothing — it would look
 * identical to a filter that returns its argument. So every member of every
 * vocabulary is asserted to survive **and** every rejected value is asserted
 * to become that key's default; the pass-through case is the control that
 * makes the rejection meaningful, and the rejection is the control that makes
 * the pass-through meaningful.
 *
 * The vocabularies are read from `BackToTopDefaults::VOCABULARIES` rather than
 * restated, so this class is also a completeness pin: add a fifth shape to the
 * owner without teaching the service about it and this test fails, instead of
 * the select silently doing nothing on a live site.
 *
 * @group apex_back_to_top
 *
 * @see \Drupal\Tests\apex_back_to_top\Unit\BackToTopVocabularyDriftTest
 *   Pins the copies of the vocabulary that cannot read the owner.
 */
#[CoversClass(BackToTopDecisionService::class)]
#[Group('apex_back_to_top')]
final class BackToTopDecisionKeywordTest extends UnitTestCase {

  /**
   * Every member of every vocabulary reaches the page unchanged.
   *
   * The control for the rejection cases below. Without it, a
   * `sanitizeKeyword()` that returned the default for *everything* would pass
   * every other assertion in this class.
   */
  public function testEveryVocabularyMemberSurvivesTheBoundary(): void {
    self::assertNotEmpty(
      BackToTopDefaults::VOCABULARIES,
      'The owner declares at least one vocabulary. An empty owner would make '
      . 'the loop below assert nothing while still passing.',
    );

    foreach (BackToTopDefaults::VOCABULARIES as $key => $members) {
      if (!is_string($key)) {
        continue;
      }
      foreach ($members as $member) {
        self::assertSame(
          $member,
          $this->resolveKeyword($key, $member),
          $key . ": the legal value '" . $member . "' did not survive "
          . 'sanitizeKeyword(). A member the service rejects is a select '
          . 'option that changes nothing on a live site.',
        );
      }
    }
  }

  /**
   * A value outside the vocabulary becomes that key's default.
   *
   * Includes an unset key, an empty string, and two payloads that would break
   * out of the class attribute if they reached `button.twig`.
   */
  #[DataProvider('rejectedKeywordProvider')]
  public function testARejectedKeywordBecomesTheDefault(mixed $stored): void {
    $expected = [
      'back_to_top__position' => BackToTopDefaults::POSITION,
      'back_to_top__shape' => BackToTopDefaults::SHAPE,
      'back_to_top__style' => BackToTopDefaults::STYLE,
      'back_to_top__icon' => BackToTopDefaults::ICON,
    ];

    foreach ($expected as $key => $default) {
      if (!is_string($key)) {
        continue;
      }
      self::assertSame(
        $default,
        $this->resolveKeyword($key, $stored),
        $key . ': a value outside the vocabulary must resolve to the default, '
        . 'because it is composed into a CSS class in button.twig.',
      );
    }
  }

  /**
   * One setting's vocabulary is not accepted by another's.
   *
   * The vocabularies are disjoint, and each key must only accept its own. This
   * is asserted per key rather than in the provider above because a value is
   * only "foreign" relative to a key — `outline` is a legal `style` and an
   * illegal `icon`, and an earlier draft of the provider asserted it was
   * rejected everywhere, which the run correctly refused.
   *
   * **What it catches that the other methods do not:** a `sanitizeKeyword()`
   * that looked its allowlist up by the wrong key — flattening the four
   * vocabularies into one list, say — would still pass every assertion above,
   * because every legal value would survive and every unknown value would be
   * rejected. Only a foreign-but-legal value can tell the two apart.
   */
  public function testAKeyDoesNotAcceptAnotherKeysVocabulary(): void {
    $defaults = [
      'back_to_top__position' => BackToTopDefaults::POSITION,
      'back_to_top__shape' => BackToTopDefaults::SHAPE,
      'back_to_top__style' => BackToTopDefaults::STYLE,
      'back_to_top__icon' => BackToTopDefaults::ICON,
    ];

    $asserted = 0;
    foreach ($defaults as $key => $default) {
      if (!is_string($key)) {
        continue;
      }
      $own = BackToTopDefaults::VOCABULARIES[$key];

      foreach (BackToTopDefaults::VOCABULARIES as $otherKey => $members) {
        if (!is_string($otherKey) || $otherKey === $key) {
          continue;
        }
        foreach ($members as $foreign) {
          if (in_array($foreign, $own, TRUE)) {
            continue;
          }
          self::assertSame(
            $default,
            $this->resolveKeyword($key, $foreign),
            $key . ": accepted '" . $foreign . "', which belongs to "
            . $otherKey . '. Each key must be checked against its own '
            . 'vocabulary, not a merged list.',
          );
          $asserted++;
        }
      }
    }

    self::assertGreaterThan(
      0,
      $asserted,
      'At least one foreign value was available to test with. If the '
      . 'vocabularies ever stop being disjoint this reaches zero, and the '
      . 'loop above would pass by asserting nothing.',
    );
  }

  /**
   * Values that must never reach the rendered class attribute.
   *
   * @return array<string, array{mixed}>
   *   Test cases, keyed by what each one represents.
   */
  public static function rejectedKeywordProvider(): array {
    return [
      'key absent from the config object' => [NULL],
      'key present but empty' => [''],
      'a plausible but unknown keyword' => ['bottom-center'],
      'class-attribute break-out' => ['circle" onmouseover="alert(1)'],
      'css injection payload' => ['circle;}html{display:none}'],
      'a non-string, as a corrupt config object would hold' => [42],
    ];
  }

  /**
   * Returns the resolved keyword for a raw stored value.
   *
   * @param string $key
   *   The config key under test.
   * @param mixed $stored
   *   The untrusted value held in theme settings.
   *
   * @return string
   *   The keyword the decision service placed into its config array.
   */
  private function resolveKeyword(string $key, mixed $stored): string {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexTheme')->willReturn(TRUE);
    $themeDetection->method('getActiveThemeName')->willReturn('apex_theme');

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturnCallback(
      static fn(string $requested): mixed => $requested === $key ? $stored : NULL,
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
    return $decision['config'][str_replace('back_to_top__', '', $key)];
  }

}
