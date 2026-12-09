/**
 * @file
 * APEX Off-Canvas - Off-canvas navigation toggle functionality.
 *
 * Provides off-canvas open/close functionality for the navigation menu.
 * Includes overlay support, keyboard navigation (Escape to close),
 * and accessibility features (ARIA attributes, screen reader announcements).
 *
 * @package Drupal\apex_off_canvas
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * APEX namespace.
   * @namespace
   */
  Drupal.apex = Drupal.apex || {};

  /**
   * Off-canvas namespace.
   * @namespace
   */
  Drupal.apex.offcanvas = Drupal.apex.offcanvas || {
    isOpen: false,
    overlay: null,
  };

  /**
   * Aborts the listeners attach() binds outside the off-canvas element.
   *
   * The `click` and `keydown` handlers live on `document` and the `pageshow`
   * handler on `window`, because all three must hear events that never reach
   * the panel, and those targets are not removed with it. A controller rather
   * than named functions with removeEventListener, as apex_overlay_login does,
   * so the removal cannot drift out of step with the bindings.
   *
   * @type {AbortController|null}
   */
  let documentListeners = null;

  /**
   * The cache of the panel attach() initialized, or null after its release.
   *
   * Trigger buttons read it when clicked rather than closing over it, so a
   * button bound before the panel was re-initialized drives the new panel.
   *
   * @type {Object|null}
   */
  let panelCache = null;

  /**
   * The open and close trigger selectors, keyed by their once() id.
   *
   * @type {Object<string, string>}
   */
  const TRIGGERS = {
    'apex-offcanvas-open': '.apex-menu__off-canvas-trigger--open > button',
    'apex-offcanvas-close': '.apex-menu__off-canvas-trigger--close > button',
  };

  /**
   * Off-canvas toggle behavior.
   *
   * Handles opening and closing the off-canvas navigation menu with
   * proper accessibility support and overlay management.
   */
  Drupal.behaviors.apexOffCanvas = {
    /**
     * Attach the off-canvas toggle behavior.
     *
     * @param {HTMLElement} context - The context element.
     * @param {Object} settings - Drupal settings object.
     */
    attach(context, _settings) {
      // Skip if apex_menu module's sidebar handler is active.
      // apex-menu-side.js registers apexPrimarySideMenu behavior and exposes
      // Drupal.apexMenu.sideMenubarToggleNav for sidebar management.
      if (
        Drupal.behaviors.apexPrimarySideMenu ||
        (Drupal.apexMenu && Drupal.apexMenu.sideMenubarToggleNav)
      ) {
        return;
      }

      // Initialize off-canvas functionality. A string selector only searches
      // inside the context (core once.js getElements()), so a context that IS
      // the panel is matched separately.
      once(
        'apex-offcanvas',
        context.matches?.('#nav-offcanvas')
          ? context
          : context.querySelectorAll('#nav-offcanvas'),
      ).forEach((offcanvas) => {
        this.initializeOffCanvas(offcanvas, context);
      });

      // A trigger button can arrive in a fragment of its own (the open button
      // lives in the header, outside the panel), so bind the ones in this
      // context even when the panel was initialized by an earlier attach.
      if (panelCache) {
        this.bindTriggers(context);
      }
    },

    /**
     * Detach the off-canvas behavior.
     *
     * @param {HTMLElement} context - The context element.
     * @param {Object} settings - Drupal settings object.
     * @param {string} trigger - The trigger for the detach.
     */
    detach(context, _settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // As in attach(): the selector form never matches the context itself.
      const panels = once
        .remove('apex-offcanvas', '#nav-offcanvas', context)
        .concat(
          context.matches?.('#nav-offcanvas')
            ? once.remove('apex-offcanvas', context)
            : [],
        );
      Object.entries(TRIGGERS).forEach(([id, selector]) => {
        once.remove(id, selector, context).forEach((button) => {
          button.removeEventListener('click', this.onTriggerClick);
        });
      });

      // Core detaches Ajax, BigPipe and dialog fragments with 'unload' too.
      // The listeners and the scrim belong to the panel, so they end only
      // when this context held it.
      if (panels.length === 0) {
        return;
      }

      // An open panel is closed before it is released, so the page is not
      // left with its scroll locked and aria-expanded="true" on a trigger
      // outside the context.
      if (Drupal.apex.offcanvas.isOpen && panelCache) {
        this.toggleOffCanvas(false, panelCache);
      }

      // The document/window listeners attach() bound; nothing else removes
      // them.
      if (documentListeners) {
        documentListeners.abort();
        documentListeners = null;
      }

      // Remove overlay if exists.
      if (Drupal.apex.offcanvas.overlay) {
        Drupal.apex.offcanvas.overlay.remove();
        Drupal.apex.offcanvas.overlay = null;
      }

      // Buttons outside the context keep their listener; with no panel it
      // does nothing until a re-attach initializes one.
      panelCache = null;
    },

    /**
     * Click handler shared by every open and close trigger button.
     *
     * One function, so detach() can remove exactly the listener attach()
     * added. It reads the current panel at click time.
     *
     * @param {Event} event - The click event.
     */
    onTriggerClick(event) {
      if (!panelCache) {
        return;
      }
      event.preventDefault();
      Drupal.behaviors.apexOffCanvas.toggleOffCanvas(
        event.currentTarget.matches(TRIGGERS['apex-offcanvas-open']),
        panelCache,
      );
    },

    /**
     * Bind the open and close trigger buttons inside a root, once each.
     *
     * @param {Document|HTMLElement} root - Where to look for the buttons.
     */
    bindTriggers(root) {
      Object.entries(TRIGGERS).forEach(([id, selector]) => {
        once(id, selector, root).forEach((button) => {
          button.addEventListener('click', this.onTriggerClick);
        });
      });
    },

    /**
     * Initialize off-canvas with event handlers.
     *
     * @param {HTMLElement} offcanvas - The off-canvas element.
     * @param {HTMLElement} context - The context element.
     */
    initializeOffCanvas(offcanvas, _context) {
      const self = this;

      // Fresh controller per initialize; detach() aborts it.
      documentListeners = new AbortController();
      const { signal } = documentListeners;

      // Create overlay element.
      this.createOverlay();

      // Cache elements.
      // The off-canvas element (#nav-offcanvas) itself has the .nav-offcanvas class,
      // so we use it directly for toggling.
      // The trigger buttons are read live: a fragment swap replaces them, and
      // a cached list would keep writing ARIA state to detached nodes.
      const cache = {
        offcanvas,
        get openButtons() {
          return document.querySelectorAll(TRIGGERS['apex-offcanvas-open']);
        },
        get closeButtons() {
          return document.querySelectorAll(TRIGGERS['apex-offcanvas-close']);
        },
        overlay: Drupal.apex.offcanvas.overlay,
      };
      panelCache = cache;

      // Expose public toggle function for integration with other modules.
      Drupal.apex.offcanvas.toggle = function (open) {
        self.toggleOffCanvas(open, cache);
      };

      // Legacy compatibility: Expose on Drupal.apex namespace if it exists.
      if (typeof Drupal.apex !== 'undefined') {
        Drupal.apex.sideMenubarToggleNav = Drupal.apex.offcanvas.toggle;
      }

      // Attach open and close button handlers, wherever they are on the page.
      this.bindTriggers(document);

      // Overlay click handler.
      if (cache.overlay) {
        cache.overlay.addEventListener('click', () => {
          self.toggleOffCanvas(false, cache);
        });
      }

      // Outside click handler (for clicks outside off-canvas and trigger).
      document.addEventListener(
        'click',
        (event) => {
          if (!Drupal.apex.offcanvas.isOpen) {
            return;
          }

          const { target } = event;
          const isOutsideClick =
            !offcanvas.contains(target) &&
            !target.closest('.apex-menu__off-canvas-trigger--open') &&
            !target.closest('.apex-offcanvas-overlay');

          if (isOutsideClick) {
            self.toggleOffCanvas(false, cache);
          }
        },
        { signal },
      );

      // Escape key handler.
      document.addEventListener(
        'keydown',
        (event) => {
          if (event.key === 'Escape' && Drupal.apex.offcanvas.isOpen) {
            self.toggleOffCanvas(false, cache);

            // Return focus to open button.
            if (cache.openButtons.length > 0) {
              cache.openButtons[0].focus();
            }
          }
        },
        { signal },
      );

      // Set initial state.
      this.setAriaAttributes(false, cache);

      // Reset to closed on bfcache restore (back/forward navigation).
      // The off-canvas may be open with body scroll locked when the user
      // navigated away; bfcache restores that stale DOM state.
      window.addEventListener(
        'pageshow',
        (event) => {
          if (event.persisted && Drupal.apex.offcanvas.isOpen) {
            self.toggleOffCanvas(false, cache);
          }
        },
        { signal },
      );
    },

    /**
     * Create the overlay element.
     *
     * The overlay covers the page behind the off-canvas to indicate
     * that section is not active. Uses default CSS styling.
     */
    createOverlay() {
      if (Drupal.apex.offcanvas.overlay) {
        return;
      }

      const overlay = document.createElement('div');
      overlay.className = 'apex-offcanvas-overlay';
      overlay.setAttribute('aria-hidden', 'true');
      document.body.appendChild(overlay);

      Drupal.apex.offcanvas.overlay = overlay;
    },

    /**
     * Toggle off-canvas open/closed state.
     *
     * @param {boolean} open - Whether to open or close.
     * @param {Object} cache - Cached element references.
     */
    toggleOffCanvas(open, cache) {
      Drupal.apex.offcanvas.isOpen = open;

      // Toggle the off-canvas element directly.
      if (open) {
        cache.offcanvas.classList.add('is-toggled');
      } else {
        cache.offcanvas.classList.remove('is-toggled');
      }

      // Toggle overlay.
      if (cache.overlay) {
        if (open) {
          cache.overlay.classList.add('visible');
        } else {
          cache.overlay.classList.remove('visible');
        }
      }

      // Prevent body scroll when off-canvas is open.
      document.body.style.overflow = open ? 'hidden' : '';

      this.setAriaAttributes(open, cache);

      // Announce state change to screen readers.
      if (Drupal.announce) {
        const message = open
          ? Drupal.t('Navigation menu opened')
          : Drupal.t('Navigation menu closed');
        Drupal.announce(message);
      }

      // Focus management.
      if (open && cache.closeButtons.length > 0) {
        // Focus the close button when opening.
        cache.closeButtons[0].focus();
      }
    },

    /**
     * Set ARIA attributes for accessibility.
     *
     * @param {boolean} isOpen - Whether the off-canvas is open.
     * @param {Object} cache - Cached element references.
     */
    setAriaAttributes(isOpen, cache) {
      const expandedValue = isOpen ? 'true' : 'false';
      const hiddenValue = isOpen ? 'false' : 'true';

      // Update open buttons.
      cache.openButtons.forEach((btn) => {
        btn.setAttribute('aria-expanded', expandedValue);
      });

      // Update close buttons.
      cache.closeButtons.forEach((btn) => {
        btn.setAttribute('aria-expanded', expandedValue);
      });

      // Update off-canvas.
      cache.offcanvas.setAttribute('aria-hidden', hiddenValue);

      // Update overlay.
      if (cache.overlay) {
        cache.overlay.setAttribute('aria-hidden', hiddenValue);
      }
    },
  };
})(Drupal, once);
