<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\FunctionalJavascript;

use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use Drupal\Tests\apex_form\Traits\RegionContrastProbeTrait;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * QA breaker for bug 6d: real keyboard, mouse, RTL, narrow, other themes.
 *
 * Measures and dumps JSON to QA6D_OUT (when set), then asserts.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class BugSixDBreakerTest extends ApexThemeWebDriverTestBase {

  use RegionContrastProbeTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'block', 'language'];

  /**
   * Browser-side measuring helpers, built on self::PROBE_LIB.
   */
  private const PROBE = <<<'JS'
const describe = (el) => {
  if (!el || el === document.body) {
    return 'BODY';
  }
  const t = (el.textContent || el.value || '').trim().replace(/\s+/g, ' ').slice(0, 30);
  return el.tagName + (el.id ? '#' + el.id : '') + '.' + String(el.className).trim().replace(/\s+/g, '.') + ' "' + t + '"';
};
const pageRect = (el) => {
  const r = el.getBoundingClientRect();
  return [r.left + scrollX, r.top + scrollY, r.width, r.height].map((v) => Math.round(v * 10) / 10);
};
const ringInfo = (el) => {
  const s = getComputedStyle(el);
  const width = s.outlineStyle === 'none' ? 0 : parseFloat(s.outlineWidth);
  const off = parseFloat(s.outlineOffset) || 0;
  const b = el.getBoundingClientRect();
  let ground = null;
  let under = '';
  if (width > 0) {
    const d = off + width / 2;
    const x = b.left - d >= 1 ? b.left - d : b.right + d;
    const hits = document.elementsFromPoint(x, b.top + b.height / 2).filter((n) => n !== el && !el.contains(n));
    const u = hits[0] || el.parentElement;
    ground = background(u);
    under = u.tagName + '.' + String(u.className).trim().replace(/\s+/g, '.');
  }
  const e = off + width;
  const ring = { l: b.left - e, r: b.right + e, t: b.top - e, b: b.bottom + e };
  const clippedBy = [];
  if (width > 0) {
    for (let n = el.parentElement; n && n !== document.body && n !== document.documentElement; n = n.parentElement) {
      const ns = getComputedStyle(n);
      if (ns.overflowX !== 'visible' || ns.overflowY !== 'visible') {
        const nb = n.getBoundingClientRect();
        const box = {
          l: nb.left + parseFloat(ns.borderLeftWidth),
          r: nb.right - parseFloat(ns.borderRightWidth),
          t: nb.top + parseFloat(ns.borderTopWidth),
          b: nb.bottom - parseFloat(ns.borderBottomWidth),
        };
        let sides = '';
        sides += ring.l < box.l - 0.5 ? 'L' : '';
        sides += ring.r > box.r + 0.5 ? 'R' : '';
        sides += ring.t < box.t - 0.5 ? 'T' : '';
        sides += ring.b > box.b + 0.5 ? 'B' : '';
        if (sides) {
          clippedBy.push(n.tagName + '.' + String(n.className).trim().replace(/\s+/g, '.') + '[' + sides + '] ' + ns.overflowX + '/' + ns.overflowY);
        }
      }
    }
  }
  return {
    style: s.outlineStyle,
    width,
    color: s.outlineColor,
    ratio: width > 0 ? ratio(over(rgba(s.outlineColor), ground), ground) : 0,
    ground: ground ? ground.slice(0, 3).map(Math.round).join(',') : '',
    under,
    clippedBy,
  };
};
const WATCH = ['#edit-submit', '#edit-preview', '.vertical-tabs', '.vertical-tabs__menu-item a', '.vertical-tabs__menu-item-title', '.apex-menu__off-canvas-trigger--open button'];
const watched = () => WATCH.flatMap((sel) => [...document.querySelectorAll(sel)].map((el, i) => [sel + '#' + i, el]));
const snapshot = () => Object.fromEntries(watched().map(([k, el]) => [k, pageRect(el)]));
const shifted = (base) => {
  const now = snapshot();
  const out = [];
  Object.keys(base).forEach((k) => {
    const a = base[k];
    const b = now[k];
    if (!b) {
      out.push(k + ' gone');
      return;
    }
    const delta = Math.max(...a.map((v, i) => Math.abs(v - b[i])));
    if (delta > 0.5) {
      out.push(k + ' moved ' + delta + ' ' + JSON.stringify(a) + '->' + JSON.stringify(b));
    }
  });
  return out;
};
const stop = (base) => {
  const el = document.activeElement;
  return {
    desc: describe(el),
    fv: el.matches(':focus-visible'),
    ring: ringInfo(el),
    shifted: base ? shifted(base) : [],
    inTabs: !!el.closest('.vertical-tabs__menu'),
    titleDecoration: el.matches('.vertical-tabs__menu-item a') ? getComputedStyle(el.querySelector('.vertical-tabs__menu-item-title')).textDecorationLine : null,
  };
};
const layout = () => {
  const dir = getComputedStyle(document.documentElement).direction;
  const vt = document.querySelector('.vertical-tabs');
  const menu = document.querySelector('.vertical-tabs__menu');
  if (!vt || !menu) {
    const det = [...document.querySelectorAll('form details')].map((d) => { const su = d.querySelector('summary'); const sr = su ? su.getBoundingClientRect() : null; const bg = background(su || d); return { summary: su ? su.textContent.trim().replace(/\s+/g, ' ').slice(0, 40) : null, summaryShown: !!sr && sr.width > 0 && sr.height > 0, summaryRatio: su ? ratio(over(rgba(getComputedStyle(su).color), bg), bg) : null, overflow: d.scrollWidth - d.clientWidth, insideViewport: d.getBoundingClientRect().right <= innerWidth + 0.5 }; });
    return { innerWidth, dir, noMenu: true, docOverflow: document.documentElement.scrollWidth - innerWidth, details: det };
  }
  const items = [...document.querySelectorAll('.vertical-tabs__menu-item')].map((li) => {
    const a = li.querySelector('a');
    const t = li.querySelector('.vertical-tabs__menu-item-title');
    const sm = li.querySelector('.vertical-tabs__menu-item-summary');
    const as = getComputedStyle(a);
    const tr = t.getBoundingClientRect();
    const ar = a.getBoundingClientRect();
    const mr = menu.getBoundingClientRect();
    const own = background(a);
    const tc = rgba(getComputedStyle(t).color);
    let sumRatio = null;
    let sumText = '';
    if (sm && sm.textContent.trim()) {
      let op = 1;
      for (let n = sm; n && n !== li.parentElement; n = n.parentElement) {
        op *= parseFloat(getComputedStyle(n).opacity);
      }
      const c = rgba(getComputedStyle(sm).color);
      sumRatio = ratio(over([c[0], c[1], c[2], c[3] * op], own), own);
      sumText = sm.textContent.trim();
    }
    return {
      sel: li.classList.contains('is-selected'),
      title: t.textContent.trim(),
      titleRatio: ratio(over(tc, own), own),
      titleClipped: t.scrollWidth > t.clientWidth + 1,
      titleInsideMenuBox: tr.left >= mr.left - 0.5 && tr.right <= mr.right + 0.5,
      textInset: Math.round((dir === 'rtl' ? ar.right - tr.right : tr.left - ar.left) * 100) / 100,
      borderLeft: as.borderLeftWidth + ' ' + as.borderLeftStyle,
      borderRight: as.borderRightWidth + ' ' + as.borderRightStyle,
      weight: as.fontWeight,
      sumRatio,
      sumText,
    };
  });
  return {
    innerWidth,
    dir,
    docOverflow: document.documentElement.scrollWidth - innerWidth,
    vtWidth: Math.round(vt.getBoundingClientRect().width),
    vtOverflow: vt.scrollWidth - vt.clientWidth,
    vtMarginLeft: getComputedStyle(vt).marginLeft,
    vtMarginRight: getComputedStyle(vt).marginRight,
    menuWidth: Math.round(menu.getBoundingClientRect().width),
    menuScroll: menu.scrollWidth - menu.clientWidth,
    menuFloat: getComputedStyle(menu).float,
    panesWidth: Math.round(document.querySelector('.vertical-tabs__panes').getBoundingClientRect().width),
    items,
  };
};
const sheets = () => [...document.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.getAttribute('href').split('?')[0]).filter((h) => /vertical-tabs|apex-form-elements/.test(h));
JS;

  /**
   * Collected measurements, dumped at the end of each test.
   *
   * @var array<string, mixed>
   */
  private array $dump = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->config('system.performance')
      ->set('css.preprocess', FALSE)
      ->set('js.preprocess', FALSE)
      ->save();
    $this->container->get('router.builder')->rebuild();
    $this->drupalPlaceBlock('system_powered_by_block', ['region' => 'nav_offcanvas', 'theme' => 'apex_theme']);
    $this->drupalLogin($this->drupalCreateUser([
      'create page content',
      'administer nodes',
      'access administration pages',
      'view the administration theme',
      'administer content types',
    ]));
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $out = getenv('QA6D_OUT');
    if ($out && $this->dump) {
      file_put_contents($out . '/' . $this->name() . '.json', json_encode($this->dump, JSON_PRETTY_PRINT));
    }
    parent::tearDown();
  }

  /**
   * Real Tab walk to Save and Preview, Shift-Tab back, on two dark schemes.
   */
  public function testKeyboardWalk(): void {
    $failures = [];
    foreach ([['gallery-white', 'dark'], ['dusk-shadow--light-dark', 'dark']] as [$scheme, $mode]) {
      $case = "$scheme/$mode";
      $this->open($scheme, $mode);
      $this->js('document.activeElement && document.activeElement.blur(); window.scrollTo(0, 0); window.__base = snapshot(); return true;');
      $stops = [];
      for ($i = 0; $i < 150; $i++) {
        $this->key('Tab', 9);
        $s = $this->js('return stop(window.__base);');
        $stops[] = $s;
        if (str_starts_with($s['desc'], 'INPUT#edit-preview')) {
          break;
        }
      }
      $this->key('Tab', 9, 8);
      $back = $this->js('return stop(window.__base);');
      $this->dump[$case] = ['stops' => $stops, 'shiftTab' => $back];

      $interesting = array_filter($stops, static fn ($s) => $s['inTabs'] || (bool) preg_match('/edit-submit|edit-preview|svg-toggle/', $s['desc']));
      $interesting[] = $back;
      $seen = ['save' => FALSE, 'preview' => FALSE, 'tab' => 0, 'toggle' => FALSE];
      foreach ($interesting as $s) {
        $seen['save'] = $seen['save'] || str_contains($s['desc'], 'edit-submit');
        $seen['preview'] = $seen['preview'] || str_contains($s['desc'], 'edit-preview');
        $seen['tab'] += $s['inTabs'] ? 1 : 0;
        if (!$s['fv']) {
          $failures[] = "$case {$s['desc']}: not :focus-visible after Tab";
        }
        if ($s['ring']['width'] < 2 || $s['ring']['ratio'] < 3.0) {
          $failures[] = sprintf('%s %s: ring %s %spx %s ratio %.2f on %s', $case, $s['desc'], $s['ring']['style'], $s['ring']['width'], $s['ring']['color'], $s['ring']['ratio'], $s['ring']['under']);
        }
        if ($s['ring']['clippedBy']) {
          $failures[] = "$case {$s['desc']}: ring clipped by " . implode('; ', $s['ring']['clippedBy']);
        }
        if ($s['shifted']) {
          $failures[] = "$case {$s['desc']}: layout shifted: " . implode('; ', $s['shifted']);
        }
      }
      if (!str_contains($back['desc'], 'edit-submit')) {
        $failures[] = "$case: Shift-Tab from Preview landed on {$back['desc']}, not Save";
      }
      $seen['toggle'] = (bool) array_filter($stops, static fn ($s) => str_contains($s['desc'], 'BUTTON') && !str_contains($s['desc'], 'edit-'));
      $this->dump[$case]['seen'] = $seen;
      if (!$seen['save'] || !$seen['preview'] || $seen['tab'] < 2) {
        $failures[] = "$case: walk did not reach Save, Preview and two tab links: " . json_encode($seen);
      }

      // Enter on an unselected tab: core selects it and moves focus into
      // its pane; Shift-Tab back must land on a ringed tab link.
      $this->js('document.activeElement.blur(); return true;');
      $this->js('document.querySelector(".vertical-tabs__menu-item:not(.is-selected) a").focus(); return true;');
      $this->key('Tab', 9, 8);
      $this->key('Tab', 9);
      $before = $this->js('return stop(null);');
      $this->key('Enter', 13);
      $after = $this->js('return {active: describe(document.activeElement), layout: layout()};');
      $this->key('Tab', 9, 8);
      $backToTab = $this->js('return stop(null);');
      $this->dump[$case]['enter'] = ['before' => $before, 'after' => $after, 'shiftTabBack' => $backToTab];
    }
    $this->assertSame([], $failures, implode("\n", $failures));
  }

  /**
   * The menu toggle: a mouse click shows no ring, the keyboard does.
   */
  public function testToggleMouseVsKeyboard(): void {
    $this->open('gallery-white', 'dark');
    $sel = '.apex-menu__off-canvas-trigger--open button';
    $this->assertSession()->elementExists('css', $sel);
    $result = [];
    foreach (['real' => '', 'control' => 'button:focus { outline: 3px solid red; }'] as $run => $css) {
      $this->drupalGet('node/add/page');
      if ($css) {
        $this->js('const s = document.createElement("style"); s.textContent = ' . json_encode($css) . '; document.head.append(s); return true;');
      }
      $c = $this->js('const b = document.querySelector(' . json_encode($sel) . '); b.scrollIntoView({block: "center"}); const r = b.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2];');
      foreach (['mousePressed', 'mouseReleased'] as $type) {
        $this->devTools('Input.dispatchMouseEvent', [
          'type' => $type,
          'x' => $c[0],
          'y' => $c[1],
          'button' => 'left',
          'clickCount' => 1,
        ]);
      }
      $result[$run] = $this->js('const b = document.querySelector(' . json_encode($sel) . '); return {active: describe(document.activeElement), toggleFocused: document.activeElement === b, fv: b.matches(":focus-visible"), ring: ringInfo(b), activeFv: document.activeElement.matches(":focus-visible"), activeRing: ringInfo(document.activeElement), expanded: b.getAttribute("aria-expanded")};');
    }
    // Keyboard: reload, Tab until the toggle is focused.
    $this->drupalGet('node/add/page');
    $kbd = NULL;
    for ($i = 0; $i < 40; $i++) {
      $this->key('Tab', 9);
      $s = $this->js('return {isToggle: document.activeElement === document.querySelector(' . json_encode($sel) . '), s: stop(null)};');
      if ($s['isToggle']) {
        $kbd = $s['s'];
        break;
      }
    }
    $result['keyboard'] = $kbd;
    $this->dump = $result;

    $this->assertTrue($result['control']['activeRing']['width'] > 0, 'Control: a :focus ring after a mouse click is not visible to the instrument: ' . json_encode($result['control']));
    $this->assertSame([0, 0], [(int) $result['real']['ring']['width'], (int) $result['real']['activeRing']['width']], 'A mouse click on the toggle draws a ring: ' . json_encode($result['real']));
    $this->assertNotNull($kbd, 'The menu toggle is not reachable with Tab within 40 presses.');
    $this->assertTrue($kbd['fv'] && $kbd['ring']['width'] >= 2 && $kbd['ring']['ratio'] >= 3.0, 'Keyboard focus on the toggle: ' . json_encode($kbd));
  }

  /**
   * Layout after dropping core's CSS: desktop and 390px, LTR and RTL.
   */
  public function testLayoutLtrRtlDesktopNarrow(): void {
    $failures = [];
    ConfigurableLanguage::createFromLangcode('ar')->save();
    foreach (['ltr', 'rtl'] as $dir) {
      if ($dir === 'rtl') {
        $this->config('system.site')->set('default_langcode', 'ar')->save();
        $this->rebuildAll();
      }
      foreach ([1280, 700, 390] as $width) {
        $this->getSession()->resizeWindow(max($width, 500), 900);
        $this->devTools('Emulation.setDeviceMetricsOverride', [
          'width' => $width,
          'height' => 900,
          'deviceScaleFactor' => 1,
          'mobile' => $width < 500,
        ]);
        $this->open('gallery-white', 'dark', $width > 640);
        $l = $this->js('return layout();');
        $case = "$dir@{$width}";
        $this->dump[$case] = $l;
        if ($l['innerWidth'] !== $width) {
          $failures[] = "$case: INSTRUMENT innerWidth is {$l['innerWidth']}";
        }
        if (!empty($l['noMenu'])) {
          if ($l['docOverflow'] > 0) {
            $failures[] = "$case: page scrolls sideways by {$l['docOverflow']}px";
          }
          foreach ($l['details'] as $d) {
            if ($d['summary'] !== NULL && (!$d['summaryShown'] || $d['summaryRatio'] < 4.5 || $d['overflow'] > 0 || !$d['insideViewport'])) {
              $failures[] = "$case: details '{$d['summary']}': " . json_encode($d);
            }
          }
          if (count($l['details']) < 2) {
            $failures[] = "$case: expected the tabs as details, found " . count($l['details']);
          }
          continue;
        }
        if ($l['dir'] !== $dir) {
          $failures[] = "$case: page direction is {$l['dir']}";
        }
        if ($l['docOverflow'] > 0) {
          $failures[] = "$case: page scrolls sideways by {$l['docOverflow']}px (innerWidth {$l['innerWidth']})";
        }
        if ($l['vtOverflow'] > 0) {
          $failures[] = "$case: .vertical-tabs overflows by {$l['vtOverflow']}px";
        }
        $insets = [];
        foreach ($l['items'] as $it) {
          $insets[] = $it['textInset'];
          if ($it['titleClipped']) {
            $failures[] = "$case: title '{$it['title']}' is clipped";
          }
          if ($it['titleRatio'] < 4.5) {
            $failures[] = "$case: title '{$it['title']}' at {$it['titleRatio']}:1";
          }
          if ($it['sumRatio'] !== NULL && $it['sumRatio'] < 4.5) {
            $failures[] = "$case: summary of '{$it['title']}' ('{$it['sumText']}') at {$it['sumRatio']}:1";
          }
          if ($it['sel']) {
            $bar = $dir === 'rtl' ? $it['borderRight'] : $it['borderLeft'];
            $other = $dir === 'rtl' ? $it['borderLeft'] : $it['borderRight'];
            if (!str_starts_with($bar, '3px solid') || str_starts_with($other, '3px')) {
              $failures[] = "$case: selected bar left={$it['borderLeft']} right={$it['borderRight']}";
            }
          }
        }
        if (max($insets) - min($insets) > 0.5) {
          $failures[] = "$case: title text start differs between tabs: " . json_encode($insets);
        }
        // Ring of each tab link at this size and direction.
        $links = $this->js('return [...document.querySelectorAll(".vertical-tabs__menu-item a")].length;');
        for ($i = 0; $i < $links; $i++) {
          $this->js('document.querySelectorAll(".vertical-tabs__menu-item a")[' . $i . '].focus(); return true;');
          $this->key('Tab', 9, 8);
          $this->key('Tab', 9);
          $s = $this->js('return stop(null);');
          $this->dump[$case]['ring'][$i] = $s;
          if (getenv('QA6D_OUT') && $i === 1) {
            $box = $this->js('const r = document.querySelector(".vertical-tabs__menu").getBoundingClientRect(); return [r.left, r.top, r.width, r.height];');
            $shot = $this->devTools('Page.captureScreenshot', [
              'format' => 'png',
              'clip' => [
                'x' => max(0, $box[0] - 10),
                'y' => max(0, $box[1] - 10),
                'width' => $box[2] + 20,
                'height' => $box[3] + 20,
                'scale' => 2,
              ],
            ]);
            file_put_contents(getenv('QA6D_OUT') . "/tab-ring-$dir-$width.png", base64_decode($shot['data'] ?? ''));
          }
          if ($s['ring']['clippedBy'] || $s['ring']['ratio'] < 3.0) {
            $failures[] = "$case {$s['desc']}: ratio {$s['ring']['ratio']} clipped " . implode('; ', $s['ring']['clippedBy']);
          }
        }
      }
    }
    $this->devTools('Emulation.clearDeviceMetricsOverride', []);
    $this->getSession()->resizeWindow(1280, 1024);
    $this->assertSame([], $failures, implode("\n", $failures));
  }

  /**
   * Other themes: core's file stays; a sub-theme inherits the override.
   *
   * An admin theme and Stark keep core's file.
   */
  public function testOtherThemes(): void {
    // apex_corporate is a sub-theme, a separate project the pipeline does not
    // install.
    if (!$this->container->get('extension.list.theme')->exists('apex_corporate')) {
      $this->markTestSkipped('apex_corporate is not available on this site.');
    }
    $this->container->get('theme_installer')->install(['starterkit_theme', 'apex_corporate']);
    $failures = [];

    // Stark, front end: core's file must load (the instrument's control).
    $this->config('system.theme')->set('default', 'stark')->save();
    $this->drupalGet('node/add/page');
    $this->dump['stark'] = ['sheets' => $this->js('return sheets();'), 'layout' => $this->js('return layout();')];
    if (!preg_grep('#core/misc/vertical-tabs\.css$#', $this->dump['stark']['sheets'])) {
      $failures[] = 'stark: core misc/vertical-tabs.css not loaded: ' . json_encode($this->dump['stark']['sheets']);
    }

    // starterkit_theme as the admin theme for the node form (Drupal 12 core
    // no longer ships Claro).
    $this->config('system.theme')->set('default', 'apex_theme')->set('admin', 'starterkit_theme')->save();
    $this->config('node.settings')->set('use_admin_theme', TRUE)->save();
    $this->rebuildAll();
    $this->drupalGet('admin/structure/types/manage/page');
    $this->dump['admin_theme'] = [
      'sheets' => $this->js('return sheets();'),
      'theme' => $this->js('return [...document.querySelectorAll("link[rel=stylesheet]")].some((l) => l.href.includes("themes/starterkit_theme"));'),
      'layout' => $this->js('return layout();'),
    ];
    if (!$this->dump['admin_theme']['theme']) {
      $failures[] = 'starterkit_theme: the node form did not render in starterkit_theme';
    }
    if (preg_grep('#apex-form-elements\.css$#', $this->dump['admin_theme']['sheets'])) {
      $failures[] = 'starterkit_theme: apex-form-elements.css loads under the admin theme';
    }
    if (!preg_grep('#core/misc/vertical-tabs\.css$#', $this->dump['admin_theme']['sheets'])) {
      $failures[] = 'starterkit_theme: core misc/vertical-tabs.css missing: ' . json_encode($this->dump['admin_theme']['sheets']);
    }

    // A sub-theme on the front end.
    $this->config('node.settings')->set('use_admin_theme', FALSE)->save();
    $this->config('system.theme')->set('default', 'apex_corporate')->save();
    $this->config('apex_corporate.settings')->set('schemes__active', 'gallery-white')->set('schemes__mode', 'dark')->save();
    $this->rebuildAll();
    $this->drupalGet('node/add/page');
    $this->dump['apex_corporate'] = [
      'sheets' => $this->js('return sheets();'),
      'theme' => $this->js('return [...document.querySelectorAll("link[rel=stylesheet]")].some((l) => l.href.includes("themes/apex_corporate"));'),
      'layout' => $this->js('return layout();'),
    ];
    $sub = $this->dump['apex_corporate'];
    if (!$sub['theme']) {
      $failures[] = 'apex_corporate: did not render in the sub-theme';
    }
    if (preg_grep('#core/misc/vertical-tabs\.css$#', $sub['sheets'])) {
      $failures[] = 'apex_corporate: core misc/vertical-tabs.css still loads';
    }
    foreach ($sub['layout']['items'] as $it) {
      if ($it['titleRatio'] < 4.5) {
        $failures[] = "apex_corporate: '{$it['title']}' at {$it['titleRatio']}:1";
      }
      if ($it['sel'] && !str_starts_with($it['borderLeft'], '3px solid')) {
        $failures[] = 'apex_corporate: no selected bar';
      }
    }
    $this->assertSame([], $failures, implode("\n", $failures));
  }

  /**
   * Opens the node form under a scheme and mode, in apex_theme.
   */
  private function open(string $scheme, string $mode, bool $tabs = TRUE): void {
    $this->config('apex_theme.settings')
      ->set('schemes__active', $scheme)
      ->set('schemes__mode', $mode)
      ->save();
    $this->drupalGet('node/add/page');
    $this->assertSession()->elementExists('css', '.apex-page form.node-form');
    // Red probe: QA6D_PROBE injects a regression stylesheet.
    if ($probe = getenv('QA6D_PROBE')) {
      $this->getSession()->executeScript('const s = document.createElement("style"); s.textContent = ' . json_encode($probe) . '; document.head.append(s);');
    }
    if ($tabs) {
      $this->assertNotNull($this->assertSession()->waitForElementVisible('css', '.vertical-tabs__menu-item.is-selected'));
    }
    $this->assertSession()->elementAttributeContains('css', 'html', 'data-apex-scheme-mode', $mode);
  }

  /**
   * Runs a script body with the probe helpers in scope.
   */
  private function js(string $body): mixed {
    return $this->getSession()->evaluateScript('(function () {' . self::PROBE_LIB . self::PROBE . $body . '})()');
  }

  /**
   * Sends one real key press through DevTools.
   */
  private function key(string $key, int $code, int $modifiers = 0): void {
    foreach (['rawKeyDown', 'keyUp'] as $type) {
      $params = [
        'type' => $type,
        'key' => $key,
        'code' => $key,
        'windowsVirtualKeyCode' => $code,
        'modifiers' => $modifiers,
      ];
      $this->devTools('Input.dispatchKeyEvent', $params);
    }
  }

}
