<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_color\Unit\Service\Color;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_color\Service\Color\ColorAttributeProviderInterface;
use Drupal\apex_color\Service\Color\RegionColorStateWriter;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests RegionColorStateWriter input validation.
 *
 * Covers the boundary between user input (Live Editor) and theme config
 * storage: unknown regions, unknown attributes, unsafe color values and
 * empty-clears.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionColorStateWriter::class)]
#[Group('apex_color')]
#[Group('apex')]
final class RegionColorStateWriterTest extends TestCase {

  /**
   * Canonical regions for testing.
   *
   * @var array<string, array{label: string}>
   */
  private const CANONICAL_REGIONS = [
    'header' => ['label' => 'Header'],
    'content' => ['label' => 'Content'],
  ];

  /**
   * Canonical attribute keys accepted by the fake provider.
   *
   * @var list<string>
   */
  private const CANONICAL_ATTRS = ['background', 'text'];

  /**
   * Tracks set/clear calls on the fake editable config.
   *
   * @var array<string, string|null>
   */
  private array $configState = [];

  /**
   * The writer under test.
   */
  private RegionColorStateWriter $writer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->configState = [];

    $editableConfig = $this->createMock(Config::class);
    $editableConfig->method('set')->willReturnCallback(
      function (string $key, string $value): Config {
        $this->configState[$key] = $value;
        return $this->createMock(Config::class);
      },
    );
    $editableConfig->method('clear')->willReturnCallback(
      function (string $key): Config {
        $this->configState[$key] = NULL;
        return $this->createMock(Config::class);
      },
    );
    $editableConfig->method('save')->willReturn($editableConfig);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('getEditable')->willReturn($editableConfig);

    $attributeProvider = $this->createMock(ColorAttributeProviderInterface::class);
    $attributeProvider->method('getAttribute')
      ->willReturnCallback(
        static fn (string $key): ?array =>
          in_array($key, self::CANONICAL_ATTRS, TRUE)
            ? ['key' => $key]
            : NULL,
      );
    $attributeProvider->method('getAttributeKeys')
      ->willReturn(self::CANONICAL_ATTRS);

    $regionsProvider = $this->createMock(RegionsProviderInterface::class);
    $regionsProvider->method('getRegions')
      ->willReturn(self::CANONICAL_REGIONS);

    $sanitizer = $this->createMock(CssColorSanitizerInterface::class);
    $sanitizer->method('isValid')
      ->willReturnCallback(
        static fn (string $value, bool $allowGradients = FALSE): bool =>
          (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value),
      );

    $this->writer = new RegionColorStateWriter(
      $configFactory,
      $attributeProvider,
      $regionsProvider,
      $sanitizer,
    );
  }

  /**
   * A valid region and attribute pair reaches the config state.
   */
  public function testWriteStateAcceptsValidRegionAndAttribute(): void {
    $ok = $this->writer->writeState(
      ['header' => ['background' => '#abcdef']],
      'apex_theme',
    );
    $this->assertTrue($ok);
    $this->assertSame('#abcdef', $this->configState['color__header_background']);
  }

  /**
   * An unknown region is rejected and nothing is written.
   */
  public function testWriteStateRejectsUnknownRegion(): void {
    $this->writer->writeState(
      ['evil_region' => ['background' => '#abcdef']],
      'apex_theme',
    );
    $this->assertArrayNotHasKey('color__evil_region_background', $this->configState);
  }

  /**
   * An unknown attribute is rejected and nothing is written.
   */
  public function testWriteStateRejectsUnknownAttribute(): void {
    $this->writer->writeState(
      ['header' => ['evil_attr' => '#abcdef']],
      'apex_theme',
    );
    $this->assertArrayNotHasKey('color__header_evil_attr', $this->configState);
  }

  /**
   * An invalid hex value is rejected and nothing is written.
   */
  public function testWriteStateRejectsInvalidHex(): void {
    $this->writer->writeState(
      ['header' => ['background' => 'javascript:alert(1)']],
      'apex_theme',
    );
    $this->assertArrayNotHasKey('color__header_background', $this->configState);
  }

  /**
   * An empty value clears the stored color.
   */
  public function testWriteStateClearsOnEmptyValue(): void {
    $this->writer->writeState(
      ['header' => ['background' => '']],
      'apex_theme',
    );
    $this->assertArrayHasKey('color__header_background', $this->configState);
    $this->assertNull($this->configState['color__header_background']);
  }

}
