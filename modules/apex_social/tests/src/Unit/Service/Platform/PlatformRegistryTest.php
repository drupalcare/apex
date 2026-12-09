<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_social\Unit\Service\Platform;

use Drupal\apex_social\ApexSocialDefaults;
use Drupal\apex_social\Service\Platform\PlatformRegistry;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests platform lookup and icon/color/label resolution.
 *
 * Loads the shipped config/platforms.yml through a mocked extension path
 * resolver, so the real platform definitions are exercised. Covers the
 * per-id lookup, the icon/brand-color/label accessors, the built-in check,
 * and the option list (id => label).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PlatformRegistry::class)]
#[Group('apex_social')]
final class PlatformRegistryTest extends UnitTestCase {

  /**
   * GetPlatform returns the full record for a known platform.
   */
  public function testGetPlatformReturnsRecord(): void {
    $platform = $this->registry()->getPlatform('facebook');

    $this->assertIsArray($platform);
    $this->assertSame('Facebook', $platform['label']);

    // The brand color is not here: the CSS custom properties in
    // components/icons/icons.css own it, and the SVG references the variable.
    $this->assertStringContainsString(
      'var(--apex-social-facebook)',
      $platform['icon'],
    );
    $this->assertArrayNotHasKey('color', $platform);
  }

  /**
   * GetIcon returns the SVG markup, or '' for unknown ids.
   */
  public function testGetIcon(): void {
    $registry = $this->registry();

    $icon = $registry->getIcon('linkedin');
    $this->assertStringContainsString('apex-social-icon__svg', $icon);
    $this->assertStringContainsString('var(--apex-social-linkedin)', $icon);
    $this->assertSame('', $registry->getIcon('bogus'));
  }

  /**
   * The fill picks the artwork: disc with no fill, the logo alone otherwise.
   */
  public function testTheFillPicksTheArtwork(): void {
    $registry = $this->registry();
    $platform = $registry->getPlatform('linkedin');
    $this->assertIsArray($platform);
    // Control: the two artworks differ, or every assertion below is moot.
    $this->assertNotEmpty($platform['icon_glyph'] ?? '');
    $this->assertNotSame($platform['icon'], $platform['icon_glyph']);

    $this->assertSame($platform['icon'], $registry->getIcon('linkedin'));
    $this->assertSame($platform['icon'], $registry->getIcon('linkedin', 'none'));
    $this->assertSame($platform['icon_glyph'], $registry->getIcon('linkedin', 'solid'));
    $this->assertSame($platform['icon_glyph'], $registry->getIcon('linkedin', 'outline'));
    // An unknown fill falls back to the disc, never to an empty icon.
    $this->assertSame($platform['icon'], $registry->getIcon('linkedin', 'bogus'));
  }

  /**
   * Every fill the block offers has an artwork, and nothing else does.
   */
  public function testEveryFillHasAnArtwork(): void {
    $schema = Yaml::decode((string) file_get_contents(
      dirname(__DIR__, 5) . '/config/schema/apex_social.schema.yml',
    ));
    $fills = $schema['block.settings.apex_social_icons']['mapping']['social__fill']['constraints']['Choice']['choices'] ?? [];
    // Control: the parser found the vocabulary.
    $this->assertGreaterThanOrEqual(3, count($fills));

    $this->assertSame($fills, array_keys(ApexSocialDefaults::FILL_ARTWORK));
  }

  /**
   * IsBuiltIn distinguishes shipped platforms from unknown ids.
   */
  public function testIsBuiltIn(): void {
    $registry = $this->registry();

    $this->assertTrue($registry->isBuiltIn('facebook'));
    $this->assertTrue($registry->isBuiltIn('rss'));
    $this->assertFalse($registry->isBuiltIn('bogus'));
  }

  /**
   * GetPlatform returns NULL for an unregistered id.
   */
  public function testGetPlatformUnknownReturnsNull(): void {
    $this->assertNull($this->registry()->getPlatform('bogus'));
  }

  /**
   * GetPlatformOptions maps every shipped id to its label.
   */
  public function testGetPlatformOptions(): void {
    $options = $this->registry()->getPlatformOptions();

    // All 17 shipped platforms are present, keyed by id => label.
    $this->assertCount(17, $options);
    $this->assertSame('Facebook', $options['facebook']);
    $this->assertSame('X (Twitter)', $options['twitter']);
    $this->assertSame('RSS', $options['rss']);
    $this->assertArrayNotHasKey('bogus', $options);
  }

  /**
   * Builds a registry wired to the real shipped platforms.yml.
   *
   * @return \Drupal\apex_social\Service\Platform\PlatformRegistry
   *   The service under test.
   */
  private function registry(): PlatformRegistry {
    // Real module root so loadPlatforms() reads the shipped config file.
    $moduleRoot = dirname(__DIR__, 5);
    $pathResolver = $this->createMock(ExtensionPathResolver::class);
    $pathResolver->method('getPath')
      ->with('module', 'apex_social')
      ->willReturn($moduleRoot);

    return new PlatformRegistry($pathResolver);
  }

}
