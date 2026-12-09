/**
 * @file
 * APEX Admin - the theme settings rail.
 *
 * Builds the side rail from the sections the server marked with
 * data-apex-section / data-apex-group, and shows one section at a time.
 * Without this script every section stays open, so nothing is ever hidden
 * by a failed script.
 *
 * Provides:
 * - The rail: groups, one link per section, the current one marked with
 *   aria-current; below 62rem it folds behind a toggle button.
 * - Search: filters the rail by section title, tab name or field label,
 *   with the count announced in a status region.
 * - Selection: remembered for the browser tab; a section holding a server
 *   error wins on load, and a field the browser finds invalid on submit
 *   selects its section and tab first, so the browser can show it.
 * - Tab icons: one icon per vertical tab, keyed on the pane's stable
 *   data-drupal-selector, never on its translated text.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  const SVG_NS = 'http://www.w3.org/2000/svg';
  const STORAGE_KEY = 'apex-settings-section';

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

  /**
   * Reads the visible title of a section.
   *
   * @param {Element} section
   *   A details element or the region status card.
   *
   * @return {string}
   *   The title text.
   */
  const titleOf = (section) => {
    const label =
      section.querySelector(':scope > summary .apex-section__label') ||
      section.querySelector(':scope > summary') ||
      section.querySelector('.apex-admin-status__title');
    return label ? label.textContent.trim().replace(/\s+/g, ' ') : '';
  };

  Drupal.behaviors.apexAdminSettingsNav = {
    attach(context) {
      once('apex-settings-nav', 'form.system-theme-settings', context).forEach(
        (form) => {
          const settings = drupalSettings.apexSettingsNav;
          if (!settings || !Array.isArray(settings.groups)) {
            return;
          }
          const prefix = settings.symbolPrefix || 'apex-ic-';
          const sections = [
            ...form.querySelectorAll('[data-apex-section]'),
          ].filter((el) => !el.parentElement.closest('[data-apex-section]'));
          if (sections.length === 0) {
            return;
          }

          // Tab icons first, so the search index below reads final markup.
          form.querySelectorAll('.vertical-tabs__menu-link').forEach((link) => {
            const id = (link.getAttribute('href') || '').slice(1);
            const pane = id ? document.getElementById(id) : null;
            const svg = pane ? createIcon(prefix, tabIconFor(pane)) : null;
            if (svg) {
              link.prepend(svg);
            }
          });

          const nav = document.createElement('nav');
          nav.className = 'apex-nav';
          nav.setAttribute('aria-label', Drupal.t('Settings sections'));

          const brand = document.createElement('p');
          brand.className = 'apex-nav__brand';
          const brandIcon = createIcon(prefix, 'apex_logo');
          if (brandIcon) {
            brand.appendChild(brandIcon);
          }
          const brandText = document.createElement('span');
          brandText.textContent = Drupal.t('APEX settings');
          brand.appendChild(brandText);

          const body = document.createElement('div');
          body.className = 'apex-nav__body';
          body.id = 'apex-nav-body';

          const toggle = document.createElement('button');
          toggle.type = 'button';
          toggle.className = 'apex-nav__toggle';
          toggle.setAttribute('aria-expanded', 'false');
          toggle.setAttribute('aria-controls', body.id);
          const toggleIcon = createIcon(prefix, 'menu');
          if (toggleIcon) {
            toggle.appendChild(toggleIcon);
          }
          // The label and the current section's title are separate spans:
          // the title is plain text set through textContent, never passed
          // through a Drupal.t() placeholder, which would escape "&" twice.
          const toggleText = document.createElement('span');
          toggleText.className = 'apex-nav__toggle-text';
          const toggleLabel = document.createElement('span');
          toggleLabel.className = 'apex-nav__toggle-label';
          toggleLabel.textContent = Drupal.t('Sections');
          const toggleTitle = document.createElement('span');
          toggleTitle.className = 'apex-nav__toggle-title';
          toggleText.append(toggleLabel, toggleTitle);
          toggle.appendChild(toggleText);
          const toggleArrow = createIcon(prefix, 'expand_more');
          if (toggleArrow) {
            toggle.appendChild(toggleArrow);
          }

          const searchBox = document.createElement('div');
          searchBox.className = 'apex-nav__searchbox';
          const searchIcon = createIcon(prefix, 'search');
          if (searchIcon) {
            searchBox.appendChild(searchIcon);
          }
          const search = document.createElement('input');
          search.type = 'search';
          search.className = 'apex-nav__search';
          search.placeholder = Drupal.t('Search sections and fields...');
          search.setAttribute(
            'aria-label',
            Drupal.t('Filter settings by section name or field label'),
          );
          searchBox.appendChild(search);

          const count = document.createElement('p');
          count.className = 'apex-nav__count';
          count.setAttribute('role', 'status');

          body.append(searchBox, count);

          // One entry per section: its rail link and its search text.
          const entries = [];
          settings.groups.forEach((group) => {
            const members = sections.filter(
              (section) =>
                (section.getAttribute('data-apex-group') || 'other') ===
                group.id,
            );
            if (members.length === 0) {
              return;
            }
            const heading = document.createElement('p');
            heading.className = 'apex-nav__group';
            heading.id = `apex-nav-group-${group.id}`;
            const groupIcon = createIcon(prefix, group.icon);
            if (groupIcon) {
              heading.appendChild(groupIcon);
            }
            const groupText = document.createElement('span');
            groupText.textContent = group.label;
            heading.appendChild(groupText);

            const list = document.createElement('ul');
            list.className = 'apex-nav__list';
            list.setAttribute('aria-labelledby', heading.id);

            members.forEach((section) => {
              const key = section.getAttribute('data-apex-section');
              if (!section.id) {
                section.id = `apex-section-${key.replace(/_/g, '-')}`;
              }
              const title = titleOf(section);
              const item = document.createElement('li');
              const link = document.createElement('a');
              link.className = 'apex-nav__link';
              link.href = `#${section.id}`;
              const tileIcon = section.querySelector(
                ':scope > summary .apex-section__tile svg',
              );
              const linkIcon = tileIcon
                ? tileIcon.cloneNode(true)
                : createIcon(prefix, group.icon);
              if (linkIcon) {
                link.appendChild(linkIcon);
              }
              const linkText = document.createElement('span');
              linkText.textContent = title;
              link.appendChild(linkText);
              item.appendChild(link);
              list.appendChild(item);

              const words = [
                ...section.querySelectorAll(
                  '.vertical-tabs__menu-link, label, legend, .vertical-tabs__pane > summary',
                ),
              ]
                .map((el) => el.textContent)
                .join(' ');
              entries.push({
                section,
                item,
                link,
                title,
                text: `${title} ${words}`.toLowerCase().replace(/\s+/g, ' '),
              });
            });

            body.append(heading, list);
          });

          // The panel carries the look; on wide screens the nav itself is a
          // zero-height sticky shell, so the rail never stretches the form.
          const panel = document.createElement('div');
          panel.className = 'apex-nav__panel';
          panel.append(brand, toggle, body);
          nav.append(panel);
          form.prepend(nav);
          form.classList.add('apex-settings--rail');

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
              other.section.toggleAttribute('data-apex-current', current);
              if (current) {
                other.link.setAttribute('aria-current', 'true');
              } else {
                other.link.removeAttribute('aria-current');
              }
            });
            toggleTitle.textContent = entry.title;
            try {
              window.sessionStorage.setItem(
                STORAGE_KEY,
                entry.section.getAttribute('data-apex-section'),
              );
            } catch (err) {
              // Storage can be off; the choice is then not remembered.
            }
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
              event.preventDefault();
              // Core's form.js listens on the document for clicks on any
              // a[href*="#"] and, 300ms later, focuses the target without
              // preventScroll, which scrolled the page to the section. The
              // rail handles the click in full, so it stops here; the href
              // stays for use without this script.
              event.stopPropagation();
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
                if (form.classList.contains('apex-settings--rail')) {
                  event.preventDefault();
                }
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

          // The first section to show: a server error, then the address
          // fragment, then the remembered one, then the first.
          const error = form.querySelector(
            '.form-item--error, .error, [aria-invalid="true"]',
          );
          const hash = window.location.hash.slice(1);
          const hashTarget = hash ? document.getElementById(hash) : null;
          let remembered = null;
          try {
            remembered = window.sessionStorage.getItem(STORAGE_KEY);
          } catch (err) {
            remembered = null;
          }
          const start =
            (error && entryFor(error)) ||
            (hashTarget && entryFor(hashTarget)) ||
            entries.find(
              (entry) =>
                entry.section.getAttribute('data-apex-section') === remembered,
            ) ||
            entries[0];
          select(start, false);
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

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once.remove('apex-settings-nav', 'form.system-theme-settings', context);
      }
    },
  };
})(Drupal, drupalSettings, once);
