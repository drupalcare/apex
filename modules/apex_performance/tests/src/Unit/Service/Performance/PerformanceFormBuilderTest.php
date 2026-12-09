<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_performance\Unit\Service\Performance;

use Drupal\apex_performance\Service\Performance\PerformanceFormBuilder;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the embed-facade display text to what the code actually does.
 *
 * B6-E (DEFECTS.md: "Vimeo facades get no thumbnail (empty thumbnail URL
 * passed)", embed-facade.js:397-404). `apex-performance-embed-facade.js`
 * always passes an empty thumbnail URL for Vimeo: unlike YouTube, which has
 * a static, ID-derived CDN URL (img.youtube.com/vi/ID/...), Vimeo's
 * thumbnail lives behind an internal CDN id that only its oEmbed/API
 * response reveals, and fetching one would mean an outbound request on
 * every page render — the exact cost this facade exists to remove. So the
 * Vimeo facade always renders the CSS "no-thumbnail fallback" (a
 * provider-tinted gradient plus the branded play button;
 * apex-performance-embed-facade.css, "Provider Backgrounds" section) — a
 * deliberate styled placeholder with an accessible label
 * (`aria-label="Play @title"` on the facade itself), never a blank or
 * broken image.
 *
 * The actual defect was in the FORM TEXT, not the rendering: the Vimeo
 * checkbox and the "Facade display" select both promised, unconditionally,
 * "thumbnail... video preview image from the provider" — false for Vimeo.
 * This pins the corrected copy so it cannot drift back to that claim.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PerformanceFormBuilder::class)]
#[Group('apex_performance')]
final class PerformanceFormBuilderTest extends UnitTestCase {

  /**
   * The Vimeo checkbox no longer promises a thumbnail it never delivers.
   */
  public function testVimeoDescriptionDoesNotPromiseAThumbnail(): void {
    $element = $this->buildMediaTabElement();
    $description = (string) $element['media_optimization']['facades_fieldset']['facades_settings']['performance__embed_facades_vimeo_on']['#description'];

    $this->assertStringNotContainsString(
      'thumbnail + play button facade',
      $description,
      'Vimeo never gets a thumbnail (embed-facade.js always passes an empty URL), so the description must not promise one.',
    );
    $this->assertStringContainsString(
      'placeholder',
      $description,
      'The description should name the styled placeholder Vimeo actually shows.',
    );
  }

  /**
   * The "Facade display" select names Vimeo as the thumbnail exception.
   */
  public function testFacadeDisplayDescriptionNamesTheVimeoException(): void {
    $element = $this->buildMediaTabElement();
    $description = (string) $element['media_optimization']['facades_fieldset']['facades_settings']['display_style_row']['performance__embed_facades_display']['#description'];

    $this->assertStringNotContainsString(
      'Thumbnail fetches the video preview image from the provider.',
      $description,
      'That sentence is false for Vimeo, which never provides a thumbnail.',
    );
    $this->assertStringContainsString(
      'Vimeo',
      $description,
      'The display-mode description must say Vimeo is the exception.',
    );
  }

  /**
   * Builds the Performance accordion with an inert theme-settings provider.
   *
   * @return array<string, mixed>
   *   The accordion element after buildTabs().
   */
  private function buildMediaTabElement(): array {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

    $builder = new PerformanceFormBuilder($settings);
    $builder->setStringTranslation($this->getStringTranslationStub());

    $element = [];
    $builder->buildTabs($element, 'apex_theme');

    return $element;
  }

}
