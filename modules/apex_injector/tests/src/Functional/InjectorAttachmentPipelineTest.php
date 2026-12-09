<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Functional;

use Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The render half of apex_injector: stored code reaching an assembled page.
 *
 * Apex_injector renders no markup of its own: it is an attachment pipeline
 * with three independent legs, and every claim is about a finished document:
 *
 *   1. Three gates decide whether anything is emitted: the
 *      ThemeDetectionService check in hook_page_attachments_alter(), the
 *      stored enable flag, and the file on disk. Each fails silently and
 *      differently.
 *   2. The inline CSS is injected unlayered, on purpose: it is the site
 *      owner's last word, and `@layer apex.*` would demote it below every
 *      generated rule. This is a property of the emitted <style> tag.
 *   3. The dynamic CSS and JS legs swap a placeholder file declared in
 *      apex_injector.libraries.yml for the real file at
 *      hook_library_info_alter() time. A missed swap loads a valid, empty,
 *      silent placeholder.
 *   4. The sanitizer runs again on read: the file is the source of truth and
 *      the form is not its only possible writer.
 *
 * The flags live in apex_theme.settings, and every hook is behind
 * isApexTheme().
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_injector')]
#[RunTestsInSeparateProcesses]
final class InjectorAttachmentPipelineTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_injector'];

  /**
   * The page every assertion is made against.
   *
   * Anonymous and cheap, and it renders through the theme like any other.
   */
  private const PAGE = 'user/login';

  /**
   * A default install injects nothing at all.
   *
   * The negative control for every test below. An empty <style> tag or a
   * placeholder stylesheet on a site that never opened the Code Injection tab
   * would cost a request and a parse on every page.
   */
  public function testADefaultInstallInjectsNothing(): void {
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);

    $this->assertNull($this->inlineStyle());
    $this->assertSame([], $this->injectorAssetUrls());
  }

  /**
   * Stored inline CSS reaches the head, and reaches it unlayered.
   *
   * The leg works, and works the way the cascade contract requires: APEX puts
   * every generated rule inside `@layer apex.*`, and an unlayered rule beats
   * all of them, which lets a site owner override the design system. Routing
   * this CSS through a layer raises no error; it silently stops winning.
   *
   * ApexInlineCssInjector applies a layer only when asked and this caller does
   * not, so the emitted CSS carries no `@layer` at all (neither a wrapper nor
   * the ladder a layered injection would prepend).
   */
  public function testInlineCssReachesTheHeadUnlayered(): void {
    $this->writeFile(
      $this->themeUri('inline.css'),
      '.apex-inline{color:rebeccapurple}',
    );
    $this->enable([InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);

    $style = $this->inlineStyle();
    $this->assertNotNull($style, 'No inline style tag was injected.');
    $this->assertStringContainsString('color:rebeccapurple', $style);
    $this->assertStringNotContainsString(
      '@layer',
      $style,
      'Injected CSS was wrapped in a cascade layer and can no longer win.',
    );
  }

  /**
   * Each of the three gates suppresses the injection on its own.
   *
   * A flag with no file is the state after a deployment ships config without
   * the files directory; a file with the flag off is what bypassing the form
   * leaves. Both must render no <style> tag rather than an empty one.
   */
  public function testTheFlagAndTheFileAreBothRequired(): void {
    // A flag with no file.
    $this->enable([InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON]);
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNull(
      $this->inlineStyle(),
      'A style tag was injected with no file on disk.',
    );

    // A file with no flag.
    $this->writeFile(
      $this->themeUri('inline.css'),
      '.apex-inline{color:rebeccapurple}',
    );
    $this->enable([]);
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNull(
      $this->inlineStyle(),
      'A style tag was injected while the toggle was off.',
    );
  }

  /**
   * The dynamic legs load the real files, not the placeholders.
   *
   * The placeholder handoff is the one joint where a regression is silent:
   * both libraries ship a valid empty placeholder, so if
   * hook_library_info_alter() stops matching the page still returns 200 and
   * does nothing. Asserting the href tells the two apart.
   *
   * The files keep stable names and the module appends no `?v=`, since
   * AssetResolver refuses to preprocess any path containing "?". Busting is
   * core's job (the aggregate cache key folds in the file contents, and
   * writing resets core's global query string). ApexInjectorHooks::cssAlter()
   * matches on URI identity.
   */
  public function testTheDynamicLegsLoadRealFilesUnderStableNames(): void {
    $this->writeFile(
      $this->themeUri('dynamic.css'),
      '.apex-dynamic{color:teal}',
    );
    $this->writeFile(
      $this->themeUri('dynamic.js'),
      'window.apexTest = 1;',
    );
    $this->enable([
      InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
      InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
    ]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $urls = $this->injectorAssetUrls();

    // The served path is the real file under its stable name, with no
    // module-owned query; the only query is core's global asset buster.
    $css = $this->oneUrlContaining($urls, 'dynamic.css');
    $this->assertStringNotContainsString('placeholder', $css);
    $this->assertStringNotContainsString('?v=', $css);

    $js = $this->oneUrlContaining($urls, 'dynamic.js');
    $this->assertStringNotContainsString('placeholder', $js);
    $this->assertStringNotContainsString('?v=', $js);
  }

  /**
   * A file written outside the form is still sanitized on the way out.
   *
   * The form sanitizes on submit, but a deployment, restore or sync can also
   * write the file. InjectorAttacher re-processes the content on every read,
   * and that pass is what protects a visitor, since the result is emitted
   * unescaped inside a <style> element via Markup::create().
   *
   * The null-byte payload: `\s` does not match a null byte, so `<\0/style>`
   * would slip past the `</style` pattern and reassemble once the nulls were
   * stripped. Nulls are removed before matching.
   */
  public function testAFileWrittenOutsideTheFormIsStillSanitized(): void {
    $this->writeFile(
      $this->themeUri('inline.css'),
      ".apex-legit{color:rebeccapurple}\n"
      . "<\0/\0style><scr\0ipt>document.title='pwned'</script>\n"
      . '.a{width:expression(alert(1))}',
    );
    $this->enable([InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON]);

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);

    // Positive control: a sanitizer that emptied everything would otherwise
    // pass every assertion below.
    $style = $this->inlineStyle();
    $this->assertNotNull($style);
    $this->assertStringContainsString('rebeccapurple', $style);

    $this->assertStringNotContainsString('</style', $style);
    $this->assertStringNotContainsString('<script', $style);
    $this->assertStringNotContainsString('expression(', $style);

    // The payload's text survives as inert garbage inside the style element
    // (the sanitizer removes the tag openers, not the characters between
    // them), so the assertion is structural: no script element carries it and
    // the response contains no reassembled script tag.
    foreach ($this->getSession()->getPage()->findAll('css', 'script') as $tag) {
      $this->assertStringNotContainsString('pwned', $tag->getText());
    }
    $this->assertSession()->responseNotContains('<script>document.title');
    $this->assertSession()->responseNotContains('</style><');
  }

  /**
   * Nothing is pushed onto a page another theme rendered.
   *
   * The stored settings and files stay in place when switching themes, so the
   * only thing between another theme's pages and the injected code is the
   * ThemeDetectionService gate. A failure here would run one theme's
   * JavaScript inside another's pages.
   */
  public function testNothingIsPushedOntoANonApexTheme(): void {
    $this->writeFile(
      $this->themeUri('inline.css'),
      '.apex-inline{color:rebeccapurple}',
    );
    $this->writeFile(
      $this->themeUri('dynamic.js'),
      'window.apexTest = 1;',
    );
    $this->enable([
      InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
      InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
    ]);

    $this->drupalGet(self::PAGE);
    $this->assertNotNull($this->inlineStyle(), 'The fixture never worked.');
    $this->assertNotSame([], $this->injectorAssetUrls());

    $this->config('system.theme')->set('default', 'stark')->save();
    $this->rebuildAll();

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNull(
      $this->inlineStyle(),
      "One theme's injected CSS was rendered into another theme's page.",
    );
    $this->assertSame([], $this->injectorAssetUrls());
  }

  /**
   * Two APEX themes each render their own injected CSS, never the other's.
   *
   * With a shared inline-CSS file, whichever of `apex_theme` and
   * `apex_corporate` (a real sub-theme) wrote last would win, and the other
   * theme's enable flag would attach the wrong CSS. This is the render-time
   * half of `InjectorSettingsFormTest::
   * testASecondThemeDoesNotOverwriteTheFirstsStoredCode()`.
   */
  public function testTwoApexThemesEachRenderTheirOwnInjectedCss(): void {
    $this->container->get('theme_installer')->install(['apex_corporate']);

    $this->writeFile(
      $this->themeUri('inline.css', 'apex_theme'),
      '.apex-theme-a{color:rebeccapurple}',
    );
    $this->enable(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON],
      [],
      'apex_theme',
    );

    $this->writeFile(
      $this->themeUri('inline.css', 'apex_corporate'),
      '.apex-theme-b{color:cadetblue}',
    );
    $this->enable(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON],
      [],
      'apex_corporate',
    );

    // apex_theme is default (set by ApexThemeInstallTrait): its page must
    // carry its own CSS and never apex_corporate's.
    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $styleA = $this->inlineStyle();
    $this->assertNotNull($styleA, 'apex_theme rendered no injected CSS.');
    $this->assertStringContainsString('rebeccapurple', $styleA);
    $this->assertStringNotContainsString('cadetblue', $styleA);

    // Switch the default theme to apex_corporate: its page must carry ITS
    // own CSS, not the CSS apex_theme rendered a moment ago.
    $this->config('system.theme')->set('default', 'apex_corporate')->save();
    $this->rebuildAll();

    $this->drupalGet(self::PAGE);
    $this->assertSession()->statusCodeEquals(200);
    $styleB = $this->inlineStyle();
    $this->assertNotNull($styleB, 'apex_corporate rendered no injected CSS.');
    $this->assertStringContainsString('cadetblue', $styleB);
    $this->assertStringNotContainsString('rebeccapurple', $styleB);
  }

  /**
   * Stores enable flags, then rebuilds for the next request.
   *
   * Every flag not named is written FALSE, so a test meaning "only this leg
   * is on" does not inherit the last save.
   *
   * @param list<string> $flags
   *   The enable-flag setting keys to switch on.
   * @param array<string, string> $extra
   *   Further settings to write.
   * @param string $themeName
   *   The theme machine name whose settings config is written.
   */
  private function enable(array $flags, array $extra = [], string $themeName = 'apex_theme'): void {
    $config = $this->config($themeName . '.settings');
    $all = [
      InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
      InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
      InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
    ];
    foreach ($all as $flag) {
      $config->set($flag, in_array($flag, $flags, TRUE));
    }
    foreach ($extra as $key => $value) {
      // Recursive domain guard: config data.
      if (!is_string($key)) {
        continue;
      }
      $config->set($key, $value);
    }
    $config->save();
    $this->rebuildAll();
  }

  /**
   * Writes a file the way something other than the settings form would.
   *
   * Deliberately not InjectorFileManager: the render pipeline reads whatever
   * is on disk, so the fixture must not use the same service.
   *
   * @param string $uri
   *   The stream URI to write, e.g. ::themeUri('inline.css').
   * @param string $content
   *   The bytes to write, verbatim.
   */
  private function writeFile(string $uri, string $content): void {
    $fileSystem = $this->container->get('file_system');
    // prepareDirectory() takes its first argument by reference. The per-theme
    // subdirectory is derived from the URI itself.
    $directory = substr($uri, 0, (int) strrpos($uri, '/'));
    $fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY
      | FileSystemInterface::MODIFY_PERMISSIONS,
    );
    file_put_contents((string) $fileSystem->realpath($uri), $content);
  }

  /**
   * Builds a per-theme injector file URI, matching InjectorOptionsProvider.
   *
   * Deliberately not through the service: the fixture writes independently of
   * the module's own services (see ::writeFile()).
   *
   * @param string $filename
   *   The per-theme filename, e.g. 'inline.css'.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   The stream URI.
   */
  private function themeUri(string $filename, string $themeName = 'apex_theme'): string {
    return 'public://apex_injector/' . $themeName . '/' . $filename;
  }

  /**
   * Returns the injected inline stylesheet, or NULL when none was emitted.
   *
   * @return string|null
   *   The contents of the <style> tag ApexInlineCssInjector wrote.
   */
  private function inlineStyle(): ?string {
    $style = $this->getSession()->getPage()->find(
      'css',
      'style[data-apex-injector="inline"]',
    );

    return $style === NULL ? NULL : $style->getText();
  }

  /**
   * Returns every asset URL on the page that came from this module.
   *
   * Stylesheets and scripts together: the two dynamic legs fail the same way
   * and are worth asserting against as one set.
   *
   * @return list<string>
   *   Hrefs and srcs in document order.
   */
  private function injectorAssetUrls(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $urls[] = (string) $link->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $script) {
      $urls[] = (string) $script->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'apex_injector'),
    ));
  }

  /**
   * Asserts exactly one URL contains a fragment, and returns it.
   *
   * Exactly one: a swap that added the real asset without removing the
   * placeholder would otherwise pass.
   *
   * @param list<string> $urls
   *   The URLs to search.
   * @param string $fragment
   *   The substring to look for.
   *
   * @return string
   *   The single matching URL.
   */
  private function oneUrlContaining(array $urls, string $fragment): string {
    $matches = array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, $fragment),
    ));

    $this->assertCount(
      1,
      $matches,
      sprintf('Expected exactly one asset matching "%s".', $fragment),
    );

    return $matches[0];
  }

}
