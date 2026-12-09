<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit\Plugin\Block;

use Drupal\apex\Service\Security\CssClassValidator;
use Drupal\apex_copyright\Plugin\Block\CopyrightBlock;
use Drupal\apex_copyright\Service\Copyright\LinkTypeRegistryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests that legal links given as a list fold into the type-keyed shape.
 *
 * Recipes and Hatchout packages write copyright__legal_links as a list. Core
 * merges it after the typed defaults, so before the fix the live links sat
 * under integer keys: the block form hid them and a form save dropped them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(CopyrightBlock::class)]
#[Group('apex_copyright')]
final class CopyrightLegalLinksListTest extends UnitTestCase {

  /**
   * The link types the mocked registry reports.
   *
   * @var array<string, array{label: string, default_url: string}>
   */
  private const LINK_TYPES = [
    'privacy' => ['label' => 'Privacy Policy', 'default_url' => '/privacy'],
    'terms' => ['label' => 'Terms of Use', 'default_url' => '/terms'],
    'accessibility' => ['label' => 'Accessibility', 'default_url' => '/accessibility'],
    'custom' => ['label' => 'Custom Link', 'default_url' => ''],
  ];

  /**
   * Returns the legal links as a package writes them: a list.
   *
   * @return list<array<string, mixed>>
   *   The listed links.
   */
  private static function listedLinks(): array {
    return [
      self::link('privacy', 'Privacy', 0, FALSE),
      self::link('terms', 'Terms', 1, FALSE),
      self::link('custom', 'Verify', 2, TRUE),
    ];
  }

  /**
   * Returns one enabled legal link whose URL is derived from its label.
   *
   * @param string $type
   *   The link type.
   * @param string $label
   *   The link label.
   * @param int $weight
   *   The link weight.
   * @param bool $newTab
   *   Whether the link opens in a new tab.
   *
   * @return array<string, mixed>
   *   The link.
   */
  private static function link(string $type, string $label, int $weight, bool $newTab): array {
    return [
      'type' => $type,
      'label' => $label,
      'url' => 'https://example.com/' . strtolower($label),
      'weight' => $weight,
      'enabled' => TRUE,
      'new_tab' => $newTab,
    ];
  }

  /**
   * Builds a CopyrightBlock over the given configuration.
   *
   * @param array<string, mixed> $config
   *   Block configuration overrides.
   *
   * @return \Drupal\apex_copyright\Plugin\Block\CopyrightBlock
   *   The block under test.
   */
  private function block(array $config): CopyrightBlock {
    $registry = $this->createMock(LinkTypeRegistryInterface::class);
    $registry->method('getLinkTypes')->willReturn(self::LINK_TYPES);
    $registry->method('getLinkTypeOptions')->willReturn(
      array_map(static fn(array $type): string => $type['label'], self::LINK_TYPES),
    );
    $registry->method('getLinkType')->willReturnCallback(
      static fn(string $type): ?array => self::LINK_TYPES[$type] ?? NULL,
    );

    $siteConfig = $this->createMock(ImmutableConfig::class);
    $siteConfig->method('get')->willReturn('Example');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($siteConfig);

    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(gmmktime(12, 0, 0, 6, 15, 2026));

    $block = new CopyrightBlock(
      $config,
      'apex_copyright_block',
      ['provider' => 'apex_copyright'],
      $registry,
      $configFactory,
      $this->createMock(RequestStack::class),
      $this->createMock(ThemeManagerInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
      new CssClassValidator(new NullLogger()),
      $this->createMock(RendererInterface::class),
      $time,
    );
    $block->setStringTranslation($this->getStringTranslationStub());

    return $block;
  }

  /**
   * A listed link replaces the default of its type; custom gets its own key.
   */
  public function testListInputFoldsIntoTypedKeys(): void {
    $links = $this->block(['copyright__legal_links' => self::listedLinks()])
      ->getConfiguration()['copyright__legal_links'];

    foreach (array_keys($links) as $key) {
      $this->assertIsString($key);
    }
    $this->assertTrue($links['privacy']['enabled']);
    $this->assertSame('https://example.com/privacy', $links['privacy']['url']);
    $this->assertTrue($links['terms']['enabled']);
    // The type nobody listed keeps its disabled default.
    $this->assertFalse($links['accessibility']['enabled']);
    $this->assertSame('https://example.com/verify', $links['custom_2']['url']);
    $this->assertCount(4, $links);
  }

  /**
   * Type-keyed input, the shape the block form saves, is left unchanged.
   */
  public function testNamedInputIsUnchanged(): void {
    $named = [
      'privacy' => self::listedLinks()[0],
      'custom_1700000000' => self::listedLinks()[2],
    ];

    $links = $this->block(['copyright__legal_links' => $named])
      ->getConfiguration()['copyright__legal_links'];

    $this->assertSame($named['privacy'], $links['privacy']);
    $this->assertSame($named['custom_1700000000'], $links['custom_1700000000']);
    $this->assertArrayNotHasKey('custom_2', $links);
  }

  /**
   * Normalizing twice gives the same result, so a re-save is stable.
   */
  public function testNormalizationIsIdempotent(): void {
    $once = CopyrightBlock::normalizeLegalLinks(self::listedLinks());

    $this->assertSame($once, CopyrightBlock::normalizeLegalLinks($once));
  }

  /**
   * A second entry of one type and an untyped entry keep unique keys.
   */
  public function testDuplicateAndUntypedEntriesAreKept(): void {
    $links = CopyrightBlock::normalizeLegalLinks([
      0 => ['type' => 'privacy', 'label' => 'Privacy', 'url' => '/privacy'],
      1 => ['type' => 'privacy', 'label' => 'Privacy (EU)', 'url' => '/privacy-eu'],
      2 => ['label' => 'Imprint', 'url' => '/imprint'],
    ]);

    $this->assertSame('/privacy', $links['privacy']['url']);
    $this->assertSame('/privacy-eu', $links['privacy_1']['url']);
    $this->assertSame('/imprint', $links['link_2']['url']);
    $this->assertCount(3, $links);
  }

  /**
   * The block form shows a row for every listed link.
   */
  public function testFormShowsTheListedLinks(): void {
    $block = $this->block(['copyright__legal_links' => self::listedLinks()]);
    $form = [];
    $form = $block->blockForm($form, new FormState());

    $table = $form['legal_links_tab']['copyright__legal_links'];
    $this->assertTrue($table['privacy']['enabled']['#default_value']);
    $this->assertSame('https://example.com/terms', $table['terms']['url']['#default_value']);
    $this->assertSame('https://example.com/verify', $table['custom_2']['url']['#default_value']);
  }

  /**
   * Submitting the form keeps the listed links, enabled, under their keys.
   */
  public function testSubmitKeepsTheListedLinks(): void {
    $block = $this->block(['copyright__legal_links' => self::listedLinks()]);
    $rows = [];
    foreach ($block->getConfiguration()['copyright__legal_links'] as $key => $link) {
      $rows[$key] = [
        'type' => ['type_value' => $link['type']],
        'label' => $link['label'],
        'url' => $link['url'],
        'weight' => $link['weight'],
        'enabled' => $link['enabled'] ? 1 : 0,
        'new_tab' => $link['new_tab'] ? 1 : 0,
      ];
    }
    $formState = new FormState();
    $formState->setValues(['legal_links_tab' => ['copyright__legal_links' => $rows]]);
    $form = [];

    $block->blockSubmit($form, $formState);
    $links = $block->getConfiguration()['copyright__legal_links'];

    $this->assertTrue($links['privacy']['enabled']);
    $this->assertTrue($links['terms']['enabled']);
    $this->assertTrue($links['custom_2']['enabled']);
    $this->assertTrue($links['custom_2']['new_tab']);
  }

}
