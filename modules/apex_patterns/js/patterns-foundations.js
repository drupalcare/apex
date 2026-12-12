/**
 * @file
 * Writes each design token's resolved value beside its specimen.
 *
 * The PHP names the token and hands it to the specimen as
 * --apex-patterns-token: var(<name>), so the value read here is what the
 * active theme and scheme resolve to in the region the row sits in. Nothing
 * is parsed: a fluid length (clamp(), calc()) is shown as the pixel size the
 * browser computed for a real property that uses it.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  const ONCE_ID = 'apex-patterns-token';
  const ROWS = '.apex-patterns-token, .apex-patterns-tokens__table tbody tr';
  const SEPARATOR = ' \u00b7 ';

  /**
   * The computed property that shows each kind's length or color.
   *
   * Space and width are measured with a probe instead (see measureInline()),
   * because the specimen's own inline size is capped at its column.
   *
   * @type {Object<string, string>}
   */
  const MEASURED = {
    // cspell:ignore colour: the schema's kind value is the British spelling.
    colour: 'background-color',
    palette: 'background-color',
    type: 'font-size',
    leading: 'line-height',
    radius: 'border-top-left-radius',
    border: 'border-top-width',
    'focus-width': 'outline-width',
    'focus-offset': 'outline-offset',
    'focus-color': 'outline-color',
  };

  /**
   * Reads the kind of a token row from its BEM modifier classes.
   *
   * @param {HTMLElement} row
   *   The token row.
   *
   * @return {string}
   *   A key of MEASURED, 'space', 'width', or '' when nothing is measured.
   */
  function kindOf(row) {
    const kinds = Array.from(row.classList)
      .filter((name) => name.startsWith('apex-patterns-token--'))
      .map((name) => name.slice('apex-patterns-token--'.length));
    // The focus part (focus-width) is more specific than its kind (focus).
    return (
      kinds.find((kind) => kind.startsWith('focus-')) ||
      kinds.find((kind) => kind !== 'focus') ||
      ''
    );
  }

  /**
   * Converts an rgb()/rgba() string to hex.
   *
   * @param {string} color
   *   A computed color.
   *
   * @return {string}
   *   #rrggbb or #rrggbbaa, or '' when the color is not rgb()/rgba().
   */
  function toHex(color) {
    const match = color.match(
      /^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,/]+([\d.]+)(%?))?\s*\)$/,
    );
    if (!match) {
      return '';
    }
    const hex = (value) =>
      Math.round(Math.min(255, Math.max(0, value)))
        .toString(16)
        .padStart(2, '0');
    let out = `#${hex(+match[1])}${hex(+match[2])}${hex(+match[3])}`;
    if (match[4] !== undefined) {
      const alpha = match[5] === '%' ? +match[4] / 100 : +match[4];
      if (alpha < 1) {
        out += hex(alpha * 255);
      }
    }
    return out;
  }

  /**
   * Measures a length token as an inline size, without the column's cap.
   *
   * A hidden probe inside the specimen inherits --apex-patterns-token, is
   * read, and is removed in the same task, so it is never painted.
   *
   * @param {HTMLElement} specimen
   *   The row's specimen.
   *
   * @return {string}
   *   The computed inline size, such as "24px".
   */
  function measureInline(specimen) {
    const probe = document.createElement('span');
    probe.setAttribute('aria-hidden', 'true');
    probe.style.cssText =
      'position:absolute;visibility:hidden;pointer-events:none;display:block;' +
      'block-size:0;max-inline-size:none;min-inline-size:0;' +
      'inline-size:var(--apex-patterns-token);';
    specimen.appendChild(probe);
    const size = getComputedStyle(probe).inlineSize;
    probe.remove();
    return size;
  }

  /**
   * The text for one token row: the token's value, then what it computes to.
   *
   * @param {HTMLElement} row
   *   A token row, or a row of the layer (z-index) table.
   *
   * @return {string}
   *   The value text, or '' when the token is not set.
   */
  function valueOf(row) {
    const specimen = row.querySelector('.apex-patterns-token__specimen');
    let raw;
    if (specimen) {
      raw = getComputedStyle(specimen)
        .getPropertyValue('--apex-patterns-token')
        .trim();
    } else {
      // Layer table rows have no specimen: read the named property itself.
      const name = row.querySelector('code');
      raw = name
        ? getComputedStyle(row).getPropertyValue(name.textContent.trim()).trim()
        : '';
    }
    if (!raw || !specimen) {
      return raw;
    }

    const kind = kindOf(row);
    let computed = '';
    if (kind === 'space' || kind === 'width') {
      computed = measureInline(specimen);
    } else if (MEASURED[kind]) {
      computed = getComputedStyle(specimen)
        .getPropertyValue(MEASURED[kind])
        .trim();
    }

    const parts = [raw];
    if (computed && computed !== raw) {
      parts.push(computed);
    }
    const hex = toHex(computed || raw);
    if (hex && hex !== raw.toLowerCase()) {
      parts.push(hex);
    }
    return parts.join(SEPARATOR);
  }

  /**
   * Writes the value of every given row into its output, as text.
   *
   * @param {Array<HTMLElement>} rows
   *   Token rows.
   */
  function render(rows) {
    rows.forEach((row) => {
      const output = row.querySelector('.apex-patterns-token__value');
      if (!output) {
        return;
      }
      const text = valueOf(row) || Drupal.t('not set');
      if (output.textContent !== text) {
        output.textContent = text;
      }
    });
  }

  let frame = 0;

  /**
   * Recomputes every processed row once per frame while the window resizes.
   *
   * Fluid tokens (clamp() on the viewport) change with the window width.
   */
  function onResize() {
    if (frame) {
      return;
    }
    frame = requestAnimationFrame(() => {
      frame = 0;
      render(once.filter(ONCE_ID, ROWS));
    });
  }

  /**
   * Shows each token's resolved value on the library's Foundations group.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Writes the values of new token rows; listens to resize once per page.
   */
  Drupal.behaviors.apexPatternsFoundations = {
    attach(context) {
      const rows = once(ONCE_ID, ROWS, context);
      if (rows.length) {
        render(rows);
      }
      if (once('apex-patterns-foundations-resize', 'html').length) {
        window.addEventListener('resize', onResize, { passive: true });
      }
    },
  };
})(Drupal, once);
