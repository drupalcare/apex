<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit\Service\Style;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_style\Service\Style\BodyClassBuilderInterface;
use Drupal\apex_style\Service\Style\RegionStyleInterface;
use Drupal\apex_style\Service\Style\StylePreprocessor;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\node\NodeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * A node's own render array declares what its reading-mode dressing reads.
 *
 * `processNodeVariables()` writes a class and a stylesheet into the node's
 * render array, which is cached separately from the page, so the
 * `config:<theme>.settings` tag from `ApexStyleHooks::pageAttachmentsAlter()`
 * does not reach it.
 *
 * A Unit test on purpose: the page response already carries that tag, so a
 * Functional `X-Drupal-Cache-Tags` assertion cannot go red; the assertion is
 * made on the array the method writes.
 *
 * `testAnUndressedNodeStillDependsOnTheSetting()` is load-bearing: a node
 * rendering without the class must be invalidated when its content type is
 * ticked, which a tag inside the branch would miss.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(StylePreprocessor::class)]
#[Group('apex_style')]
final class StylePreprocessorNodeCacheTest extends UnitTestCase {

  /**
   * The theme every case renders under.
   */
  private const THEME = 'apex_theme';

  /**
   * The tag the node must carry, derived from that theme.
   */
  private const TAG = 'config:apex_theme.settings';

  /**
   * A node that is not dressed still depends on the setting that decides it.
   */
  public function testAnUndressedNodeStillDependsOnTheSetting(): void {
    $variables = $this->nodeVariables('page');

    $this->preprocessor(['style__reading_mode_list' => ['article']])
      ->processNodeVariables($variables);

    // Control: this node really is undressed.
    self::assertNotContains(
      'apex-style-reading-mode',
      $variables['attributes']['class'] ?? [],
    );
    self::assertArrayNotHasKey('#attached', $variables);

    // Asserted before indexing: otherwise assertContains() throws a TypeError
    // (null given) instead of naming the absent tag.
    self::assertArrayHasKey('#cache', $variables);
    self::assertContains(self::TAG, $variables['#cache']['tags']);
    self::assertContains('theme', $variables['#cache']['contexts']);
  }

  /**
   * A dressed node carries the same tag as the undressed one.
   */
  public function testADressedNodeCarriesTheSameTag(): void {
    $variables = $this->nodeVariables('article');

    $this->preprocessor(['style__reading_mode_list' => ['article']])
      ->processNodeVariables($variables);

    self::assertContains(
      'apex-style-reading-mode',
      $variables['attributes']['class'],
    );
    self::assertContains(
      'apex_style/reading-mode',
      $variables['#attached']['library'],
    );

    self::assertArrayHasKey('#cache', $variables);
    self::assertContains(self::TAG, $variables['#cache']['tags']);
    self::assertContains('theme', $variables['#cache']['contexts']);
  }

  /**
   * A teaser is left entirely alone, cache metadata included.
   *
   * Negative control: reading mode is full-view-mode only, so a teaser must
   * not get the tag; writing it on every node would pass both tests above.
   */
  public function testATeaserIsLeftEntirelyAlone(): void {
    $variables = $this->nodeVariables('article', 'teaser');

    $this->preprocessor(['style__reading_mode_list' => ['article']])
      ->processNodeVariables($variables);

    self::assertArrayNotHasKey('#cache', $variables);
    self::assertArrayNotHasKey('#attached', $variables);
    self::assertArrayNotHasKey('attributes', $variables);
  }

  /**
   * Builds the service with everything but the settings provider inert.
   *
   * @param array<string, mixed> $stored
   *   Stored theme settings keyed by setting name; anything absent resolves
   *   to NULL, which is what an unseeded key returns.
   *
   * @return \Drupal\apex_style\Service\Style\StylePreprocessor
   *   The service under test.
   */
  private function preprocessor(array $stored): StylePreprocessor {
    $themeDetection = $this->createMock(
      ThemeDetectionServiceInterface::class,
    );
    $themeDetection->method('getActiveThemeName')->willReturn(self::THEME);

    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')
      ->willReturnCallback(
        static fn (string $key): mixed => $stored[$key] ?? NULL,
      );

    return new StylePreprocessor(
      $this->createMock(RegionStyleInterface::class),
      $themeDetection,
      $this->createMock(CurrentPathStack::class),
      $this->createMock(CssClassValidatorInterface::class),
      $this->createMock(BodyClassBuilderInterface::class),
      $provider,
    );
  }

  /**
   * Builds the variables array a node preprocess would hand over.
   *
   * @param string $type
   *   The node's content-type machine name.
   * @param string $viewMode
   *   The view mode being rendered.
   *
   * @return array<string, mixed>
   *   The variables array, carrying nothing the method does not put there.
   */
  private function nodeVariables(
    string $type,
    string $viewMode = 'full',
  ): array {
    $node = $this->createMock(NodeInterface::class);
    $node->method('getType')->willReturn($type);

    return ['node' => $node, 'view_mode' => $viewMode];
  }

}
