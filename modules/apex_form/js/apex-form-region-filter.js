/**
 * @param Drupal
 * @param once
 * @file
 * APEX Form: "Filter links" box for the side navigation regions.
 *
 * While the visitor types, the region's blocks are hidden and the box lists
 * the region's links whose text matches, each with its path ("Patterns ›
 * Hero › Coverline"). Clearing the box, or Escape, brings the blocks back
 * exactly as they were. No menu's own state is touched: a folded submenu
 * stays folded, so menus keep their keyboard and ARIA behavior.
 *
 * Built by RegionFilterBuilder; the box arrives hidden and is shown here, so
 * a page without JavaScript never shows a box that does nothing.
 *
 * @package apex_form
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Marks a block this behavior hid, so only those are shown again.
   *
   * @type {string}
   */
  const HID = 'data-apex-form-filter-hid';

  /**
   * Siblings of the box that are part of the region chrome, not content.
   *
   * @type {string}
   */
  const NOT_CONTENT =
    '.apex-menu__off-canvas-trigger, script, template, style, [data-apex-form-filter]';

  /**
   * Lowercases and strips accents, so "Cafe" finds "Café".
   *
   * @param {string} text
   *   The text.
   *
   * @return {string}
   *   The comparable form.
   */
  const normalize = (text) =>
    text
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/\s+/g, ' ')
      .trim();

  /**
   * The words a visitor sees on a link or a menu parent.
   *
   * An APEX menu item keeps its title in .apex-menu__url-title (visually
   * hidden when an icon replaces it, still the right name). Anything else:
   * the text without icons, badges and decorative parts.
   *
   * @param {Element|null} el
   *   A link, button or span.
   *
   * @return {string}
   *   The label, or ''.
   */
  const labelOf = (el) => {
    if (!el) {
      return '';
    }
    const title = el.querySelector('.apex-menu__url-title');
    if (title) {
      return title.textContent.replace(/\s+/g, ' ').trim();
    }
    const copy = el.cloneNode(true);
    copy
      .querySelectorAll('svg, [aria-hidden="true"], [class*="badge"]')
      .forEach((node) => node.remove());
    return copy.textContent.replace(/\s+/g, ' ').trim();
  };

  /**
   * The labels of the menu parents above a link, top first.
   *
   * @param {HTMLAnchorElement} link
   *   The link.
   * @param {Element} block
   *   The block the link is in; the walk stops there.
   *
   * @return {string[]}
   *   The parent labels.
   */
  const pathOf = (link, block) => {
    const path = [];
    let li = link.closest('li');
    let parent = li ? li.parentElement.closest('li') : null;
    while (parent && block.contains(parent)) {
      const head = parent.querySelector(
        ':scope > a, :scope > button, :scope > span, :scope > .apex-menu__link',
      );
      const label = labelOf(head);
      if (label) {
        path.unshift(label);
      }
      li = parent;
      parent = li.parentElement.closest('li');
    }
    return path;
  };

  /**
   * Writes a label into a node, the first match in bold.
   *
   * Text nodes only: no markup from the page is copied.
   *
   * @param {Element} node
   *   The target.
   * @param {string} label
   *   The label.
   * @param {string} word
   *   The first typed word, normalized.
   */
  const writeLabel = (node, label, word) => {
    const at = normalize(label).indexOf(word);
    // normalize() can change length only by collapsing spaces and dropping
    // accents; when the lengths differ, skip the bold rather than misplace it.
    if (at < 0 || !word || normalize(label).length !== label.length) {
      node.textContent = label;
      return;
    }
    const mark = document.createElement('strong');
    mark.className = 'apex-form-filter__match';
    mark.textContent = label.slice(at, at + word.length);
    node.append(
      document.createTextNode(label.slice(0, at)),
      mark,
      document.createTextNode(label.slice(at + word.length)),
    );
  };

  /**
   * Sets up one box.
   *
   * @param {HTMLElement} box
   *   The [data-apex-form-filter] wrapper.
   */
  const init = (box) => {
    const region = box.parentElement;
    const input = box.querySelector('[data-apex-form-filter-input]');
    const status = box.querySelector('[data-apex-form-filter-status]');
    const results = box.querySelector('[data-apex-form-filter-results]');
    if (!region || !input || !status || !results) {
      return;
    }

    const blocks = () =>
      Array.from(region.children).filter((el) => !el.matches(NOT_CONTENT));

    const restore = () => {
      region.querySelectorAll(`[${HID}]`).forEach((el) => {
        el.hidden = false;
        el.removeAttribute(HID);
      });
      results.replaceChildren();
      results.hidden = true;
      status.textContent = '';
    };

    const run = () => {
      const raw = input.value.trim();
      const query = normalize(raw);
      if (!query) {
        restore();
        return;
      }
      const words = query.split(' ');
      const seen = new Set();
      const found = [];

      blocks().forEach((block) => {
        block.querySelectorAll('a[href]').forEach((link) => {
          const label = labelOf(link);
          const href = link.getAttribute('href');
          const key = `${href}\n${label}`;
          if (!label || seen.has(key)) {
            return;
          }
          const text = normalize(label);
          if (words.every((word) => text.includes(word))) {
            seen.add(key);
            found.push({ href, label, path: pathOf(link, block) });
          }
        });
      });

      blocks().forEach((block) => {
        if (!block.hidden) {
          block.hidden = true;
          block.setAttribute(HID, '');
        }
      });

      const items = found.map(({ href, label, path }) => {
        const li = document.createElement('li');
        li.className = 'apex-form-filter__result';
        const a = document.createElement('a');
        a.className = 'apex-form-filter__link';
        a.setAttribute('href', href);
        writeLabel(a, label, words[0]);
        li.append(a);
        if (path.length) {
          const where = document.createElement('span');
          where.className = 'apex-form-filter__path';
          where.textContent = path.join(' \u203a ');
          li.append(where);
        }
        return li;
      });
      results.replaceChildren(...items);
      results.hidden = items.length === 0;

      // Drupal.t() escapes the placeholder, so the markup is safe to set.
      const message = items.length
        ? Drupal.formatPlural(
            items.length,
            '1 link matches.',
            '@count links match.',
          )
        : Drupal.t('No links match “@query”.', { '@query': raw });
      status.innerHTML = message;
      Drupal.announce(status.textContent);
    };

    input.addEventListener('input', Drupal.debounce(run, 200));

    // The box is not a form: Enter does nothing, Escape clears it first
    // (a second Escape reaches the off-canvas panel and closes it), Down
    // moves into the results.
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
      } else if (event.key === 'Escape' && input.value !== '') {
        event.preventDefault();
        event.stopPropagation();
        input.value = '';
        restore();
      } else if (event.key === 'ArrowDown' && !results.hidden) {
        const first = results.querySelector('a');
        if (first) {
          event.preventDefault();
          first.focus();
        }
      }
    });

    results.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
        return;
      }
      const links = Array.from(results.querySelectorAll('a'));
      const at = links.indexOf(document.activeElement);
      if (at < 0) {
        return;
      }
      event.preventDefault();
      if (event.key === 'ArrowDown') {
        links[Math.min(at + 1, links.length - 1)].focus();
      } else if (at === 0) {
        input.focus();
      } else {
        links[at - 1].focus();
      }
    });

    box.hidden = false;
  };

  /**
   * Shows and wires every "Filter links" box.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexFormRegionFilter = {
    attach(context) {
      once(
        'apex-form-region-filter',
        '[data-apex-form-filter]',
        context,
      ).forEach(init);
    },
  };
})(Drupal, once);
