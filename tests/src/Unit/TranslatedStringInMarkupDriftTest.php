<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A translated string is never interpolated raw into an HTML template.
 *
 * `Drupal.t()` returns what a translator typed. `locale_string_is_safe()`
 * (core/modules/locale/locale.module) only runs Xss::filter(), which does not
 * stop a quote closing an attribute, so `aria-label="${Drupal.t('x')}"` inside
 * an innerHTML string lets a `translate interface` holder add an event
 * handler. Plan H, H19 S8 fixed apex_toast, apex_color_editor and
 * apex_overlay_search.
 *
 * The rule: inside a template literal, `${Drupal.t(...)}` must be wrapped
 * (`this.esc(Drupal.t(...))`, `Drupal.checkPlain(...)`) or the template must be
 * assigned to textContent. Otherwise build the node with createElement,
 * setAttribute and textContent.
 *
 * The scan is line based and catches two shapes: a raw `${Drupal.t(` on a
 * line, and a `Drupal.t(...)` concatenated with `+` against a quoted string
 * holding a `<` on the same line, in any of the three quote types, even when
 * the literal also holds the other quote (`'<b>' + Drupal.t(...)`,
 * `'<a title="' + Drupal.t(...)`, `Drupal.t(...) + '"></a>'`). It does NOT catch a concatenation whose markup
 * sits on another line, or a result stored in a variable first. The classifier
 * test proves each pattern can fail.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class TranslatedStringInMarkupDriftTest extends TestCase {

  /**
   * Lines that interpolate a raw Drupal.t() result into a template literal.
   */
  private const RAW_INTERPOLATION = '/\$\{\s*Drupal\.t\(/';

  /**
   * A string literal holding a `<`, matched per quote type.
   *
   * Each alternative uses its own delimiter, so a literal may contain the
   * other quote characters (`'<button aria-label="'`).
   */
  private const MARKUP_LITERAL = '(?:\'[^\']*<[^\']*\'|"[^"]*<[^"]*"|`[^`]*<[^`]*`)';

  /**
   * A markup string literal concatenated before or after a Drupal.t() call.
   */
  private const CONCATENATION = '/(?:' . self::MARKUP_LITERAL . '\s*\+\s*Drupal\.t\('
    . '|Drupal\.t\((?:[^()]|\([^()]*\))*\)\s*\+\s*' . self::MARKUP_LITERAL . ')/';

  /**
   * No shipped script interpolates a translated string unescaped.
   */
  public function testNoRawTranslatedInterpolationInShippedScripts(): void {
    $root = dirname(__DIR__, 3);
    $files = [];
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
      $path = $file->getPathname();
      if (!str_ends_with($path, '.js')
        || str_contains($path, '/node_modules/')
        || str_contains($path, '/tests/')
        || str_ends_with($path, '.min.js')) {
        continue;
      }
      $files[] = $path;
    }
    $this->assertGreaterThan(40, count($files), 'The scan found too few scripts; it is reading the wrong place.');

    $offenders = [];
    foreach ($files as $path) {
      foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
        if ($this->isRawInterpolation($line)) {
          $offenders[] = substr($path, strlen($root) + 1) . ':' . ($number + 1);
        }
      }
    }
    $this->assertSame([], $offenders, 'These lines put a translated string into a template literal without escaping it.');
  }

  /**
   * The pattern flags the unsafe shapes and passes the safe ones.
   */
  public function testClassifier(): void {
    $this->assertTrue($this->isRawInterpolation('x = `<b aria-label="${Drupal.t(\'Close\')}">`;'));
    $this->assertTrue($this->isRawInterpolation('x = `<b>${ Drupal.t("Close") }</b>`;'));
    $this->assertFalse($this->isRawInterpolation('x = `<b aria-label="${this.esc(Drupal.t(\'Close\'))}">`;'));
    $this->assertFalse($this->isRawInterpolation('x = `<b>${Drupal.checkPlain(Drupal.t(\'Close\'))}</b>`;'));
    $this->assertFalse($this->isRawInterpolation('el.textContent = `${Drupal.t(\'Replies\')} (${n})`;'));
    $this->assertTrue($this->isRawInterpolation('h += \'<b>\' + Drupal.t(\'Close\') + \'</b>\';'));
    $this->assertTrue($this->isRawInterpolation('h = Drupal.t(\'Close\') + \'</b>\';'));
    $this->assertTrue($this->isRawInterpolation('h = Drupal.t(\'Close @n\', {\'@n\': n}) + "<i>";'));
    $this->assertTrue($this->isRawInterpolation('h = \'<button aria-label="\' + Drupal.t(\'Close\') + \'">\';'));
    $this->assertTrue($this->isRawInterpolation('h = \'<button title="\' + Drupal.t(\'Close\');'));
    $this->assertTrue($this->isRawInterpolation('h = "<a href=\'x\'>" + Drupal.t(\'Close\');'));
    $this->assertTrue($this->isRawInterpolation('h = Drupal.t(\'Close\') + \'"></button>\';'));
    $this->assertFalse($this->isRawInterpolation('h = Drupal.t(\'Replies\') + \' (\' + n + \')\';'));
    $this->assertFalse($this->isRawInterpolation('h = \'<b>\' + Drupal.checkPlain(Drupal.t(\'Close\')) + \'</b>\';'));
    $this->assertFalse($this->isRawInterpolation('el.setAttribute(\'aria-label\', Drupal.t(\'Close\'));'));
  }

  /**
   * Whether a line interpolates Drupal.t() into a template unescaped.
   */
  private function isRawInterpolation(string $line): bool {
    return (preg_match(self::RAW_INTERPOLATION, $line) === 1
      || preg_match(self::CONCATENATION, $line) === 1)
      && !str_contains($line, 'textContent');
  }

}
