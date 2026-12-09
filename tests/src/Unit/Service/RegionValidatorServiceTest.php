<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service;

use Drupal\apex\Service\RegionValidatorService;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for RegionValidatorService.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(RegionValidatorService::class)]
#[Group('apex')]
class RegionValidatorServiceTest extends UnitTestCase {

  /**
   * The theme detection mock.
   *
   * @var \Drupal\apex\Service\ThemeDetectionServiceInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $themeDetection;

  /**
   * The region validator service.
   *
   * @var \Drupal\apex\Service\RegionValidatorService
   */
  protected RegionValidatorService $regionValidator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);

    $this->regionValidator = new RegionValidatorService(
      $this->themeDetection,
    );
  }

  /**
   * Test hasContent() with non-existent region.
   */
  public function testHasContentWithNonExistentRegion(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = ['content' => []];
    $result = $this->regionValidator->hasContent('sidebar_first', $page);

    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with empty region array.
   */
  public function testHasContentWithEmptyRegion(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = ['title' => []];
    $result = $this->regionValidator->hasContent('title', $page);

    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with region containing only meta properties.
   */
  public function testHasContentWithOnlyMetaProperties(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'title' => [
        '#cache' => ['tags' => ['node:1']],
        '#weight' => 0,
      ],
    ];

    $result = $this->regionValidator->hasContent('title', $page);
    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with region containing markup.
   */
  public function testHasContentWithMarkup(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'title' => [
        'block' => [
          '#markup' => '<h1>Title</h1>',
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('title', $page);
    $this->assertTrue($result);
  }

  /**
   * Test hasContent() with region containing plain text.
   */
  public function testHasContentWithPlainText(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'sidebar_first' => [
        'block' => [
          '#plain_text' => 'Some text content',
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('sidebar_first', $page);
    $this->assertTrue($result);
  }

  /**
   * Test hasContent() with region containing theme hook.
   */
  public function testHasContentWithThemeHook(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'content' => [
        'system_main' => [
          '#theme' => 'node',
          '#node' => (object) ['nid' => 1],
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('content', $page);
    $this->assertTrue($result);
  }

  /**
   * Test hasContent() with #access = FALSE.
   */
  public function testHasContentWithAccessFalse(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'sidebar_first' => [
        'block' => [
          '#markup' => 'Content',
          '#access' => FALSE,
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('sidebar_first', $page);
    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with #printed = TRUE.
   */
  public function testHasContentWithPrintedTrue(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'title' => [
        '#printed' => TRUE,
      ],
    ];

    $result = $this->regionValidator->hasContent('title', $page);
    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with nested renderable content.
   */
  public function testHasContentWithNestedContent(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'footer' => [
        'wrapper' => [
          '#type' => 'container',
          'inner' => [
            '#markup' => 'Footer content',
          ],
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('footer', $page);
    $this->assertTrue($result);
  }

  /**
   * Test hasContent() for non-APEX theme (fallback behavior).
   */
  public function testHasContentForNonApexTheme(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(FALSE);

    // For non-APEX, should use simple !empty() check.
    $page = [
      'title' => [
        '#cache' => ['tags' => ['node:1']],
      ],
    ];

    $result = $this->regionValidator->hasContent('title', $page);
    // Simple !empty() returns true.
    $this->assertTrue($result);
  }

  /**
   * Test checkMultiple() with multiple regions.
   */
  public function testCheckMultiple(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'title' => [
        'block' => ['#markup' => 'Title'],
      ],
      'sidebar_first' => [],
      'content' => [
        'main' => ['#markup' => 'Content'],
      ],
      'sidebar_second' => [
        '#cache' => ['tags' => []],
      ],
    ];

    $regions = ['title', 'sidebar_first', 'content', 'sidebar_second', 'non_existent'];
    $results = $this->regionValidator->checkMultiple($regions, $page);

    $expected = [
      'title' => TRUE,
      'sidebar_first' => FALSE,
      'content' => TRUE,
      'sidebar_second' => FALSE,
      'non_existent' => FALSE,
    ];

    $this->assertEquals($expected, $results);
  }

  /**
   * Test hasContent() with empty markup string.
   */
  public function testHasContentWithEmptyMarkup(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'title' => [
        'block' => [
          '#markup' => '',
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('title', $page);
    $this->assertFalse($result);
  }

  /**
   * Test hasContent() with type but no content.
   */
  public function testHasContentWithTypeOnly(): void {
    $this->themeDetection->method('isApexTheme')->willReturn(TRUE);

    $page = [
      'content' => [
        'form' => [
          '#type' => 'container',
          // No children.
        ],
      ],
    ];

    $result = $this->regionValidator->hasContent('content', $page);
    // Has #type, considered renderable.
    $this->assertTrue($result);
  }

}
