<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit\Service\Performance;

use Drupal\apex_performance\Service\Performance\LcpPreloadBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\image\ImageStyleInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the LCP preload link builder.
 *
 * Pins the exact <link rel="preload"> attributes, image attributes, and
 * cache tags for a simple and a responsive image, plus the NULL paths
 * (no image style, no LCP-enabled style).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(LcpPreloadBuilder::class)]
#[Group('apex_performance')]
final class LcpPreloadBuilderTest extends UnitTestCase {

  /**
   * A URI with no image-style segment yields no preload.
   */
  public function testNoImageStyleReturnsNull(): void {
    $builder = $this->builder([]);

    $this->assertNull($builder->buildPreload(['uri' => 'public://plain.jpg']));
  }

  /**
   * A known style that is not LCP-enabled yields no preload.
   */
  public function testNonEnabledStyleReturnsNull(): void {
    $builder = $this->builder(['large' => FALSE]);

    $result = $builder->buildPreload([
      'uri' => 'public://styles/large/public/hero.jpg',
    ]);

    $this->assertNull($result);
  }

  /**
   * A simple LCP image builds a preload link and eager image attributes.
   */
  public function testSimpleImagePreload(): void {
    $builder = $this->builder(['hero' => TRUE]);

    $result = $builder->buildPreload([
      'uri' => 'public://styles/hero/public/banner.jpg',
      'attributes' => ['src' => '/files/styles/hero/public/banner.jpg'],
    ]);

    $this->assertSame(
      [
        [
          '#type' => 'html_tag',
          '#tag' => 'link',
          '#attributes' => [
            'rel' => 'preload',
            'as' => 'image',
            'fetchpriority' => 'high',
            'href' => '/files/styles/hero/public/banner.jpg',
          ],
        ],
        'apex_performance_lcp_preload',
      ],
      $result['link_element'],
    );
    $this->assertSame(
      ['fetchpriority' => 'high', 'loading' => 'eager'],
      $result['image_attributes'],
    );
    $this->assertSame(['config:image.style.hero'], $result['cache_tags']);
  }

  /**
   * A responsive image carries imagesrcset/imagesizes and multi-style tags.
   */
  public function testResponsiveImagePreload(): void {
    $srcset = '/files/styles/small/public/x.jpg 400w, '
      . '/files/styles/large/public/x.jpg 800w';
    $builder = $this->builder(['small' => FALSE, 'large' => TRUE]);

    $result = $builder->buildPreload([
      'uri' => 'public://styles/small/public/x.jpg',
      'attributes' => [
        'srcset' => $srcset,
        'sizes' => '100vw',
      ],
    ]);

    $this->assertSame(
      [
        'rel' => 'preload',
        'as' => 'image',
        'fetchpriority' => 'high',
        'imagesrcset' => $srcset,
        'imagesizes' => '100vw',
        'href' => 'public://styles/small/public/x.jpg',
      ],
      $result['link_element'][0]['#attributes'],
    );
    // Cache tags cover every checked style: URI style first, then srcset.
    $this->assertSame(
      ['config:image.style.small', 'config:image.style.large'],
      $result['cache_tags'],
    );
  }

  /**
   * Builds the service over a map of image-style name => lcp_preload flag.
   *
   * @param array<string, bool> $styles
   *   Image style machine name => whether LCP preload is enabled.
   *
   * @return \Drupal\apex_performance\Service\Performance\LcpPreloadBuilder
   *   The service under test.
   */
  private function builder(array $styles): LcpPreloadBuilder {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('load')->willReturnCallback(
      function (string $name) use ($styles): ?ImageStyleInterface {
        if (!array_key_exists($name, $styles)) {
          return NULL;
        }
        $style = $this->createMock(ImageStyleInterface::class);
        $style->method('getThirdPartySetting')
          ->with('apex_performance', 'lcp_preload', FALSE)
          ->willReturn($styles[$name]);
        return $style;
      },
    );

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->with('image_style')
      ->willReturn($storage);

    return new LcpPreloadBuilder($entityTypeManager);
  }

}
