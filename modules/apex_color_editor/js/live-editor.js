/**
 * @file
 * APEX Color Live Editor.
 *
 * Two-column live region color editing: page preview left, editor panel
 * right. Data flows to and from theme settings config.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, drupalSettings, once) {
  /**
   * Neutral fallback for a category that declares no swatch color.
   *
   * A `var()` reference, not a literal: the neutral is owned once, by
   * `components/button/button.css`. The per-category colors are owned by
   * `apex_color.fields:category_legend.<key>.color` and arrive in
   * `drupalSettings.apexColor.colorGroups[key].color`.
   *
   * @type {string}
   */
  const CATEGORY_COLOR_FALLBACK = 'var(--apex-live-editor-cat-default)';

  /**
   * SVG icons used in the UI.
   *
   * @type {Object}
   */
  const ICONS = {
    save: '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>',
    spinner:
      '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="apex-color-spinner apex-icon"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>',
    wipe: '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>',
    close:
      '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    arrow:
      '<svg class="apex-color-group__arrow apex-icon" viewBox="0 0 12 12"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
    arrowSmall:
      '<svg class="apex-color-region__arrow apex-icon" viewBox="0 0 12 12"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>',
    copy: '<svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
  };

  /**
   * Live controllers for in-flight fetches. Aborted on behavior detach
   * so pending save/wipe/button requests don't continue after unload.
   *
   * @type {Set<AbortController>}
   */
  const inFlight = new Set();

  /**
   * The longest a request chain may wait for the server, in milliseconds.
   *
   * A hung request otherwise never settles, so `.finally()` never runs and
   * the Save/Wipe button stays disabled with a spinner. Token, save, wipe
   * and the state load are small same-origin requests.
   *
   * @type {number}
   */
  const FETCH_TIMEOUT_MS = 15000;

  /**
   * Starts a request chain: a tracked controller and a timed signal.
   *
   * The controller is tracked in `inFlight` so detach aborts it. The
   * signal aborts on detach OR after FETCH_TIMEOUT_MS. One chain shares
   * one signal, so a CSRF + POST pair has one budget and cancelling one
   * aborts the whole chain.
   *
   * On timeout the fetch rejects with a TimeoutError. Chrome 103-123
   * reject with an AbortError instead (MDN browser-compat-data,
   * api.AbortSignal.timeout_static), so a catch tells detach from timeout
   * by `controller.signal.aborted`, never by the error name.
   *
   * @return {{controller: AbortController, signal: AbortSignal}}
   *   The controller (delete it from `inFlight` in `.finally()`) and the
   *   signal to pass to every fetch() of the chain.
   */
  function createTrackedController() {
    const controller = new AbortController();
    inFlight.add(controller);
    return {
      controller,
      signal: AbortSignal.any([
        controller.signal,
        AbortSignal.timeout(FETCH_TIMEOUT_MS),
      ]),
    };
  }

  /**
   * LiveEditor controller object.
   */
  const LiveEditor = {
    isOpen: false,
    button: null,
    container: null,
    panel: null,
    originalColors: {},
    currentColors: {},
    /**
     * Tracks only the colors changed in this session (PATCH-style updates).
     *
     * Only modified values are sent, so a concurrent Theme Settings change is
     * not overwritten.
     *
     * @type {Object<string, Object<string, string>>}
     */
    changedColors: {},
    hasChanges: false,
    settings: null,

    /**
     * Initialize the live editor with settings.
     *
     * @param {Object} settings - The drupalSettings.apexColor object.
     */
    initSettings(settings) {
      if (!settings) {
        return;
      }

      this.settings = settings;
      // drupalSettings.currentColors goes stale after a save in another
      // tab; it only seeds the first paint. refreshFromServer() replaces it.
      this.originalColors = structuredClone(settings.currentColors || {});
      this.currentColors = structuredClone(settings.currentColors || {});
      this.changedColors = {};
      this.stateFetched = false;
    },

    /**
     * Fetch the authoritative saved state from the server.
     *
     * Called on every panel open. Replaces originalColors /
     * currentColors with a fresh snapshot so the editor never shows
     * stale values baked into drupalSettings at page-render time.
     *
     * @return {Promise<boolean>}
     *   Resolves TRUE on success, FALSE on any failure (network,
     *   non-2xx, malformed response). On failure the existing in-memory
     *   state is preserved - the editor keeps working, just without
     *   the freshness guarantee.
     */
    refreshFromServer() {
      const self = this;
      if (
        !this.settings ||
        !this.settings.endpoints ||
        !this.settings.endpoints.loadAll
      ) {
        return Promise.resolve(false);
      }
      const url = `${
        this.settings.endpoints.loadAll
      }?_format=json&theme=${encodeURIComponent(this.settings.theme || '')}`;
      // Tracked so detach aborts it, and timed; either abort rejects into
      // the `.catch()` below, which returns FALSE.
      const { controller, signal } = createTrackedController();

      return fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        signal,
        headers: { Accept: 'application/json' },
      })
        .then((res) => (res.ok ? res.json() : null))
        .then((data) => {
          if (!data || data.ok !== true || !data.regions) {
            return false;
          }
          // The user may have edited during the round-trip; do not wipe
          // that edit from changedColors while its preview keeps painting.
          if (self.hasChanges) {
            return false;
          }
          self.originalColors = structuredClone(data.regions);
          self.currentColors = structuredClone(data.regions);
          self.changedColors = {};
          self.stateFetched = true;
          self.markUnchanged();
          return true;
        })
        .catch(() => false)
        .finally(() => {
          inFlight.delete(controller);
        });
    },

    /**
     * Re-apply all field values from currentColors to the panel UI.
     *
     * Called after refreshFromServer() lands while the panel is open,
     * so the user sees the freshly loaded values without any flicker
     * of stale ones.
     */
    refreshPanelFields() {
      if (!this.panel) {
        return;
      }
      const fields = this.panel.querySelectorAll('.apex-color-field');
      fields.forEach((fieldContainer) => {
        const region = fieldContainer.getAttribute('data-region');
        const field = fieldContainer.getAttribute('data-field');
        if (!region || !field) {
          return;
        }
        const value =
          (this.currentColors[region] && this.currentColors[region][field]) ||
          '';
        this.updateFieldUI(fieldContainer, value);
      });
    },

    /**
     * Mark that changes have been made and update UI accordingly.
     *
     * Centralizes the hasChanges flag and save button state updates.
     */
    markChanged() {
      this.hasChanges = true;
      if (!this.panel) {
        return;
      }
      const saveBtn = this.panel.querySelector('.apex-color-panel__btn--save');
      if (saveBtn) {
        saveBtn.classList.add('apex-color-panel__btn--has-changes');
      }
    },

    /**
     * Mark that changes have been saved/reset.
     */
    markUnchanged() {
      this.hasChanges = false;
      this.changedColors = {};
      if (!this.panel) {
        return;
      }
      const saveBtn = this.panel.querySelector('.apex-color-panel__btn--save');
      if (saveBtn) {
        saveBtn.classList.remove('apex-color-panel__btn--has-changes');
      }
    },

    /**
     * Update a color field's UI state.
     *
     * @param {HTMLElement} fieldContainer - The field container element.
     * @param {string} value - The color value (empty string for no color).
     */
    updateFieldUI(fieldContainer, value) {
      if (!fieldContainer) {
        return;
      }

      const picker = fieldContainer.querySelector('.apex-color-field__picker');
      const hex = fieldContainer.querySelector('.apex-color-field__hex');
      const hasValue = value && value.length > 0;

      if (picker) {
        picker.value = hasValue ? this.normalizeColor(value) : '#ffffff';
      }
      if (hex) {
        hex.value = hasValue ? value : '';
      }
      fieldContainer.classList.toggle('apex-color-field--empty', !hasValue);
    },

    /**
     * Set the button reference and attach click handler.
     *
     * @param {Element} button - The toggle button element.
     */
    setButton(button) {
      if (!button) {
        return;
      }

      this.button = button;

      // A named handler, so detach() can remove it and a re-attach after a
      // whole-page detach cannot bind a second one (two would toggle the
      // panel open and shut on one click).
      this.button.addEventListener('click', LiveEditor.onButtonClick);
    },

    /**
     * Toggles the panel from the button.
     *
     * @param {MouseEvent} event - The click event.
     */
    onButtonClick(event) {
      event.preventDefault();
      LiveEditor.toggle();
    },

    /**
     * Toggle two-column layout.
     */
    toggle() {
      if (this.isOpen) {
        this.close();
      } else {
        this.open();
      }
    },

    /**
     * Open the editor (show two-column layout).
     */
    open() {
      // Try to find container/panel if not already set.
      if (!this.container) {
        this.container = document.getElementById('apex-color-container');
      }
      if (!this.panel) {
        this.panel = document.getElementById('apex-color-panel');
      }

      // Check if elements exist.
      if (!this.container || !this.panel) {
        alert(
          Drupal.t(
            'Color Editor panel not found. Please ensure the Live Color Editor feature is enabled in theme settings under Interface.',
          ),
        );
        return;
      }

      // Ensure settings are initialized (in case of late drupalSettings loading).
      if (!this.settings && drupalSettings.apexColor) {
        this.initSettings(drupalSettings.apexColor);
      }

      // Populate panel if empty (deferred initialization).
      if (
        this.settings &&
        !this.panel.querySelector('.apex-color-panel__content')
      ) {
        this.populatePanel();
      }

      // Show error if still no settings.
      if (!this.settings) {
        this.panel.innerHTML = `<div class="apex-color-panel__content"><p class="apex-color-panel__empty">${this.esc(
          Drupal.t(
            'Color settings not available. Please check that the Live Color Editor is properly configured.',
          ),
        )}</p></div>`;
      }

      // Opening swaps the document scrollbar for one on
      // .apex-color-preview, which starts at zero; carry the offset across
      // so the page does not snap to the top.
      const scrolled = window.scrollY;

      this.isOpen = true;
      this.container.classList.add('apex-color-container--open');
      if (this.button) {
        this.button.setAttribute('aria-expanded', 'true');
      }
      // Keyboard users land inside the panel they just opened; Escape
      // (onKeydown) closes it and focus returns to the toggle.
      const firstControl = this.panel.querySelector('.apex-color-panel__close');
      if (firstControl) {
        firstControl.focus();
      }
      const preview = this.container.querySelector('.apex-color-preview');
      if (preview) {
        preview.scrollTop = scrolled;
      }
      if (this.button) {
        this.button.classList.add('apex-color-button--active');
      }

      // Fetch the authoritative saved state AFTER the panel is visible
      // so the open feels instant. Field values refresh in place when
      // the response lands. Skipped while the user has unsaved edits -
      // we do not want to stomp on their in-progress work.
      if (this.settings && !this.hasChanges) {
        const self = this;
        this.refreshFromServer().then((ok) => {
          if (ok && self.isOpen) {
            self.refreshPanelFields();
          }
        });
      }
    },

    /**
     * Close the editor (hide panel).
     */
    close() {
      if (this.hasChanges) {
        if (
          !window.confirm(Drupal.t('You have unsaved changes. Close anyway?'))
        ) {
          return;
        }
        // "Close anyway" means discard: drop the preview style and state so
        // the next open() refreshes from the server.
        this.currentColors = structuredClone(this.originalColors);
        this.clearPreviewStyle();
        this.markUnchanged();
        this.refreshPanelFields();
      }
      this.isOpen = false;
      if (this.container) {
        // The mirror of open(): hand the inner scroller's offset back to
        // the document, which is about to become the scrolling box again.
        const preview = this.container.querySelector('.apex-color-preview');
        const scrolled = preview ? preview.scrollTop : 0;
        this.container.classList.remove('apex-color-container--open');
        if (preview) {
          window.scrollTo(0, scrolled);
        }
      }
      if (this.button) {
        this.button.classList.remove('apex-color-button--active');
        this.button.setAttribute('aria-expanded', 'false');
        // Return focus only when it was inside the panel, so a close that
        // the user did not start from the panel never steals focus.
        if (this.panel && this.panel.contains(document.activeElement)) {
          this.button.focus();
        }
      }
    },

    /**
     * Closes the open panel on Escape.
     *
     * @param {KeyboardEvent} event - The keydown event.
     */
    onKeydown(event) {
      if (event.key === 'Escape' && LiveEditor.isOpen) {
        event.preventDefault();
        LiveEditor.close();
      }
    },

    /**
     * Populate panel with header, regions, and actions.
     */
    populatePanel() {
      if (!this.panel) {
        return;
      }

      let html = '';

      // Header with action buttons (no title - buttons beside close)
      html += '<div class="apex-color-panel__header">';
      html += '<div class="apex-color-panel__actions">';
      html += `<button type="button" class="apex-color-panel__btn apex-color-panel__btn--wipe" title="${this.esc(Drupal.t('Wipe All Colors'))}">`;
      html += ICONS.wipe;
      html += '</button>';
      html += `<button type="button" class="apex-color-panel__btn apex-color-panel__btn--save" title="${this.esc(Drupal.t('Save Colors'))}">`;
      html += ICONS.save;
      html += '</button>';
      html += '</div>';
      html += `<button type="button" class="apex-color-panel__close" aria-label="${this.esc(Drupal.t('Close'))}">`;
      html += ICONS.close;
      html += '</button>';
      html += '</div>';

      // Content (regions grouped)
      html += '<div class="apex-color-panel__content">';
      html += this.buildRegionGroups();
      html += '</div>';

      this.panel.innerHTML = html;
      this.applyCategoryColors();
      this.attachPanelEvents();
    },

    /**
     * Feed the per-category CSS custom properties from the config owner.
     *
     * `live-editor.css` paints the field accent border and label dot from
     * `--apex-live-editor-cat-<category>`; the colors are written here from
     * `colorGroups` so the YAML is the one owner.
     */
    applyCategoryColors() {
      if (!this.panel || !this.settings) {
        return;
      }

      const colorGroups = this.settings.colorGroups || {};
      for (const groupKey in colorGroups) {
        if (!Object.hasOwn(colorGroups, groupKey)) {
          continue;
        }
        const { color } = colorGroups[groupKey];
        if (!color) {
          continue;
        }
        this.panel.style.setProperty(
          `--apex-live-editor-cat-${groupKey}`,
          color,
        );
      }
    },

    /**
     * Build region groups with accordions.
     */
    buildRegionGroups() {
      if (!this.settings) {
        return `<p class="apex-color-panel__empty">${this.esc(Drupal.t('No settings available.'))}</p>`;
      }

      const regionGroups = this.settings.regionGroups || {};
      const regions = this.settings.regions || {};
      const colorFields = this.settings.colorFields || {};
      let html = '';

      // Build each group
      for (const groupName in regionGroups) {
        if (!Object.hasOwn(regionGroups, groupName)) {
          continue;
        }

        const groupRegions = regionGroups[groupName];

        html += '<div class="apex-color-group">';
        html +=
          '<button type="button" class="apex-color-group__header" aria-expanded="false">';
        html += `<span class="apex-color-group__label">${this.esc(groupName)}</span>`;
        html += `<span class="apex-color-group__count">(${groupRegions.length})</span>`;
        html += ICONS.arrow;
        html += '</button>';
        html += '<div class="apex-color-group__body">';

        // Build regions in this group
        for (let i = 0; i < groupRegions.length; i++) {
          const regionId = groupRegions[i];
          const regionLabel = regions[regionId] || regionId;
          html += this.buildRegion(regionId, regionLabel, colorFields);
        }

        html += '</div>';
        html += '</div>';
      }

      return (
        html ||
        `<p class="apex-color-panel__empty">${this.esc(Drupal.t('No regions configured.'))}</p>`
      );
    },

    /**
     * Build a single region accordion with color fields.
     *
     * Uses flat grid layout with category legend header.
     * Each field has a 3px left border colored by its category.
     */
    buildRegion(regionId, regionLabel, colorFields) {
      const regionColors = this.currentColors[regionId] || {};
      const allRegions = this.settings.regions || {};
      const colorGroups = this.settings.colorGroups || {};

      // Build field-to-group mapping for category borders.
      const fieldToGroup = {};
      for (const groupKey in colorGroups) {
        if (!Object.hasOwn(colorGroups, groupKey)) {
          continue;
        }
        const group = colorGroups[groupKey];
        const fields = group.fields || [];
        for (let i = 0; i < fields.length; i++) {
          fieldToGroup[fields[i]] = groupKey;
        }
      }

      let html = `<div class="apex-color-region" data-region="${this.esc(regionId)}">`;
      html +=
        '<button type="button" class="apex-color-region__header" aria-expanded="false">';
      html += `<span class="apex-color-region__label">${this.esc(regionLabel)}</span>`;
      html += ICONS.arrowSmall;
      html += '</button>';
      html += '<div class="apex-color-region__body">';

      // Copy from dropdown
      html += '<div class="apex-color-region__copy">';
      html += `<select class="apex-color-region__copy-select" data-region="${this.esc(regionId)}">`;
      html += `<option value="">${this.esc(Drupal.t('Copy colors from…'))}</option>`;
      for (const otherRegionId in allRegions) {
        if (!Object.hasOwn(allRegions, otherRegionId)) {
          continue;
        }
        if (otherRegionId === regionId) {
          continue;
        } // Exclude current region
        html += `<option value="${this.esc(otherRegionId)}">${this.esc(allRegions[otherRegionId])}</option>`;
      }
      html += '</select>';
      html += `<button type="button" class="apex-color-region__copy-btn" data-region="${this.esc(regionId)}" title="${this.esc(Drupal.t('Copy'))}">`;
      html += ICONS.copy;
      html += '</button>';
      html += '</div>';

      // Category legend header
      html += '<div class="apex-color-legend">';
      for (const groupKey in colorGroups) {
        if (!Object.hasOwn(colorGroups, groupKey)) {
          continue;
        }
        const group = colorGroups[groupKey];
        const color = group.color || CATEGORY_COLOR_FALLBACK;
        html += `<span class="apex-color-legend__item apex-color-legend__item--${this.esc(groupKey)}">`;
        // Escaped as defense in depth: the server already requires a valid
        // hex swatch (ColorAttributeProvider::legendSwatch()), and
        // checkPlain() escapes the `"` that ends this attribute.
        html += `<span class="apex-color-legend__color" style="background-color: ${this.esc(color)};"></span>`;
        html += `<span class="apex-color-legend__label">${this.esc(group.label || groupKey)}</span>`;
        html += '</span>';
      }
      html += '</div>';

      // Color fields grid - iterate through colorGroups to maintain category order
      html += '<div class="apex-color__fields-grid">';
      for (const groupKey in colorGroups) {
        if (!Object.hasOwn(colorGroups, groupKey)) {
          continue;
        }
        const group = colorGroups[groupKey];
        const groupFields = group.fields || [];

        // Add all fields for this group
        for (let i = 0; i < groupFields.length; i++) {
          const fieldKey = groupFields[i];
          const fieldLabel = colorFields[fieldKey] || fieldKey;
          const colorVal = regionColors[fieldKey] || '';
          // Show empty when no color is set (matches theme settings behavior).
          // Color picker uses white as placeholder when empty.
          const hasValue = colorVal && colorVal.length > 0;
          const pickerVal = hasValue
            ? this.normalizeColor(colorVal)
            : '#ffffff';
          const hexVal = hasValue ? colorVal : '';
          const emptyClass = hasValue ? '' : ' apex-color-field--empty';

          // The wrapper needs data-region / data-field too:
          // refreshPanelFields() reads them from `.apex-color-field`.
          html += `<div class="apex-color-field apex-color-field--${this.esc(groupKey)}${emptyClass}" data-region="${this.esc(regionId)}" data-field="${this.esc(fieldKey)}">`;
          html += `<label class="apex-color-field__label">${this.esc(fieldLabel)}</label>`;
          html += '<div class="apex-color-field__inputs">';
          html += `<input type="color" class="apex-color-field__picker" value="${pickerVal}" data-region="${this.esc(regionId)}" data-field="${this.esc(fieldKey)}">`;
          html += `<input type="text" class="apex-color-field__hex" value="${this.esc(hexVal)}" placeholder="${this.esc(Drupal.t('Not set'))}" maxlength="7" data-region="${this.esc(regionId)}" data-field="${this.esc(fieldKey)}">`;
          html += `<button type="button" class="apex-color-field__clear" title="${this.esc(Drupal.t('Clear color'))}" data-region="${this.esc(regionId)}" data-field="${this.esc(fieldKey)}">&times;</button>`;
          html += '</div>';
          html += '</div>';
        }
      }
      html += '</div>';

      html += '</div>';
      html += '</div>';

      return html;
    },

    /**
     * Normalize color for input[type=color] (must be #RRGGBB).
     */
    normalizeColor(color) {
      // Return white for empty/invalid - matches empty state appearance.
      if (!color || color === 'transparent' || color === '') {
        return '#ffffff';
      }
      if (/^#[0-9a-fA-F]{6}$/.test(color)) {
        return color;
      }
      if (/^#[0-9a-fA-F]{3}$/.test(color)) {
        // Expand shorthand
        return `#${color[1]}${color[1]}${color[2]}${color[2]}${color[3]}${color[3]}`;
      }
      // Try to extract hex from gradients
      const match = color.match(/#[0-9a-fA-F]{6}/);
      if (match) {
        return match[0];
      }
      // Fallback to white (empty appearance) for invalid colors.
      return '#ffffff';
    },

    /**
     * Attach panel event listeners.
     */
    attachPanelEvents() {
      const self = this;

      // Close button
      const closeBtn = this.panel.querySelector('.apex-color-panel__close');
      if (closeBtn) {
        closeBtn.addEventListener('click', () => {
          self.close();
        });
      }

      // Group accordions
      this.panel
        .querySelectorAll('.apex-color-group__header')
        .forEach((header) => {
          header.addEventListener('click', function () {
            const expanded = this.getAttribute('aria-expanded') === 'true';
            this.setAttribute('aria-expanded', !expanded);
            const body = this.nextElementSibling;
            if (body) {
              body.classList.toggle('apex-color-group__body--open', !expanded);
            }
          });
        });

      // Region accordions
      this.panel
        .querySelectorAll('.apex-color-region__header')
        .forEach((header) => {
          header.addEventListener('click', function () {
            const expanded = this.getAttribute('aria-expanded') === 'true';
            this.setAttribute('aria-expanded', !expanded);
            const body = this.nextElementSibling;
            if (body) {
              body.classList.toggle('apex-color-region__body--open', !expanded);
            }
          });
        });

      // Color pickers
      this.panel
        .querySelectorAll('.apex-color-field__picker')
        .forEach((input) => {
          input.addEventListener('input', function () {
            self.onColorChange(this, 'picker');
          });
        });

      // Hex inputs
      this.panel.querySelectorAll('.apex-color-field__hex').forEach((input) => {
        input.addEventListener('input', function () {
          self.onColorChange(this, 'hex');
        });
      });

      // Save button
      const saveBtn = this.panel.querySelector('.apex-color-panel__btn--save');
      if (saveBtn) {
        saveBtn.addEventListener('click', () => {
          self.save();
        });
      }

      // Wipe button
      const wipeBtn = this.panel.querySelector('.apex-color-panel__btn--wipe');
      if (wipeBtn) {
        wipeBtn.addEventListener('click', () => {
          self.wipeAll();
        });
      }

      // Clear buttons (clears color to empty)
      this.panel.querySelectorAll('.apex-color-field__clear').forEach((btn) => {
        btn.addEventListener('click', function () {
          self.clearColor(this);
        });
      });

      // Copy from buttons
      this.panel
        .querySelectorAll('.apex-color-region__copy-btn')
        .forEach((btn) => {
          btn.addEventListener('click', function () {
            self.copyFromRegion(this);
          });
        });
    },

    /**
     * Clear a color field to empty.
     *
     * @param {HTMLElement} btn - The clear button element.
     */
    clearColor(btn) {
      if (!btn || !btn.dataset) {
        return;
      }

      const { region } = btn.dataset;
      const { field } = btn.dataset;
      if (!region || !field) {
        return;
      }

      const fieldContainer = btn.closest('.apex-color-field');
      this.updateFieldUI(fieldContainer, '');

      // Update state
      if (!this.currentColors[region]) {
        this.currentColors[region] = {};
      }
      this.currentColors[region][field] = '';

      // Track this specific change for PATCH-style save.
      if (!this.changedColors[region]) {
        this.changedColors[region] = {};
      }
      this.changedColors[region][field] = '';

      this.markChanged();

      // Remove preview
      this.applyPreview(region, field, '');
    },

    /**
     * Copy colors from another region.
     *
     * @param {HTMLElement} btn - The copy button element.
     */
    copyFromRegion(btn) {
      if (!btn || !btn.dataset) {
        return;
      }

      const targetRegion = btn.dataset.region;
      if (!targetRegion) {
        return;
      }

      const regionContainer = btn.closest('.apex-color-region');
      if (!regionContainer) {
        return;
      }

      const select = regionContainer.querySelector(
        '.apex-color-region__copy-select',
      );
      if (!select || !select.value) {
        this.toast(Drupal.t('Select a region to copy from'), 'info');
        return;
      }

      const sourceRegion = select.value;
      const sourceColors = this.currentColors[sourceRegion] || {};
      const colorFields =
        this.settings && this.settings.colorFields
          ? this.settings.colorFields
          : {};
      const regions =
        this.settings && this.settings.regions ? this.settings.regions : {};
      const sourceLabel = regions[sourceRegion] || sourceRegion;

      // Count how many colors have values in source
      let colorCount = 0;
      for (const fieldKey in colorFields) {
        if (!Object.hasOwn(colorFields, fieldKey)) {
          continue;
        }
        const sourceVal = sourceColors[fieldKey] || '';
        if (sourceVal && sourceVal.length > 0) {
          colorCount++;
        }
      }

      // Check if source has any colors
      if (colorCount === 0) {
        this.toast(
          Drupal.t('@region has no colors to copy', { '@region': sourceLabel }),
          'info',
        );
        select.value = '';
        return;
      }

      // Copy each color field that has a value
      for (const fieldKey in colorFields) {
        if (!Object.hasOwn(colorFields, fieldKey)) {
          continue;
        }

        const sourceVal = sourceColors[fieldKey] || '';
        if (!sourceVal || sourceVal.length === 0) {
          continue;
        }

        // Update state
        if (!this.currentColors[targetRegion]) {
          this.currentColors[targetRegion] = {};
        }
        this.currentColors[targetRegion][fieldKey] = sourceVal;

        // Track this specific change for PATCH-style save.
        if (!this.changedColors[targetRegion]) {
          this.changedColors[targetRegion] = {};
        }
        this.changedColors[targetRegion][fieldKey] = sourceVal;

        // Update UI using helper
        const picker = regionContainer.querySelector(
          `.apex-color-field__picker[data-field="${fieldKey}"]`,
        );
        const fieldContainer = picker
          ? picker.closest('.apex-color-field')
          : null;
        this.updateFieldUI(fieldContainer, sourceVal);

        // Apply preview
        this.applyPreview(targetRegion, fieldKey, sourceVal);
      }

      this.markChanged();

      // Reset dropdown
      select.value = '';

      // Show toast with count
      const msg =
        colorCount === 1
          ? Drupal.t('Copied 1 color from @region', { '@region': sourceLabel })
          : Drupal.t('Copied @count colors from @region', {
              '@count': colorCount,
              '@region': sourceLabel,
            });
      this.toast(msg, 'success');
    },

    /**
     * Handle color field change.
     *
     * @param {HTMLInputElement} input - The input element that changed.
     * @param {string} type - Either 'picker' or 'hex'.
     */
    onColorChange(input, type) {
      if (!input || !input.dataset) {
        return;
      }

      const { region } = input.dataset;
      const { field } = input.dataset;
      if (!region || !field) {
        return;
      }

      const value = input.value || '';

      // Sync picker and hex inputs
      const fieldContainer = input.closest('.apex-color-field');
      if (fieldContainer) {
        if (type === 'picker') {
          const hex = fieldContainer.querySelector('.apex-color-field__hex');
          if (hex) {
            hex.value = value;
          }
        } else if (/^#[0-9A-Fa-f]{6}$/.test(value)) {
          const picker = fieldContainer.querySelector(
            '.apex-color-field__picker',
          );
          if (picker) {
            picker.value = value;
          }
        }
        // Remove empty state when color is set.
        fieldContainer.classList.toggle('apex-color-field--empty', !value);
      }

      // Update state
      if (!this.currentColors[region]) {
        this.currentColors[region] = {};
      }
      this.currentColors[region][field] = value;

      // Track this specific change for PATCH-style save (only send modified values).
      if (!this.changedColors[region]) {
        this.changedColors[region] = {};
      }
      this.changedColors[region][field] = value;

      this.markChanged();

      // Live preview
      this.applyPreview(region, field, value);
    },

    /**
     * Apply live preview, client-only, with no network round-trip.
     *
     * Renders CSS from `this.changedColors` using the `colorVars` and
     * `regionSelectors` maps in `drupalSettings.apexColor`, into
     * `<style id="apex-color-preview-style">`. Save regenerates the
     * authoritative style sheet on the server from the same
     * `RegionsProvider` data.
     *
     * The arguments are unused; the renderer walks `this.changedColors`.
     */
    applyPreview(_region, _field, _value) {
      this.writeClientPreview();
    },

    /**
     * Render the current diff client-side and upsert the preview tag.
     *
     * Emits one block per region with the changed variables. Less compact
     * than the server output but visually identical.
     */
    writeClientPreview() {
      if (!this.settings) {
        return;
      }
      const varMap = this.settings.colorVars || {};
      const selMap = this.settings.regionSelectors || {};
      const diff = this.changedColors || {};

      const blocks = [];
      for (const region in diff) {
        if (!Object.hasOwn(diff, region)) {
          continue;
        }
        // selMap[region] holds the base selector plus the inner descendant,
        // matching the server renderer so inheriting children pick up the
        // preview values.
        const selectors = selMap[region];
        if (!Array.isArray(selectors) || selectors.length === 0) {
          continue;
        }

        const fields = diff[region];
        const decls = [];
        for (const field in fields) {
          if (!Object.hasOwn(fields, field)) {
            continue;
          }
          const cssVar = varMap[field];
          if (!cssVar) {
            continue;
          }
          const value = fields[field];
          if (value === '' || value === null || value === undefined) {
            continue;
          }
          decls.push(`  ${cssVar}: ${value};`);

          // A background must also beat a scheme gradient: a scheme fade sets
          // `background-image` and a transparent `background-color`, hiding a
          // color set only on `--r-background`. Mirrors
          // RegionColorCssService::buildBackgroundOverrideCss(); removing the
          // preview tag restores the gradient.
          if (field === 'background') {
            decls.push(`  background-color: ${value};`);
            decls.push('  background-image: none;');
          }
        }
        if (decls.length) {
          blocks.push(`${selectors.join(',\n')} {\n${decls.join('\n')}\n}`);
        }

        // A region that writes its text variable also paints it as `color`,
        // so text inherits the region's color. Mirrors
        // RegionVariableCssRenderer::render(), including leaving a
        // cascade-root companion (the skip link, which is not the region's
        // own selector or a descendant of it) without `color`.
        const textVar = varMap.text;
        const textValue = textVar ? fields.text : '';
        if (textValue !== '' && textValue !== null && textValue !== undefined) {
          const base = selectors[0];
          const own = selectors.filter(
            (sel) => sel === base || sel.startsWith(`${base} `),
          );
          blocks.push(`${own.join(',\n')} {\n  color: var(${textVar});\n}`);
        }
      }

      if (!blocks.length) {
        this.clearPreviewStyle();
        return;
      }

      // Same layer as the persisted CSS, for identical cascade priority.
      const css = `@layer apex.region-colors {\n${blocks.join('\n\n')}\n}\n`;
      this.writePreviewStyle(css);
    },

    /**
     * Upsert the preview style tag at the end of <head>. Appended
     * position ensures rules declared inside `@layer apex.region-colors`
     * win over the persisted region-colors.css within the same layer.
     */
    writePreviewStyle(css) {
      let tag = document.getElementById('apex-color-preview-style');
      if (!tag) {
        tag = document.createElement('style');
        tag.id = 'apex-color-preview-style';
        document.head.appendChild(tag);
      }
      tag.textContent = css || '';
    },

    /**
     * Remove the preview style tag. Called on reset and wipe so the
     * page falls through to the persisted region-colors.css.
     */
    clearPreviewStyle() {
      const tag = document.getElementById('apex-color-preview-style');
      if (tag) {
        tag.remove();
      }
    },

    /**
     * Atomically swap (or remove) the persisted region-colors.css link.
     *
     * With a URL: loads the new style sheet, then removes the old link, so
     * there is no flash. With null (wipe): removes every region-colors link.
     *
     * The sheet is found by `data-apex-generated`, stamped in
     * `ApexCssFileManager::pin()`, because aggregation hides the href.
     * Pinned by RegionColorStylesheetAddressabilityTest.
     *
     * @param {string|null} newCssUrl
     *   The new cache-busted URL, or null to remove the style sheet.
     *
     * @return {Promise<void>}
     *   Resolves once the swap (or removal) is visually applied.
     */
    swapRegionColorsLink(newCssUrl) {
      const matchAttr =
        'link[rel="stylesheet"][data-apex-generated="region-colors"]';
      const existing = Array.from(document.querySelectorAll(matchAttr));

      if (!newCssUrl) {
        existing.forEach((l) => l.remove());
        return Promise.resolve();
      }

      return new Promise((resolve) => {
        const newLink = document.createElement('link');
        newLink.rel = 'stylesheet';
        newLink.href = newCssUrl;
        newLink.media = 'all';
        // Must match the selector, or the next save leaves two sheets.
        newLink.setAttribute('data-apex-generated', 'region-colors');

        const cleanup = () => {
          // Remove every prior link except the new one.
          existing.forEach((l) => {
            if (l !== newLink) {
              l.remove();
            }
          });
          resolve();
        };

        newLink.addEventListener('load', cleanup, { once: true });
        // On error we still resolve - removing the stale link is
        // better than leaving it on and lying to the user.
        newLink.addEventListener('error', cleanup, { once: true });

        document.head.appendChild(newLink);
      });
    },

    /**
     * Save colors to theme settings.
     */
    save() {
      if (!this.hasChanges) {
        this.toast(Drupal.t('No changes to save'), 'info');
        return;
      }

      // The endpoint comes from drupalSettings (ApexColorEditorHooks), in the
      // same branch that attaches this library. Without it there is nowhere
      // valid to post: a hard-coded path would ignore the site's base path.
      const saveUrl =
        this.settings && this.settings.endpoints
          ? this.settings.endpoints.save
          : null;
      if (!saveUrl) {
        this.toast(
          Drupal.t('Failed to save colors: @error', {
            '@error': Drupal.t('No save endpoint'),
          }),
          'error',
        );
        return;
      }

      const self = this;
      const saveBtn = this.panel
        ? this.panel.querySelector('.apex-color-panel__btn--save')
        : null;

      if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = ICONS.spinner;
      }

      // Get theme name with fallback
      const themeName =
        this.settings && this.settings.theme
          ? this.settings.theme
          : 'apex_theme';

      const { controller, signal } = createTrackedController();

      fetch(Drupal.url('session/token'), {
        credentials: 'same-origin',
        signal,
      })
        .then((response) => {
          if (!response.ok) {
            throw new Error('Failed to get CSRF token');
          }
          return response.text();
        })
        .then((token) => {
          if (!token || typeof token !== 'string') {
            throw new Error('Invalid CSRF token');
          }
          // PATCH-style: Only send colors that were actually changed in this session.
          // This prevents overwriting concurrent changes made in Theme Settings.
          return fetch(`${saveUrl}?_format=json`, {
            method: 'POST',
            credentials: 'same-origin',
            signal,
            headers: {
              'Content-Type': 'application/json',
              Accept: 'application/json',
              'X-CSRF-Token': token.trim(),
              'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
              theme: themeName,
              regions: self.changedColors,
            }),
          });
        })
        .then((response) => {
          if (!response.ok) {
            throw new Error(`Server returned ${response.status}`);
          }
          return response.json();
        })
        .then((data) => {
          if (!data || typeof data !== 'object') {
            throw new Error('Invalid response format');
          }
          if (data.status !== 'success') {
            throw new Error(data.message || 'Save failed');
          }

          // Atomically swap the persisted style sheet so the saved
          // state takes over. No page reload.
          return self.swapRegionColorsLink(data.cssUrl || null).then(() => {
            // Drop the preview tag - the swapped link now holds the
            // same CSS the preview was showing.
            self.clearPreviewStyle();

            const rejected = Array.isArray(data.rejected) ? data.rejected : [];
            if (rejected.length > 0) {
              // Partial save: the valid colors were stored, these were not.
              // The baseline is left alone so the rejected fields stay
              // marked as unsaved.
              self.toast(
                Drupal.t('Saved, but these colors were not valid: @list', {
                  '@list': rejected.join(', '),
                }),
                'error',
              );
              return;
            }

            // Promote current state to the new baseline.
            self.originalColors = structuredClone(self.currentColors);
            self.markUnchanged();

            self.toast(Drupal.t('Colors saved'), 'success');
          });
        })
        .catch((error) => {
          // Detach aborted the chain on purpose - swallow.
          if (controller.signal.aborted) {
            return;
          }
          // Any other abort is the timeout (TimeoutError; AbortError in
          // Chrome 103-123). The POST may have reached the server, so the
          // outcome is unknown and the message says so.
          if (
            error &&
            (error.name === 'TimeoutError' || error.name === 'AbortError')
          ) {
            self.toast(
              Drupal.t(
                'The server did not answer in time. Reload the page to check whether the colors were saved.',
              ),
              'error',
            );
            return;
          }
          const message =
            error && error.message ? error.message : 'Unknown error';
          self.toast(
            Drupal.t('Failed to save colors: @error', { '@error': message }),
            'error',
          );
        })
        .finally(() => {
          inFlight.delete(controller);
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = ICONS.save;
          }
        });
    },

    /**
     * Wipe all colors from all regions.
     *
     * Removes all color settings and deletes the CSS file.
     * Requires double confirmation due to destructive nature.
     *
     * This is the panel's only reset: the site ends with no region colors and
     * the panel stays open with blank fields. Closing the panel is what
     * discards unsaved edits.
     */
    wipeAll() {
      // See save(): no endpoint from drupalSettings, nowhere valid to post.
      const wipeUrl =
        this.settings && this.settings.endpoints
          ? this.settings.endpoints.wipeAll
          : null;
      if (!wipeUrl) {
        this.toast(
          Drupal.t('Failed to wipe colors: @error', {
            '@error': Drupal.t('No wipe endpoint'),
          }),
          'error',
        );
        return;
      }

      // First confirmation.
      if (
        !window.confirm(
          Drupal.t(
            'WARNING: This will remove ALL colors from ALL regions.\n\nThis action cannot be undone. Are you sure?',
          ),
        )
      ) {
        return;
      }

      // Second confirmation.
      if (
        !window.confirm(
          Drupal.t('Confirm again: Wipe all region colors?'),
        )
      ) {
        return;
      }

      const self = this;
      const wipeBtn = this.panel
        ? this.panel.querySelector('.apex-color-panel__btn--wipe')
        : null;

      if (wipeBtn) {
        wipeBtn.disabled = true;
        wipeBtn.innerHTML = ICONS.spinner;
      }

      // Get theme name with fallback.
      const themeName =
        this.settings && this.settings.theme
          ? this.settings.theme
          : 'apex_theme';

      const { controller, signal } = createTrackedController();

      fetch(Drupal.url('session/token'), {
        credentials: 'same-origin',
        signal,
      })
        .then((response) => {
          if (!response.ok) {
            throw new Error('Failed to get CSRF token');
          }
          return response.text();
        })
        .then((token) => {
          if (!token || typeof token !== 'string') {
            throw new Error('Invalid CSRF token');
          }
          return fetch(`${wipeUrl}?_format=json`, {
            method: 'POST',
            credentials: 'same-origin',
            signal,
            headers: {
              'Content-Type': 'application/json',
              Accept: 'application/json',
              'X-CSRF-Token': token.trim(),
              'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
              theme: themeName,
            }),
          });
        })
        .then((response) => {
          if (!response.ok) {
            throw new Error(`Server returned ${response.status}`);
          }
          return response.json();
        })
        .then((data) => {
          if (!data || typeof data !== 'object') {
            throw new Error('Invalid response format');
          }
          if (data.status !== 'success') {
            throw new Error(data.message || 'Wipe failed');
          }

          // Remove the persisted style sheet (server deleted the file,
          // so cssUrl is null). No reload - the next paint shows the
          // scheme defaults.
          return self.swapRegionColorsLink(data.cssUrl || null).then(() => {
            self.clearPreviewStyle();

            // Wipe all in-memory color state.
            self.originalColors = {};
            self.currentColors = {};
            self.markUnchanged();

            // Repaint every field in the open panel to empty.
            if (self.panel) {
              const fields = self.panel.querySelectorAll('.apex-color-field');
              fields.forEach((fieldContainer) => {
                self.updateFieldUI(fieldContainer, '');
              });
            }

            self.toast(Drupal.t('All colors wiped'), 'success');
          });
        })
        .catch((error) => {
          // Detach aborted the chain on purpose - swallow.
          if (controller.signal.aborted) {
            return;
          }
          // Any other abort is the timeout (TimeoutError; AbortError in
          // Chrome 103-123). The POST may have reached the server, so the
          // outcome is unknown and the message says so.
          if (
            error &&
            (error.name === 'TimeoutError' || error.name === 'AbortError')
          ) {
            self.toast(
              Drupal.t(
                'The server did not answer in time. Reload the page to check whether the colors were wiped.',
              ),
              'error',
            );
            return;
          }
          const message =
            error && error.message ? error.message : 'Unknown error';
          self.toast(
            Drupal.t('Failed to wipe colors: @error', { '@error': message }),
            'error',
          );
        })
        .finally(() => {
          inFlight.delete(controller);
          if (wipeBtn) {
            wipeBtn.disabled = false;
            wipeBtn.innerHTML = ICONS.wipe;
          }
        });
    },

    /**
     * Show toast message.
     */
    toast(msg, type) {
      const existing = document.querySelector('.apex-color-toast');
      if (existing) {
        existing.remove();
      }

      const el = document.createElement('div');
      el.className = `apex-color-toast apex-color-toast--${type}`;
      el.textContent = msg;
      document.body.appendChild(el);

      setTimeout(() => {
        el.classList.add('apex-color-toast--show');
      }, 10);
      setTimeout(() => {
        el.classList.remove('apex-color-toast--show');
        setTimeout(() => {
          el.remove();
        }, 300);
      }, 3000);
    },

    /**
     * Escape a value for interpolation into markup.
     *
     * Delegates to Drupal.checkPlain, which also escapes `"` and `'`;
     * many interpolations here are double-quoted attribute values.
     *
     * @param {string} s - The untrusted value.
     *
     * @return {string} The escaped value, safe in text and attribute
     *   positions alike.
     */
    esc(s) {
      if (!s) {
        return '';
      }
      return Drupal.checkPlain(String(s));
    },
  };

  /**
   * Drupal behavior for APEX Color Live Editor.
   */
  Drupal.behaviors.apexColorLiveEditor = {
    attach(context) {
      // Only initialize once on full page load.
      if (context !== document) {
        return;
      }

      // Use once() to prevent multiple initializations.
      const processed = once('apex-color-live-editor', 'body', context);
      if (!processed.length) {
        return;
      }

      // Initialize settings if available.
      if (drupalSettings.apexColor) {
        LiveEditor.initSettings(drupalSettings.apexColor);
      }

      // hook_page_bottom() renders the button behind the same gate as this
      // library; the behavior only wires up the click handler.
      LiveEditor.setButton(document.getElementById('apex-color-button'));
      document.addEventListener('keydown', LiveEditor.onKeydown);
    },

    /**
     * Detach behavior - clean up when content is removed.
     *
     * @param {Element} context - The context element.
     * @param {Object} settings - Drupal settings.
     * @param {string} trigger - The trigger type ('unload' for full page unload).
     */
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Core defaults the trigger to 'unload', and Ajax, BigPipe and dialog
      // close detach fragments with it. The editor ends only when the context
      // holds what it works through: the body attach() claimed, the toggle
      // button, or the panel container. Any other fragment leaves it running.
      const owners = [
        document.body,
        LiveEditor.button,
        LiveEditor.container ?? document.getElementById('apex-color-container'),
      ];
      if (
        !owners.some((el) => el && (context === el || context.contains(el)))
      ) {
        return;
      }

      // Abort any in-flight fetches (save/wipe/button) so pending
      // requests don't resolve into a torn-down LiveEditor.
      inFlight.forEach((controller) => controller.abort());
      inFlight.clear();

      document.removeEventListener('keydown', LiveEditor.onKeydown);
      LiveEditor.button?.removeEventListener('click', LiveEditor.onButtonClick);

      // Hand back the claim attach() made on the body (element form: a
      // selector query never matches its own context), so a later
      // whole-document attach can bring the editor back.
      once.remove('apex-color-live-editor', document.body);

      // Reset LiveEditor state
      LiveEditor.isOpen = false;
      LiveEditor.button = null;
      LiveEditor.container = null;
      LiveEditor.panel = null;
      LiveEditor.originalColors = {};
      LiveEditor.currentColors = {};
      LiveEditor.changedColors = {};
      LiveEditor.hasChanges = false;
      LiveEditor.settings = null;
    },
  };
})(Drupal, drupalSettings, once);
