/**
 * @file
 * APEX Menu State Manager - Centralized state and conflict resolution
 *
 * This module provides centralized state management and coordination
 * between different APEX menu components to prevent conflicts.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings) => {
  // Initialize APEX namespace if not exists
  Drupal.apexMenu = Drupal.apexMenu || {};

  // Add early JavaScript detection class
  // This runs immediately when the state manager loads
  try {
    if (document.documentElement) {
      document.documentElement.classList.add('apex-state-manager__loaded');
      document.documentElement.classList.remove('no-js');
    }
  } catch (_e) {
    // State manager class could not be set; non-critical.
  }

  /**
   * Centralized State Manager for APEX Menus
   */
  Drupal.apexMenu.menuState = {
    // Track active components
    activeComponents: new Set(),

    // Track resize handlers
    resizeHandlers: new Map(),
    resizeTimeout: null,
    resizeObserver: null,

    // Track ARIA states - Use WeakMap for automatic cleanup when elements are removed
    ariaStates: new WeakMap(),
    ariaStateKeys: new Map(), // Track keys for validation

    // Track tabindex states - Use WeakMap for automatic cleanup
    tabindexStates: new WeakMap(),
    tabindexStateKeys: new Map(), // Track keys for validation

    activeOperations: new Map(),

    // Screen size cache
    screenSize: {
      width: 0,
      breakpoint: null,
      isSmallScreen: false,
    },

    /**
     * Safe execution wrapper with error handling
     */
    safeExecute(operation, _context = 'Unknown', fallback = null) {
      try {
        return operation();
      } catch (_error) {
        return fallback;
      }
    },

    /**
     * Safe selector builder with CSS.escape
     */
    buildSafeSelector(id, additionalSelector = '') {
      if (!id) {
        return null;
      }

      const escapedId = Drupal.apexMenu.escapeSelector(id);
      if (!escapedId) {
        return null;
      }

      return `#${escapedId}${additionalSelector}`;
    },

    /**
     * Register a component
     */
    registerComponent(componentName, _component) {
      this.activeComponents.add(componentName);
    },

    /**
     * Unregister a component
     */
    unregisterComponent(componentName) {
      this.activeComponents.delete(componentName);
      this.resizeHandlers.delete(componentName);
    },

    /**
     * Get current width (single source of truth)
     */
    getCurrentWidth() {
      return (
        window.innerWidth ||
        document.documentElement.clientWidth ||
        document.body.clientWidth ||
        0
      );
    },

    /**
     * Update screen size cache
     */
    updateScreenSize() {
      this.screenSize.width = this.getCurrentWidth();
      this.screenSize.breakpoint = Drupal.apexMenu.getBreakpointNumber('mn');
      this.screenSize.isSmallScreen =
        this.screenSize.width <= this.screenSize.breakpoint;
    },

    /**
     * Initialize ResizeObserver for more efficient resize detection
     * Falls back to window resize events if not supported
     */
    initResizeObserver() {
      // Check if ResizeObserver is available
      if (typeof ResizeObserver === 'undefined') {
        return false;
      }

      const pageWrapper = document.querySelector('.apex-page, body');
      if (!pageWrapper) {
        return false;
      }

      // Create ResizeObserver
      this.resizeObserver = new ResizeObserver((_entries) => {
        clearTimeout(this.resizeTimeout);
        this.resizeTimeout = setTimeout(() => {
          this.updateScreenSize();

          // Call all registered handlers
          this.resizeHandlers.forEach(({ handler }) => {
            try {
              handler(this.screenSize);
            } catch (_error) {
              // Handler failed silently; other handlers continue.
            }
          });
        }, 150);
      });

      // Start observing
      this.resizeObserver.observe(pageWrapper);

      return true;
    },

    /**
     * Add resize handler with deduplication
     * Uses ResizeObserver if available, falls back to window resize events
     */
    addResizeHandler(componentName, handler, delay = 250) {
      this.resizeHandlers.set(componentName, { handler, delay });

      // Try to use ResizeObserver first (more efficient)
      if (!this.resizeObserver) {
        const observerInitialized = this.initResizeObserver();

        // If ResizeObserver initialized successfully, we're done
        if (observerInitialized) {
          return;
        }
      }

      // Fallback: Use traditional window resize events
      // Remove existing global handler
      if (this.globalResizeHandler) {
        window.removeEventListener('resize', this.globalResizeHandler);
      }

      // Create new debounced global handler
      this.globalResizeHandler = () => {
        clearTimeout(this.resizeTimeout);
        this.resizeTimeout = setTimeout(
          () => {
            this.updateScreenSize();

            // Call all registered handlers
            this.resizeHandlers.forEach(({ handler }) => {
              try {
                handler(this.screenSize);
              } catch (_error) {
                // Handler failed silently; other handlers continue.
              }
            });
          },
          Math.max(
            ...Array.from(this.resizeHandlers.values()).map((h) => h.delay),
          ),
        );
      };

      window.addEventListener('resize', this.globalResizeHandler);
    },

    /**
     * Set ARIA attribute with conflict resolution
     * Uses WeakMap for automatic cleanup when elements are removed from DOM
     */
    setAriaAttribute(element, attribute, value, componentName) {
      if (!element || !(element instanceof HTMLElement)) {
        return;
      }

      // Get or create state object for this element
      let elementStates = this.ariaStates.get(element);
      if (!elementStates) {
        elementStates = {};
        this.ariaStates.set(element, elementStates);
      }

      // Set the attribute and track ownership
      element.setAttribute(attribute, value);
      elementStates[attribute] = componentName;

      // Track for validation (using unique key)
      const key = `${attribute}_${element.id || `elem_${Date.now()}_${Math.random()}`}`;
      this.ariaStateKeys.set(key, {
        element,
        attribute,
        component: componentName,
        timestamp: Date.now(),
      });

      // Notify other components of the change
      this.notifyAriaChange(element, attribute, value, componentName);
    },

    /**
     * Simplified ARIA expanded helper
     */
    setExpanded(element, isExpanded, componentName = 'unknown') {
      this.setAriaAttribute(
        element,
        'aria-expanded',
        isExpanded ? 'true' : 'false',
        componentName,
      );
    },

    /**
     * Simplified ARIA hidden helper
     */
    setHidden(element, isHidden, componentName = 'unknown') {
      this.setAriaAttribute(
        element,
        'aria-hidden',
        isHidden ? 'true' : 'false',
        componentName,
      );
    },

    /**
     * Set tabindex with conflict resolution
     * Uses WeakMap for automatic cleanup
     */
    setTabindex(element, value, componentName) {
      if (!element || !(element instanceof HTMLElement)) {
        return;
      }

      // Get or create state object for this element
      const elementState = this.tabindexStates.get(element);

      // Priority rules
      const priorities = {
        keyboard: 3, // Keyboard navigation has highest priority
        mobile: 2,
        sidebar: 2,
        default: 1,
      };

      const newPriority = priorities[componentName] || 1;

      if (elementState) {
        const currentPriority = priorities[elementState.component] || 1;

        // Only update if new component has equal or higher priority
        if (newPriority < currentPriority) {
          return;
        }
      }

      // Set tabindex and track state
      element.setAttribute('tabindex', value);
      this.tabindexStates.set(element, {
        component: componentName,
        value,
        timestamp: Date.now(),
      });

      // Track for validation
      const key = element.id || `elem_${Date.now()}_${Math.random()}`;
      this.tabindexStateKeys.set(key, {
        element,
        component: componentName,
        timestamp: Date.now(),
      });
    },

    /**
     * Unified menu tabindex helper
     */
    updateMenuTabindex(container, isOpen, componentName = 'unknown') {
      if (!container) {
        return;
      }

      const items = container.querySelectorAll(
        ':scope > li > a, :scope > li > button',
      );
      items.forEach((item) => {
        this.setTabindex(item, isOpen ? '0' : '-1', componentName);
      });
    },

    /**
     * Unified hide submenu helper
     */
    hideSubmenu(subMenu, componentName = 'unknown') {
      if (!subMenu) {
        return;
      }

      Drupal.apexMenu.slideUp(
        subMenu,
        Drupal.apexMenu.animations.slideUp,
        componentName,
      );
      this.setHidden(subMenu, true, componentName);

      const toggler = subMenu.previousElementSibling;
      if (toggler?.classList.contains('apex-menu__toggler')) {
        this.setExpanded(toggler, false, componentName);
      }
    },

    /**
     * Notify components of ARIA changes
     */
    notifyAriaChange(element, attribute, value, changedBy) {
      // Dispatch custom event for other components to listen to
      element.dispatchEvent(
        new CustomEvent('apex-aria-change', {
          detail: { attribute, value, changedBy },
          bubbles: true,
        }),
      );
    },

    /**
     * Get consistent menu state
     */
    getMenuState(menuElement) {
      const isOpen = menuElement.classList.contains('is-toggled');
      const ariaExpanded = menuElement.getAttribute('aria-expanded') === 'true';
      const ariaHidden = menuElement.getAttribute('aria-hidden') === 'false';

      // Resolve conflicts - classList.is-toggled is source of truth
      if (isOpen !== ariaExpanded || isOpen === ariaHidden) {
        this.setAriaAttribute(
          menuElement,
          'aria-expanded',
          isOpen ? 'true' : 'false',
          'state-resolver',
        );
        this.setAriaAttribute(
          menuElement,
          'aria-hidden',
          isOpen ? 'false' : 'true',
          'state-resolver',
        );
      }

      return { isOpen, ariaExpanded: isOpen, ariaHidden: !isOpen };
    },

    shouldProceedWithOperation(menuElement, componentName, _operation) {
      const menuId = menuElement.id || menuElement.className;
      const activeOp = this.activeOperations.get(menuId);

      // A component never blocks itself: its own open-then-close is the
      // user's input, in order, so the latest one wins. The lock arbitrates
      // between components.
      if (!activeOp || activeOp.component === componentName) {
        return true;
      }

      // Priority rules (keyboard has highest priority when enabled)
      const priorities = {
        keyboard: 4,
        mobile: 3,
        sidebar: 2,
        scripts: 1,
        main: 1,
        repositions: 1,
      };

      const currentPriority = priorities[activeOp.component] || 1;
      const newPriority = priorities[componentName] || 1;

      // Higher priority can interrupt, equal priority must wait
      return newPriority > currentPriority;
    },

    /**
     * Coordinate menu operations.
     *
     * @return {boolean}
     *   TRUE when the operation ran, FALSE when another component's
     *   operation of equal or higher priority holds the menu. A caller must
     *   skip its own side effects on FALSE, or its state drifts from the
     *   menu's.
     */
    coordinateMenuOperation(operation, menuElement, componentName) {
      if (
        !this.shouldProceedWithOperation(menuElement, componentName, operation)
      ) {
        return false;
      }

      const menuId = menuElement.id || menuElement.className;
      const entry = {
        component: componentName,
        operation,
        timestamp: Date.now(),
      };
      this.activeOperations.set(menuId, entry);

      const operations = {
        open: () => {
          menuElement.classList.add('is-toggled');
          this.setAriaAttribute(
            menuElement,
            'aria-expanded',
            'true',
            componentName,
          );
          this.setAriaAttribute(
            menuElement,
            'aria-hidden',
            'false',
            componentName,
          );
        },
        close: () => {
          menuElement.classList.remove('is-toggled');
          this.setAriaAttribute(
            menuElement,
            'aria-expanded',
            'false',
            componentName,
          );
          this.setAriaAttribute(
            menuElement,
            'aria-hidden',
            'true',
            componentName,
          );
        },
        toggle: () => {
          const { isOpen } = this.getMenuState(menuElement);
          this.coordinateMenuOperation(
            isOpen ? 'close' : 'open',
            menuElement,
            componentName,
          );
        },
      };

      if (operations[operation]) {
        operations[operation]();
      }

      // Clear operation after completion, unless a newer operation has
      // taken the menu since: this timer owns only the entry it captured.
      setTimeout(() => {
        if (this.activeOperations.get(menuId) === entry) {
          this.activeOperations.delete(menuId);
        }
      }, 50);

      return true;
    },

    /**
     * Validate and repair inconsistent states
     * Cleans up orphaned states and detects conflicts
     */
    validateState() {
      const issues = [];

      // Check ariaStateKeys for orphaned elements
      this.ariaStateKeys.forEach((data, key) => {
        const { element, attribute, component } = data;

        if (!element || !document.contains(element)) {
          issues.push(
            `Orphaned ARIA state: ${attribute} (component: ${component})`,
          );
          this.ariaStateKeys.delete(key);
        }
      });

      // Check tabindexStateKeys for orphaned elements only
      // Note: We don't check for "stale" tabindex states because tabindex values
      // are persistent and don't expire - they only become invalid when the element
      // is removed from the DOM
      this.tabindexStateKeys.forEach((data, key) => {
        const { element, component } = data;

        if (!element || !document.contains(element)) {
          issues.push(`Orphaned tabindex state (component: ${component})`);
          this.tabindexStateKeys.delete(key);
        }
      });

      // Check for stale active operations
      this.activeOperations.forEach((operation, menuId) => {
        const age = Date.now() - operation.timestamp;

        if (age > 5000) {
          issues.push(
            `Stale operation: ${operation.operation} on ${menuId} (age: ${Math.round(age / 1000)}s, component: ${operation.component})`,
          );
          this.activeOperations.delete(menuId);
        }
      });

      // Issues are returned to the caller for handling.

      return issues.length === 0;
    },
  };

  // Initialize screen size
  Drupal.apexMenu.menuState.updateScreenSize();

  // Expose utility functions through state manager for consistency
  Drupal.apexMenu.getCurrentWidth = () =>
    Drupal.apexMenu.menuState.getCurrentWidth();

  // Override potentially conflicting functions
  const originalHideSubMenus = Drupal.apexMenu.hideSubMenus;
  Drupal.apexMenu.hideSubMenus = (submenu, componentName = 'unknown') => {
    if (originalHideSubMenus) {
      originalHideSubMenus(submenu);
    }
    Drupal.apexMenu.menuState.coordinateMenuOperation(
      'close',
      submenu,
      componentName,
    );
  };

  // No pagehide/beforeunload teardown. A discarded document frees the
  // observer, timers and listeners itself, and a document kept in the
  // back/forward cache must keep them: behaviors do not re-attach on a
  // bfcache restore, so a cleared registry would never be rebuilt.
  // Pinned by MenuStateSurvivesBfcacheTest and
  // PageTeardownHasRestorePathDriftTest.

  // Periodic state validation in debug mode.
  // Console usage is intentional here: this block only runs when debug is enabled.
  if (drupalSettings?.apexMenu?.debug) {
    // Run validation every 30 seconds in debug mode
    Drupal.apexMenu.menuState._validationInterval = setInterval(() => {
      Drupal.apexMenu.menuState.validateState();
    }, 30000);

    // Expose validation function for manual testing
    window.apexValidateState = () => Drupal.apexMenu.menuState.validateState();
  }
})(Drupal, drupalSettings);
