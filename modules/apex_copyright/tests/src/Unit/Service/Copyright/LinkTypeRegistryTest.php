<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit\Service\Copyright;

use Drupal\apex_copyright\Service\Copyright\LinkTypeRegistry;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests legal link-type registry resolution and icon loading.
 *
 * Covers the id => label option list, the per-id lookup (including the
 * unknown-id NULL gate), and getIcon() loading the shipped SVG twig files
 * through a mocked module extension list (unknown ids yield '').
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LinkTypeRegistry::class)]
#[Group('apex_copyright')]
final class LinkTypeRegistryTest extends UnitTestCase {

  /**
   * GetLinkTypeOptions maps every type id to its label.
   */
  public function testGetLinkTypeOptions(): void {
    $this->assertSame(
      [
        'privacy' => 'Privacy Policy',
        'terms' => 'Terms of Service',
        'cookie' => 'Cookie Policy',
        'accessibility' => 'Accessibility',
        'sitemap' => 'Sitemap',
        'contact' => 'Contact',
        'custom' => 'Custom Link',
      ],
      $this->registry()->getLinkTypeOptions(),
    );
  }

  /**
   * GetLinkType returns the full record for a known id.
   */
  public function testGetLinkType(): void {
    $this->assertSame(
      [
        'label' => 'Privacy Policy',
        'default_url' => '/privacy-policy',
        'icon' => 'privacy',
      ],
      $this->registry()->getLinkType('privacy'),
    );
  }

  /**
   * GetLinkType returns NULL for an unknown id.
   */
  public function testGetLinkTypeUnknownReturnsNull(): void {
    $this->assertNull($this->registry()->getLinkType('bogus'));
  }

  /**
   * GetIcon loads the type-specific SVG file; different types differ.
   */
  public function testGetIconLoadsSvg(): void {
    $registry = $this->registry();

    $privacy = $registry->getIcon('privacy');
    $terms = $registry->getIcon('terms');

    $this->assertStringStartsWith('<svg', $privacy);
    $this->assertStringContainsString('fill="currentColor"', $privacy);
    // Each type maps to a distinct icon file.
    $this->assertNotSame($privacy, $terms);
  }

  /**
   * The 'custom' type falls back to the shared link icon.
   */
  public function testGetIconCustomUsesLinkIcon(): void {
    $icon = $this->registry()->getIcon('custom');

    $this->assertStringStartsWith('<svg', $icon);
  }

  /**
   * An unknown id yields an empty icon string.
   */
  public function testGetIconUnknownReturnsEmpty(): void {
    $this->assertSame('', $this->registry()->getIcon('bogus'));
  }

  /**
   * Builds the registry wired to the real shipped module path.
   *
   * @return \Drupal\apex_copyright\Service\Copyright\LinkTypeRegistry
   *   The service under test.
   */
  private function registry(): LinkTypeRegistry {
    // Real module root so getIcon() reads the shipped icons/*.twig files.
    $moduleRoot = dirname(__DIR__, 5);
    $extensionList = $this->createMock(ModuleExtensionList::class);
    $extensionList->method('getPath')
      ->with('apex_copyright')
      ->willReturn($moduleRoot);

    return new LinkTypeRegistry($extensionList);
  }

}
