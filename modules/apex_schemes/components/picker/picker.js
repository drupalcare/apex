/**
 * @file
 * Search filtering for the APEX scheme picker.
 *
 * Search is the only filter. Page mode is a plain select rendered below the
 * list by ColorSchemeFormBuilder, because it decides how the chosen scheme is
 * generated, not which schemes are visible. The tag vocabulary lives in each
 * row's `data-search-text`, so typing "healthcare", "warm" or "AAA" finds it;
 * the search field's description advertises that.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * Applies the search query to every row and hides emptied groups.
   *
   * @param {HTMLElement} root
   *   The picker root element.
   */
  function applySearch(root) {
    const listWrapper = root.querySelector('.apex-scheme-picker__list-wrapper');
    const prevScrollTop = listWrapper ? listWrapper.scrollTop : 0;

    const searchEl = root.querySelector('.apex-scheme-picker__search-input');
    const query = searchEl ? searchEl.value.trim().toLowerCase() : '';

    root.querySelectorAll('[data-apex-scheme-row]').forEach((row) => {
      const blob = (row.getAttribute('data-search-text') || '').toLowerCase();
      const show = query === '' || blob.includes(query);
      row.style.display = show ? '' : 'none';
    });

    // Hide a category group with nothing left in it.
    root.querySelectorAll('.apex-scheme-picker__group').forEach((group) => {
      let shown = 0;
      group.querySelectorAll('[data-apex-scheme-row]').forEach((r) => {
        if (r.style.display !== 'none') {
          shown += 1;
        }
      });
      group.style.display = shown > 0 ? '' : 'none';
    });

    // Preserve scroll position while typing.
    if (listWrapper) {
      requestAnimationFrame(() => {
        listWrapper.scrollTop = prevScrollTop;
      });
    }
  }

  /**
   * Marks each group with the selected scheme inside it, if any.
   *
   * A collapsed <details> hides its rows, including the checked one, so the
   * group carries a mark (a dot in the scheme's first swatch color, and its
   * name while the group is closed).
   *
   * @param {HTMLElement} root
   *   The picker root element.
   */
  function markSelectedGroups(root) {
    root.querySelectorAll('.apex-scheme-picker__group').forEach((group) => {
      const label = group.querySelector('[data-apex-group-selected]');
      if (!label) {
        return;
      }
      const nameEl = label.querySelector('[data-apex-group-selected-name]');

      const checked = group.querySelector(
        '.apex-scheme-picker__radio-input:checked',
      );
      if (!checked) {
        // Driven by a class, not empty text: an empty ::before dot would
        // appear on every group.
        label.classList.remove('apex-scheme-picker__group-selected--on');
        if (nameEl) {
          nameEl.textContent = '';
        }
        label.style.removeProperty('--apex-scheme-picker-selected-dot');
        return;
      }

      label.classList.add('apex-scheme-picker__group-selected--on');

      const row = checked.closest('.apex-scheme-picker__row');
      const name = row
        ? (row.querySelector('.apex-scheme-picker__name') || {}).textContent
        : '';
      if (nameEl) {
        nameEl.textContent = (name || '').trim();
      }

      const swatch = row
        ? row.querySelector('.apex-scheme-picker__swatch')
        : null;
      if (swatch) {
        label.style.setProperty(
          '--apex-scheme-picker-selected-dot',
          swatch.style.backgroundColor,
        );
      }
    });
  }

  /**
   * Gates the controls that do not apply to the chosen kind of scheme.
   *
   * Page mode and Region backgrounds decide how a predefined scheme is
   * generated; a signature scheme is a finished style sheet and a custom one
   * carries its own answers. Which controls, which kinds and the effect come
   * from SchemePicker as data attributes on the root: theme settings DISABLES
   * them for a signature scheme, the rule form HIDES them for a signature or
   * custom one. A root without the attributes gates nothing.
   *
   * A courtesy, not a boundary: each form decides on the server what it
   * stores, since a disabled or hidden select still exists in the DOM.
   *
   * The controls are `#controls` of the picker element and share its
   * `js-form-item` wrapper, so this walks up to that wrapper instead of
   * querying the whole document.
   *
   * @param {HTMLElement} root
   *   The picker root element.
   */
  function reflectSchemeKind(root) {
    const words = (value) => (value || '').split(' ').filter(Boolean);
    const names = words(root.getAttribute('data-apex-gated-names'));
    const kinds = words(root.getAttribute('data-apex-gated-kinds'));
    const hide = root.getAttribute('data-apex-gated-effect') === 'hide';
    const scope = root.closest('.js-form-item') || root.parentElement;
    if (!scope || names.length === 0) {
      return;
    }

    const checked = root.querySelector(
      '.apex-scheme-picker__radio-input:checked',
    );
    const row = checked ? checked.closest('[data-apex-scheme-row]') : null;
    const kind = row ? row.getAttribute('data-apex-scheme-kind') : null;
    const gated = kinds.includes(kind);

    names.forEach((fieldName) => {
      const select = scope.querySelector(`select[name="${fieldName}"]`);
      if (!select) {
        return;
      }
      const item = select.closest('.js-form-item, .form-item');
      if (hide) {
        if (item) {
          item.hidden = gated;
        }
        return;
      }
      select.disabled = gated;
      if (item) {
        item.classList.toggle('apex-scheme-picker__control--inert', gated);
      }
    });
  }

  /**
   * Opens or closes every category group at once.
   *
   * @param {HTMLElement} root
   *   The picker root element.
   * @param {boolean} open
   *   TRUE to expand every group, FALSE to collapse them.
   */
  function setAllGroups(root, open) {
    root.querySelectorAll('.apex-scheme-picker__group').forEach((group) => {
      // eslint-disable-next-line no-param-reassign
      group.open = open;
    });
  }

  /**
   * Keeps the toggle-all button honest about what it will do next.
   *
   * The button says what the next click does: "Collapse all" while any group
   * is open, "Expand all" only once every group is shut.
   *
   * @param {HTMLElement} root
   *   The picker root element.
   */
  function syncToggleAll(root) {
    const button = root.querySelector('[data-apex-toggle-all]');
    if (!button) {
      return;
    }

    const groups = root.querySelectorAll('.apex-scheme-picker__group');
    let anyOpen = false;
    groups.forEach((group) => {
      if (group.open) {
        anyOpen = true;
      }
    });

    button.setAttribute('aria-expanded', anyOpen ? 'true' : 'false');
    const label =
      button.querySelector('[data-apex-toggle-all-label]') || button;
    label.textContent = anyOpen
      ? Drupal.t('Collapse all')
      : Drupal.t('Expand all');
  }

  /**
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexSchemePicker = {
    attach(context) {
      const roots = once('apex-scheme-picker', '.apex-scheme-picker', context);
      roots.forEach((root) => {
        const search = root.querySelector('.apex-scheme-picker__search-input');
        const run = () => {
          applySearch(root);
        };

        if (search) {
          search.addEventListener('input', run);
        }

        // A selection change updates the group mark and the two selects.
        root.addEventListener('change', (e) => {
          if (
            e.target &&
            e.target.classList &&
            e.target.classList.contains('apex-scheme-picker__radio-input')
          ) {
            markSelectedGroups(root);
            reflectSchemeKind(root);
          }
        });

        // Clears the search only, not the selected scheme or page mode.
        const resetButton = root.querySelector('[data-apex-scheme-reset]');
        if (resetButton) {
          resetButton.addEventListener('click', (e) => {
            e.preventDefault();
            if (search) {
              search.value = '';
            }
            run();
          });
        }

        const toggleAll = root.querySelector('[data-apex-toggle-all]');
        if (toggleAll) {
          toggleAll.addEventListener('click', (e) => {
            e.preventDefault();
            const groups = root.querySelectorAll('.apex-scheme-picker__group');
            let anyOpen = false;
            groups.forEach((group) => {
              if (group.open) {
                anyOpen = true;
              }
            });
            setAllGroups(root, !anyOpen);
            syncToggleAll(root);
          });
        }

        // `toggle` does not bubble (HTML spec), so the root only sees it in
        // the capture phase; otherwise the button goes stale when one group
        // is opened or closed by hand.
        root.addEventListener('toggle', () => syncToggleAll(root), true);

        run();
        markSelectedGroups(root);
        reflectSchemeKind(root);
        syncToggleAll(root);
      });
    },
    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove('apex-scheme-picker', '.apex-scheme-picker', context);
      }
    },
  };
})(Drupal, once);
