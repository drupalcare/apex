<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\Entity\Node;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\ckeditor5\Traits\CKEditor5TestTrait;
use Drupal\apex_form_style_test\Hook\ApexFormStyleTestHooks;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An author places an icon from the front-end editor and the page shows it.
 *
 * Core's standard full_html pair, plus the `apex_form_icon` filter and the
 * Icon toolbar button. The node form renders in apex_theme. The icon is
 * picked from the toolbar dropdown with real clicks, saved, and read back
 * from both the stored body and the rendered page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class CkeditorIconPickerTest extends ApexThemeWebDriverTestBase {

  use CKEditor5TestTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'ckeditor5', 'apex_form_style_test'];

  /**
   * The main editable on the node form.
   */
  private const EDITABLE = '.ck-editor__main > .ck-editor__editable';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $profile = $this->root . '/core/profiles/standard/config/install/';
    $format = Yaml::decode((string) file_get_contents($profile . 'filter.format.full_html.yml'));
    $format['filters']['apex_form_icon'] = [
      'id' => 'apex_form_icon',
      'provider' => 'apex_form',
      'status' => TRUE,
      'weight' => 100,
      'settings' => [],
    ];
    FilterFormat::create($format)->save();
    $editor = Yaml::decode((string) file_get_contents($profile . 'editor.editor.full_html.yml'));
    $editor['settings']['toolbar']['items'][] = 'apexIcon';
    Editor::create($editor)->save();

    // The node form renders in the front-end theme.
    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->container->get('router.builder')->rebuild();

    $this->drupalLogin($this->drupalCreateUser([
      'create page content',
      'edit any page content',
      'access content',
      'use text format full_html',
    ]));
  }

  /**
   * Picking "Home" stores `<apex-icon name="home">` and renders its SVG.
   */
  public function testPickSaveAndRender(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->getSession()->getPage()->fillField('title[0][value]', 'Icon probe');
    $this->getSession()->executeScript(
      "document.querySelector('" . self::EDITABLE . "').ckeditorInstance.setData('<p>Welcome</p>');",
    );

    // The toolbar button ends up showing the APEX logo, fetched by URL. The
    // expected shape is read from the shipped file, so a new logo needs no
    // test edit.
    [$view_box, $paths] = $this->logoShape();
    $this->assertTrue(
      $this->getSession()->wait(10000, "(function () { const b = Array.from(document.querySelectorAll('.ck-toolbar button')).find((x) => x.getAttribute('data-cke-tooltip-text') === 'Icon'); const svg = b && b.querySelector('svg'); return !!svg && svg.getAttribute('viewBox') === " . json_encode($view_box) . " && svg.querySelectorAll('path').length === " . $paths . "; })()"),
      'The Icon button does not show the APEX logo.',
    );
    // drupalSettings carries the logo's URL only, never its 80 KB markup.
    $config = $this->getSession()->evaluateScript("JSON.stringify(Object.values(drupalSettings.editor.formats).map((f) => f.editorSettings.config.apexIcon).filter(Boolean))");
    $this->assertStringContainsString('images/apex-logo.svg', (string) $config);
    $this->assertStringNotContainsString($view_box, (string) $config);
    $this->assertLessThan(30000, strlen((string) $config), 'The icon config is too large for drupalSettings.');

    // Control: no icon widget before the pick.
    $this->assertSession()->elementNotExists('css', self::EDITABLE . ' .apex-form-icon-widget');

    $this->pressEditorButton('Icon');
    $home = $this->assertSession()->waitForElementVisible('xpath', "//div[contains(@class, 'ck-dropdown__panel')]//button[span[text()='Home']]");
    $this->assertNotNull($home, 'The picker lists the Home icon.');
    $home->click();

    // SVG elements are not in the HTML namespace, so Mink's CSS-to-XPath
    // finders never match them; the browser's own querySelector does.
    $this->assertTrue(
      $this->getSession()->wait(10000, "document.querySelector('" . self::EDITABLE . " .apex-form-icon-widget svg.apex-wysiwyg-icon') !== null"),
      'The editor shows the picked icon as its SVG.',
    );
    // The widget stylesheet sizes the SVG to the text: 1em square.
    $size = $this->getSession()->evaluateScript("(function () { const svg = document.querySelector('" . self::EDITABLE . " .apex-form-icon-widget svg'); const r = svg.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), Math.round(parseFloat(getComputedStyle(svg).fontSize))]; })()");
    $this->assertSame([$size[2], $size[2]], [$size[0], $size[1]], 'The editor icon is not 1em square.');

    $this->getSession()->getPage()->pressButton('Save');
    $this->assertTrue(
      $this->getSession()->wait(10000, "/\\/node\\/\\d+$/.test(location.pathname) && document.readyState === 'complete'"),
      'Saving did not reach the node page.',
    );
    $this->assertSession()->pageTextContains('Icon probe');

    $nodes = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'Icon probe']);
    $node = reset($nodes);
    $this->assertInstanceOf(Node::class, $node);
    $body = (string) $node->get('body')->value;
    $this->assertStringContainsString('<apex-icon name="home"></apex-icon>', $body);

    // The browser re-serializes markup, so compare the path data, not bytes;
    // ApexIconFilterTest pins the exact output.
    // The icons are the theme's wysiwyg-icons/ folder (WysiwygIconDiscovery).
    $catalogue = (string) file_get_contents($this->root . '/' . $this->container->get('extension.list.theme')->getPath('apex_theme') . '/wysiwyg-icons/home.svg');
    $this->assertSame(1, preg_match('/ d="([^"]+)"/', $catalogue, $path), 'Control: the theme icon file has path data.');
    $rendered = $this->getSession()->evaluateScript("(function () { const svg = Array.from(document.querySelectorAll('.apex-page p > svg.apex-wysiwyg-icon')).find((s) => s.parentElement.textContent.trim() === 'Welcome'); return svg ? [svg.getAttribute('aria-hidden'), svg.getAttribute('focusable'), svg.querySelector('path').getAttribute('d')] : null; })()");
    $this->assertSame(['true', 'false', $path[1]], $rendered, 'The rendered page has the decorative Home icon.');
    $this->assertSession()->elementNotExists('css', 'apex-icon');
  }

  /**
   * A toolbar dropdown that opens upward is not clipped by the wrapper.
   *
   * The node form leaves the editor at the bottom of the viewport, so
   * CKEditor opens the toolbar dropdowns upward, out of `.text-format-wrapper`.
   * Its rounded-corner `overflow: hidden` (apex-form-elements.css) used to
   * clip such a panel to its last row; the wrapper now stops clipping while a
   * dropdown is open. Checked on this module's Icon picker and on core's
   * Heading dropdown: every button in the open panel is the topmost element at
   * its own center, and the panel lies inside the viewport.
   */
  public function testUpwardDropdownIsNotClipped(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditor();

    // Core's Heading dropdown is labelled with the current block type.
    foreach (['Icon', 'Paragraph'] as $dropdown) {
      $this->pressEditorButton($dropdown);
      $this->assertTrue($this->getSession()->wait(5000, "document.querySelector('.ck-dropdown__panel-visible') !== null"), "$dropdown: no panel opened.");
      $panel = $this->getSession()->evaluateScript(<<<'JS'
(function () {
  const panel = document.querySelector('.ck-dropdown__panel-visible');
  const r = panel.getBoundingClientRect();
  const buttons = Array.from(panel.querySelectorAll('button'));
  const hidden = buttons.filter((b) => {
    const br = b.getBoundingClientRect();
    const hit = document.elementFromPoint(br.x + br.width / 2, br.y + br.height / 2);
    // The focused button's own tooltip may sit over a neighbour; it is
    // CKEditor's floating tooltip, not the wrapper clipping the panel.
    return !hit || (!b.contains(hit) && !hit.closest('.ck-tooltip'));
  }).map((b) => b.textContent.trim());
  return {
    upward: /ck-dropdown__panel_n/.test(panel.className),
    inViewport: r.top >= 0 && r.bottom <= innerHeight,
    buttons: buttons.length,
    hidden,
  };
})()
JS);
      // Controls: the panel really opened upward and has buttons, so a pass
      // is not a downward panel that never left the wrapper.
      $this->assertTrue($panel['upward'], "$dropdown: the panel did not open upward; the probe is void.");
      $this->assertGreaterThan(1, $panel['buttons'], "$dropdown: the panel has no buttons.");
      $this->assertTrue($panel['inViewport'], "$dropdown: the panel leaves the viewport.");
      $this->assertSame([], $panel['hidden'], "$dropdown: these buttons are clipped or covered.");
      // Close it before the next one.
      $this->getSession()->executeScript("document.querySelector('.ck-dropdown__panel-visible').closest('.ck-dropdown').querySelector('.ck-dropdown__button').click();");
    }
  }

  /**
   * The picker works from the keyboard alone, and Escape returns focus.
   *
   * Real key presses through WebDriver (not synthetic events) on whatever
   * has focus: Enter on "Icon" opens the panel on its first icon, ArrowRight
   * moves to the second (Arrow forward), Enter places it and returns focus to
   * the text. The placed widget is an image named by its label.
   */
  public function testKeyboardPicksAnIconAndEscapeReturnsFocus(): void {
    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->getSession()->executeScript(
      "document.querySelector('" . self::EDITABLE . "').ckeditorInstance.setData('<p>Welcome</p>');",
    );

    $this->focusIconButton();
    $this->pressKey("\u{E007}");
    $this->assertTrue($this->getSession()->wait(5000, "document.activeElement && document.activeElement.textContent.trim() === 'Arrow back'"), 'Enter did not open the panel on its first icon.');
    $this->pressKey("\u{E014}");
    $this->assertTrue($this->getSession()->wait(5000, "document.activeElement.textContent.trim() === 'Arrow forward'"), 'ArrowRight did not move to the next icon.');
    $this->pressKey("\u{E007}");

    $this->assertTrue(
      $this->getSession()->wait(5000, "document.querySelector('" . self::EDITABLE . " .apex-form-icon-widget[role=\"img\"][aria-label=\"Icon: Arrow forward\"]') !== null"),
      'Enter did not place the Arrow forward icon as a named image.',
    );
    $this->assertTrue(
      $this->getSession()->evaluateScript("document.activeElement.closest('.ck-editor__editable') !== null"),
      'Focus did not return to the text after placing the icon.',
    );

    $this->focusIconButton();
    $this->pressKey("\u{E007}");
    $this->assertTrue($this->getSession()->wait(5000, "document.querySelector('.ck-dropdown__panel-visible') !== null"), 'Control: the panel opened.');
    // The focused icon shows its tooltip, and CKEditor's TooltipManager
    // spends the first Escape dismissing it (WCAG 1.4.13: hover/focus content
    // is dismissible) and stops that keydown. Measured: the first real Escape
    // reached the focused button and never reached the document. The second
    // closes the panel, as on every core dropdown.
    $this->pressKey("\u{E00C}");
    $this->assertTrue($this->getSession()->evaluateScript("document.querySelector('.ck-dropdown__panel-visible') !== null"), 'Control: the first Escape only dismissed the tooltip.');
    $this->pressKey("\u{E00C}");
    $this->assertTrue(
      $this->getSession()->wait(5000, "document.querySelector('.ck-dropdown__panel-visible') === null && document.activeElement.getAttribute('data-cke-tooltip-text') === 'Icon'"),
      'Escape did not close the panel and return focus to the Icon button.',
    );
  }

  /**
   * Focuses the toolbar's Icon button.
   */
  private function focusIconButton(): void {
    $this->getSession()->executeScript("Array.from(document.querySelectorAll('.ck-toolbar button')).find((b) => b.getAttribute('data-cke-tooltip-text') === 'Icon').focus();");
  }

  /**
   * Sends one real key press to the focused element.
   *
   * @param string $key
   *   A WebDriver key code point.
   */
  private function pressKey(string $key): void {
    // W3C Actions: a key down and up on whatever has focus, as a person
    // pressing it. Element Send Keys was tried first: it delivered Enter and
    // ArrowRight but not Escape (a dispatched Escape keydown closed the panel,
    // so the plugin was right and that command was the wrong instrument).
    $this->getSession()->getDriver()->getWebDriverSession()->postActions([
      'actions' => [
        [
          'type' => 'key',
          'id' => 'apex-keyboard',
          'actions' => [
            ['type' => 'keyDown', 'value' => $key],
            ['type' => 'keyUp', 'value' => $key],
          ],
        ],
      ],
    ]);
  }

  /**
   * The text format form draws the Icon button with the APEX logo.
   *
   * Without `drupal.admin_library` core's toolbar configuration shows an
   * empty box for the button.
   */
  public function testToolbarConfigurationShowsTheLogo(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $this->drupalGet('admin/config/content/formats/manage/full_html');
    $this->assertNotNull($this->assertSession()->waitForElement('css', '.ckeditor5-toolbar-button-apexIcon'), 'The Icon button is in the toolbar configuration.');
    $image = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('.ckeditor5-toolbar-button-apexIcon')).backgroundImage");
    $this->assertStringContainsString('images/apex-logo.svg', (string) $image);
    // Control: a core button carries its own image, so the probe reads real
    // computed styles.
    $bold = $this->getSession()->evaluateScript("getComputedStyle(document.querySelector('.ckeditor5-toolbar-button-bold')).backgroundImage");
    $this->assertStringNotContainsString('apex-logo', (string) $bold);
    $this->assertNotSame('none', $bold);
  }

  /**
   * A logo that fails to load leaves a labelled button and one error.
   */
  public function testFailedLogoKeepsTheTextLabel(): void {
    $this->container->get('state')->set(ApexFormStyleTestHooks::BREAK_LOGO_KEY, TRUE);
    $this->failOnJavascriptConsoleErrors = FALSE;
    $this->drupalGet('node/add/page');
    $this->waitForEditor();
    $this->assertTrue($this->getSession()->wait(5000, "document.querySelector('.ck-toolbar') !== null"));
    // Give the request time to fail.
    $this->getSession()->wait(3000, 'false');
    $button = $this->getSession()->evaluateScript("(function () { const b = Array.from(document.querySelectorAll('.ck-toolbar button')).find((x) => x.getAttribute('data-cke-tooltip-text') === 'Icon'); return b ? [b.querySelector('.ck-button__label').textContent, getComputedStyle(b.querySelector('.ck-button__label')).display, b.querySelectorAll('svg path').length] : null; })()");
    $this->assertSame('Icon', $button[0]);
    $this->assertNotSame('none', $button[1], 'The text label is hidden: the button would be empty.');
    $this->assertNotSame($this->logoShape()[1], $button[2], 'Control: the logo really did not load.');
  }

  /**
   * Reads the viewBox and path count of the shipped APEX logo.
   *
   * @return array{0: string, 1: int}
   *   The viewBox attribute and the number of path elements.
   */
  private function logoShape(): array {
    $file = $this->container->get('extension.list.module')->getPath('apex_form') . '/images/apex-logo.svg';
    $svg = new \DOMDocument();
    $this->assertTrue($svg->loadXML((string) file_get_contents(DRUPAL_ROOT . '/' . $file)), 'The APEX logo is not valid XML.');
    $view_box = $svg->documentElement->getAttribute('viewBox');
    $paths = $svg->getElementsByTagName('path')->length;
    $this->assertNotSame('', $view_box, 'The APEX logo has no viewBox.');
    $this->assertGreaterThan(0, $paths, 'The APEX logo has no path.');
    return [$view_box, $paths];
  }

}
