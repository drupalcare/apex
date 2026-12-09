/**
 * @file
 * Contains utility functions for APEX APEX Menu module.
 *
 * Menu-specific utilities, so the menu module is independent of the APEX theme.
 *
 * Filename: apex-menu-utils.js
 * Website: https://www.flashwebcenter.com
 * Developer: Alaa Haddad https://www.alaahaddad.com.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  /**
   * APEX Menu helper functions namespace.
   *
   * @namespace
   */
  Drupal.apexMenu = Drupal.apexMenu || {};

  /**
   * Safely escapes CSS selectors with IE11 fallback
   */
  Drupal.apexMenu.escapeSelector = (str) => {
    if (!str) {
      return '';
    }

    if (typeof CSS !== 'undefined' && CSS.escape) {
      try {
        return CSS.escape(str);
      } catch (_e) {
        // Fallback below.
      }
    }

    // Fallback for IE11 and edge cases
    return str.replace(/[!"#$%&'()*+,./:;<=>?@[\\\]^`{|}~]/g, '\\$&');
  };

  /**
   * Animation queue with automatic cleanup
   */
  Drupal.apexMenu.animationQueue = (() => {
    const queue = new Map();
    const cleanupHandlers = new Map();

    const add = (elementKey, type, duration) => {
      queue.set(elementKey, type);

      // Auto-cleanup after duration + buffer
      const timeoutId = setTimeout(() => {
        queue.delete(elementKey);
        cleanupHandlers.delete(elementKey);
      }, duration + 100);

      // Cleanup on page navigation
      const cleanup = () => {
        clearTimeout(timeoutId);
        queue.delete(elementKey);
        cleanupHandlers.delete(elementKey);
      };

      cleanupHandlers.set(elementKey, cleanup);
      window.addEventListener('pagehide', cleanup, { once: true });

      return cleanup;
    };

    const has = (elementKey) => queue.has(elementKey);

    const clear = (elementKey) => {
      const cleanup = cleanupHandlers.get(elementKey);
      if (cleanup) {
        cleanup();
      }
    };

    const clearAll = () => {
      cleanupHandlers.forEach((cleanup) => cleanup());
      queue.clear();
      cleanupHandlers.clear();
    };

    return { add, has, clear, clearAll };
  })();

  /**
   * Observes DOM mutations and cleans up orphaned event listeners
   */
  Drupal.apexMenu.setupListenerCleanup = (handlerMap) => {
    if (!handlerMap || typeof MutationObserver === 'undefined') {
      return null;
    }

    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.removedNodes.forEach((node) => {
          if (node.nodeType === 1 && node.querySelectorAll) {
            // Clean up event listeners on removed elements
            const buttons = node.querySelectorAll('.apex-menu__toggler');
            buttons.forEach((btn) => {
              const handler = handlerMap.get(btn);
              if (handler) {
                btn.removeEventListener('click', handler);
                handlerMap.delete(btn);
              }
            });
          }
        });
      });
    });

    observer.observe(document.body, {
      childList: true,
      subtree: true,
    });

    return observer;
  };

  /**
   * Sets inert state with fallback for Safari < 15.5
   */
  Drupal.apexMenu.setInert = (element, value) => {
    if (!element || !(element instanceof HTMLElement)) {
      return;
    }

    if ('inert' in HTMLElement.prototype) {
      element.inert = value;
    } else {
      // Fallback for older browsers
      element.setAttribute('aria-hidden', value ? 'true' : 'false');

      if (value) {
        element
          .querySelectorAll('a, button, input, select, textarea, [tabindex]')
          .forEach((el) => {
            const currentTabindex = el.getAttribute('tabindex');
            el.setAttribute('data-original-tabindex', currentTabindex || '0');
            el.setAttribute('tabindex', '-1');
          });
      } else {
        element.querySelectorAll('[data-original-tabindex]').forEach((el) => {
          const original = el.getAttribute('data-original-tabindex');
          if (original === '0' || original === null) {
            el.removeAttribute('tabindex');
          } else {
            el.setAttribute('tabindex', original);
          }
          el.removeAttribute('data-original-tabindex');
        });
      }
    }
  };

  // Fallbacks for a <nav> with no animation attributes. minDuration and
  // clickDelay are not settings and live only here; the rest are per-block
  // data attributes.
  const defaultAnimationConfig = {
    largeScreen: 50,
    smallScreen: 50,
    minDuration: 100,
    maxDuration: 400,
    menuType: 'standard',
    clickDelay: 500,
  };

  /**
   * Reads a positive integer off a dataset, or null when it is not one.
   *
   * @param {string|undefined} raw - The raw dataset value.
   * @returns {number|null} The parsed value, or null.
   */
  const positiveInt = (raw) => {
    const value = Number.parseInt(raw, 10);
    return Number.isFinite(value) && value > 0 ? value : null;
  };

  /**
   * Gets animation config for the block that owns an element.
   *
   * The values come from the block's own <nav>, not drupalSettings, which is
   * keyed by menu machine name while two blocks can render the same menu
   * (main navigation and the off-canvas sidebar both use `main`).
   *
   * @param {HTMLElement} element - Any element inside the menu block.
   * @returns {object} Animation config for that block.
   */
  const getAnimationConfig = (element) => {
    const nav = element?.closest?.('[data-menu-name]') || null;
    if (!nav) {
      return defaultAnimationConfig;
    }

    const { dataset } = nav;
    return {
      largeScreen:
        positiveInt(dataset.animationSpeedLarge) ??
        defaultAnimationConfig.largeScreen,
      smallScreen:
        positiveInt(dataset.animationSpeedSmall) ??
        defaultAnimationConfig.smallScreen,
      minDuration: defaultAnimationConfig.minDuration,
      maxDuration:
        positiveInt(dataset.animationMaxDuration) ??
        defaultAnimationConfig.maxDuration,
      menuType: dataset.menuType || defaultAnimationConfig.menuType,
      clickDelay: defaultAnimationConfig.clickDelay,
    };
  };

  /**
   * Calculates animation duration based on submenu item count.
   *
   * @param {HTMLElement} submenu - The submenu element.
   * @param {boolean} isLargeScreen - Whether we're on a large screen.
   * @returns {number} Duration in milliseconds.
   */
  const calculateDuration = (submenu, isLargeScreen = true) => {
    const config = getAnimationConfig(submenu);
    const speedPerItem = isLargeScreen
      ? config.largeScreen
      : config.smallScreen;

    // For mega menu panels on large screen, use height-based calculation.
    if (
      config.menuType === 'mega' &&
      isLargeScreen &&
      submenu?.classList.contains('apex-menu__submenu--mega')
    ) {
      const height = submenu.offsetHeight || 200;
      // Use ~0.5ms per pixel, clamped to min/max.
      const duration = Math.round(height * 0.5);
      return Math.min(
        Math.max(duration, config.minDuration),
        config.maxDuration,
      );
    }

    // Count direct li children for item-based calculation.
    const itemCount = submenu
      ? submenu.querySelectorAll(':scope > li').length
      : 3;
    const duration = itemCount * speedPerItem;

    // Clamp to min/max bounds.
    return Math.min(Math.max(duration, config.minDuration), config.maxDuration);
  };

  // Expose animation helpers.
  Drupal.apexMenu.getAnimationConfig = getAnimationConfig;
  Drupal.apexMenu.calculateDuration = calculateDuration;

  // Default animations object used as fallback durations.
  Drupal.apexMenu.animations = {
    slideUp: defaultAnimationConfig.minDuration,
    slideDown: defaultAnimationConfig.minDuration,
    megaMenu: defaultAnimationConfig.maxDuration,
    reset: defaultAnimationConfig.minDuration,
    clickDelay: defaultAnimationConfig.clickDelay,
  };

  const { animations } = Drupal.apexMenu;
  const prefersReducedMotion = () =>
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const BREAKPOINTS = {
    XS: 576,
    SM: 768,
    MD: 992,
    LG: 1200,
    XL: 1400,
  };

  const SELECTORS = {
    PAGE_WRAPPER: '.apex-page',
    APEX_MENUS: '.apex-menu__inner nav ul:not(.field ul)',
    APEX_MENUS_ALL: '.apex-menu__inner nav ul',
  };

  // Store active animations for cleanup
  const activeAnimations = new WeakMap();

  /**
   * CSS styles for collapsed state.
   * @const {Object}
   */
  const cssStyles = {
    overflow: 'hidden',
    height: '0',
    paddingTop: '0',
    paddingBottom: '0',
    marginTop: '0',
    marginBottom: '0',
  };

  /**
   * Removes inline styles from an element.
   * @param {HTMLElement} target - The target element.
   */
  const removeStyles = (target) => {
    if (!target || !(target instanceof HTMLElement)) {
      return;
    }

    // Hyphenated property names for removeProperty()
    const props = [
      'height',
      'padding-top',
      'padding-bottom',
      'margin-top',
      'margin-bottom',
      'overflow',
      'transition-duration',
      'transition-property',
      'transition-timing-function',
      'box-sizing',
    ];

    props.forEach((p) => target.style.removeProperty(p));
  };
  Drupal.apexMenu.removeStyles = removeStyles;

  /**
   * Updates tabindex for menu items based on state.
   * Uses state manager for coordination.
   * @param {HTMLElement} target - The target container element.
   * @param {boolean} isOpen - Whether the menu is open.
   * @param {string} componentName - The component making the change.
   */
  const updateTabindex = (target, isOpen, componentName = 'utils') => {
    if (!target || !(target instanceof HTMLElement)) {
      return;
    }

    try {
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.updateMenuTabindex(
          target,
          isOpen,
          componentName,
        );
      } else {
        // Fallback for backward compatibility
        const firstLevelItems = target.querySelectorAll(
          ':scope > li > a, :scope > li > button',
        );
        firstLevelItems.forEach((item) => {
          item.setAttribute('tabindex', isOpen ? '0' : '-1');
        });
      }
    } catch (_error) {
      // Tabindex update failed silently.
    }
  };

  /**
   * Clears animation timeout for an element.
   * @param {HTMLElement} element - The element with active animation.
   */
  const clearAnimationTimeout = (element) => {
    const timeoutId = activeAnimations.get(element);
    if (timeoutId) {
      clearTimeout(timeoutId);
      activeAnimations.delete(element);
    }
  };

  /**
   * Slides up an element with animation.
   * @param {HTMLElement} target - The target element to slide up.
   * @param {number} [duration=600] - Animation duration in milliseconds.
   * @param {string} [componentName='utils'] - The component making the change.
   * @param {boolean} [announce=false] - Whether to announce state change to screen readers.
   * @returns {boolean} Success status.
   */
  const slideUp = (
    target,
    duration = animations.slideUp,
    componentName = 'utils',
    announce = false,
  ) => {
    if (!target || !(target instanceof HTMLElement)) {
      return false;
    }

    // Clear any existing animation
    clearAnimationTimeout(target);

    if (prefersReducedMotion()) {
      target.classList.remove('is-toggled');
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.setHidden(target, true, componentName);
      } else {
        target.setAttribute('aria-hidden', 'true');
      }
      updateTabindex(target, false, componentName);
      target.style.display = 'none';
      removeStyles(target);

      if (announce && Drupal.announce) {
        Drupal.announce(Drupal.t('Content collapsed'));
      }
      return true;
    }

    try {
      target.style.transitionProperty = 'height, margin, padding';
      target.style.transitionDuration = `${duration}ms`;
      target.style.transitionTimingFunction = 'cubic-bezier(0.4, 0, 0.2, 1)';
      target.style.boxSizing = 'border-box';
      target.style.height = `${target.offsetHeight}px`;
      void target.offsetHeight;

      target.classList.remove('is-toggled');
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.setHidden(target, true, componentName);
      } else {
        target.setAttribute('aria-hidden', 'true');
      }
      updateTabindex(target, false, componentName);

      Object.keys(cssStyles).forEach((style) => {
        target.style[style] = cssStyles[style];
      });

      const timeoutId = setTimeout(() => {
        if (target && target.parentNode) {
          target.style.display = 'none';
          removeStyles(target);
          activeAnimations.delete(target);

          if (announce && Drupal.announce) {
            Drupal.announce(Drupal.t('Content collapsed'));
          }
        }
      }, duration);

      activeAnimations.set(target, timeoutId);
      return true;
    } catch (_error) {
      return false;
    }
  };
  Drupal.apexMenu.slideUp = slideUp;

  /**
   * Slides down an element with animation.
   * @param {HTMLElement} target - The target element to slide down.
   * @param {number} [duration=600] - Animation duration in milliseconds.
   * @param {string} [menuDisplay='block'] - Display value when shown.
   * @param {string} [componentName='utils'] - The component making the change.
   * @param {boolean} [announce=false] - Whether to announce state change to screen readers.
   * @returns {boolean} Success status.
   */
  const slideDown = (
    target,
    duration = animations.slideDown,
    menuDisplay = 'block',
    componentName = 'utils',
    announce = false,
  ) => {
    if (!target || !(target instanceof HTMLElement)) {
      return false;
    }

    // Clear any existing animation
    clearAnimationTimeout(target);

    if (prefersReducedMotion()) {
      target.style.display = menuDisplay;
      target.classList.add('is-toggled');
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.setAriaAttribute(
          target,
          'aria-hidden',
          'false',
          componentName,
        );
      } else {
        target.setAttribute('aria-hidden', 'false');
      }
      updateTabindex(target, true, componentName);
      removeStyles(target);

      if (announce && Drupal.announce) {
        Drupal.announce(Drupal.t('Content expanded'));
      }
      return true;
    }

    try {
      target.style.removeProperty('display');
      let currentDisplay = window.getComputedStyle(target).display;

      if (currentDisplay === 'none') {
        currentDisplay = menuDisplay;
      }

      target.style.display = menuDisplay;
      let height = target.offsetHeight;
      height = Math.round(height);

      Object.keys(cssStyles).forEach((style) => {
        target.style[style] = cssStyles[style];
      });

      void target.offsetHeight;

      target.style.boxSizing = 'border-box';
      target.style.transitionProperty = 'height, margin, padding';
      target.style.transitionDuration = `${duration}ms`;
      target.style.transitionTimingFunction = 'cubic-bezier(0.4, 0, 0.2, 1)';
      target.style.height = `${height}px`;

      target.classList.add('is-toggled');
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.setAriaAttribute(
          target,
          'aria-hidden',
          'false',
          componentName,
        );
      } else {
        target.setAttribute('aria-hidden', 'false');
      }
      updateTabindex(target, true, componentName);

      ['padding-top', 'padding-bottom', 'margin-top', 'margin-bottom'].forEach(
        (property) => {
          target.style.removeProperty(property);
        },
      );

      const timeoutId = setTimeout(() => {
        if (target && target.parentNode) {
          [
            'height',
            'overflow',
            'transition-duration',
            'transition-property',
            'transition-timing-function',
            'box-sizing',
          ].forEach((property) => target.style.removeProperty(property));
          activeAnimations.delete(target);

          if (announce && Drupal.announce) {
            Drupal.announce(Drupal.t('Content expanded'));
          }
        }
      }, duration);

      activeAnimations.set(target, timeoutId);
      return true;
    } catch (_error) {
      return false;
    }
  };
  Drupal.apexMenu.slideDown = slideDown;

  /**
   * Toggles slide animation on an element.
   * @param {HTMLElement} target - The target element to toggle.
   * @param {number} [duration=500] - Animation duration in milliseconds.
   * @param {string} [componentName='utils'] - The component making the change.
   * @returns {boolean} Success status.
   */
  const slideToggle = (
    target,
    duration = animations.slideUp,
    componentName = 'utils',
  ) => {
    if (!target || !(target instanceof HTMLElement)) {
      return false;
    }

    // Prevent rapid toggling during animation
    if (activeAnimations.has(target)) {
      return false;
    }

    if (!target.classList.contains('is-toggled')) {
      return slideDown(target, duration, 'flex', componentName);
    }
    return slideUp(target, duration, componentName);
  };
  Drupal.apexMenu.slideToggle = slideToggle;

  /**
   * Gets the current viewport width.
   * Uses state manager if available for consistency.
   * @returns {number} Current width in pixels.
   */
  const getCurrentWidth = () => {
    if (Drupal.apexMenu.menuState) {
      return Drupal.apexMenu.menuState.getCurrentWidth();
    }
    return (
      window.innerWidth ||
      document.documentElement.clientWidth ||
      document.body.clientWidth ||
      0
    );
  };

  /**
   * Calculates the depth of a menu element.
   * @param {HTMLElement} element - The menu element.
   * @returns {number} The depth level (starts at 1).
   */
  const calculateDepth = (element) => {
    if (!element || !(element instanceof HTMLElement)) {
      return 1;
    }

    let depth = 1;
    let parent = element.parentElement;

    while (parent) {
      if (parent.tagName.toLowerCase() === 'ul') {
        depth++;
      }
      parent = parent.parentElement;
    }

    return depth;
  };
  Drupal.apexMenu.calculateDepth = calculateDepth;

  /**
   * Adds depth-based classes to menu elements.
   * @param {HTMLElement} element - The menu element.
   * @param {number} depth - The depth level.
   */
  const addClassAccordingToDepth = (element, depth) => {
    if (!element || !(element instanceof HTMLElement)) {
      return;
    }

    try {
      element.classList.add(`apex-menu__depth--${depth}`);

      const { children } = element;
      for (let i = 0; i < children.length; i++) {
        if (children[i] instanceof HTMLElement) {
          children[i].classList.add(`apex-menu__item-depth--${depth}`);
        }
      }
    } catch (_error) {
      // Depth class addition failed silently.
    }
  };

  /**
   * Gets breakpoint value from element's data-breakpoint attribute.
   * @param {HTMLElement} element - The menu element (nav) or child element.
   * @returns {number} The breakpoint value in pixels.
   */
  const getMenuBreakpoint = (element) => {
    if (!element || !(element instanceof HTMLElement)) {
      return BREAKPOINTS.MD; // Default breakpoint
    }

    // Find the closest nav element with data-breakpoint
    const menuNav = element.closest('nav[data-breakpoint]');
    if (menuNav) {
      const breakpointValue = parseInt(
        menuNav.getAttribute('data-breakpoint'),
        10,
      );
      if (!Number.isNaN(breakpointValue)) {
        return breakpointValue;
      }
    }

    // Fallback: try to find any apex-menu nav with data-breakpoint
    const anyMenu = document.querySelector('nav.apex-menu[data-breakpoint]');
    if (anyMenu) {
      const breakpointValue = parseInt(
        anyMenu.getAttribute('data-breakpoint'),
        10,
      );
      if (!Number.isNaN(breakpointValue)) {
        return breakpointValue;
      }
    }

    return BREAKPOINTS.MD;
  };
  Drupal.apexMenu.getMenuBreakpoint = getMenuBreakpoint;

  /**
   * Gets breakpoint value from element classes.
   * @param {HTMLElement} element - The element to check.
   * @param {string} mn - The breakpoint prefix.
   * @returns {number} The breakpoint value in pixels.
   *
   * The page-wrapper fallback of getBreakpointNumber(); menu elements use
   * getMenuBreakpoint().
   */
  const getMyBreakpoints = (element, mn) => {
    if (!element || !(element instanceof HTMLElement)) {
      return BREAKPOINTS.MD; // Default breakpoint
    }

    // First, try to get from data-breakpoint attribute (preferred method)
    const menuNav = element.closest('nav[data-breakpoint]');
    if (menuNav) {
      const breakpointValue = parseInt(
        menuNav.getAttribute('data-breakpoint'),
        10,
      );
      if (!Number.isNaN(breakpointValue)) {
        return breakpointValue;
      }
    }

    // Fallback to class-based detection for backward compatibility
    const classes = [
      `${mn}-${BREAKPOINTS.XS}`,
      `${mn}-${BREAKPOINTS.SM}`,
      `${mn}-${BREAKPOINTS.MD}`,
      `${mn}-${BREAKPOINTS.LG}`,
      `${mn}-${BREAKPOINTS.XL}`,
    ];

    const classList = Array.from(element.classList);
    const foundClass = classList.find((c) => classes.includes(c));

    if (foundClass) {
      const parts = foundClass.split('-');
      const value = parseInt(parts[parts.length - 1], 10);
      return Number.isNaN(value) ? BREAKPOINTS.MD : value;
    }

    return BREAKPOINTS.MD;
  };

  /**
   * Get breakpoint number based on the specified class and breakpoint prefix.
   * Now also checks data-breakpoint attribute on menu elements.
   * @param {string} [breakpointPrefix='mn'] - The prefix for the breakpoint.
   * @param {HTMLElement} [menuElement=null] - Optional menu element to get breakpoint from.
   * @returns {number} The numeric breakpoint value.
   */
  Drupal.apexMenu.getBreakpointNumber = (
    breakpointPrefix = 'mn',
    menuElement = null,
  ) => {
    // If a menu element is provided, get its specific breakpoint
    if (menuElement && menuElement instanceof HTMLElement) {
      return getMenuBreakpoint(menuElement);
    }

    // Try to find a apex-menu nav with data-breakpoint attribute
    const apexMenu = document.querySelector('nav.apex-menu[data-breakpoint]');
    if (apexMenu) {
      const breakpointValue = parseInt(
        apexMenu.getAttribute('data-breakpoint'),
        10,
      );
      if (!Number.isNaN(breakpointValue)) {
        return breakpointValue;
      }
    }

    // Fallback to page wrapper class-based detection
    const pageClass = document.querySelector(SELECTORS.PAGE_WRAPPER);
    if (!pageClass) {
      return BREAKPOINTS.MD;
    }
    return getMyBreakpoints(pageClass, breakpointPrefix);
  };

  /**
   * Determines the current layout based on breakpoints.
   * @param {HTMLElement} [menuElement=null] - Optional menu element to get breakpoint from.
   * @returns {string} 'large' if layout is large, 'small' otherwise.
   */
  const getLayout = (menuElement = null) => {
    const brNum = Drupal.apexMenu.getBreakpointNumber('mn', menuElement);
    const currentWidth = getCurrentWidth();

    return currentWidth > brNum ? 'large' : 'small';
  };
  Drupal.apexMenu.getLayout = getLayout;

  /**
   * Drupal behavior to add classes based on menu depth.
   */
  Drupal.behaviors.apexMenuDepth = {
    attach: (context, _settings) => {
      try {
        const allMenus = once(
          'apex-menu-depth',
          SELECTORS.APEX_MENUS_ALL,
          context,
        );
        const menus = allMenus.filter((menu) => !menu.closest('.field'));

        menus.forEach((element) => {
          const depth = calculateDepth(element);
          addClassAccordingToDepth(element, depth);
        });
      } catch (_error) {
        // Menu depth behavior failed silently.
      }
    },
    detach: (context, settings, trigger) => {
      if (trigger === 'unload') {
        try {
          const allProcessed = once.filter(
            'apex-menu-depth',
            SELECTORS.APEX_MENUS_ALL,
            context,
          );
          const processedMenus = allProcessed.filter(
            (menu) => !menu.closest('.field'),
          );

          processedMenus.forEach((element) => {
            Array.from(element.classList).forEach((cn) => {
              if (/^apex-menu__depth--\d+$/.test(cn)) {
                element.classList.remove(cn);
              }
            });
            Array.from(element.children).forEach((child) => {
              if (child instanceof HTMLElement) {
                Array.from(child.classList).forEach((cn) => {
                  if (/^apex-menu__item-depth--\d+$/.test(cn)) {
                    child.classList.remove(cn);
                  }
                });
              }
            });
          });

          once.remove('apex-menu-depth', SELECTORS.APEX_MENUS_ALL, context);
        } catch (_error) {
          // Menu depth detach failed silently.
        }
      }
    },
  };

  // Cleanup function for module unload
  if (typeof Drupal.apexMenu.cleanup === 'undefined') {
    Drupal.apexMenu.cleanup = () => {
      // Clear all active animations
      activeAnimations.forEach((timeoutId, _element) => {
        clearTimeout(timeoutId);
      });
    };
  }
})(Drupal, drupalSettings, once);
