/**
 * @file
 * APEX Menu Side - Refactored with State Manager
 *
 * Filename:     apex-menu-side.js
 * Website:      https://www.flashwebcenter.com
 * Developer:    Alaa Haddad https://www.alaahaddad.com.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  // Component name for state manager
  const COMPONENT_NAME = 'sidebar';
  let focusVisibleHandlers = [];

  // Initialize Drupal.apexMenu if it doesn't exist
  Drupal.apexMenu = Drupal.apexMenu || {};

  // Register component with state manager
  if (Drupal.apexMenu.menuState) {
    Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
      name: 'APEX Sidebar Menu',
      version: '1.0',
    });
  }

  // Focus-visible polyfill support
  const initFocusVisible = () => {
    // Check if browser supports :focus-visible
    try {
      document.querySelector(':focus-visible');
    } catch (e) {
      // Add focus-visible class management
      let hadKeyboardEvent = true;
      const keyboardEvents = ['keydown', 'keyup'];
      const pointerEvents = ['mousedown', 'mouseup', 'touchstart', 'touchend'];

      // Create named handlers for cleanup
      const keyHandler = () => {
        hadKeyboardEvent = true;
      };
      const pointerHandler = () => {
        hadKeyboardEvent = false;
      };
      const focusHandler = (e) => {
        if (hadKeyboardEvent || e.target.matches(':focus-visible')) {
          e.target.classList.add('focus-visible');
        }
      };
      const blurHandler = (e) => {
        e.target.classList.remove('focus-visible');
      };

      // Track keyboard vs pointer interaction
      keyboardEvents.forEach((event) => {
        document.addEventListener(event, keyHandler, true);
        focusVisibleHandlers.push({
          event,
          handler: keyHandler,
          capture: true,
        });
      });

      pointerEvents.forEach((event) => {
        document.addEventListener(event, pointerHandler, true);
        focusVisibleHandlers.push({
          event,
          handler: pointerHandler,
          capture: true,
        });
      });

      // Add/remove focus-visible class
      document.addEventListener('focus', focusHandler, true);
      focusVisibleHandlers.push({
        event: 'focus',
        handler: focusHandler,
        capture: true,
      });

      document.addEventListener('blur', blurHandler, true);
      focusVisibleHandlers.push({
        event: 'blur',
        handler: blurHandler,
        capture: true,
      });
    }
  };

  // Namespaced event listener management
  const eventManager = {
    listeners: new Map(),

    on(element, eventType, namespace, handler) {
      const key = `${eventType}.${namespace}`;
      if (!this.listeners.has(element)) {
        this.listeners.set(element, new Map());
      }

      const elementListeners = this.listeners.get(element);
      if (elementListeners.has(key)) {
        this.off(element, eventType, namespace);
      }

      elementListeners.set(key, handler);
      element.addEventListener(eventType, handler);
    },

    off(element, eventType, namespace) {
      const key = `${eventType}.${namespace}`;
      const elementListeners = this.listeners.get(element);

      if (elementListeners && elementListeners.has(key)) {
        const handler = elementListeners.get(key);
        element.removeEventListener(eventType, handler);
        elementListeners.delete(key);

        if (elementListeners.size === 0) {
          this.listeners.delete(element);
        }
      }
    },

    offAll(element, namespace = null) {
      const elementListeners = this.listeners.get(element);
      if (!elementListeners) {
        return;
      }

      elementListeners.forEach((handler, key) => {
        if (!namespace || key.endsWith(`.${namespace}`)) {
          const [eventType] = key.split('.');
          element.removeEventListener(eventType, handler);
          elementListeners.delete(key);
        }
      });

      if (elementListeners.size === 0) {
        this.listeners.delete(element);
      }
    },
  };

  // Initialize focus-visible on page load
  initFocusVisible();

  // Get the primary sidebar menu and all the sidebar hamburger icons.
  //
  // The container is found relative to the sidebar menu block, not by the
  // theme's `#nav-offcanvas` id, which is apex_off_canvas's contract. Anchor
  // on `.apex-menu--type-sidebar` (ApexMenuHooks.php:491) and walk up to the
  // nearest `.apex-offcanvas` ancestor (keyed in apex-off-canvas.css:68,97),
  // so it survives a different region or a sub-theme's different id. A page
  // can carry several sidebar menus; take the first inside an off-canvas panel.
  const findPanel = (root) =>
    [...root.querySelectorAll('.apex-menu--type-sidebar')]
      .map((menu) => menu.closest('.apex-offcanvas'))
      .find(Boolean) || null;

  // The panel the behavior currently drives. attach() replaces it when a
  // fragment brings a new panel in, so every function below reads it at call
  // time rather than holding the node found at load.
  let verticalNav = findPanel(document);
  if (verticalNav) {
    const _openDuration = Drupal.apexMenu.animations.slideDown || 400;
    const _closeDuration = Drupal.apexMenu.animations.slideUp || 350;
    const CLOSE_SELECTOR = '.apex-menu__off-canvas-trigger--close>button';
    const OPEN_SELECTOR = '.apex-menu__off-canvas-trigger--open>button';
    // Read live: a fragment swap replaces trigger buttons, and a list taken at
    // load would keep writing ARIA state and tabindex to detached nodes.
    const closeBtns = () => document.querySelectorAll(CLOSE_SELECTOR);
    const openBtns = () => document.querySelectorAll(OPEN_SELECTOR);
    // Scoped by verticalNav.querySelectorAll()/querySelector() below, so no
    // container prefix is needed (and none should be hardcoded here).
    const firstLevelSelector =
      '.apex-menu__item--menubar > a, .apex-menu__item--menubar > button';

    // Everything in the panel that can take focus.
    const focusableSelector =
      'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]';

    // Cache for focusable elements
    let cachedFocusableElements = null;
    let lastFocusedElement = null;

    // A control a person can see: rendered, and not inside a collapsed or
    // still-hidden part of the panel. A submenu that is sliding shut keeps
    // its box until slideUp() ends, so a submenu without `is-toggled` counts
    // as closed at once; otherwise Tab could land on a link about to vanish.
    const isVisible = (el) =>
      el.getClientRects().length > 0 &&
      window.getComputedStyle(el).visibility === 'visible' &&
      !el.closest('.apex-menu__submenu:not(.is-toggled)');

    // The panel's Tab stops, in document order: every visible control in it.
    //
    // A menu control (.apex-menu__control) is kept whatever its tabindex: a
    // visible menu link is always a Tab stop in a disclosure navigation.
    // Anything else at tabindex="-1" is left out.
    // Built from the page, not from tabindex="0": filtering on that kept only
    // the close button, and every Tab went back to it.
    const updateFocusableElementsCache = () => {
      cachedFocusableElements = Array.from(
        verticalNav.querySelectorAll(focusableSelector),
      ).filter(
        (el) =>
          isVisible(el) &&
          (el.getAttribute('tabindex') !== '-1' ||
            el.matches('.apex-menu__control')),
      );

      // A close button outside the panel still belongs to the cycle.
      closeBtns().forEach((button) => {
        if (!verticalNav.contains(button) && isVisible(button)) {
          cachedFocusableElements.push(button);
        }
      });
    };

    // One click handler for every open and close trigger, so a button a
    // fragment brings in later is bound the same way as the ones on load.
    const onTriggerClick = (event) => {
      // eslint-disable-next-line no-use-before-define
      sideMenubarToggleNav(event.currentTarget.matches(OPEN_SELECTOR));
    };

    // Bind the trigger buttons inside a context, once each.
    const sideMenubarCloseOpen = (context) => {
      once(
        'apex-sidebar-button',
        `${CLOSE_SELECTOR}, ${OPEN_SELECTOR}`,
        context,
      ).forEach((button) => {
        eventManager.on(button, 'click', 'apex.sidebar', onTriggerClick);
      });
    };

    // Function to toggle aria-expanded on the hamburger icons using state manager
    const _setAriaExpanded = (elements, value) => {
      // Handle both single elements and NodeLists
      if (elements instanceof NodeList || Array.isArray(elements)) {
        elements.forEach((el) => {
          if (el && el instanceof HTMLElement) {
            Drupal.apexMenu.menuState.setExpanded(
              el,
              value === 'true',
              COMPONENT_NAME,
            );
          }
        });
      } else if (elements && elements instanceof HTMLElement) {
        Drupal.apexMenu.menuState.setExpanded(
          elements,
          value === 'true',
          COMPONENT_NAME,
        );
      }
    };

    // Function to toggle aria-hidden on the vertical navigation using state manager
    const _setAriaHidden = (el, value) => {
      if (!el || !(el instanceof HTMLElement)) {
        return;
      }

      // Don't set aria-hidden on a parent that contains focusable buttons.
      // Instead, set it only on the menubar content, not the wrapper
      const menubar = el.querySelector('.apex-menu__sidebar, .nav__menubar');
      if (menubar) {
        Drupal.apexMenu.menuState.setHidden(
          menubar,
          value === 'true',
          COMPONENT_NAME,
        );
      } else {
        // Fallback to setting on element itself
        Drupal.apexMenu.menuState.setHidden(
          el,
          value === 'true',
          COMPONENT_NAME,
        );
      }
    };

    // Function to focus the first interactive element in the vertical navigation
    //
    // The panel opens with a `visibility` transition (apex-off-canvas.css),
    // and on the frame the class is added it still computes as hidden, so a
    // focus() there does nothing and focus stays on the opener. Retry on the
    // next frames until the item takes focus, the panel closes, or focus is
    // already somewhere in the panel (a Tab pressed meanwhile wins).
    const focusFirstInteractiveElement = () => {
      const firstInteractiveElement =
        verticalNav.querySelector(firstLevelSelector);
      if (!firstInteractiveElement) {
        return;
      }

      // About one second at 60 frames a second; the transition is 400 ms.
      let framesLeft = 60;
      const tryFocus = () => {
        if (
          !verticalNav.classList.contains('is-toggled') ||
          verticalNav.contains(document.activeElement)
        ) {
          return;
        }
        firstInteractiveElement.focus();
        framesLeft -= 1;
        if (document.activeElement !== firstInteractiveElement && framesLeft) {
          requestAnimationFrame(tryFocus);
        }
      };
      tryFocus();
    };

    // Function to update tabindex of first level menu items using state manager
    const updateTabindex = (isOpen) => {
      Drupal.apexMenu.menuState.updateMenuTabindex(
        verticalNav,
        isOpen,
        COMPONENT_NAME,
      );

      closeBtns().forEach((button) => {
        Drupal.apexMenu.menuState.setTabindex(
          button,
          isOpen ? '0' : '-1',
          COMPONENT_NAME,
        );
      });

      // Clear cache when tabindex changes
      cachedFocusableElements = null;
    };

    // Close one open submenu and hand focus back to its own toggler.
    //
    // Idempotent: a submenu something else already closed is skipped.
    const closeInnermostSubmenu = (submenu) => {
      const toggler = submenu
        .closest('li')
        ?.querySelector(':scope > button.apex-menu__toggler');

      if (submenu.classList.contains('is-toggled')) {
        if (Drupal.apexMenu.menuOperations && toggler) {
          Drupal.apexMenu.menuOperations.closeSubMenu(toggler, submenu);
        } else {
          Drupal.apexMenu.hideSubMenus(submenu, COMPONENT_NAME);
        }
      }

      if (toggler && document.contains(toggler)) {
        toggler.focus();
      }
    };

    // Function to trap focus within the sidebar
    const trapFocus = (event) => {
      // Check both key and code for better support
      const isTab = event.key === 'Tab' || event.code === 'Tab';
      const isEscape =
        event.key === 'Escape' ||
        event.code === 'Escape' ||
        event.keyCode === 27;

      // Only process Tab and Escape keys
      if (!isTab && !isEscape) {
        return;
      }

      // Handle Escape key
      if (isEscape) {
        event.preventDefault();

        // WAI-ARIA: Escape closes the innermost open thing first, and only a
        // second Escape closes the panel. When the key comes from inside an
        // open submenu, close that submenu and leave the panel alone.
        const submenu =
          event.target instanceof Element
            ? event.target.closest('.apex-menu__submenu')
            : null;

        if (submenu && verticalNav.contains(submenu)) {
          closeInnermostSubmenu(submenu);
          return;
        }

        // `sideMenubarToggleNav` is defined below; this call site is an event
        // handler, so it runs long after module init.
        // eslint-disable-next-line no-use-before-define
        sideMenubarToggleNav(false);
        // Return focus to the element that opened the sidebar
        if (lastFocusedElement && document.contains(lastFocusedElement)) {
          lastFocusedElement.focus();
        }
        return;
      }

      // Handle Tab key
      if (isTab) {
        // Rebuilt on every Tab: opening or closing a submenu changes which
        // controls are visible.
        updateFocusableElementsCache();

        const currentIndex = cachedFocusableElements.indexOf(
          document.activeElement,
        );
        let nextIndex;

        if (event.shiftKey) {
          // Shift + Tab
          nextIndex =
            currentIndex > 0
              ? currentIndex - 1
              : cachedFocusableElements.length - 1;
        } else {
          // Tab
          nextIndex =
            currentIndex < cachedFocusableElements.length - 1
              ? currentIndex + 1
              : 0;
        }

        event.preventDefault();
        if (cachedFocusableElements[nextIndex]) {
          cachedFocusableElements[nextIndex].focus();
        }
      }
    };

    const outsideClickListener = (event) => {
      // Check if click is outside the sidebar and not on open button
      if (
        verticalNav &&
        !verticalNav.contains(event.target) &&
        !event.target.closest('.apex-menu__off-canvas-trigger--open')
      ) {
        // As above: handler, helper defined below.
        // eslint-disable-next-line no-use-before-define
        sideMenubarToggleNav(false);
      }
    };

    const sideMenubarToggleNav = (isOpen) => {
      // Another component's operation holding the panel skips this toggle
      // (apex-menu-state-manager.js shouldProceedWithOperation()). Ask
      // before any side effect, so ARIA, tabindex, focus and the document
      // listeners never drift from the panel's real state.
      if (
        Drupal.apexMenu.menuState &&
        !Drupal.apexMenu.menuState.shouldProceedWithOperation(
          verticalNav,
          COMPONENT_NAME,
          isOpen ? 'open' : 'close',
        )
      ) {
        return;
      }

      // Set duration based on open or close
      const duration = isOpen
        ? Drupal.apexMenu.animations.slideDown
        : Drupal.apexMenu.animations.slideUp;

      verticalNav.style.setProperty('--apex-sidebar-speed', `${duration}ms`);

      // Set aria-expanded for buttons (iterate through NodeLists)
      closeBtns().forEach((btn) => {
        if (btn && btn instanceof HTMLElement) {
          Drupal.apexMenu.menuState.setExpanded(btn, isOpen, COMPONENT_NAME);
        }
      });

      openBtns().forEach((btn) => {
        if (btn && btn instanceof HTMLElement) {
          Drupal.apexMenu.menuState.setExpanded(btn, isOpen, COMPONENT_NAME);
        }
      });

      // Update tabindex for first level menu items and close buttons
      updateTabindex(isOpen);

      // Toggle the class for the vertical navigation using state manager if available
      if (isOpen) {
        // Store the element that triggered opening
        lastFocusedElement = document.activeElement;

        // Remove aria-hidden before opening so focus can move inside.
        Drupal.apexMenu.menuState.setHidden(verticalNav, false, COMPONENT_NAME);

        // Use inert attribute if available for better browser support
        Drupal.apexMenu.setInert(verticalNav, false);

        if (Drupal.apexMenu.menuState) {
          // A skipped open must not trap focus in a closed panel.
          if (
            !Drupal.apexMenu.menuState.coordinateMenuOperation(
              'open',
              verticalNav,
              COMPONENT_NAME,
            )
          ) {
            return;
          }
        } else {
          verticalNav.classList.add('is-toggled');
        }

        // Focus the first interactive element after opening the sidebar
        focusFirstInteractiveElement();

        // Add namespaced event listeners only when opening
        eventManager.on(document, 'keydown', 'apex.sidebar.focus', trapFocus);
        eventManager.on(
          document,
          'click',
          'apex.sidebar.outside',
          outsideClickListener,
        );
      } else {
        // Remove focus from any element inside the sidebar before hiding it.
        if (verticalNav.contains(document.activeElement)) {
          document.activeElement.blur();

          // Return focus to the element that opened the sidebar
          if (lastFocusedElement && document.contains(lastFocusedElement)) {
            lastFocusedElement.focus();
          }
        }

        if (Drupal.apexMenu.menuState) {
          // A skipped close must not strip Escape and the focus trap from a
          // panel that is still open.
          if (
            !Drupal.apexMenu.menuState.coordinateMenuOperation(
              'close',
              verticalNav,
              COMPONENT_NAME,
            )
          ) {
            return;
          }
        } else {
          verticalNav.classList.remove('is-toggled');
        }

        const subMenus = verticalNav.querySelectorAll(
          '.apex-menu__sidebar li ul.apex-menu__submenu',
        );
        subMenus?.forEach((subMenu) =>
          Drupal.apexMenu.hideSubMenus(subMenu, COMPONENT_NAME),
        );

        // Remove namespaced event listeners when closing
        eventManager.off(document, 'keydown', 'apex.sidebar.focus');
        eventManager.off(document, 'click', 'apex.sidebar.outside');

        // Clear cache
        cachedFocusableElements = null;

        // Set aria-hidden after removing focus.
        // This prevents the "Blocked aria-hidden" warning
        Drupal.apexMenu.menuState.setHidden(verticalNav, true, COMPONENT_NAME);

        // Use inert attribute if available for better browser support
        Drupal.apexMenu.setInert(verticalNav, true);
      }
    };
    Drupal.apexMenu.sideMenubarToggleNav = sideMenubarToggleNav;

    // Legacy function for backward compatibility
    const addOutsideClickListener = (enable) => {
      if (enable === true && verticalNav.classList.contains('is-toggled')) {
        eventManager.on(
          document,
          'click',
          'apex.sidebar.outside',
          outsideClickListener,
        );
      } else {
        eventManager.off(document, 'click', 'apex.sidebar.outside');
      }
    };

    // Expose the function to the Drupal namespace
    Drupal.apexMenu.addOutsideClickListener = addOutsideClickListener;

    // Close sidebar on bfcache restore (back/forward navigation). The sidebar
    // may be open with focus trap and outside-click listeners when the user
    // navigated away; bfcache restores that stale DOM state. Bound once for
    // the page, so a re-attach cannot stack a second listener.
    window.addEventListener('pageshow', (event) => {
      if (event.persisted && verticalNav.classList.contains('is-toggled')) {
        sideMenubarToggleNav(false);
      }
    });

    Drupal.behaviors.apexPrimarySideMenu = {
      attach(context, _settings) {
        // Trigger buttons can arrive in a fragment of their own (the open
        // button lives in the header, outside the panel), so bind the ones
        // in every attached context, not only when the panel initializes.
        sideMenubarCloseOpen(context);

        // Look for the panel again in every attach: a fragment may bring a
        // new one. once() ignores its context for an Element (core once.js
        // getElements()), so the panel is initialized only when this context
        // holds it, never by an unrelated attach.
        const panel = findPanel(context);
        if (!panel || (context !== panel && !context.contains(panel))) {
          return;
        }

        once('apex-sidebar-init', panel).forEach(() => {
          verticalNav = panel;

          // Ensure the tabindex is always set correctly on load
          if (verticalNav.classList.contains('is-toggled')) {
            updateTabindex(true);
            // If already open on load, add the event listeners
            eventManager.on(
              document,
              'keydown',
              'apex.sidebar.focus',
              trapFocus,
            );
            eventManager.on(
              document,
              'click',
              'apex.sidebar.outside',
              outsideClickListener,
            );
          } else {
            updateTabindex(false);
          }

          // A release ended the focus-visible fallback with the panel, so a
          // re-attach starts it again (a no-op where :focus-visible works).
          if (focusVisibleHandlers.length === 0) {
            initFocusVisible();
          }

          if (Drupal.apexMenu.menuState) {
            Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
              name: 'APEX Sidebar Menu',
              version: '1.0',
            });
          }
        });
      },

      detach(context, settings, trigger) {
        if (trigger !== 'unload') {
          return;
        }

        // An open panel is closed before it is released, so the page is not
        // left with aria-expanded="true" on a trigger outside the context.
        if (
          (context === verticalNav || context.contains(verticalNav)) &&
          verticalNav.classList.contains('is-toggled')
        ) {
          sideMenubarToggleNav(false);
        }

        // Release only the trigger buttons inside the context, with their
        // once() marks, so a re-attach of the panel can bind them again.
        const buttons = context.querySelectorAll(
          '.apex-menu__off-canvas-trigger--close>button, .apex-menu__off-canvas-trigger--open>button',
        );
        buttons.forEach((button) => {
          eventManager.offAll(button, 'apex.sidebar');
          once.remove('apex-sidebar-button', button);
        });

        // Core detaches Ajax, BigPipe and dialog fragments with 'unload' too.
        // The document listeners, the focus-visible fallback and the
        // registration belong to the panel, so they end only when this
        // context holds it.
        if (context !== verticalNav && !context.contains(verticalNav)) {
          return;
        }

        once.remove('apex-sidebar-init', verticalNav);

        // Remove all namespaced event listeners
        eventManager.off(document, 'click', 'apex.sidebar.outside');
        eventManager.off(document, 'keydown', 'apex.sidebar.focus');

        focusVisibleHandlers.forEach(({ event, handler, capture }) => {
          document.removeEventListener(event, handler, capture);
        });
        focusVisibleHandlers = [];

        // Clear cache
        cachedFocusableElements = null;
        lastFocusedElement = null;

        // Unregister from state manager
        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.unregisterComponent(COMPONENT_NAME);
        }
      },
    };
  }
})(Drupal, drupalSettings, once);
