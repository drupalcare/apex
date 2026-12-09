/**
 * @file
 * Runs the hover check on the samples of /apex-schemes/check and lists the
 * results.
 *
 * Every link, button and menu link inside the samples is put into its hover
 * and focus state in turn by js/hover-check.js; anything under WCAG AA is
 * listed with its region, its colors and its ratio.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * Builds one table cell.
   *
   * @param {string} tag - 'td' or 'th'.
   * @param {string} text - The cell text.
   *
   * @return {HTMLElement} The cell.
   */
  function cell(tag, text) {
    const c = document.createElement(tag);
    c.textContent = text;
    if (tag === 'th') {
      c.scope = 'col';
    }
    return c;
  }

  Drupal.behaviors.apexSchemeCheck = {
    attach(context) {
      once('apex-scheme-check', '[data-apex-scheme-check]', context).forEach(
        async () => {
          const out = document.querySelector(
            '[data-apex-scheme-check-results]',
          );
          if (!out) {
            return;
          }
          // The results area is aria-live, so writing into it announces the
          // outcome; a failure must replace the "Checking" text too.
          const fail = () => {
            out.textContent = Drupal.t('The check could not run.');
          };
          if (typeof window.qaHoverCheck !== 'function') {
            fail();
            return;
          }
          const scope =
            '[data-apex-scheme-check] a[href], [data-apex-scheme-check] button';
          let res;
          try {
            res = await window.qaHoverCheck(document, { selector: scope });
          } catch (err) {
            fail();
            return;
          }
          out.textContent = '';

          const summary = document.createElement('p');
          summary.className = res.failures.length
            ? 'apex-scheme-check__summary apex-scheme-check__summary--fail'
            : 'apex-scheme-check__summary apex-scheme-check__summary--pass';
          summary.textContent = res.failures.length
            ? Drupal.formatPlural(
                res.failures.length,
                '@checked controls checked: 1 fails in its hover or focus state.',
                '@checked controls checked: @count fail in their hover or focus state.',
                { '@checked': res.checked },
              )
            : Drupal.t(
                '@checked controls checked: every hover and focus state passes.',
                { '@checked': res.checked },
              );
          out.appendChild(summary);

          if (res.failures.length) {
            const table = document.createElement('table');
            table.className = 'apex-scheme-check__table';
            table.createCaption().textContent = Drupal.t(
              'Controls that fail in their hover or focus state',
            );
            const head = table.createTHead().insertRow();
            [
              Drupal.t('Region'),
              Drupal.t('Control'),
              Drupal.t('Hover background'),
              Drupal.t('Label'),
              Drupal.t('Icon'),
            ].forEach((t) => head.appendChild(cell('th', t)));
            const body = table.createTBody();
            res.failures.forEach((f) => {
              const row = body.insertRow();
              // The check names the nearest element with an id: each sample
              // region carries one, and its data attribute names the region.
              const holder = f.where ? document.getElementById(f.where) : null;
              const region =
                (holder && holder.dataset.apexSchemeCheckRegion) || f.where;
              [region, f.name, f.hoverBg, f.label || '', f.icon || ''].forEach(
                (t) => row.appendChild(cell('td', t)),
              );
            });
            out.appendChild(table);
          }
        },
      );
    },
  };
})(Drupal, once);
