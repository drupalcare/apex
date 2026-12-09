/**
 * @file
 * APEX Overlay Search functionality.
 *
 * Provides slide-down search overlay with configurable triggers,
 * keyboard navigation, focus trapping, and screen reader support.
 *
 * @package Drupal\apex_overlay_search
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, drupalSettings, once) {
  /**
   * APEX theme namespace for public APIs.
   * @namespace
   */
  Drupal.apex = Drupal.apex || {};

  /**
   * The one definition of "focusable" for this overlay.
   *
   * Shared by the tabindex manager (closed state) and the Tab-key trap (open
   * state), which must agree on what is focusable.
   *
   * @type {string}
   */
  const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'summary',
    '[tabindex]:not([tabindex="-1"])',
  ].join(', ');

  /**
   * Overlay search state and configuration.
   *
   * @type {Object}
   * @property {boolean} isOpen - Current state of the search overlay
   * @property {number|null} animationId - Current animation frame ID
   * @property {HTMLElement|null} triggerElement - Element that opened the overlay
   * @property {Object} settings - Configuration from drupalSettings
   */
  Drupal.apex.overlaySearch = {
    isOpen: false,
    animationId: null,
    triggerElement: null,
    settings: {},
  };

  /**
   * Aborts the document click listener attachOutsideClickHandler() binds.
   *
   * A controller rather than a once() stamp on `body`, so detach() removes
   * the listener itself and a later initialization cannot bind a second one
   * beside it.
   *
   * @type {AbortController|null}
   */
  let outsideClickListener = null;

  /**
   * Main behavior for the overlay search functionality.
   */
  Drupal.behaviors.apexOverlaySearch = {
    /**
     * Attach the overlay search behavior.
     *
     * @param {HTMLElement} context - The context element
     * @param {Object} settings - Drupal settings object
     */
    attach(context, settings) {
      // Load settings from drupalSettings.
      this.loadSettings(settings);

      // Initialize search overlay.
      once('apex-overlay-search-init', '#overlay-search', context).forEach(
        (searchOverlay) => {
          try {
            this.initializeOverlay(searchOverlay, context);
          } catch (error) {
            this.handleError('Failed to initialize search overlay', error);
          }
        },
      );

      // Bind the default trigger. apex_theme's `partials/_header.html.twig:48`
      // renders it whenever the region has content and ignores
      // `useDefaultTrigger`, so binding is unconditional; the setting only
      // gates creating a button (inside initializeDefaultTrigger()).
      this.initializeDefaultTrigger(context);

      // Initialize custom triggers.
      this.initializeCustomTriggers(context);

      // Close on bfcache restore, which brings back stale open state.
      once('apex-overlay-search-bfcache', 'html', context).forEach(() => {
        window.addEventListener('pageshow', (event) => {
          if (event.persisted && Drupal.apex.overlaySearch.isOpen) {
            const overlay = document.getElementById('overlay-search');
            if (overlay) {
              this.closeOverlay(overlay);
            }
          }
        });
      });
    },

    /**
     * Detach the overlay search behavior.
     *
     * @param {HTMLElement} context - The context element
     * @param {Object} settings - Drupal settings object
     * @param {string} trigger - The trigger for the detach
     */
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const overlays = once.remove(
        'apex-overlay-search-init',
        '#overlay-search',
        context,
      );
      once.remove(
        'apex-overlay-search__trigger--close',
        '[data-drupal-selector="search-block-button-close-inner"]',
        context,
      );

      // Core detaches Ajax, BigPipe and dialog fragments with 'unload' too.
      // The outside-click listener and the animation frame belong to the
      // overlay, so they end only when this context held it.
      if (overlays.length === 0) {
        return;
      }

      outsideClickListener?.abort();
      outsideClickListener = null;

      if (Drupal.apex.overlaySearch.animationId) {
        cancelAnimationFrame(Drupal.apex.overlaySearch.animationId);
      }
    },

    /**
     * Load settings from drupalSettings.
     *
     * ApexOverlaySearchHooks::getOverlaySearchSettings() owns and always
     * sends every key, so no client-side defaults object exists (it would be
     * an unpinned copy of ApexOverlaySearchDefaults). The object is absent
     * only when `#overlay-search` is, since both share the
     * `page.overlay_search` gate (ApexOverlaySearchHooks::preprocessPage()).
     *
     * @param {Object} settings - Drupal settings object
     */
    loadSettings(settings) {
      Drupal.apex.overlaySearch.settings = settings?.apexOverlaySearch || {};
    },

    /**
     * Initialize the search overlay.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {HTMLElement} context - The context element
     */
    initializeOverlay(searchOverlay, _context) {
      if (!searchOverlay) {
        this.logWarning('Search overlay element not found');
        return;
      }

      const { settings } = Drupal.apex.overlaySearch;

      // Apply dynamic styles.
      this.applyDynamicStyles(searchOverlay, settings);

      // Cache elements for performance.
      const cache = this.createElementCache(searchOverlay);

      // Expose public API method.
      Drupal.apex.overlaySearchToggle = this.createToggleFunction(
        searchOverlay,
        cache,
      );

      // Attach close button handler.
      if (cache.closeButton) {
        once('apex-overlay-search__trigger--close', cache.closeButton).forEach(
          (button) => {
            this.attachCloseButtonHandler(button, searchOverlay, cache);
          },
        );
      }

      // Attach keyboard handler if enabled.
      if (settings.focusTrap || settings.closeOnEscape) {
        this.attachKeyboardHandler(searchOverlay);
      }

      // Attach outside click handler if enabled.
      if (settings.closeOnOutsideClick) {
        this.attachOutsideClickHandler(searchOverlay);
      }

      // Set initial ARIA attributes.
      const initiallyOpen = searchOverlay.classList.contains('is-toggled');
      Drupal.apex.overlaySearch.isOpen = initiallyOpen;
      this.setInitialAriaState(initiallyOpen, searchOverlay, cache);
      this.setTabindexOnElements(initiallyOpen, cache.focusableElements);
    },

    /**
     * Apply dynamic styles based on settings.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} settings - The overlay settings
     */
    applyDynamicStyles(searchOverlay, settings) {
      if (settings.zIndex) {
        searchOverlay.style.zIndex = settings.zIndex;
      }

      // Apply background opacity to the color from Color Settings.
      if (
        settings.backgroundOpacity !== undefined &&
        settings.backgroundOpacity < 100
      ) {
        this.applyBackgroundOpacity(searchOverlay, settings.backgroundOpacity);
      }

      // Apply content max-width to inner container.
      const inner = searchOverlay.querySelector('.apex-overlay-search__inner');
      if (inner && settings.contentMaxWidth) {
        inner.style.maxWidth = settings.contentMaxWidth;
        inner.style.marginInline = 'auto';
      }

      // The max height lives on the inner container, which scrolls past it;
      // the outer's auto height follows the capped inner.
      if (inner) {
        inner.style.overflowY = 'auto';
        if (settings.contentMaxHeight) {
          inner.style.maxHeight = settings.contentMaxHeight;
        }
      }

      // Apply top spacing to inner container.
      // Must be on inner (not outer) to avoid animation glitches.
      if (inner && settings.contentMarginTop) {
        inner.style.paddingBlockStart = settings.contentMarginTop;
      }
    },

    /**
     * Apply background opacity to the element.
     *
     * Gets the computed background color and converts it to RGBA with opacity.
     *
     * @param {HTMLElement} element - The element to apply opacity to
     * @param {number} opacityPercent - Opacity percentage (0-100)
     */
    applyBackgroundOpacity(element, opacityPercent) {
      const computedStyle = window.getComputedStyle(element);
      const bgColor = computedStyle.backgroundColor;

      if (
        !bgColor ||
        bgColor === 'transparent' ||
        bgColor === 'rgba(0, 0, 0, 0)'
      ) {
        return;
      }

      const opacity = opacityPercent / 100;
      const rgbaColor = this.colorToRgba(bgColor, opacity);

      if (rgbaColor) {
        // Use CSS custom property with important to override Color Settings.
        element.style.setProperty('--apex-overlay-search-bg', rgbaColor);
        element.style.setProperty(
          'background-color',
          'var(--apex-overlay-search-bg)',
          'important',
        );
      }
    },

    /**
     * Convert a color string to RGBA with specified opacity.
     *
     * @param {string} color - Color in rgb(), rgba(), or hex format
     * @param {number} opacity - Opacity value (0-1)
     * @returns {string|null} RGBA color string or null if conversion failed
     */
    colorToRgba(color, opacity) {
      // Handle rgb() format: rgb(255, 255, 255)
      const rgbMatch = color.match(
        /^rgb\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/i,
      );
      if (rgbMatch) {
        return `rgba(${rgbMatch[1]}, ${rgbMatch[2]}, ${rgbMatch[3]}, ${opacity})`;
      }

      // Handle rgba() format: rgba(255, 255, 255, 1)
      const rgbaMatch = color.match(
        /^rgba\s*\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*[\d.]+\s*\)$/i,
      );
      if (rgbaMatch) {
        return `rgba(${rgbaMatch[1]}, ${rgbaMatch[2]}, ${rgbaMatch[3]}, ${opacity})`;
      }

      // Handle hex format: #ffffff or #fff
      const hexMatch = color.match(/^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i);
      if (hexMatch) {
        const r = parseInt(hexMatch[1], 16);
        const g = parseInt(hexMatch[2], 16);
        const b = parseInt(hexMatch[3], 16);
        return `rgba(${r}, ${g}, ${b}, ${opacity})`;
      }

      // Handle short hex format: #fff
      const shortHexMatch = color.match(/^#?([a-f\d])([a-f\d])([a-f\d])$/i);
      if (shortHexMatch) {
        const r = parseInt(shortHexMatch[1] + shortHexMatch[1], 16);
        const g = parseInt(shortHexMatch[2] + shortHexMatch[2], 16);
        const b = parseInt(shortHexMatch[3] + shortHexMatch[3], 16);
        return `rgba(${r}, ${g}, ${b}, ${opacity})`;
      }

      return null;
    },

    /**
     * Initialize the default trigger button.
     *
     * @param {HTMLElement} context - The context element
     */
    initializeDefaultTrigger(context) {
      once(
        'apex-overlay-search-default-trigger',
        '.apex-overlay-search__trigger--open',
        context,
      ).forEach((wrapper) => {
        // A theme-rendered button is bound unconditionally (see attach()).
        const existing = wrapper.querySelector('button');
        if (existing) {
          this.attachTriggerHandler(existing);
          return;
        }

        // Only CREATION is optional. A site that supplies its own trigger via
        // `customTriggers` switches this off so no second button appears.
        if (!Drupal.apex.overlaySearch.settings.useDefaultTrigger) {
          return;
        }

        // Create default trigger button with SVG.
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'apex-overlay-search__trigger';
        button.setAttribute('aria-label', Drupal.t('Open search'));
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', 'overlay-search');
        button.setAttribute('aria-haspopup', 'dialog');

        const svg = Drupal.apex.overlaySearch.settings.triggerSvg;
        button.innerHTML = `<span aria-hidden="true">${svg}</span><span class="visually-hidden"></span>`;
        button.querySelector('.visually-hidden').textContent =
          Drupal.t('Open search');

        wrapper.appendChild(button);
        this.attachTriggerHandler(button);
      });
    },

    /**
     * Initialize custom trigger elements.
     *
     * @param {HTMLElement} context - The context element
     */
    initializeCustomTriggers(context) {
      const customSelectors = Drupal.apex.overlaySearch.settings.customTriggers;

      if (!customSelectors) {
        return;
      }

      // Split by comma and process each selector.
      const selectors = customSelectors
        .split(',')
        .map((s) => s.trim())
        .filter((s) => s);

      selectors.forEach((selector) => {
        try {
          once('apex-overlay-search-custom-trigger', selector, context).forEach(
            (element) => {
              this.attachTriggerHandler(element);
            },
          );
        } catch (error) {
          this.logWarning(
            `Invalid custom trigger selector: ${selector}`,
            error,
          );
        }
      });
    },

    /**
     * Attach handler to a trigger element.
     *
     * @param {HTMLElement} element - The trigger element
     */
    attachTriggerHandler(element) {
      if (!element) {
        return;
      }

      // Set ARIA attributes.
      element.setAttribute('aria-expanded', 'false');
      element.setAttribute('aria-controls', 'overlay-search');

      element.addEventListener('click', (event) => {
        event.preventDefault();
        Drupal.apex.overlaySearch.triggerElement = event.currentTarget;

        if (typeof Drupal.apex.overlaySearchToggle === 'function') {
          Drupal.apex.overlaySearchToggle(true);
        }
      });
    },

    /**
     * Create a cache of commonly accessed elements.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @returns {Object} Cache object with element references
     */
    createElementCache(searchOverlay) {
      return {
        closeButton: searchOverlay.querySelector(
          '[data-drupal-selector="search-block-button-close-inner"]',
        ),
        inputs: searchOverlay.querySelectorAll(
          'input[type="search"], input[type="text"]',
        ),
        focusableElements: searchOverlay.querySelectorAll(FOCUSABLE_SELECTOR),
        inner: searchOverlay.querySelector('.apex-overlay-search__inner'),
      };
    },

    /**
     * Create the toggle function.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     * @returns {Function} The toggle function
     */
    createToggleFunction(searchOverlay, cache) {
      const self = this;
      return function (isOpen) {
        try {
          self.toggleOverlay(isOpen, searchOverlay, cache);
        } catch (error) {
          self.handleError('Failed to toggle search overlay', error);
        }
      };
    },

    /**
     * Toggle the search overlay open/closed state.
     *
     * @param {boolean} isOpen - Whether to open or close
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     */
    toggleOverlay(isOpen, searchOverlay, cache) {
      if (!searchOverlay) {
        this.logWarning('Cannot toggle: search overlay not found');
        return;
      }

      Drupal.apex.overlaySearch.isOpen = isOpen;

      // Update trigger button aria attributes.
      this.updateTriggerAriaAttributes(isOpen, cache);

      // Update tabindex on focusable elements.
      this.setTabindexOnElements(isOpen, cache.focusableElements);

      // Open or close the overlay (handles its own aria-hidden/inert).
      if (isOpen) {
        this.openOverlay(searchOverlay, cache);
      } else {
        this.closeOverlay(searchOverlay);
      }

      if (Drupal.apex.overlaySearch.settings.announceToScreenReaders) {
        this.announceStateChange(isOpen);
      }
    },

    /**
     * Open the search overlay with animation.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     */
    openOverlay(searchOverlay, cache) {
      this.cancelPendingFinish();

      // CRITICAL: Hide visually during entire measurement process to prevent flash.
      // visibility: hidden prevents painting while still allowing measurement.
      searchOverlay.style.visibility = 'hidden';
      searchOverlay.style.overflow = 'hidden';

      // Temporarily remove inert for height measurement only.
      searchOverlay.removeAttribute('inert');

      // Add is-toggled class for state tracking.
      searchOverlay.classList.add('is-toggled');

      // Force reflow so styles are applied before measuring.
      void searchOverlay.offsetHeight;

      // Calculate target height from inner content (may temporarily change overflow/height).
      const targetHeight = this.calculateContentHeight(searchOverlay, cache);

      // Set initial height for animation BEFORE making visible.
      searchOverlay.style.height = '0px';
      searchOverlay.style.overflow = 'hidden';

      // Force reflow to ensure height: 0 is applied.
      void searchOverlay.offsetHeight;

      // NOW make visible - content is safely hidden by height: 0 + overflow: hidden.
      searchOverlay.style.visibility = '';

      // Cancel any pending animation.
      if (Drupal.apex.overlaySearch.animationId) {
        cancelAnimationFrame(Drupal.apex.overlaySearch.animationId);
      }

      const duration = Drupal.apex.overlaySearch.settings.animationDuration;

      const self = this;
      this.finishAfterTransition(searchOverlay, duration, () => {
        // Animation complete - set height to auto and make accessible.
        // Keep overflow: hidden always - content is revealed by height, not overflow.
        searchOverlay.style.height = 'auto';
        searchOverlay.style.overflow = '';
        searchOverlay.setAttribute('aria-hidden', 'false');

        if (Drupal.apex.overlaySearch.settings.autoFocusInput) {
          self.focusFirstInput(cache.inputs);
        }
      });

      Drupal.apex.overlaySearch.animationId = requestAnimationFrame(() => {
        searchOverlay.style.transition = `height ${duration}ms ease-in-out`;
        searchOverlay.style.height = `${targetHeight}px`;
      });

      // Close off-canvas if open; apex_off_canvas publishes
      // Drupal.apex.offcanvas.toggle (js/apex-off-canvas.js:104).
      if (typeof Drupal.apex.offcanvas?.toggle === 'function') {
        try {
          Drupal.apex.offcanvas.toggle(false);
        } catch (error) {
          this.logWarning('Could not close the off-canvas panel', error);
        }
      }
    },

    /**
     * Close the search overlay with animation.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     */
    closeOverlay(searchOverlay) {
      this.cancelPendingFinish();

      // Hide from assistive tech and set overflow hidden BEFORE animation.
      searchOverlay.setAttribute('aria-hidden', 'true');
      searchOverlay.setAttribute('inert', '');
      searchOverlay.style.overflow = 'hidden';

      // Get current computed height for animation start.
      const currentHeight = getComputedStyle(searchOverlay).height;
      searchOverlay.style.height = currentHeight;

      // Force reflow.
      void searchOverlay.offsetHeight;

      if (Drupal.apex.overlaySearch.animationId) {
        cancelAnimationFrame(Drupal.apex.overlaySearch.animationId);
      }

      const duration = Drupal.apex.overlaySearch.settings.animationDuration;

      this.finishAfterTransition(searchOverlay, duration, () => {
        // Remove is-toggled class and clean up all inline styles.
        searchOverlay.classList.remove('is-toggled');
        searchOverlay.style.height = '';
        searchOverlay.style.transition = '';
        searchOverlay.style.overflow = '';
        searchOverlay.style.visibility = '';

        // Return focus if enabled.
        if (
          Drupal.apex.overlaySearch.settings.returnFocusOnClose &&
          Drupal.apex.overlaySearch.triggerElement
        ) {
          try {
            Drupal.apex.overlaySearch.triggerElement.focus();
          } catch (e) {
            // Silently fail.
          }
          Drupal.apex.overlaySearch.triggerElement = null;
        }
      });

      Drupal.apex.overlaySearch.animationId = requestAnimationFrame(() => {
        searchOverlay.style.transition = `height ${duration}ms ease-in-out`;
        searchOverlay.style.height = '0px';
      });
    },

    /**
     * Runs an open/close completion step exactly once.
     *
     * `transitionend` never fires when no height transition runs
     * (prefers-reduced-motion sets `transition: none !important`, and a 0ms
     * duration has none). The step runs on whichever comes first: the height
     * `transitionend`, the next frame when motion is reduced or the duration
     * is 0, or a timer at the duration plus a margin.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {number} duration - The animation duration in milliseconds
     * @param {Function} step - The completion step
     */
    finishAfterTransition(searchOverlay, duration, step) {
      let done = false;
      let timer = null;
      let onEnd = null;
      const finish = () => {
        if (done) {
          return;
        }
        done = true;
        searchOverlay.removeEventListener('transitionend', onEnd);
        clearTimeout(timer);
        Drupal.apex.overlaySearch.pendingFinish = null;
        step();
      };
      onEnd = (event) => {
        if (event.propertyName === 'height') {
          finish();
        }
      };
      const reduced = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
      ).matches;
      timer = setTimeout(finish, reduced || duration <= 0 ? 0 : duration + 50);

      searchOverlay.addEventListener('transitionend', onEnd);
      Drupal.apex.overlaySearch.pendingFinish = () => {
        done = true;
        searchOverlay.removeEventListener('transitionend', onEnd);
        clearTimeout(timer);
      };
    },

    /**
     * Cancels a completion step from an earlier open or close, if pending.
     *
     * Otherwise a close started mid-open would later run the open's step.
     */
    cancelPendingFinish() {
      if (typeof Drupal.apex.overlaySearch.pendingFinish === 'function') {
        Drupal.apex.overlaySearch.pendingFinish();
      }
      Drupal.apex.overlaySearch.pendingFinish = null;
    },

    /**
     * Calculate the content height for the overlay.
     *
     * Measures the inner element, capped by contentMaxHeight, with a minimum
     * fallback.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     * @returns {number} The target height in pixels
     */
    calculateContentHeight(searchOverlay, cache) {
      const { settings } = Drupal.apex.overlaySearch;

      // Parse max-height from settings and convert to pixels.
      // Supports both px (e.g., "500px") and rem (e.g., "23.5rem").
      let maxHeight = Infinity;
      if (settings.contentMaxHeight) {
        maxHeight = this.parseCssValueToPx(settings.contentMaxHeight);
      }

      // Try to get the inner element's height first.
      const inner =
        cache.inner ||
        searchOverlay.querySelector('.apex-overlay-search__inner');

      if (inner) {
        // Temporarily allow overflow to measure full content.
        const originalOverflow = searchOverlay.style.overflow;
        searchOverlay.style.overflow = 'visible';

        // Temporarily set height to auto to allow measurement.
        const originalHeight = searchOverlay.style.height;
        searchOverlay.style.height = 'auto';

        // Force reflow.
        void searchOverlay.offsetHeight;

        // Get the inner element's full height.
        const height =
          inner.scrollHeight || inner.offsetHeight || inner.clientHeight;

        // Restore original styles.
        searchOverlay.style.height = originalHeight;
        searchOverlay.style.overflow = originalOverflow;

        // Apply limits: minimum 200px, maximum from settings.
        const minHeight = Math.max(height, 200);
        return Math.min(minHeight, maxHeight);
      }

      // Fallback: measure the overlay itself.
      const fallbackHeight = this.calculateHeight(searchOverlay);
      return Math.min(fallbackHeight, maxHeight);
    },

    /**
     * Calculate the natural height of an element.
     *
     * @param {HTMLElement} element - The element to measure
     * @returns {number} The natural height in pixels
     */
    calculateHeight(element) {
      const originalHeight = element.style.height;
      const originalOverflow = element.style.overflow;

      element.style.height = 'auto';
      element.style.overflow = 'visible';

      // Force reflow.
      void element.offsetHeight;

      const height = element.scrollHeight || element.clientHeight;

      element.style.height = originalHeight;
      element.style.overflow = originalOverflow;

      // Ensure minimum height of 200px.
      return Math.max(height, 200);
    },

    /**
     * Update ARIA attributes on trigger buttons.
     *
     * @param {boolean} isOpen - Whether the overlay is open
     * @param {Object} cache - Cached element references
     */
    updateTriggerAriaAttributes(isOpen, cache) {
      const expandedValue = isOpen ? 'true' : 'false';

      // Update all trigger buttons.
      document
        .querySelectorAll('[aria-controls="overlay-search"]')
        .forEach((btn) => {
          btn.setAttribute('aria-expanded', expandedValue);
        });

      // Update close button.
      if (cache.closeButton) {
        cache.closeButton.setAttribute('aria-expanded', expandedValue);
      }
    },

    /**
     * Set initial ARIA attributes on the overlay element.
     *
     * @param {boolean} isOpen - Whether the overlay is open
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     */
    setInitialAriaState(isOpen, searchOverlay, cache) {
      const hiddenValue = isOpen ? 'false' : 'true';

      // Update search overlay.
      searchOverlay.setAttribute('aria-hidden', hiddenValue);

      // Manage inert attribute.
      if (isOpen) {
        searchOverlay.removeAttribute('inert');
      } else {
        searchOverlay.setAttribute('inert', '');
      }

      // Update trigger buttons.
      this.updateTriggerAriaAttributes(isOpen, cache);
    },

    /**
     * Set tabindex on focusable elements.
     *
     * @param {boolean} isOpen - Whether the overlay is open
     * @param {NodeList} elements - The focusable elements
     */
    setTabindexOnElements(isOpen, elements) {
      if (!elements) {
        return;
      }

      elements.forEach((element) => {
        if (element) {
          if (isOpen) {
            element.removeAttribute('tabindex');
          } else {
            element.setAttribute('tabindex', '-1');
          }
        }
      });
    },

    /**
     * Focus the first input field.
     *
     * @param {NodeList} inputs - The input elements
     */
    focusFirstInput(inputs) {
      if (inputs && inputs.length > 0 && inputs[0]) {
        setTimeout(() => {
          try {
            inputs[0].focus();
          } catch (error) {
            this.logWarning('Failed to focus input', error);
          }
        }, 100);
      }
    },

    /**
     * Attach keyboard handler.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     */
    attachKeyboardHandler(searchOverlay) {
      const { settings } = Drupal.apex.overlaySearch;

      searchOverlay.addEventListener('keydown', (event) => {
        if (!Drupal.apex.overlaySearch.isOpen) {
          return;
        }

        // Handle Escape key.
        if (settings.closeOnEscape && event.key === 'Escape') {
          event.preventDefault();
          if (typeof Drupal.apex.overlaySearchToggle === 'function') {
            Drupal.apex.overlaySearchToggle(false);
          }
          return;
        }

        // Handle Tab key for focus trap.
        if (settings.focusTrap && event.key === 'Tab') {
          const focusable = Array.from(
            searchOverlay.querySelectorAll(FOCUSABLE_SELECTOR),
          ).filter((el) => el.offsetParent !== null);

          if (focusable.length === 0) {
            return;
          }

          const first = focusable[0];
          const last = focusable[focusable.length - 1];

          if (event.shiftKey && event.target === first) {
            event.preventDefault();
            last.focus();
          } else if (!event.shiftKey && event.target === last) {
            event.preventDefault();
            first.focus();
          }
        }
      });
    },

    /**
     * Attach close button handler.
     *
     * @param {HTMLElement} button - The close button element
     * @param {HTMLElement} searchOverlay - The search overlay element
     * @param {Object} cache - Cached element references
     */
    attachCloseButtonHandler(button, searchOverlay, cache) {
      button.addEventListener('click', () => {
        this.toggleOverlay(false, searchOverlay, cache);
      });
    },

    /**
     * Attach outside click handler.
     *
     * @param {HTMLElement} searchOverlay - The search overlay element
     */
    attachOutsideClickHandler(searchOverlay) {
      // One listener per page: a re-initialization replaces the previous one,
      // which would otherwise keep acting on the overlay it closed over.
      outsideClickListener?.abort();
      outsideClickListener = new AbortController();

      document.addEventListener(
        'click',
        (event) => {
          if (!searchOverlay || !Drupal.apex.overlaySearch.isOpen) {
            return;
          }

          const { target } = event;

          // Check if click is outside the overlay and not on a trigger.
          const isOutsideClick =
            !searchOverlay.contains(target) &&
            !(
              target.closest &&
              target.closest('[aria-controls="overlay-search"]')
            );

          if (
            isOutsideClick &&
            typeof Drupal.apex.overlaySearchToggle === 'function'
          ) {
            Drupal.apex.overlaySearchToggle(false);
          }
        },
        { signal: outsideClickListener.signal },
      );
    },

    /**
     * Announce state change to screen readers.
     *
     * @param {boolean} isOpen - Whether the overlay is open
     */
    announceStateChange(isOpen) {
      const message = isOpen
        ? Drupal.t('Search form opened')
        : Drupal.t('Search form closed');

      if (Drupal.announce) {
        Drupal.announce(message);
      }
    },

    /**
     * Parse a CSS value string and convert to pixels.
     *
     * Supports px and rem units. Rem values are converted to px using
     * the root element's font size.
     *
     * @param {string} value - CSS value string (e.g., "500px", "23.5rem")
     * @returns {number} The value in pixels, or Infinity if invalid
     */
    parseCssValueToPx(value) {
      if (!value || typeof value !== 'string') {
        return Infinity;
      }

      const numericValue = parseFloat(value);
      if (Number.isNaN(numericValue) || numericValue <= 0) {
        return Infinity;
      }

      // Check if the unit is rem.
      if (value.toLowerCase().includes('rem')) {
        // Get root font size and convert rem to px.
        const rootFontSize =
          parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
        return numericValue * rootFontSize;
      }

      // Default: treat as px.
      return numericValue;
    },

    /**
     * Handle errors gracefully.
     *
     * @param {string} message - The error message
     * @param {Error} error - The error object
     */
    handleError(message, error) {
      // attach() ignores the return value, so a swallowed error would leave
      // Drupal.apex.overlaySearchToggle unassigned with nothing to say why.
      Drupal.throwError(
        new Error(`APEX Overlay Search: ${message}`, { cause: error }),
      );
    },

    /**
     * Log warnings for development.
     *
     * @param {string} message - The warning message
     * @param {Error} [error] - Optional error object
     */
    logWarning(message, error) {
      Drupal.throwError(
        new Error(`APEX Overlay Search: ${message}`, { cause: error }),
      );
    },
  };
})(Drupal, drupalSettings, once);
