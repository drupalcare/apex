<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every widget paragraph template wraps its output in `.pb-content__full`.
 *
 * Owner rule, 2026-12-01: every widget template uses Paragraphs Bundles' own
 * classes so PB's width rules apply (for example
 * `.node--view-mode-full .pb-content__full:not(.pb-width-own)`). The wrapper
 * must sit inside `{% block content %}`. See the README, "Layout rule".
 *
 * Twig comments are stripped first: the docblocks name the class in prose and
 * must not satisfy the check. A file-count floor keeps a scan that read
 * nothing from passing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[Group('apex')]
final class WidgetLayoutWrapperDriftTest extends TestCase {

  /**
   * Every paragraph--wg-*-bundle template carries the wrapper in its block.
   */
  public function testEveryWidgetTemplateCarriesThePbWrapper(): void {
    $files = glob(dirname(__DIR__, 3) . '/templates/paragraph--wg-*-bundle.html.twig') ?: [];
    $this->assertGreaterThanOrEqual(12, count($files), 'Fewer than 12 widget templates were found.');

    $missing = [];
    foreach ($files as $file) {
      $source = (string) file_get_contents($file);
      if (!self::contentBlockHasWrapper($source)) {
        $missing[] = basename($file);
      }
    }
    $this->assertSame([], $missing, 'Widget templates without class="pb-content__full" inside {% block content %}: ' . implode(', ', $missing));
  }

  /**
   * The detector accepts a good template and rejects the known bad ones.
   */
  #[DataProvider('detectorCases')]
  public function testDetector(string $source, bool $expected): void {
    $this->assertSame($expected, self::contentBlockHasWrapper($source));
  }

  /**
   * Known-positive and known-negative inputs for the detector.
   *
   * @return array<string, array{string, bool}>
   *   Source and whether the wrapper is found.
   */
  public static function detectorCases(): array {
    return [
      'wrapped' => ['{% block content %}<div class="pb-content__full">{{ x }}</div>{% endblock %}', TRUE],
      'unwrapped' => ['{% block content %}{{ x }}{% endblock %}', FALSE],
      'only in a comment' => ['{# class="pb-content__full" #}{% block content %}{{ x }}{% endblock %}', FALSE],
      'empty wrapper, output after it' => [
        '{% block content %}<div class="pb-content__full"></div>{{ x }}{% endblock %}',
        FALSE,
      ],
      'outside the block' => ['<div class="pb-content__full">{% block content %}{{ x }}{% endblock %}</div>', FALSE],
    ];
  }

  /**
   * Whether the content block, comments removed, carries the wrapper class.
   *
   * @param string $source
   *   Twig source.
   *
   * @return bool
   *   TRUE when a `class="pb-content__full"` element inside
   *   `{% block content %}` opens directly onto the printed output.
   */
  private static function contentBlockHasWrapper(string $source): bool {
    $source = preg_replace('/\{#.*?#\}/s', '', $source) ?? '';
    if (!preg_match('/\{%\s*block\s+content\s*%\}(.*?)\{%\s*endblock/s', $source, $m)) {
      return FALSE;
    }
    // The output itself must sit inside the wrapper, not after an empty one.
    return (bool) preg_match('/class="pb-content__full"[^>]*>\s*\{\{/', $m[1]);
  }

}
