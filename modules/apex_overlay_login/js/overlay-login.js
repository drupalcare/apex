/**
 * @file
 * APEX Login Overlay behavior - Popover API implementation.
 *
 * The overlay `<div id="overlay-login" popover="auto">` is a native popover:
 * the browser handles top-layer placement, Escape and light-dismiss. This
 * behavior adds the focus trap, body-scroll lock, live-region announcements,
 * focus restoration, trigger wiring and a force-close on bfcache restore.
 *
 * @package apex_overlay_login
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, drupalSettings, once) {
  /**
   * The once() keys attach() used for admin-configured custom triggers.
   *
   * Keyed by once-key so detach() can undo exactly what attach() did. Module
   * scope because the triggers are page-wide.
   *
   * @type {Map<string, string>}
   */
  const customTriggerKeys = new Map();

  /**
   * Login Overlay dialog handler.
   *
   * Works with the theme's _overlay-login.html.twig partial.
   */
  class OverlayLogin {
    /** @type {HTMLElement} */
    #dialog;

    /** @type {HTMLElement|null} */
    #lastFocusedElement;

    /** @type {HTMLElement|null} */
    #liveRegion;

    /** @type {Object} */
    #settings;

    /** @type {AbortController} */
    #abortController;

    /**
     * Creates a new OverlayLogin instance.
     *
     * @param {HTMLElement} dialog - The dialog element (#overlay-login).
     */
    constructor(dialog) {
      this.#dialog = dialog;
      this.#abortController = new AbortController();

      // animationDuration has no default here: its default is the CSS token
      // in overlay-login.css, and an inline value would outrank the theme's
      // reduced-motion override. The block omits it when at default.
      this.#settings = {
        closeOnEscape: true,
        closeOnOutsideClick: true,
        focusTrap: true,
        announceToScreenReaders: true,
        returnFocusOnClose: true,
        customTriggers: '',
        ...drupalSettings.apexOverlayLogin,
      };

      this.#init();
    }

    /**
     * Initialize the overlay.
     */
    #init() {
      this.#applyCssVariables();
      this.#bindEvents();

      if (this.#settings.announceToScreenReaders) {
        this.#createLiveRegion();
      }
    }

    /**
     * Apply CSS custom properties from settings to the dialog.
     */
    #applyCssVariables() {
      const { overlayColor, animationDuration, panelMaxWidth } = this.#settings;

      if (overlayColor) {
        this.#dialog.style.setProperty(
          '--apex-overlay-login-backdrop-color',
          overlayColor,
        );
      }
      // A stored 0 is legal and means "no animation", so no truthy check.
      if (
        animationDuration !== undefined &&
        animationDuration !== null &&
        animationDuration !== ''
      ) {
        this.#dialog.style.setProperty(
          '--apex-overlay-login-animation-duration',
          `${animationDuration}ms`,
        );
      }

      // Apply panel max width to inner container.
      if (panelMaxWidth) {
        const inner = this.#dialog.querySelector('.apex-overlay-login__inner');
        if (inner) {
          inner.style.maxWidth = `${panelMaxWidth}px`;
        }
      }
    }

    /**
     * Bind event listeners.
     *
     * One `toggle` listener runs both the open-only and close-only work.
     */
    #bindEvents() {
      const { signal } = this.#abortController;

      this.#dialog.addEventListener(
        'toggle',
        (e) => {
          if (e.newState === 'open') {
            this.#onOpen();
          } else {
            this.#onClose();
          }
        },
        { signal },
      );

      // Backdrop click: the popover spans the viewport, so the dimmed area
      // is the popover's own padding and native light-dismiss never fires.
      // Close when the click lands on the root itself.
      if (this.#settings.closeOnOutsideClick) {
        this.#dialog.addEventListener(
          'click',
          (e) => {
            if (e.target === this.#dialog) {
              this.close();
            }
          },
          { signal },
        );
      }

      // The popover always closes on Escape, so intercept in the capture
      // phase when `closeOnEscape` is off.
      if (this.#settings.closeOnEscape === false) {
        document.addEventListener(
          'keydown',
          (e) => {
            if (
              (e.key === 'Escape' || e.key === 'Esc') &&
              this.#dialog.matches(':popover-open')
            ) {
              e.preventDefault();
            }
          },
          { signal, capture: true },
        );
      }

      // The Popover API does not trap focus; a modal login form needs it.
      if (this.#settings.focusTrap) {
        this.#dialog.addEventListener(
          'keydown',
          (e) => {
            if (e.key !== 'Tab' || !this.#dialog.matches(':popover-open')) {
              return;
            }

            const focusable = this.#getFocusableElements();
            if (focusable.length === 0) {
              return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (e.shiftKey && document.activeElement === first) {
              e.preventDefault();
              last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
              e.preventDefault();
              first.focus();
            }
          },
          { signal },
        );
      }
    }

    /**
     * Handle popover opening, after the UA moved it into the top layer.
     */
    #onOpen() {
      // apex-svg-toggle.css turns the hamburger into an X only under
      // an ancestor with `.is-toggled`.
      this.#dialog.classList.add('is-toggled');

      this.#dialog.dispatchEvent(
        new CustomEvent('apex:loginOverlayOpen', {
          bubbles: true,
          detail: { dialog: this.#dialog },
        }),
      );

      this.#updateTriggerAria(true);

      // A frame later, so the top-layer promotion has finished.
      requestAnimationFrame(() => {
        const focusable = this.#getFocusableElements();
        const firstInput = focusable.find(
          (el) => el.tagName === 'INPUT' && el.type !== 'hidden',
        );
        (firstInput ?? focusable[0])?.focus({ preventScroll: true });
      });

      if (this.#settings.announceToScreenReaders) {
        this.#announce(Drupal.t('Login form opened'));
      }

      document.body.classList.add('apex-overlay-login-open');
    }

    /**
     * Handle popover closing (Escape, light-dismiss, or programmatic).
     */
    #onClose() {
      this.#dialog.classList.remove('is-toggled');

      this.#dialog.dispatchEvent(
        new CustomEvent('apex:loginOverlayClose', {
          bubbles: true,
          detail: { dialog: this.#dialog },
        }),
      );

      this.#updateTriggerAria(false);

      // Restore focus to whatever opened the overlay.
      if (this.#settings.returnFocusOnClose && this.#lastFocusedElement) {
        try {
          this.#lastFocusedElement.focus();
        } catch {
          // Ignore focus errors (element may have been removed).
        }
      }

      if (this.#settings.announceToScreenReaders) {
        this.#announce(Drupal.t('Login form closed'));
      }

      document.body.classList.remove('apex-overlay-login-open');
    }

    /**
     * Create ARIA live region for announcements.
     */
    #createLiveRegion() {
      const existingRegion = document.getElementById(
        'apex-overlay-login-live-region',
      );
      if (existingRegion) {
        this.#liveRegion = existingRegion;
        return;
      }

      this.#liveRegion = document.createElement('div');
      this.#liveRegion.id = 'apex-overlay-login-live-region';
      this.#liveRegion.className = 'visually-hidden';
      this.#liveRegion.setAttribute('aria-live', 'polite');
      this.#liveRegion.setAttribute('aria-atomic', 'true');
      document.body.appendChild(this.#liveRegion);
    }

    /**
     * Announce message to screen readers.
     *
     * @param {string} message - Message to announce.
     */
    #announce(message) {
      if (!this.#liveRegion) {
        return;
      }

      this.#liveRegion.textContent = '';
      requestAnimationFrame(() => {
        this.#liveRegion.textContent = message;
        setTimeout(() => {
          if (this.#liveRegion) {
            this.#liveRegion.textContent = '';
          }
        }, 1000);
      });
    }

    /**
     * Get all focusable elements within the dialog.
     *
     * @returns {HTMLElement[]} Array of focusable elements.
     */
    #getFocusableElements() {
      const selector = [
        'button:not([disabled]):not([tabindex="-1"])',
        'input:not([disabled]):not([type="hidden"]):not([tabindex="-1"])',
        'select:not([disabled]):not([tabindex="-1"])',
        'textarea:not([disabled]):not([tabindex="-1"])',
        'a[href]:not([tabindex="-1"])',
        '[tabindex]:not([tabindex="-1"])',
      ].join(', ');

      return Array.from(this.#dialog.querySelectorAll(selector)).filter(
        (el) =>
          el.offsetParent !== null &&
          getComputedStyle(el).visibility !== 'hidden',
      );
    }

    /**
     * Open the overlay dialog.
     */
    open() {
      if (this.#dialog.matches(':popover-open')) {
        return;
      }

      // Capture before showPopover(): the UA moves focus into the popover.
      if (this.#settings.returnFocusOnClose) {
        this.#lastFocusedElement = document.activeElement;
      }

      try {
        this.#dialog.showPopover();
      } catch {
        // The browser may deny the call (e.g. nested popover conflict).
      }
    }

    /**
     * Close the overlay dialog.
     */
    close() {
      if (!this.#dialog.matches(':popover-open')) {
        return;
      }
      try {
        this.#dialog.hidePopover();
      } catch {
        // Ignore; the overlay was already closing or never open.
      }
    }

    /**
     * Update aria-expanded on all trigger elements.
     *
     * @param {boolean} isOpen - Whether the dialog is open.
     */
    #updateTriggerAria(isOpen) {
      const triggers = document.querySelectorAll(
        '[data-apex-overlay-login-trigger], .apex-overlay-login-trigger',
      );
      triggers.forEach((el) =>
        el.setAttribute('aria-expanded', String(isOpen)),
      );
    }

    /**
     * Destroy the overlay instance and clean up.
     */
    destroy() {
      this.close();
      this.#abortController.abort();

      if (
        this.#liveRegion &&
        document.querySelectorAll('#overlay-login, .apex-overlay-login')
          .length <= 1
      ) {
        this.#liveRegion.remove();
      }

      document.body.classList.remove('apex-overlay-login-open');
    }
  }

  /**
   * Drupal behavior for login overlay.
   */
  Drupal.behaviors.apexOverlayLogin = {
    attach(context) {
      once(
        'apex-overlay-login',
        '#overlay-login, .apex-overlay-login',
        context,
      ).forEach((dialog) => {
        try {
          dialog.loginOverlay = new OverlayLogin(dialog);
        } catch (_error) {
          // Overlay initialization failed; element skipped.
        }
      });

      // Always bind the explicit markers; with `use_menu_login_link` on, also
      // bind any login link. hook_link_alter() only runs from
      // LinkGenerator::generate(), which apex_menu's own markup bypasses.
      const explicitSelector =
        '[data-apex-overlay-login-trigger], .apex-overlay-login-trigger';
      const useMenuLoginLink =
        drupalSettings.apexOverlayLogin?.useMenuLoginLink !== false;
      const loginLinkSelector =
        'a[data-drupal-link-system-path="user/login"], a[href="/user/login"], a[href$="/user/login"]';
      const triggerSelector = useMenuLoginLink
        ? `${explicitSelector}, ${loginLinkSelector}`
        : explicitSelector;

      const settingsText = drupalSettings.apexOverlayLogin?.triggerText;
      const triggerText =
        typeof settingsText === 'string' ? settingsText.trim() : '';

      once('apex-overlay-login-trigger', triggerSelector, context).forEach(
        (trigger) => {
          trigger.addEventListener('click', handleTriggerClick);
          trigger.addEventListener('keydown', handleTriggerKeydown);

          // Only the menu login link is relabeled; explicit markers and
          // custom triggers are the site builder's own markup.
          if (
            useMenuLoginLink &&
            triggerText !== '' &&
            trigger.matches(loginLinkSelector)
          ) {
            setTriggerLabel(trigger, triggerText);
          }

          const tag = trigger.tagName.toLowerCase();
          if (
            tag !== 'button' &&
            tag !== 'a' &&
            !trigger.hasAttribute('role')
          ) {
            trigger.setAttribute('role', 'button');
          }
          trigger.tabIndex ??= 0;

          // Links matched by the fallback selector bypass hook_link_alter().
          if (!trigger.hasAttribute('aria-haspopup')) {
            trigger.setAttribute('aria-haspopup', 'dialog');
          }
          if (!trigger.hasAttribute('aria-controls')) {
            trigger.setAttribute('aria-controls', 'overlay-login');
          }
        },
      );

      // Browsers restore popover open-state from bfcache; force-close it.
      once('apex-overlay-login-bfcache', 'html', context).forEach(() => {
        window.addEventListener('pageshow', (event) => {
          if (!event.persisted) {
            return;
          }
          document
            .querySelectorAll('#overlay-login, .apex-overlay-login')
            .forEach((dialog) => {
              if (dialog.loginOverlay && dialog.matches(':popover-open')) {
                dialog.loginOverlay.close();
              }
            });
        });
      });

      const customTriggers = drupalSettings.apexOverlayLogin?.customTriggers;
      if (customTriggers) {
        customTriggers
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean)
          .forEach((selector) => {
            try {
              const onceKey = `apex-overlay-login-custom-${selector.replace(/[^a-zA-Z0-9]/g, '-')}`;
              // Remembered so detach() can undo it.
              customTriggerKeys.set(onceKey, selector);
              once(onceKey, selector, context).forEach((trigger) => {
                trigger.addEventListener('click', handleTriggerClick);
                trigger.addEventListener('keydown', handleTriggerKeydown);
              });
            } catch {
              // Ignore invalid selectors.
            }
          });
      }
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      once
        .remove(
          'apex-overlay-login',
          '#overlay-login, .apex-overlay-login',
          context,
        )
        .forEach((dialog) => {
          dialog.loginOverlay?.destroy();
          delete dialog.loginOverlay;
        });

      const triggerSelector =
        '[data-apex-overlay-login-trigger], .apex-overlay-login-trigger';
      once
        .remove('apex-overlay-login-trigger', triggerSelector, context)
        .forEach((el) => {
          el.removeEventListener('click', handleTriggerClick);
          el.removeEventListener('keydown', handleTriggerKeydown);
        });

      // Undo the custom triggers with the keys attach() used. Core detaches
      // Ajax, BigPipe and dialog fragments with 'unload' too, so a key is
      // forgotten only when no element on the page still carries it; a
      // trigger outside this context must stay releasable by a later detach.
      customTriggerKeys.forEach((selector, onceKey) => {
        try {
          once.remove(onceKey, selector, context).forEach((el) => {
            el.removeEventListener('click', handleTriggerClick);
            el.removeEventListener('keydown', handleTriggerKeydown);
          });
          if (
            once.filter(onceKey, document.querySelectorAll(selector)).length ===
            0
          ) {
            customTriggerKeys.delete(onceKey);
          }
        } catch {
          // A selector that no longer parses cannot have live listeners.
          customTriggerKeys.delete(onceKey);
        }
      });
    },
  };

  /**
   * Replaces a trigger's visible label, preserving its surrounding markup.
   *
   * Applied client-side because apex_menu's links bypass hook_link_alter().
   * Only the first meaningful text node is rewritten, so icons and badges
   * beside the title survive; .visually-hidden text is skipped.
   *
   * @param {HTMLElement} trigger - The bound trigger element.
   * @param {string} text - The label to display.
   */
  function setTriggerLabel(trigger, text) {
    const walker = document.createTreeWalker(trigger, NodeFilter.SHOW_TEXT);

    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
      if (node.nodeValue.trim() === '') {
        continue;
      }
      if (node.parentElement?.closest('.visually-hidden')) {
        continue;
      }
      node.nodeValue = text;
      return;
    }

    // No text node to replace (icon-only trigger): fall back to plain text.
    trigger.textContent = text;
  }

  /**
   * Handle click on overlay trigger.
   *
   * @param {Event} event - Click event.
   */
  function handleTriggerClick(event) {
    event.preventDefault();
    event.stopPropagation();

    const dialog = document.querySelector(
      '#overlay-login, .apex-overlay-login',
    );
    dialog?.loginOverlay?.open();
  }

  /**
   * Handle keydown on overlay trigger.
   *
   * @param {KeyboardEvent} event - Keydown event.
   */
  function handleTriggerKeydown(event) {
    if (
      event.key === 'Enter' ||
      event.key === ' ' ||
      event.key === 'Spacebar'
    ) {
      event.preventDefault();
      handleTriggerClick(event);
    }
  }
})(Drupal, drupalSettings, once);
