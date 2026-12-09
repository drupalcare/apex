<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Traits;

use Drupal\FunctionalJavascriptTests\DrupalSelenium2Driver;

/**
 * Browser-side color probes shared by the region contrast tests.
 *
 * One copy of the color parser, the effective-ground walk and the WCAG
 * ratio, plus the DevTools channel the tests drive the browser through, so
 * every FunctionalJavascript test that grades a contrast pair measures it
 * the same way (CkeditorRegionContrastTest,
 * FocusRingAndVerticalTabContrastTest).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait RegionContrastProbeTrait {

  /**
   * Browser-side helpers: color parsing, effective ground, contrast pair.
   */
  protected const PROBE_LIB = <<<'JS'
const canvas = document.createElement('canvas');
canvas.width = 1;
canvas.height = 1;
const ctx = canvas.getContext('2d', { willReadFrequently: true });
const rgba = (value) => {
  ctx.clearRect(0, 0, 1, 1);
  ctx.fillStyle = 'rgba(0, 0, 0, 0)';
  ctx.fillStyle = value.trim();
  ctx.fillRect(0, 0, 1, 1);
  const d = ctx.getImageData(0, 0, 1, 1).data;
  return [d[0], d[1], d[2], d[3] / 255];
};
const over = (top, bottom) => [0, 1, 2].map(
  (i) => top[i] * top[3] + bottom[i] * (1 - top[3]),
).concat([1]);
// One element's own paint: its background color, with the first color of a
// linear-gradient layer over it (APEX paints a possibly transparent token as
// a gradient layer over an opaque one; a region fade counts as its first
// stop).
const stack = (top, bottom) => {
  const a = top[3] + bottom[3] * (1 - top[3]);
  if (a === 0) {
    return [0, 0, 0, 0];
  }
  return [0, 1, 2].map(
    (i) => (top[i] * top[3] + bottom[i] * bottom[3] * (1 - top[3])) / a,
  ).concat([a]);
};
const paint = (node) => {
  const style = getComputedStyle(node);
  const c = rgba(style.backgroundColor);
  const g = style.backgroundImage.match(/linear-gradient\((?:[^,()]*,\s*)?((?:rgba?|color)\([^)]*\))/);
  return g ? stack(rgba(g[1]), c) : c;
};
const background = (el) => {
  const layers = [];
  for (let node = el; node instanceof Element; node = node.parentElement) {
    const c = paint(node);
    if (c[3] > 0) {
      layers.push(c);
      if (c[3] >= 1) {
        break;
      }
    }
  }
  let result = [255, 255, 255, 1];
  for (let i = layers.length - 1; i >= 0; i -= 1) {
    result = over(layers[i], result);
  }
  return result;
};
const lum = (c) => {
  const ch = c.slice(0, 3).map((v) => {
    const s = v / 255;
    return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
};
const ratio = (a, b) => {
  const la = lum(a);
  const lb = lum(b);
  return Math.round(((Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05)) * 100) / 100;
};
const pair = (selector, property, groundSelector, pseudo) => {
  const el = document.querySelector(selector);
  const style = getComputedStyle(el, pseudo || null);
  const value = property.startsWith('--') ? style.getPropertyValue(property) : style[property];
  const bg = background(document.querySelector(groundSelector));
  const fg = over(rgba(value), bg);
  return { ratio: ratio(fg, bg), fg: value, bg: bg.slice(0, 3).map(Math.round).join(',') };
};
JS;

  /**
   * Sends one Chrome DevTools command through ChromeDriver.
   *
   * @param string $command
   *   The DevTools method.
   * @param array<string, mixed> $params
   *   Its parameters.
   *
   * @return array<string, mixed>
   *   The command's result.
   */
  private function devTools(string $command, array $params): array {
    $driver = $this->getSession()->getDriver();
    $this->assertInstanceOf(DrupalSelenium2Driver::class, $driver);
    $session = $driver->getWebDriverSession();
    [$raw, $info] = $session->getCurlService()->execute('POST', $session->getURL() . '/goog/cdp/execute', [
      'cmd' => $command,
      // An empty array would encode as a JSON list; DevTools wants an object.
      'params' => (object) $params,
    ]);
    $this->assertSame(200, (int) $info['http_code'], 'ChromeDriver refused ' . $command . ': ' . substr((string) $raw, 0, 300));
    $decoded = json_decode((string) $raw, TRUE);
    return is_array($decoded) && is_array($decoded['value'] ?? NULL) ? $decoded['value'] : [];
  }

  /**
   * Returns the id of the first predefined scheme the registry offers.
   *
   * @return string
   *   A predefined scheme id.
   */
  private function firstPredefinedScheme(): string {
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if (($scheme['type'] ?? NULL) === 'predefined') {
          return (string) $id;
        }
      }
    }
    $this->fail('The registry offers no predefined scheme.');
  }

}
