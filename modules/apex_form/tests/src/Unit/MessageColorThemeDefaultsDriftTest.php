<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Keeps the four message colors agreeing between this module and the theme.
 *
 * The four hex values are stated twice:
 *
 * - `MessageColorAnalyzerInterface::DEFAULT_*` is the owner; it fills the
 *   settings-form fields.
 * - `apex_theme/css/base/apex-variables.css` restates them so messages (and
 *   apex_form's button kind hints) have them on every page, apex_form or not.
 *
 * CSS cannot read a PHP constant, so the duplication is pinned here. If the
 * copies drift, the form shows a color the site never renders.
 *
 * @group apex_form
 */
#[CoversClass(MessageColorAnalyzerInterface::class)]
#[Group('apex_form')]
final class MessageColorThemeDefaultsDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The theme stylesheet that restates the four defaults.
   */
  private const THEME_CSS = '/themes/apex_theme/css/base/apex-variables.css';

  /**
   * Every message type, mapped to the constant that owns its default.
   *
   * @var array<string, string>
   */
  private const OWNED = [
    'error' => MessageColorAnalyzerInterface::DEFAULT_ERROR,
    'warning' => MessageColorAnalyzerInterface::DEFAULT_WARNING,
    'status' => MessageColorAnalyzerInterface::DEFAULT_STATUS,
    'info' => MessageColorAnalyzerInterface::DEFAULT_INFO,
  ];

  /**
   * The theme's four defaults equal the constants that own them.
   */
  public function testTheThemeRestatesTheModuleDefaultsExactly(): void {
    $declared = $this->themeDeclarations();

    foreach (self::OWNED as $type => $owned) {
      if (!is_string($type)) {
        continue;
      }
      $this->assertArrayHasKey(
        $type,
        $declared,
        sprintf('apex-variables.css declares --apex-msg-%s.', $type),
      );
      $this->assertSame(
        $owned,
        $declared[$type],
        sprintf(
          'apex-variables.css --apex-msg-%s is %s but the owner '
          . '(MessageColorAnalyzerInterface) says %s. These must agree: the '
          . 'settings form shows the constant while the page paints the CSS, '
          . 'so drift makes the form report a color the site never used.',
          $type,
          $declared[$type],
          $owned,
        ),
      );
    }
  }

  /**
   * Reads the four `--apex-msg-*` declarations out of the theme stylesheet.
   *
   * A missing or unreadable file, or a count other than four, fails loudly
   * rather than yielding a silent empty comparison.
   *
   * @return array<string, string>
   *   Message type => hex color, e.g. `['error' => '#dc3545']`.
   */
  private function themeDeclarations(): array {
    $path = self::requireMonorepoRoot() . self::THEME_CSS;
    $this->assertFileExists(
      $path,
      'The theme stylesheet that restates the message defaults was not found. '
      . 'If it moved, update self::THEME_CSS — do not delete this test.',
    );

    $css = file_get_contents($path);
    $this->assertIsString($css, 'The theme stylesheet is readable.');

    $matches = [];
    preg_match_all(
      '/--apex-msg-(error|warning|status|info)\s*:\s*(#[0-9a-fA-F]{6})\s*;/',
      $css,
      $matches,
      PREG_SET_ORDER,
    );

    $declared = [];
    foreach ($matches as $match) {
      $declared[$match[1]] = strtolower($match[2]);
    }

    $this->assertCount(
      4,
      $declared,
      'Expected all four --apex-msg-* defaults in the theme stylesheet, found '
      . count($declared) . '. The rule was probably reformatted; fix the '
      . 'pattern rather than accepting a partial match, or this test starts '
      . 'passing without checking anything.',
    );

    return $declared;
  }

}
