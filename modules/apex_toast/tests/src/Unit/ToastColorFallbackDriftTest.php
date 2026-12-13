<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Pins the toast fallback colors, and their bridge, to the owning code.
 *
 * Three things state the four message colors, and only one owns them:
 * - `MessageColorAnalyzerInterface::DEFAULT_*` (apex_form) is the owner.
 * - `apex_theme/css/base/apex-variables.css` restates them on `.apex-page`;
 *   `MessageColorThemeDefaultsDriftTest` in apex_form pins that copy.
 * - `apex_toast/css/components/apex-toast.css` restates them on
 *   `.apex-toast-container`. This test pins that one.
 *
 * The third copy is needed because `apex-toast.js` appends the container to
 * `document.body`, a sibling of `.apex-page`, so custom-property inheritance
 * and `MessageColorAnalyzer::buildCss()` (selector `.apex-page.apex-page`)
 * cannot reach it. It is only a fallback: `copyMessageColors()` writes the
 * computed `--apex-msg-*` from `.apex-page` as inline styles on the container
 * when it is created, so the site owner's stored colors reach the toast.
 *
 * The test asserts the two things that would each leave the message-color
 * pickers dead on toasts: the fallback drifting from its owner, and the bridge
 * being deleted.
 *
 * @group apex_toast
 */
#[CoversNothing]
#[Group('apex_toast')]
final class ToastColorFallbackDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The stylesheet holding the toast container's fallback colors.
   */
  private const TOAST_CSS =
    '/modules/apex/modules/apex_toast/css/components/apex-toast.css';

  /**
   * The behavior holding the bridge that overrides those fallbacks.
   */
  private const TOAST_JS = '/modules/apex/modules/apex_toast/js/apex-toast.js';

  /**
   * Every message type, mapped to the constant that owns its default.
   *
   * The cross-module reference is deliberate and test-only: pinning to the
   * owner is one hop, where pinning to the theme's restatement would be two.
   *
   * @return array<string, string>
   *   Message type => the owning constant's value.
   */
  private function owned(): array {
    return [
      'error' => MessageColorAnalyzerInterface::DEFAULT_ERROR,
      'warning' => MessageColorAnalyzerInterface::DEFAULT_WARNING,
      'status' => MessageColorAnalyzerInterface::DEFAULT_STATUS,
      'info' => MessageColorAnalyzerInterface::DEFAULT_INFO,
    ];
  }

  /**
   * The toast container's four fallbacks equal the constants that own them.
   */
  public function testTheToastFallbackRestatesTheOwnerExactly(): void {
    $declared = $this->toastDeclarations();

    foreach ($this->owned() as $type => $owned) {
      $this->assertArrayHasKey(
        $type,
        $declared,
        sprintf('apex-toast.css declares --apex-msg-%s.', $type),
      );
      $this->assertSame(
        $owned,
        $declared[$type],
        sprintf(
          'apex-toast.css --apex-msg-%s is %s but the owner '
          . '(MessageColorAnalyzerInterface) says %s. The toast container sits '
          . 'outside .apex-page and cannot inherit, so this value is what a '
          . 'toast paints whenever the JS bridge finds no .apex-page — and a '
          . 'site that never customized its colors would then show one color '
          . 'inline and a different one in the toast.',
          $type,
          $declared[$type],
          $owned,
        ),
      );
    }
  }

  /**
   * The JS bridge that carries the owner's stored colors still exists.
   *
   * Without it the hardcoded fallback becomes the only source, and the four
   * message-color pickers go dead on toasts while still working inline.
   */
  public function testTheContainerIsHandedTheOwnersColorsOnCreation(): void {
    $js = $this->readSource(self::TOAST_JS);

    $this->assertMatchesRegularExpression(
      '/const copyMessageColors = \(target\) => \{/',
      $js,
      'apex-toast.js still defines copyMessageColors(). It is the only path '
      . 'by which a site owner\'s stored colors reach the toast container, '
      . 'which lives outside .apex-page.',
    );

    $this->assertMatchesRegularExpression(
      '/document\.querySelector\(\'\.apex-page\'\)/',
      $js,
      'copyMessageColors() still reads the computed values off .apex-page, '
      . 'which is the element both the theme default and the apex_form '
      . 'override are scoped to.',
    );

    $this->assertMatchesRegularExpression(
      '/target\.style\.setProperty\(`--apex-msg-\$\{type\}`/',
      $js,
      'copyMessageColors() still writes the four properties as inline styles '
      . 'on the container, which is what makes them outrank the fallback in '
      . 'apex-toast.css.',
    );

    $this->assertMatchesRegularExpression(
      '/copyMessageColors\(container\);/',
      $js,
      'getContainer() still calls copyMessageColors() when it creates the '
      . 'container. Defining the bridge and never calling it is the same '
      . 'failure as not having it.',
    );
  }

  /**
   * Reads the four `--apex-msg-*` declarations out of the toast stylesheet.
   *
   * Strict about its own failure: a parser that quietly returns nothing when
   * the file moves or the rule is reformatted would make this test always
   * pass.
   *
   * @return array<string, string>
   *   Message type => hex color, e.g. `['error' => '#dc3545']`.
   */
  private function toastDeclarations(): array {
    $css = $this->readSource(self::TOAST_CSS);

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
      'Expected all four --apex-msg-* fallbacks in apex-toast.css, found '
      . count($declared) . '. If the block was deliberately removed, delete '
      . 'this test and say in the commit how the container gets a color when '
      . 'no .apex-page exists — do not weaken the pattern until it matches.',
    );

    return $declared;
  }

  /**
   * Reads a source file relative to the repository root.
   *
   * @param string $relative
   *   Repository-root-relative path, leading slash included.
   *
   * @return string
   *   The file contents.
   */
  private function readSource(string $relative): string {
    $path = self::requireMonorepoRoot() . $relative;
    $this->assertFileExists(
      $path,
      sprintf(
        'The source this drift test measures was not found at %s. If it '
        . 'moved, update the constant — do not delete this test.',
        $relative,
      ),
    );

    $source = file_get_contents($path);
    $this->assertIsString($source, sprintf('%s is readable.', $relative));

    return $source;
  }

}
