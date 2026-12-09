<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_display\Unit\EventSubscriber;

use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_display\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_display\Service\Display\RegionVisibilityInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The clickable-images description matches what js/clickable-images.js does.
 *
 * DEFECTS.md B6-C, apex_display #6. The old description ("Excludes logos,
 * user pictures, and icons.") named only 3 of the 11 ancestor selectors
 * EXCLUDED_ANCESTORS actually excludes (js/clickable-images.js:21-33), plus
 * the separate "icon" class check. This test reads the ancestor list out of
 * the shipped JS file and asserts the description text names every one of
 * its subjects, so a JS exclusion added later without a matching wording
 * update fails here rather than silently going stale again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_display')]
final class ThemeSettingsSubscriberTest extends UnitTestCase {

  /**
   * The description names a concept for every JS exclusion selector.
   *
   * Each EXCLUDED_ANCESTORS selector is mapped to the word(s) the
   * description must contain for it. This is the red-proof: reverting the
   * fix restores "Excludes logos, user pictures, and icons." which is
   * missing every key below except 'logo', 'user picture' and 'icon'.
   */
  public function testDescriptionNamesEveryJsExclusion(): void {
    $selectorWords = [
      '.site-logo' => 'logo',
      '.field--name-user-picture' => 'user picture',
      '.field--type-text-long' => 'rich-text body',
      '.field--type-text-with-summary' => 'rich-text body',
      '.apex-comment__picture' => 'comment',
      '.node__author-image' => 'author image',
      '.menu' => 'menu',
      '.toolbar-bar' => 'toolbar',
      '#toolbar-administration' => 'toolbar',
      '.form-item' => 'form field',
      '.form-wrapper' => 'form field',
    ];

    $jsExclusions = $this->parseJsExcludedAncestors();
    $this->assertSame(
      array_keys($selectorWords),
      $jsExclusions,
      'js/clickable-images.js:EXCLUDED_ANCESTORS changed; update the '
      . 'selector => word map above and the field description together.',
    );

    $description = (string) $this->fieldDescription();

    foreach (array_unique($selectorWords) as $word) {
      $this->assertStringContainsString(
        $word,
        $description,
        sprintf('The clickable-images description does not mention "%s", which js/clickable-images.js excludes.', $word),
      );
    }

    // The icon exclusion is a class check, not an ancestor selector, but it
    // is real behavior (js/clickable-images.js:53-58) and must be named too.
    $this->assertStringContainsString('icon', $description);

    // Rule 21a: the description is exactly one t() call — asserted by
    // construction here (fieldDescription() reads a single '#description'
    // key) — and never contains HTML (rule 21).
    $this->assertStringNotContainsString('<', $description);
  }

  /**
   * Parses EXCLUDED_ANCESTORS out of the shipped JS.
   *
   * So this test cannot drift from the file it is meant to guard.
   *
   * @return list<string>
   *   The CSS selectors, in file order.
   */
  private function parseJsExcludedAncestors(): array {
    $path = dirname(__DIR__, 4) . '/js/clickable-images.js';
    $this->assertFileExists($path, 'The clickable-images behavior moved; this test measures nothing.');
    $contents = (string) file_get_contents($path);

    $this->assertMatchesRegularExpression(
      '/EXCLUDED_ANCESTORS\s*=\s*\[(.*?)\]\.join/s',
      $contents,
      'EXCLUDED_ANCESTORS is no longer a simple joined array; update the parser.',
    );
    preg_match('/EXCLUDED_ANCESTORS\s*=\s*\[(.*?)\]\.join/s', $contents, $matches);

    preg_match_all("/'([^']+)'/", $matches[1], $selectorMatches);

    return $selectorMatches[1];
  }

  /**
   * Builds the subscriber, runs the form alter, and reads the field back.
   *
   * @return string|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   The clickable-images checkbox's '#description'.
   */
  private function fieldDescription(): string|\Stringable {
    $themeDetection = $this->createMock(ThemeDetectionServiceInterface::class);
    $themeDetection->method('isApexBasedTheme')->willReturn(TRUE);

    $regionVisibility = $this->createMock(RegionVisibilityInterface::class);

    $themeSettingsProvider = $this->createMock(ThemeSettingsProvider::class);
    $themeSettingsProvider->method('getSetting')->willReturn(NULL);

    $subscriber = new ThemeSettingsSubscriber($themeDetection, $regionVisibility, $themeSettingsProvider);
    $subscriber->setStringTranslation($this->getStringTranslationStub());

    $form = [
      'apex_settings' => [
        'global' => [
          'interface_behavior' => [],
        ],
      ],
    ];
    $formState = $this->createMock(FormStateInterface::class);
    $event = new ThemeSettingsFormEvent($form, $formState, 'apex_theme');

    $subscriber->onThemeSettingsFormAlter($event);

    $built = $event->getForm();
    $field = $built['apex_settings']['global']['interface_behavior']['display__clickable_images_on'] ?? NULL;
    $this->assertIsArray($field, 'The clickable-images field was not added to the form.');

    return $field['#description'];
  }

}
