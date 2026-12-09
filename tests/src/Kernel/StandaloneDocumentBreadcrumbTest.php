<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Document\StandaloneDocument;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The standalone head JSON-LD carries a BreadcrumbList unless the caller sets one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StandaloneDocument::class)]
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class StandaloneDocumentBreadcrumbTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['system'];

  /**
   * Two items: the site name at the front URL, then the page at its URL.
   */
  public function testBreadcrumbListIsAdded(): void {
    $data = $this->jsonLd([]);

    self::assertSame('BreadcrumbList', $data['breadcrumb']['@type']);
    $items = $data['breadcrumb']['itemListElement'];
    self::assertCount(2, $items);
    self::assertSame(1, $items[0]['position']);
    self::assertSame('Test site', $items[0]['name']);
    self::assertSame($data['isPartOf']['url'], $items[0]['item']);
    self::assertSame(2, $items[1]['position']);
    self::assertSame('Page name', $items[1]['name']);
    self::assertSame($data['url'], $items[1]['item']);
  }

  /**
   * A breadcrumb passed in $extra is kept untouched.
   */
  public function testCallerBreadcrumbWins(): void {
    $data = $this->jsonLd(['breadcrumb' => ['@type' => 'BreadcrumbList', 'itemListElement' => []]]);

    self::assertSame([], $data['breadcrumb']['itemListElement']);
  }

  /**
   * Returns the decoded JSON-LD of head() for a core route.
   *
   * @param array<string, mixed> $extra
   *   Extra schema.org properties.
   *
   * @return array<string, mixed>
   *   The decoded data.
   */
  private function jsonLd(array $extra): array {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('name')->willReturn('Test site');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);
    $theme = $this->createMock(ThemeDetectionServiceInterface::class);
    $theme->method('getActiveThemeName')->willReturn('stark');
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $document = new StandaloneDocument(
      $theme,
      $this->container->get('renderer'),
      $configFactory,
      $this->createMock(LanguageManagerInterface::class),
      $settings,
      $this->createMock(FileUrlGeneratorInterface::class),
    );
    $head = $document->head('system.401', 'Page name', 'Description', 'WebPage', $extra);
    return json_decode((string) $head['json_ld'], TRUE, 512, JSON_THROW_ON_ERROR);
  }

}
