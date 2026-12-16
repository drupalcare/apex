/**
 * @file
 * APEX Admin - the theme settings rail.
 *
 * The server prints the rail and opens one section (SettingsRail.php), so
 * the first frame is already the finished page. This script only answers the
 * visitor; each rail link is also a plain link that works without it.
 *
 * Provides:
 * - Selection: shows a section without a page load, so unsaved changes stay,
 *   and keeps its key in the address and in the form's action, so a reload
 *   or a save opens the same section.
 * - Search: filters the rail by section title, tab name or field label,
 *   with the count announced in a status region.
 * - The toggle button that folds the rail below 62rem.
 * - Invalid fields: a field the browser finds invalid on submit selects its
 *   section and tab first, so the browser can show it.
 * - Tab icons: one icon per vertical tab, keyed on the pane's stable
 *   data-drupal-selector, never on its translated text.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  const SVG_NS = 'http://www.w3.org/2000/svg';
  // The same parameter as SettingsRail::QUERY_KEY.
  const QUERY_KEY = 'section';

  // Tab icon by the end of the pane's data-drupal-selector; the longest
  // matching ending wins, and 'tune' is the fallback.
  const TAB_ICONS = {
    'region-configuration': 'tune',
    appearance: 'tune',
    backgrounds: 'wallpaper',
    accessibility: 'visibility',
    visibility: 'visibility',
    display: 'visibility',
    'live-colors': 'palette',
    colors: 'palette',
    design: 'palette',
    'scheme-selection': 'palette',
    'scheme-rules': 'flag',
    layout: 'dashboard',
    dimensions: 'dashboard',
    position: 'location_on',
    branding: 'image',
    typography: 'font_download',
    'typography-content': 'font_download',
    'typography-settings': 'font_download',
    fonts: 'font_download',
    'font-awesome': 'font_download',
    'material-symbols': 'font_download',
    'custom-import': 'download',
    'form-elements': 'description',
    behavior: 'bolt',
    effects: 'bolt',
    'transitions-fades': 'bolt',
    'what-happens-on-click': 'bolt',
    trigger: 'bolt',
    'system-tabs': 'tab',
    'css-classes-styling': 'code',
    toast: 'notifications',
    'share-platforms': 'share',
    'content-types': 'article',
    timing: 'schedule',
    message: 'info',
  };

  /**
   * Creates a decorative icon that draws a symbol from the sprite.
   *
   * @param {string} prefix
   *   The sprite symbol id prefix.
   * @param {string} name
   *   The icon file name.
   *
   * @return {SVGElement|null}
   *   The icon, or null when the sprite has no such symbol.
   */
  const createIcon = (prefix, name) => {
    if (!name || !document.getElementById(`${prefix}${name}`)) {
      return null;
    }
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('class', 'apex-icon');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const use = document.createElementNS(SVG_NS, 'use');
    use.setAttribute('href', `#${prefix}${name}`);
    svg.appendChild(use);
    return svg;
  };

  /**
   * Picks the icon for a vertical tab pane.
   *
   * @param {Element} pane
   *   The pane element.
   *
   * @return {string}
   *   The icon file name.
   */
  const tabIconFor = (pane) => {
    const selector = pane.getAttribute('data-drupal-selector') || '';
    let best = '';
    Object.keys(TAB_ICONS).forEach((ending) => {
      if (
        ending.length > best.length &&
        (selector === `edit-${ending}` || selector.endsWith(`-${ending}`))
      ) {
        best = ending;
      }
    });
    return best ? TAB_ICONS[best] : 'tune';
  };

  Drupal.behaviors.apexAdminSettingsNav = {
    attach(context) {
      once('apex-settings-nav', 'form.system-theme-settings', context).forEach(
        (form) => {
          const nav = form.querySelector(':scope > .apex-nav');
          if (!nav) {
            return;
          }
          const prefix =
            drupalSettings.apexSettingsNav?.symbolPrefix || 'apex-ic-';

          // Tab icons first, so the search index below reads final markup.
          form.querySelectorAll('.vertical-tabs__menu-link').forEach((link) => {
            const id = (link.getAttribute('href') || '').slice(1);
            const pane = id ? document.getElementById(id) : null;
            const svg = pane ? createIcon(prefix, tabIconFor(pane)) : null;
            if (svg) {
              link.prepend(svg);
            }
          });

          const body = nav.querySelector('.apex-nav__body');
          const toggle = nav.querySelector('.apex-nav__toggle');
          const toggleTitle = nav.querySelector('.apex-nav__toggle-title');
          const search = nav.querySelector('.apex-nav__search');
          const count = nav.querySelector('.apex-nav__count');

          // One entry per rail link: its section, and its search text.
          const entries = [];
          nav.querySelectorAll('.apex-nav__link').forEach((link) => {
            const key = link.getAttribute('data-apex-target');
            const section = form.querySelector(
              `:scope > [data-apex-section="${CSS.escape(key)}"]`,
            );
            if (!section) {
              return;
            }
            const title = link.textContent.trim();
            const words = [
              ...section.querySelectorAll(
                '.vertical-tabs__menu-link, label, legend, .vertical-tabs__pane > summary',
              ),
            ]
              .map((el) => el.textContent)
              .join(' ');
            entries.push({
              key,
              section,
              item: link.closest('li'),
              link,
              title,
              text: `${title} ${words}`.toLowerCase().replace(/\s+/g, ' '),
            });
          });
          if (entries.length === 0) {
            return;
          }

          // Matches the stylesheet's wide-screen app shell.
          const shell = window.matchMedia('(min-width: 62rem)');

          const setOpen = (open) => {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            nav.classList.toggle('apex-nav--open', open);
          };
          toggle.addEventListener('click', () => {
            setOpen(toggle.getAttribute('aria-expanded') !== 'true');
          });

          /**
           * Keeps the open section in the address and the form's action.
           *
           * @param {string} key
           *   The section key.
           */
          const rememberSection = (key) => {
            const address = new URL(window.location.href);
            address.searchParams.set(QUERY_KEY, key);
            address.hash = '';
            window.history.replaceState(window.history.state, '', address);
            // getAttribute(), because a field named "action" would hide the
            // form's own property.
            const action = new URL(
              form.getAttribute('action') || '',
              window.location.href,
            );
            action.searchParams.set(QUERY_KEY, key);
            form.setAttribute('action', `${action.pathname}${action.search}`);
          };

          /**
           * Shows one section and marks its rail link.
           *
           * @param {object} entry
           *   The entry to show.
           * @param {boolean} moveFocus
           *   TRUE to move focus to the section title.
           */
          const select = (entry, moveFocus) => {
            entries.forEach((other) => {
              const current = other === entry;
              if (current) {
                // "enter" plays the entrance; the server's first section has
                // an empty value and is simply there.
                other.section.setAttribute('data-apex-current', 'enter');
                other.link.setAttribute('aria-current', 'true');
              } else {
                other.section.removeAttribute('data-apex-current');
                other.link.removeAttribute('aria-current');
              }
            });
            toggleTitle.textContent = entry.title;
            rememberSection(entry.key);
            if (shell.matches) {
              // The form is the scroll container here (the app shell in the
              // stylesheet): only the sections column goes back to its top,
              // and the document never scrolls.
              form.scrollTop = 0;
            }
            if (moveFocus) {
              const target =
                entry.section.querySelector(':scope > summary') ||
                entry.section.querySelector('.apex-admin-status__title');
              if (target) {
                target.setAttribute('tabindex', '-1');
                // The browser's own focus scroll jumped the page on every
                // click; only the right side should change.
                target.focus({ preventScroll: true });
              }
            }
            if (moveFocus && !shell.matches) {
              // Below 62rem the document scrolls: scroll once, and only
              // when the section's top is out of view.
              const { top } = entry.section.getBoundingClientRect();
              if (top < 0 || top > window.innerHeight) {
                const reduce = window.matchMedia(
                  '(prefers-reduced-motion: reduce)',
                ).matches;
                entry.section.scrollIntoView({
                  block: 'start',
                  behavior: reduce ? 'auto' : 'smooth',
                });
              }
            }
          };

          const entryFor = (element) =>
            entries.find((entry) => entry.section.contains(element));

          entries.forEach((entry) => {
            entry.link.addEventListener('click', (event) => {
              // A new tab or window opens the link itself.
              if (event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
              }
              event.preventDefault();
              // Fold the narrow rail first, so select() measures the final
              // position of the section.
              setOpen(false);
              select(entry, true);
            });
            // The title of a shown section is a heading, not a toggle.
            const summary = entry.section.querySelector(':scope > summary');
            if (summary) {
              // Out of the tab order: it toggles nothing here, and it stays
              // the place focus lands when a section is chosen.
              summary.setAttribute('tabindex', '-1');
              summary.addEventListener('click', (event) => {
                event.preventDefault();
              });
            }
          });

          // A field the browser finds invalid must be visible to be shown.
          form.addEventListener(
            'invalid',
            (event) => {
              const entry = entryFor(event.target);
              if (!entry || entry.section.hasAttribute('data-apex-current')) {
                return;
              }
              select(entry, false);
              const pane = event.target.closest('.vertical-tabs__pane');
              const tab = pane
                ? form.querySelector(
                    `.vertical-tabs__menu-link[href="#${pane.id}"]`,
                  )
                : null;
              if (tab) {
                // The tab's own handler still runs; stopping the click at
                // the link keeps core's document fragment handler from
                // moving focus off the invalid field 300ms later.
                tab.addEventListener(
                  'click',
                  (clickEvent) => clickEvent.stopPropagation(),
                  { once: true },
                );
                tab.click();
              }
            },
            true,
          );

          // Search the rail.
          let searchTimer;
          const runSearch = () => {
            const query = search.value.trim().toLowerCase();
            let matches = 0;
            entries.forEach((entry) => {
              const hit = query === '' || entry.text.includes(query);
              entry.item.hidden = !hit;
              if (hit) {
                matches += 1;
              }
            });
            body.querySelectorAll('.apex-nav__list').forEach((list) => {
              const visible = list.querySelector('li:not([hidden])');
              list.hidden = !visible;
              list.previousElementSibling.hidden = !visible;
            });
            count.textContent =
              query === ''
                ? ''
                : Drupal.t('@count of @total sections', {
                    '@count': matches,
                    '@total': entries.length,
                  });
          };
          search.disabled = false;
          search.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 150);
          });
          search.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && search.value !== '') {
              event.preventDefault();
              search.value = '';
              runSearch();
            }
            if (event.key === 'Enter') {
              // Enter picks the first match instead of submitting the form.
              event.preventDefault();
              const first = entries.find((entry) => !entry.item.hidden);
              if (first) {
                setOpen(false);
                select(first, true);
              }
            }
          });

          const error = form.querySelector(
            '[data-apex-current] :is(.form-item--error, .error, [aria-invalid="true"])',
          );
          // The server opened a section already. Only an address fragment,
          // which a server never sees, can ask for another one, and never in
          // place of a section with an error.
          const hash = window.location.hash.slice(1);
          const hashTarget = hash ? document.getElementById(hash) : null;
          const asked = hashTarget ? entryFor(hashTarget) : null;
          if (
            !error &&
            asked &&
            !asked.section.hasAttribute('data-apex-current')
          ) {
            select(asked, false);
          }
          if (error && shell.matches) {
            // Bring the server error into view inside the sections column
            // only; scrollIntoView() would scroll the document as well.
            const offset =
              error.getBoundingClientRect().top -
              form.getBoundingClientRect().top;
            form.scrollTop += offset - form.clientHeight / 3;
          }
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
