/**
 * @file
 * APEX Menu Mobile - Refactored with State Manager
 *
 * Filename:     apex-menu-mobile.js
 * Website:      https://www.flashwebcenter.com
 * Developer:    Alaa Haddad https://www.alaahaddad.com.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  // Component name for state manager
  const COMPONENT_NAME = 'mobile';

  let currentLayout = Drupal.apexMenu.getLayout();
  let previousLayout = currentLayout;
  const { animations } = Drupal.apexMenu;

  // Register component with state manager
  if (Drupal.apexMenu.menuState) {
    Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
      name: 'APEX Mobile Menu',
      version: '1.0',
    });
  }

  const brNum = Drupal.apexMenu.getBreakpointNumber('mn');

  /**
   * The frame openMobileMenu() queued to lift aria-hidden and inert, per
   * menubar, until it runs.
   *
   * closeMobileMenu() cancels it: a close that lands before that frame (an
   * Escape right after the opening click) would otherwise be undone by it,
   * leaving a collapsed menubar that is neither aria-hidden nor inert.
   *
   * @type {WeakMap<HTMLElement, number>}
   */
  const pendingOpenFrames = new WeakMap();

  /**
   * Cancels the open frame still queued for a menubar, if any.
   * @param {HTMLElement} menubar - The menubar element.
   */
  const cancelPendingOpenFrame = (menubar) => {
    const frameId = menubar ? pendingOpenFrames.get(menubar) : undefined;
    if (frameId !== undefined) {
      cancelAnimationFrame(frameId);
      pendingOpenFrames.delete(menubar);
    }
  };

  /**
   * Gets the current window width using state manager
   * @returns {number} Current window width
   */
  const getCurrentWidth = () => Drupal.apexMenu.menuState.getCurrentWidth();

  /**
   * Updates tabindex of first-level menu items using state manager
   * @param {HTMLElement} menuElement - The menu element
   * @param {string} tabindexValue - The tabindex value to set
   */
  const updateFirstLevelTabindex = (menuElement, tabindexValue) => {
    if (!menuElement) {
      return;
    }
    const isOpen = tabindexValue === '0';
    Drupal.apexMenu.menuState.updateMenuTabindex(
      menuElement.querySelector('ul.apex-menu__responsive'),
      isOpen,
      COMPONENT_NAME,
    );
  };

  /**
   * Updates aria-hidden attribute using state manager
   * @param {HTMLElement} menuElement - The menu element
   * @param {string} hiddenValue - The aria-hidden value
   */
  const updateAriaHidden = (menuElement, hiddenValue) => {
    if (!menuElement) {
      return;
    }

    const currentWidth = getCurrentWidth();

    // Only set aria-hidden on mobile screens.
    // On desktop, the menubar should always be accessible
    if (currentWidth <= brNum) {
      Drupal.apexMenu.menuState.setHidden(
        menuElement,
        hiddenValue === 'true',
        COMPONENT_NAME,
      );
    } else {
      // On desktop, ensure aria-hidden is removed
      Drupal.apexMenu.menuState.setHidden(menuElement, false, COMPONENT_NAME);
    }
  };

  /**
   * Opens the mobile menu with coordinated state
   * @param {string} navTagId - The navigation element ID
   * @return {boolean} FALSE when nothing was opened: wrong width, or
   *   another component's hold kept the menu shut.
   */
  const openMobileMenu = (navTagId) => {
    const currentWidth = getCurrentWidth();

    // Only proceed if on mobile screen
    if (currentWidth > brNum) {
      return false;
    }

    const navigationMenubarClass =
      Drupal.apexMenu.getNavigationMenubarClass(navTagId);
    const subMenuClasses = Drupal.apexMenu.getSubMenuClasses(navTagId);
    const menuElement = document.getElementById(navTagId);

    // Use state manager for coordinated open if available. A skipped open
    // must not slide the menubar down (slideDown() adds is-toggled itself).
    if (
      Drupal.apexMenu.menuState &&
      navigationMenubarClass &&
      !Drupal.apexMenu.menuState.coordinateMenuOperation(
        'open',
        navigationMenubarClass,
        COMPONENT_NAME,
      )
    ) {
      return false;
    }

    subMenuClasses?.forEach((subMenu) => {
      Drupal.apexMenu.hideSubMenus(subMenu, COMPONENT_NAME);
      Drupal.apexMenu.revertIcons(navTagId);
    });

    // Calculate duration based on menu items (always small screen for mobile).
    const duration = Drupal.apexMenu.calculateDuration
      ? Drupal.apexMenu.calculateDuration(navigationMenubarClass, false)
      : animations.slideDown;

    // Start animation first
    Drupal.apexMenu.slideDown(
      navigationMenubarClass,
      duration,
      'block',
      COMPONENT_NAME,
    );

    // Update ARIA AFTER animation starts (next frame). closeMobileMenu()
    // cancels this frame if the menu closes before it runs.
    cancelPendingOpenFrame(navigationMenubarClass);
    const frameId = requestAnimationFrame(() => {
      pendingOpenFrames.delete(navigationMenubarClass);
      if (navigationMenubarClass) {
        Drupal.apexMenu.menuState.setHidden(
          navigationMenubarClass,
          false,
          COMPONENT_NAME,
        );
        Drupal.apexMenu.setInert(navigationMenubarClass, false);
      }

      if (menuElement) {
        updateFirstLevelTabindex(menuElement, '0');
      }
    });
    if (navigationMenubarClass) {
      pendingOpenFrames.set(navigationMenubarClass, frameId);
    }

    return true;
  };

  /**
   * Closes the mobile menu with coordinated state
   * @param {string} navTagId - The navigation element ID
   * @return {boolean} FALSE when nothing was closed: wrong width, or
   *   another component's hold kept the menu open.
   */
  const closeMobileMenu = (navTagId) => {
    const currentWidth = getCurrentWidth();

    // Only proceed if on mobile screen
    if (currentWidth > brNum) {
      return false;
    }

    const navigationMenubarClass =
      Drupal.apexMenu.getNavigationMenubarClass(navTagId);
    const subMenuClasses = Drupal.apexMenu.getSubMenuClasses(navTagId);
    const menuElement = document.getElementById(navTagId);

    // Use state manager for coordinated close if available. A skipped close
    // must not blur focus, hide submenus or slide up a menu still open.
    if (
      Drupal.apexMenu.menuState &&
      navigationMenubarClass &&
      !Drupal.apexMenu.menuState.coordinateMenuOperation(
        'close',
        navigationMenubarClass,
        COMPONENT_NAME,
      )
    ) {
      return false;
    }

    // An open frame still queued would lift aria-hidden and inert after this
    // close set them.
    cancelPendingOpenFrame(navigationMenubarClass);

    // Remove focus from any element inside the menu before hiding it.
    if (
      navigationMenubarClass &&
      navigationMenubarClass.contains(document.activeElement)
    ) {
      document.activeElement.blur();

      // Return focus to this menu's own hamburger, the one that opened it,
      // not the first hamburger on the page.
      const hamburgerButton = menuElement?.querySelector(
        '.apex-menu__mobile button',
      );
      if (hamburgerButton && document.contains(hamburgerButton)) {
        hamburgerButton.focus();
      }
    }

    subMenuClasses?.forEach((subMenu) => {
      // Remove focus from submenus too
      if (subMenu.contains(document.activeElement)) {
        document.activeElement.blur();
      }
      Drupal.apexMenu.hideSubMenus(subMenu, COMPONENT_NAME);
      Drupal.apexMenu.revertIcons(navTagId);

      // Set inert if available
      Drupal.apexMenu.setInert(subMenu, true);
    });

    // Calculate duration based on menu items (always small screen for mobile).
    const duration = Drupal.apexMenu.calculateDuration
      ? Drupal.apexMenu.calculateDuration(navigationMenubarClass, false)
      : animations.slideUp;

    Drupal.apexMenu.slideUp(navigationMenubarClass, duration, COMPONENT_NAME);

    // Set aria-hidden AND inert on menubar ONLY (not on nav)
    if (navigationMenubarClass) {
      Drupal.apexMenu.menuState.setHidden(
        navigationMenubarClass,
        true,
        COMPONENT_NAME,
      );
      Drupal.apexMenu.setInert(navigationMenubarClass, true);
    }

    if (menuElement) {
      // Don't touch nav element - hamburger is inside it!
      updateFirstLevelTabindex(menuElement, '-1');
    }

    return true;
  };

  /**
   * Gets mobile navigation type information
   * @param {HTMLElement} hamburgerIcon - The hamburger icon element
   * @returns {Array} Array containing [hamburgerIconChild, navTagId, menuElement]
   */
  const getMobileNavType = (hamburgerIcon) => {
    if (!hamburgerIcon || !(hamburgerIcon instanceof HTMLElement)) {
      return [null, null, null];
    }

    const hamburgerIconChild = hamburgerIcon;
    const navElement = hamburgerIcon.closest('nav');

    if (!navElement) {
      return [hamburgerIconChild, null, null];
    }

    const navTagId = navElement.id;

    if (!navTagId) {
      return [hamburgerIconChild, null, null];
    }

    const menuElement = document.getElementById(navTagId);

    return [hamburgerIconChild, navTagId, menuElement];
  };

  /**
   * Handles hamburger icon click with state coordination
   * @param {HTMLElement} hamburgerIcon - The hamburger icon element
   */
  const hamburgerIconIsClicked = (hamburgerIcon) => {
    if (!hamburgerIcon) {
      return;
    }

    const currentWidth = getCurrentWidth();

    // Only allow hamburger interaction on mobile screens
    if (currentWidth > brNum) {
      return;
    }

    const [hamburgerIconChild, navTagId] = getMobileNavType(hamburgerIcon);

    if (!navTagId) {
      return;
    }

    // Safely escape the ID for querySelector
    const escapedNavId = Drupal.apexMenu.escapeSelector(navTagId);
    if (!escapedNavId) {
      return;
    }

    // Get menu state - prefer state manager if available
    const navigationMenubar = document.querySelector(
      `#${escapedNavId} .apex-menu__menubar`,
    );
    if (!navigationMenubar) {
      return;
    }

    let isOpen = false;
    if (Drupal.apexMenu.menuState) {
      ({ isOpen } = Drupal.apexMenu.menuState.getMenuState(navigationMenubar));
    } else {
      isOpen = navigationMenubar.classList.contains('is-toggled');
    }

    // The button follows the menu: when another component's hold skipped the
    // operation, the button keeps announcing the state the menu still has.
    if (!isOpen) {
      if (!openMobileMenu(navTagId)) {
        return;
      }
      if (hamburgerIconChild) {
        Drupal.apexMenu.menuState.setExpanded(
          hamburgerIconChild,
          true,
          COMPONENT_NAME,
        );
      }
      hamburgerIcon.classList.add('is-toggled');
    } else {
      if (!closeMobileMenu(navTagId)) {
        return;
      }
      if (hamburgerIconChild) {
        Drupal.apexMenu.menuState.setExpanded(
          hamburgerIconChild,
          false,
          COMPONENT_NAME,
        );
      }
      hamburgerIcon.classList.remove('is-toggled');
    }
  };

  /**
   * Closes an open hamburger panel at once, for a key press.
   *
   * apex-menu.js closeMobileOnEscape() calls this instead of
   * hamburger.click(): the click handler goes through clickedHandler(), which
   * drops clicks for clickDelay after the last menu click, so an Escape soon
   * after opening moved focus to the hamburger and left the panel open.
   *
   * @param {HTMLElement} hamburgerIcon - The panel's hamburger button.
   */
  Drupal.apexMenu.closeMobilePanel = (hamburgerIcon) => {
    if (hamburgerIcon?.getAttribute('aria-expanded') === 'true') {
      hamburgerIconIsClicked(hamburgerIcon);
    }
  };

  /**
   * Adds aria-controls attribute to button
   * @param {HTMLElement} hamburgerIcon - The hamburger icon element
   */
  const addAriaControlToButton = (hamburgerIcon) => {
    if (!hamburgerIcon) {
      return;
    }

    const [hamburgerIconChild, navTagId] = getMobileNavType(hamburgerIcon);

    if (!navTagId || !hamburgerIconChild) {
      return;
    }

    // Safely escape the ID
    const escapedNavId = Drupal.apexMenu.escapeSelector(navTagId);
    if (!escapedNavId) {
      return;
    }

    const responsiveNav = document.querySelector(
      `#${escapedNavId} .apex-menu__responsive`,
    );

    if (!responsiveNav) {
      return;
    }

    const ariaControl = responsiveNav.getAttribute('id');

    if (ariaControl) {
      const currentWidth = getCurrentWidth();

      if (currentWidth <= brNum) {
        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.setAriaAttribute(
            hamburgerIconChild,
            'aria-controls',
            ariaControl,
            COMPONENT_NAME,
          );
        } else {
          hamburgerIconChild.setAttribute('aria-controls', ariaControl);
        }
      } else {
        hamburgerIconChild.removeAttribute('aria-controls');
      }
    }
  };

  /**
   * Updates hamburger button tabindex based on screen size
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   */
  const updateHamburgerTabindex = (hamburgerIcons) => {
    const currentWidth = getCurrentWidth();
    hamburgerIcons.forEach((button) => {
      Drupal.apexMenu.menuState.setTabindex(
        button,
        currentWidth <= brNum ? '0' : '-1',
        COMPONENT_NAME,
      );
    });
  };
  /**
   * Updates tabindex for large screens
   */
  const updateTabindexForLargeScreens = () => {
    const currentWidth = getCurrentWidth();

    if (currentWidth > brNum) {
      const menuElement = document.querySelector('.apex-menu__responsive');
      if (menuElement) {
        updateFirstLevelTabindex(menuElement, '0');
        updateAriaHidden(menuElement, 'false');

        // Remove inert attribute on large screens
        const menubar = menuElement.querySelector('.apex-menu__menubar');
        if (menubar) {
          Drupal.apexMenu.setInert(menubar, false);
        }

        // Remove inert from all submenus
        const submenus = menuElement.querySelectorAll('.apex-menu__submenu');
        submenus.forEach((submenu) => {
          Drupal.apexMenu.setInert(submenu, false);
        });
      }
    }
  };

  /**
   * Closes menu on resize
   * @param {HTMLElement} hamburgerIcon - The hamburger icon element
   */
  const closeOnResize = (hamburgerIcon) => {
    const [hamburgerIconChild, navTagId] = getMobileNavType(hamburgerIcon);

    if (!navTagId) {
      return;
    }

    if (hamburgerIconChild) {
      Drupal.apexMenu.menuState.setExpanded(
        hamburgerIconChild,
        false,
        COMPONENT_NAME,
      );
    }

    hamburgerIcon.classList.remove('is-toggled');
    closeMobileMenu(navTagId);
  };

  /**
   * Resets all menus on resize
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   */
  const resetMenusOnResize = (hamburgerIcons) => {
    hamburgerIcons?.forEach((hamburgerIcon) => {
      closeOnResize(hamburgerIcon);
    });
  };

  /**
   * Processes hamburger icons to add aria controls
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   */
  function processHamburgerIcons(hamburgerIcons) {
    hamburgerIcons.forEach((hamburgerIcon) => {
      addAriaControlToButton(hamburgerIcon);
    });
  }

  /**
   * Updates all menu states (consolidates common operations)
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   */
  function updateMenuStates(hamburgerIcons) {
    processHamburgerIcons(hamburgerIcons);
    updateHamburgerTabindex(hamburgerIcons);
    updateTabindexForLargeScreens();
  }

  /**
   * Creates resize handler
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   * @returns {Function} Resize handler
   */
  function createResizeHandler(hamburgerIcons) {
    return (screenInfo) => {
      currentLayout = Drupal.apexMenu.getLayout();

      // Use screenInfo from state manager if available
      const isSmallScreen = screenInfo
        ? screenInfo.isSmallScreen
        : getCurrentWidth() <= brNum;

      if (isSmallScreen && previousLayout !== currentLayout) {
        resetMenusOnResize(hamburgerIcons);
      }
      // Track the layout on every resize, large screens included. Updated
      // only on small screens, small -> large -> small looked like no change,
      // so the hamburger kept its open (X) state while apex-menu.js closed
      // the menu itself.
      previousLayout = currentLayout;

      // If resizing to large screen, ensure inert is removed
      if (!isSmallScreen) {
        document
          .querySelectorAll('.apex-menu__menubar, .apex-menu__submenu')
          .forEach((element) => {
            Drupal.apexMenu.setInert(element, false);
          });
      }

      updateMenuStates(hamburgerIcons);
    };
  }

  const clickHandlers = new WeakMap();

  /**
   * Hamburger buttons attach() has wired and detach() has not released.
   *
   * The resize handler and the listener-cleanup observers serve every
   * hamburger on the page, so the resize handler reads this live set and
   * detach() tears the shared resources down only when the last hamburger
   * leaves it.
   *
   * @type {Set<HTMLElement>}
   */
  const hamburgers = new Set();

  /**
   * Listener-cleanup observers, one per initHamburgerMenu() call.
   *
   * @type {Set<MutationObserver>}
   */
  const cleanupObservers = new Set();

  /**
   * Closes an open hamburger panel on an Escape no menu answered.
   *
   * apex-menu.js closeMobileOnEscape() answers Escape inside the <nav> and
   * stops it there. An Escape pressed with focus outside the menu (the page
   * body, the content) reaches the document, where nothing closed the open
   * panel. Bound while a hamburger is wired and removed with the last one,
   * the pattern of apex-menu-basic.js.
   *
   * @param {KeyboardEvent} event - The keydown.
   */
  const onDocumentEscape = (event) => {
    if (
      event.key !== 'Escape' ||
      event.defaultPrevented ||
      getCurrentWidth() > brNum
    ) {
      return;
    }

    let closed = null;
    hamburgers.forEach((hamburgerIcon) => {
      if (
        hamburgerIcon.isConnected &&
        hamburgerIcon.getAttribute('aria-expanded') === 'true'
      ) {
        Drupal.apexMenu.closeMobilePanel(hamburgerIcon);
        // A hold from another component can keep the panel open; focus moves
        // only to a hamburger whose panel actually closed.
        if (hamburgerIcon.getAttribute('aria-expanded') !== 'true') {
          closed = hamburgerIcon;
        }
      }
    });

    if (closed) {
      event.preventDefault();
      closed.focus();
    }
  };

  /**
   * Initializes hamburger menu functionality
   * @param {NodeList|Array} hamburgerIcons - Collection of hamburger icons
   */
  function initHamburgerMenu(hamburgerIcons) {
    // Add click handlers
    hamburgerIcons.forEach((hamburgerIcon) => {
      const handler = () => {
        Drupal.apexMenu.clickedHandler(() => {
          hamburgerIconIsClicked(hamburgerIcon);
        });
      };
      clickHandlers.set(hamburgerIcon, handler);
      hamburgerIcon.addEventListener('click', handler);
      hamburgers.add(hamburgerIcon);
    });

    // One document Escape listener serves every hamburger; detach() removes
    // it with the last one, so a re-attach binds it again here.
    if (once('apex-hamburger-escape', document.documentElement).length) {
      document.addEventListener('keydown', onDocumentEscape);
    }

    // Initial setup
    updateMenuStates(hamburgerIcons);

    if (Drupal.apexMenu.menuState) {
      // Registered again here because the last hamburger out unregisters it;
      // registering twice is a Set add.
      Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
        name: 'APEX Mobile Menu',
        version: '1.0',
      });
      // One handler for every hamburger on the page: it reads the live set,
      // so a later attach() replacing it does not orphan earlier hamburgers.
      Drupal.apexMenu.menuState.addResizeHandler(
        COMPONENT_NAME,
        createResizeHandler(hamburgers),
        250,
      );
    } else if (!Drupal.apexMenu._mobileResizeHandler) {
      let resizeTimer;
      const onResize = () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
          createResizeHandler(hamburgers)();
        }, 250);
      };
      window.addEventListener('resize', onResize);
      Drupal.apexMenu._mobileResizeHandler = onResize;
    }
    // Set up automatic cleanup for removed elements
    const cleanupObserver = Drupal.apexMenu.setupListenerCleanup(clickHandlers);
    if (cleanupObserver) {
      cleanupObservers.add(cleanupObserver);
    }
  }

  Drupal.behaviors.apexMenuMobile = {
    attach(context) {
      // Try once via Drupal context
      const hamburgerIcons = once(
        'apex-hamburger-init',
        '.apex-menu__mobile button',
        context,
      );

      if (hamburgerIcons.length > 0) {
        initHamburgerMenu(hamburgerIcons);

        // Close mobile menus on bfcache restore (back/forward navigation).
        // A menu may be open with aria-expanded and is-toggled state when
        // the user navigated away; bfcache restores that stale DOM state.
        // One listener per page, reading the live set, so a later attach
        // neither stacks a second listener nor misses its own hamburgers.
        if (once('apex-hamburger-bfcache', document.documentElement).length) {
          window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
              resetMenusOnResize(hamburgers);
            }
          });
        }
      } else if (
        document.readyState !== 'complete' &&
        once('apex-hamburger-late-init-wait', document.documentElement).length
      ) {
        // Retry after full page load in case the menu was injected late
        // (e.g. Admin Toolbar). Bound once per page and only while load is
        // still ahead: after load the listener could never run. Hamburgers
        // attach() already wired are skipped, or they would get a second
        // click handler that detach() can no longer remove.
        window.addEventListener(
          'load',
          () => {
            const fallbackIcons = once(
              'apex-hamburger-late-init',
              Array.from(
                document.querySelectorAll('.apex-menu__mobile button'),
              ).filter((icon) => !hamburgers.has(icon)),
            );
            if (fallbackIcons.length > 0) {
              initHamburgerMenu(fallbackIcons);
            }
          },
          { once: true },
        );
      }
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Release only the hamburgers inside the context: core detaches Ajax,
      // BigPipe and dialog fragments with 'unload' too (drupal.js defaults the
      // trigger). Removing the marks lets a re-attach wire them again.
      const released = once
        .remove('apex-hamburger-init', '.apex-menu__mobile button', context)
        .concat(
          once.remove(
            'apex-hamburger-late-init',
            '.apex-menu__mobile button',
            context,
          ),
        );

      released.forEach((icon) => {
        const handler = clickHandlers.get(icon);
        if (handler) {
          icon.removeEventListener('click', handler);
          clickHandlers.delete(icon);
        }
        hamburgers.delete(icon);
      });

      // The resize handling, the observers and the component registration
      // serve every hamburger, so they end only when this detach released
      // the last one.
      if (released.length > 0 && hamburgers.size === 0) {
        cleanupObservers.forEach((observer) => observer.disconnect());
        cleanupObservers.clear();

        if (
          once.remove('apex-hamburger-escape', document.documentElement)
            .length > 0
        ) {
          document.removeEventListener('keydown', onDocumentEscape);
        }

        if (Drupal.apexMenu._mobileResizeHandler) {
          window.removeEventListener(
            'resize',
            Drupal.apexMenu._mobileResizeHandler,
          );
          delete Drupal.apexMenu._mobileResizeHandler;
        }

        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.unregisterComponent(COMPONENT_NAME);
        }
      }
    },
  };
})(Drupal, drupalSettings, once);
