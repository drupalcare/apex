<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit\Service\Font;

use Drupal\apex_font\Service\Font\FontDataProvider;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontTypographyBuilder;
use Drupal\Tests\apex_font\Traits\FontTypographyOutputTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The inline typography CSS is the YAML `family` and `fallback`, every font.
 *
 * The per-font stylesheets under assets/css/{global,head,site-name,special}
 * were removed; the builder is now the only place a font's family reaches the
 * page. So every font of every slot list is built and compared with its YAML.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[CoversClass(FontTypographyBuilder::class)]
final class FontTypographyBuilderTest extends TestCase {

  use FontTypographyOutputTrait;

  /**
   * Slots that write a utility class for their font.
   *
   * @var list<string>
   */
  private const CLASS_SLOTS = [
    FontDataProviderInterface::SLOT_GLOBAL,
    FontDataProviderInterface::SLOT_HEADING,
    FontDataProviderInterface::SLOT_SITE_NAME,
    FontDataProviderInterface::SLOT_SPECIAL,
  ];

  /**
   * Every font in every slot list renders its YAML family and fallback.
   */
  public function testEveryFontInEverySlotWritesItsYamlFamilyAndFallback(): void {
    $provider = new FontDataProvider(new NullLogger());
    $checked = 0;

    foreach (array_keys(FontDataProviderInterface::SLOT_LISTS) as $slot) {
      foreach ($provider->getSlotFonts($slot) as $category => $fonts) {
        foreach ($fonts as $fontId => $definition) {
          $fontId = (string) $fontId;
          $label = sprintf('%s (%s list) in slot %s', $fontId, $category, $slot);
          self::assertIsString($definition['family'] ?? NULL, $label . ' has no family key.');
          self::assertIsString($definition['fallback'] ?? NULL, $label . ' has no fallback key.');
          $family = $definition['family'];
          $fallback = $definition['fallback'];

          $css = $this->buildTypography([$slot => $fontId]);

          self::assertStringContainsString(
            '--apex-font-' . $slot . ":'" . $family . "'",
            $css,
            $label . ': family variable differs from the YAML.',
          );
          self::assertStringContainsString(
            '--apex-font-' . $slot . '-fallback:' . $fallback,
            $css,
            $label . ': fallback variable differs from the YAML.',
          );

          if (in_array($slot, self::CLASS_SLOTS, TRUE)) {
            $token = preg_match('/^[A-Za-z][A-Za-z0-9-]*\z/', $family) === 1
              ? $family
              : "'" . $family . "'";
            self::assertStringContainsString(
              '.' . $fontId . '{font-family:' . $token . ', var(--apex-font-'
              . $slot . '-fallback, ' . $fallback . ')}',
              $css,
              $label . ': utility class differs from the YAML.',
            );
          }
          else {
            self::assertStringNotContainsString(
              '.' . $fontId . '{',
              $css,
              $label . ': this slot writes no utility class.',
            );
          }
          $checked++;
        }
      }
    }

    // CONTROL: 48 body + 34 heading + 48 body again (heading slot's second
    // list) + 26 site-name + 26 page-title + 25 special = 207 today. An empty
    // provider would pass every loop above.
    self::assertGreaterThan(150, $checked, 'Almost no font was examined.');
  }

  /**
   * No font selected: nothing is written.
   */
  public function testNoSelectionWritesNothing(): void {
    self::assertSame('', $this->buildTypography([]));
  }

  /**
   * A font not in the slot's lists writes nothing for that slot.
   */
  public function testFontOutsideTheSlotListsIsIgnored(): void {
    // Akronim is a special font; the global slot reads the global list only.
    $css = $this->buildTypography([FontDataProviderInterface::SLOT_GLOBAL => 'akronim']);
    self::assertStringNotContainsString('--apex-font-global:', $css);
    self::assertStringNotContainsString('.akronim{', $css);
  }

}
