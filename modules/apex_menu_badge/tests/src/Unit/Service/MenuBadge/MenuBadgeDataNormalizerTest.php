<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Unit\Service\MenuBadge;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\apex_menu_badge\Service\MenuBadge\MenuBadgeDataNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests badge color normalization routes through the shared color guard.
 *
 * A `#`-prefixed value carrying a `;` could break out of the inline custom
 * property, so such payloads are dropped while legitimate hex values (with or
 * without the `#` prefix) pass.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(MenuBadgeDataNormalizer::class)]
#[Group('apex_menu_badge')]
final class MenuBadgeDataNormalizerTest extends TestCase {

  /**
   * The normalizer under test, wired to the real color guard.
   */
  private MenuBadgeDataNormalizer $normalizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->normalizer = new MenuBadgeDataNormalizer(new CssColorSanitizer());
  }

  /**
   * A `#`-prefixed, `;`-bearing value is dropped, not stored verbatim.
   */
  public function testHashPrefixedInjectionIsRejected(): void {
    $payload = '#ff0000; } body { background: url(evil) }';

    $options = $this->normalizer->normalize(
      [
        'type' => 'text',
        'bg_color' => $payload,
        'text_color' => $payload,
      ],
      [],
      [],
    );

    self::assertSame('', $options['apex_badge']['bg_color']);
    self::assertSame('', $options['apex_badge']['text_color']);
  }

  /**
   * Legitimate hex values pass, and bare hex gains the `#` prefix.
   */
  public function testValidHexColorsArePreserved(): void {
    $options = $this->normalizer->normalize(
      [
        'type' => 'text',
        'bg_color' => '#00ff00',
        'text_color' => 'abcdef',
      ],
      [],
      [],
    );

    self::assertSame('#00ff00', $options['apex_badge']['bg_color']);
    self::assertSame('#abcdef', $options['apex_badge']['text_color']);
  }

  /**
   * An absent text size falls back to the canonical default constant.
   *
   * Guards the single-source-of-truth contract: the normalizer must derive
   * its fallback from MenuBadgeDefaults, not a bare literal.
   */
  public function testTextSizeFallsBackToDefaultConstant(): void {
    $options = $this->normalizer->normalize(['type' => 'text'], [], []);

    self::assertSame(
      MenuBadgeDefaults::TEXT_SIZE,
      $options['apex_badge']['text_size'],
    );
  }

}
