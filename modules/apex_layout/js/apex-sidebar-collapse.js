/**
 * @file
 * Sidebar collapse behavior for APEX Layout.
 *
 * Auto-detects which sidebars exist and provides toggle buttons to
 * collapse/expand them. Reads the global layout collapse breakpoint
 * from the data-apex-breakpoint attribute on the HTML element and hides
 * the toggle UI below that breakpoint.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC, Alaa Haddad
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /* ========================================================================
     STORAGE KEYS
     ======================================================================== */

  /** @type {string} */
  const STORAGE_LEFT = 'apex-sidebar-collapsed-left';

  /** @type {string} */
  const STORAGE_RIGHT = 'apex-sidebar-collapsed-right';

  /* ========================================================================
     CSS CLASSES
     ======================================================================== */

  /** @type {string} */
  const CLASS_COLLAPSIBLE = 'apex-sidebar--collapsible';

  /** @type {string} */
  const CLASS_LEFT = 'apex-sidebar--collapsed-left';

  /** @type {string} */
  const CLASS_RIGHT = 'apex-sidebar--collapsed-right';

  /** @type {string} */
  const CLASS_BOTH = 'apex-sidebar--collapsed-both';

  /* ========================================================================
     SVG ICONS - Google Material style, fill via region variable
     ======================================================================== */

  /**
   * Builds an icon span element.
   *
   * Uses Material Symbols viewBox (0 -960 960 960).
   *
   * @param {string} svgContent
   *   The inner SVG markup.
   * @param {string} [extraClass]
   *   Optional extra CSS class on the icon span.
   * @returns {string}
   *   Complete span with SVG.
   */
  const icon = (svgContent, extraClass) =>
    `<span class="apex-sidebar__toggle-icon${extraClass ? ` ${extraClass}` : ''}" aria-hidden="true"><svg class="apex-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960">${svgContent}</svg></span>`;

  /** Compress path - rotated 90deg for left/right collapse. */
  const PATH_COMPRESS =
    '<path fill="var(--r-text, CanvasText)" d="M160-400v-80h640v80H160Zm0-120v-80h640v80H160ZM440-80v-128l-64 64-56-56 160-160 160 160-56 56-64-62v126h-80Zm40-560L320-800l56-56 64 64v-128h80v128l64-64 56 56-160 160Z"/>';

  /** Expand path - rotated 90deg for left/right expand. */
  const PATH_EXPAND =
    '<path fill="var(--r-text, CanvasText)" d="M160-80v-80h640v80H160Zm320-120L320-360l56-56 64 62v-252l-64 62-56-56 160-160 160 160-56 56-64-62v252l64-62 56 56-160 160ZM160-800v-80h640v80H160Z"/>';

  /** Collapse left sidebar (left_panel_close). */
  const ICON_COLLAPSE_LEFT = icon(
    '<path fill="var(--r-text, CanvasText)" d="M660-320v-320L500-480l160 160ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm120-80v-560H200v560h120Zm80 0h360v-560H400v560Zm-80 0H200h120Z"/>',
  );

  /** Expand left sidebar (left_panel_open). */
  const ICON_EXPAND_LEFT = icon(
    '<path fill="var(--r-text, CanvasText)" d="M500-640v320l160-160-160-160ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm120-80v-560H200v560h120Zm80 0h360v-560H400v560Zm-80 0H200h120Z"/>',
  );

  /** Collapse right sidebar (right_panel_close). */
  const ICON_COLLAPSE_RIGHT = icon(
    '<path fill="var(--r-text, CanvasText)" d="M300-640v320l160-160-160-160ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm440-80h120v-560H640v560Zm-80 0v-560H200v560h360Zm80 0h120-120Z"/>',
  );

  /** Expand right sidebar (right_panel_open). */
  const ICON_EXPAND_RIGHT = icon(
    '<path fill="var(--r-text, CanvasText)" d="M460-320v-320L300-480l160 160ZM200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm440-80h120v-560H640v560Zm-80 0v-560H200v560h360Zm80 0h120-120Z"/>',
  );

  /** Both expanded state (expand icon - shows current open state). */
  const ICON_COLLAPSE_BOTH = icon(
    PATH_EXPAND,
    'apex-sidebar__toggle-icon--rotate90',
  );

  /** Both collapsed state (compress icon - shows current closed state). */
  const ICON_EXPAND_BOTH = icon(
    PATH_COMPRESS,
    'apex-sidebar__toggle-icon--rotate90',
  );

  /* ========================================================================
     ICON MAPS
     ======================================================================== */

  /** @type {Object<string, {collapse: string, expand: string}>} */
  const ICONS = {
    left: { collapse: ICON_COLLAPSE_LEFT, expand: ICON_EXPAND_LEFT },
    right: { collapse: ICON_COLLAPSE_RIGHT, expand: ICON_EXPAND_RIGHT },
    both: { collapse: ICON_COLLAPSE_BOTH, expand: ICON_EXPAND_BOTH },
  };

  /* ========================================================================
     HELPERS
     ======================================================================== */

  /**
   * Reads the main region collapse breakpoint from the HTML data attribute.
   *
   * @returns {number}
   *   The breakpoint in pixels, or 0 if not found.
   */
  const getGlobalBreakpoint = () => {
    const value = document.documentElement.dataset.apexBreakpoint;
    return value ? parseInt(value, 10) : 0;
  };

  /**
   * Builds the "below the collapse breakpoint" media query.
   *
   * The generated CSS activates the grid columns at `min-width: breakpoint`,
   * so a plain `max-width: breakpoint` would overlap at exactly the
   * breakpoint. LayoutCssGenerator::MAX_WIDTH_OFFSET subtracts the same 0.02px.
   *
   * @param {number} breakpoint
   *   The collapse breakpoint in pixels.
   * @returns {string}
   *   A media query that stops just short of the breakpoint.
   */
  const belowBreakpointQuery = (breakpoint) =>
    `(max-width: ${breakpoint - 0.02}px)`;

  /**
   * Detects which sidebars exist in the grid container.
   *
   * @param {HTMLElement} gridContainer
   *   The .apex-main__inner element.
   * @returns {{hasLeft: boolean, hasRight: boolean}}
   */
  const detectSidebars = (gridContainer) => ({
    hasLeft:
      gridContainer.querySelector('.apex-main__slot--sidebar-1') !== null,
    hasRight:
      gridContainer.querySelector('.apex-main__slot--sidebar-2') !== null,
  });

  /**
   * Finds the current apex-grid-* class on the container.
   *
   * @param {HTMLElement} gridContainer
   * @returns {string|null}
   */
  const findGridClass = (gridContainer) => {
    for (const cls of gridContainer.classList) {
      if (cls.startsWith('apex-grid-') && /\d/.test(cls.charAt(10))) {
        return cls;
      }
    }
    return null;
  };

  /**
   * Parses grid fractions from a class like "apex-grid-1-2-1".
   *
   * @param {string} gridClass
   * @returns {number[]}
   */
  const parseFractions = (gridClass) =>
    gridClass.substring(10).split('-').map(Number);

  /**
   * Builds an apex-grid class from fractions.
   *
   * @param {number[]} fractions
   * @returns {string}
   */
  const buildGridClass = (fractions) => `apex-grid-${fractions.join('-')}`;

  /**
   * Builds the --apex-grid-dynamic CSS value from fractions.
   *
   * @param {number[]} fractions
   * @returns {string}
   */
  const buildGridStyle = (fractions) =>
    fractions.map((f) => `minmax(0,${f}fr)`).join(' ');

  /**
   * Finds the current apex-active-N class on an element.
   *
   * @param {HTMLElement} el
   * @returns {string|null}
   */
  const findActiveClass = (el) => {
    for (const cls of el.classList) {
      if (/^apex-active-\d+$/.test(cls)) {
        return cls;
      }
    }
    return null;
  };

  /**
   * Updates the apex-active-N class on the parent container.
   *
   * Calculates the visible region count (original minus collapsed sidebars)
   * and swaps the class. Also toggles apex-container--multi based on whether
   * more than one region is visible.
   *
   * @param {HTMLElement} container
   *   The parent .apex-main element.
   * @param {number} originalCount
   *   The original number of active regions.
   * @param {boolean} leftCollapsed
   *   Whether the left sidebar is collapsed.
   * @param {boolean} rightCollapsed
   *   Whether the right sidebar is collapsed.
   * @param {boolean} hasLeft
   *   Whether a left sidebar exists.
   * @param {boolean} hasRight
   *   Whether a right sidebar exists.
   */
  const updateContainerActive = (
    container,
    originalCount,
    leftCollapsed,
    rightCollapsed,
    hasLeft,
    hasRight,
  ) => {
    let visibleCount = originalCount;
    if (hasLeft && leftCollapsed) {
      visibleCount -= 1;
    }
    if (hasRight && rightCollapsed) {
      visibleCount -= 1;
    }
    visibleCount = Math.max(1, visibleCount);

    const currentClass = findActiveClass(container);
    const newClass = `apex-active-${visibleCount}`;
    if (currentClass && currentClass !== newClass) {
      container.classList.replace(currentClass, newClass);
    } else if (!currentClass) {
      container.classList.add(newClass);
    }

    container.classList.toggle('apex-container--multi', visibleCount > 1);
  };

  /**
   * Reads a boolean from localStorage.
   *
   * @param {string} key
   * @returns {boolean}
   */
  const getStored = (key) => {
    try {
      return localStorage.getItem(key) === 'true';
    } catch {
      return false;
    }
  };

  /**
   * Writes a boolean to localStorage.
   *
   * @param {string} key
   * @param {boolean} value
   */
  const setStored = (key, value) => {
    try {
      localStorage.setItem(key, String(value));
    } catch {
      /* Storage unavailable. */
    }
  };

  /**
   * Checks whether the user prefers reduced motion.
   *
   * @returns {boolean}
   */
  const prefersReducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /**
   * Animates the icon swap on a button.
   *
   * Adds a CSS animation class to the icon wrapper, then removes it
   * after the animation completes. Skipped when reduced motion is active.
   *
   * @param {HTMLElement} button
   *   The toggle button element.
   */
  const animateIcon = (button) => {
    if (prefersReducedMotion()) {
      return;
    }
    const iconEl = button.querySelector('.apex-sidebar__toggle-icon');
    if (!iconEl) {
      return;
    }
    iconEl.classList.remove('apex-sidebar__toggle-icon--animating');
    /* Force reflow so re-adding the class restarts the animation. */
    void iconEl.offsetWidth;
    iconEl.classList.add('apex-sidebar__toggle-icon--animating');
    iconEl.addEventListener(
      'animationend',
      () => {
        iconEl.classList.remove('apex-sidebar__toggle-icon--animating');
      },
      { once: true },
    );
  };

  /* ========================================================================
     GRID RECALCULATION
     ======================================================================== */

  /**
   * Calculates new fractions when collapsing a sidebar.
   *
   * The collapsed sidebar's fraction is added to the main content column.
   * The other sidebar (if present) keeps its original size.
   *
   * @param {number[]} original
   *   Original fractions array.
   * @param {boolean} collapseLeft
   *   Whether the left sidebar is collapsed.
   * @param {boolean} collapseRight
   *   Whether the right sidebar is collapsed.
   * @param {boolean} hasLeft
   *   Whether a left sidebar exists.
   * @param {boolean} hasRight
   *   Whether a right sidebar exists.
   * @returns {number[]}
   *   New fractions array.
   */
  const recalcFractions = (
    original,
    collapseLeft,
    collapseRight,
    hasLeft,
    hasRight,
  ) => {
    const fractions = [...original];

    if (fractions.length === 3) {
      /* 3-col: [left, main, right] */
      const leftIdx = 0;
      const mainIdx = 1;
      const rightIdx = 2;

      if (collapseLeft) {
        fractions[mainIdx] += fractions[leftIdx];
        fractions[leftIdx] = 0;
      }
      if (collapseRight) {
        fractions[mainIdx] += fractions[rightIdx];
        fractions[rightIdx] = 0;
      }
    } else if (fractions.length === 2) {
      /* 2-col: determine which is sidebar, which is main. */
      if (hasLeft && !hasRight) {
        /* [sidebar, content] */
        if (collapseLeft) {
          fractions[1] += fractions[0];
          fractions[0] = 0;
        }
      } else if (!hasLeft && hasRight) {
        /* [content, sidebar] */
        if (collapseRight) {
          fractions[0] += fractions[1];
          fractions[1] = 0;
        }
      }
    }

    return fractions;
  };

  /* ========================================================================
     STATE APPLICATION
     ======================================================================== */

  /**
   * Applies the current collapse state to the grid container.
   *
   * @param {Object} state
   *   The sidebar collapse state object.
   */
  const applyState = (state, source = null) => {
    const {
      gridContainer,
      originalClass: _originalClass,
      originalFractions,
      hasLeft,
      hasRight,
    } = state;
    const { leftCollapsed } = state;
    const { rightCollapsed } = state;

    /* Calculate new fractions. */
    const newFractions = recalcFractions(
      originalFractions,
      leftCollapsed,
      rightCollapsed,
      hasLeft,
      hasRight,
    );

    /* Swap grid class. */
    const currentClass = findGridClass(gridContainer);
    const newClass = buildGridClass(newFractions);

    if (currentClass && currentClass !== newClass) {
      gridContainer.classList.replace(currentClass, newClass);
    } else if (!currentClass) {
      gridContainer.classList.add(newClass);
    }

    /* Update inline style. */
    const anyCollapsed = leftCollapsed || rightCollapsed;
    if (anyCollapsed) {
      gridContainer.style.setProperty(
        '--apex-grid-dynamic',
        buildGridStyle(newFractions),
      );
      /* Restore original. */
    } else if (originalFractions.every((f) => f > 0)) {
      gridContainer.style.setProperty(
        '--apex-grid-dynamic',
        buildGridStyle(originalFractions),
      );
    }

    /* Apply CSS state classes. */
    gridContainer.classList.toggle(CLASS_LEFT, leftCollapsed);
    gridContainer.classList.toggle(CLASS_RIGHT, rightCollapsed);
    gridContainer.classList.toggle(CLASS_BOTH, leftCollapsed && rightCollapsed);

    /* Remove gap when only main remains. */
    const allCollapsed =
      (hasLeft && hasRight && leftCollapsed && rightCollapsed) ||
      (hasLeft && !hasRight && leftCollapsed) ||
      (!hasLeft && hasRight && rightCollapsed);
    gridContainer.classList.toggle('apex-sidebar--no-gap', allCollapsed);

    /* Update buttons. */
    if (state.buttonLeft) {
      const label = leftCollapsed
        ? Drupal.t('Expand left sidebar')
        : Drupal.t('Collapse left sidebar');
      state.buttonLeft.innerHTML = leftCollapsed
        ? ICONS.left.expand
        : ICONS.left.collapse;
      state.buttonLeft.setAttribute('aria-expanded', String(!leftCollapsed));
      state.buttonLeft.setAttribute('aria-label', label);
      state.buttonLeft.title = label;
      if (source === 'left' || source === 'both') {
        animateIcon(state.buttonLeft);
      }
    }
    if (state.buttonRight) {
      const label = rightCollapsed
        ? Drupal.t('Expand right sidebar')
        : Drupal.t('Collapse right sidebar');
      state.buttonRight.innerHTML = rightCollapsed
        ? ICONS.right.expand
        : ICONS.right.collapse;
      state.buttonRight.setAttribute('aria-expanded', String(!rightCollapsed));
      state.buttonRight.setAttribute('aria-label', label);
      state.buttonRight.title = label;
      if (source === 'right' || source === 'both') {
        animateIcon(state.buttonRight);
      }
    }
    if (state.buttonBoth) {
      const bothCollapsed = leftCollapsed && rightCollapsed;
      const label = bothCollapsed
        ? Drupal.t('Expand both sidebars')
        : Drupal.t('Collapse both sidebars');
      state.buttonBoth.innerHTML = bothCollapsed
        ? ICONS.both.expand
        : ICONS.both.collapse;
      state.buttonBoth.setAttribute('aria-expanded', String(!bothCollapsed));
      state.buttonBoth.setAttribute('aria-label', label);
      state.buttonBoth.title = label;
      if (source === 'both') {
        animateIcon(state.buttonBoth);
      }
    }

    /* Toggle inert + aria-hidden on sidebar elements. */
    const leftSidebar = hasLeft
      ? gridContainer.querySelector('.apex-main__slot--sidebar-1')
      : null;
    const rightSidebar = hasRight
      ? gridContainer.querySelector('.apex-main__slot--sidebar-2')
      : null;

    if (leftSidebar) {
      leftSidebar.inert = leftCollapsed;
      leftSidebar.setAttribute('aria-hidden', String(leftCollapsed));
    }
    if (rightSidebar) {
      rightSidebar.inert = rightCollapsed;
      rightSidebar.setAttribute('aria-hidden', String(rightCollapsed));
    }

    /* Update apex-active-N on the parent container. */
    if (state.container && state.originalActiveCount > 0) {
      updateContainerActive(
        state.container,
        state.originalActiveCount,
        leftCollapsed,
        rightCollapsed,
        hasLeft,
        hasRight,
      );
    }

    /* Announce to screen readers. */
    if (Drupal.announce) {
      if (leftCollapsed && rightCollapsed) {
        Drupal.announce(Drupal.t('Both sidebars collapsed'), 'polite');
      } else if (leftCollapsed) {
        Drupal.announce(Drupal.t('Left sidebar collapsed'), 'polite');
      } else if (rightCollapsed) {
        Drupal.announce(Drupal.t('Right sidebar collapsed'), 'polite');
      } else {
        Drupal.announce(Drupal.t('Sidebars expanded'), 'polite');
      }
    }
  };

  /**
   * Restores the original grid state (all sidebars expanded).
   *
   * @param {Object} state
   *   The sidebar collapse state object.
   */
  const restoreOriginal = (state) => {
    const { gridContainer, originalClass } = state;

    state.leftCollapsed = false;
    state.rightCollapsed = false;

    /* Restore original grid class. */
    const currentClass = findGridClass(gridContainer);
    if (currentClass && currentClass !== originalClass) {
      gridContainer.classList.replace(currentClass, originalClass);
    }

    /* Restore original inline style. */
    gridContainer.style.setProperty(
      '--apex-grid-dynamic',
      buildGridStyle(state.originalFractions),
    );

    /* Remove all state classes. */
    gridContainer.classList.remove(
      CLASS_LEFT,
      CLASS_RIGHT,
      CLASS_BOTH,
      'apex-sidebar--no-gap',
    );

    /* Restore original apex-active-N on the parent container. */
    if (state.container && state.originalActiveCount > 0) {
      const currentActive = findActiveClass(state.container);
      const originalActive = `apex-active-${state.originalActiveCount}`;
      if (currentActive && currentActive !== originalActive) {
        state.container.classList.replace(currentActive, originalActive);
      }
      state.container.classList.toggle(
        'apex-container--multi',
        state.originalActiveCount > 1,
      );
    }

    /* Remove inert + aria-hidden from sidebars. */
    const leftSidebar = gridContainer.querySelector(
      '.apex-main__slot--sidebar-1',
    );
    const rightSidebar = gridContainer.querySelector(
      '.apex-main__slot--sidebar-2',
    );
    if (leftSidebar) {
      leftSidebar.inert = false;
      leftSidebar.removeAttribute('aria-hidden');
    }
    if (rightSidebar) {
      rightSidebar.inert = false;
      rightSidebar.removeAttribute('aria-hidden');
    }
  };

  /* ========================================================================
     BEHAVIOR
     ======================================================================== */

  Drupal.behaviors.apexSidebarCollapse = {
    /**
     * Attach sidebar collapse behavior.
     *
     * @param {HTMLElement} context
     */
    attach(context) {
      once('apex-sidebar-collapse', '.apex-main__inner', context).forEach(
        (gridContainer) => {
          const { hasLeft, hasRight } = detectSidebars(gridContainer);

          /* No sidebars - no UI. */
          if (!hasLeft && !hasRight) {
            return;
          }

          const originalClass = findGridClass(gridContainer);

          /* Single column - nothing to collapse. */
          if (!originalClass) {
            return;
          }

          const originalFractions = parseFractions(originalClass);
          if (originalFractions.length < 2) {
            return;
          }

          /* Find the Twig-rendered toggle bar (inside the grid container). */
          const bar = gridContainer.querySelector('.apex-sidebar__toggle-bar');
          if (!bar) {
            return;
          }

          /* Locate the parent container (.apex-main) for apex-active-N updates. */
          const container = gridContainer.closest('.apex-main');
          const activeClass = container ? findActiveClass(container) : null;
          const originalActiveCount = activeClass
            ? parseInt(activeClass.replace('apex-active-', ''), 10)
            : 0;

          /* State object. */
          const state = {
            gridContainer,
            container,
            originalClass,
            originalFractions,
            originalActiveCount,
            hasLeft,
            hasRight,
            leftCollapsed: false,
            rightCollapsed: false,
            buttonLeft: null,
            buttonRight: null,
            buttonBoth: null,
            bar,
            handlers: [],
            mediaQuery: null,
            mediaHandler: null,
            motionQuery: null,
            motionHandler: null,
          };

          /* Enable transitions (unless reduced motion). */
          if (!prefersReducedMotion()) {
            gridContainer.classList.add(CLASS_COLLAPSIBLE);
          }

          const motionQuery = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
          );
          const motionHandler = (e) => {
            gridContainer.classList.toggle(CLASS_COLLAPSIBLE, !e.matches);
          };
          motionQuery.addEventListener('change', motionHandler);
          state.motionQuery = motionQuery;
          state.motionHandler = motionHandler;

          /* Find Twig-rendered buttons and set initial icons. */
          const btnLeft = bar.querySelector(
            '[data-apex-sidebar-target="left"]',
          );
          if (btnLeft) {
            btnLeft.innerHTML = ICONS.left.collapse;
            const handler = () => {
              state.leftCollapsed = !state.leftCollapsed;
              setStored(STORAGE_LEFT, state.leftCollapsed);
              applyState(state, 'left');
            };
            btnLeft.addEventListener('click', handler);
            state.handlers.push({ btn: btnLeft, handler });
            state.buttonLeft = btnLeft;
          }

          const btnBoth = bar.querySelector(
            '[data-apex-sidebar-target="both"]',
          );
          if (btnBoth) {
            btnBoth.innerHTML = ICONS.both.collapse;
            const handler = () => {
              const bothCurrently = state.leftCollapsed && state.rightCollapsed;
              state.leftCollapsed = !bothCurrently;
              state.rightCollapsed = !bothCurrently;
              setStored(STORAGE_LEFT, state.leftCollapsed);
              setStored(STORAGE_RIGHT, state.rightCollapsed);
              applyState(state, 'both');
            };
            btnBoth.addEventListener('click', handler);
            state.handlers.push({ btn: btnBoth, handler });
            state.buttonBoth = btnBoth;
          }

          const btnRight = bar.querySelector(
            '[data-apex-sidebar-target="right"]',
          );
          if (btnRight) {
            btnRight.innerHTML = ICONS.right.collapse;
            const handler = () => {
              state.rightCollapsed = !state.rightCollapsed;
              setStored(STORAGE_RIGHT, state.rightCollapsed);
              applyState(state, 'right');
            };
            btnRight.addEventListener('click', handler);
            state.handlers.push({ btn: btnRight, handler });
            state.buttonRight = btnRight;
          }

          /* Show the bar and add top padding so it doesn't overlap content. */
          bar.hidden = false;
          gridContainer.classList.add('apex-sidebar--has-controls');

          /* Restore state from localStorage. */
          if (hasLeft && getStored(STORAGE_LEFT)) {
            state.leftCollapsed = true;
          }
          if (hasRight && getStored(STORAGE_RIGHT)) {
            state.rightCollapsed = true;
          }
          if (state.leftCollapsed || state.rightCollapsed) {
            applyState(state);
          }

          /* Breakpoint-based visibility: hide below global collapse breakpoint. */
          const breakpoint = getGlobalBreakpoint();
          if (breakpoint > 0) {
            const mq = window.matchMedia(belowBreakpointQuery(breakpoint));
            const mHandler = (e) => {
              bar.hidden = e.matches;
              gridContainer.classList.toggle(
                'apex-sidebar--has-controls',
                !e.matches,
              );
              if (e.matches) {
                restoreOriginal(state);
              } else {
                /* Restore user preference above breakpoint. */
                if (hasLeft) {
                  state.leftCollapsed = getStored(STORAGE_LEFT);
                }
                if (hasRight) {
                  state.rightCollapsed = getStored(STORAGE_RIGHT);
                }
                if (state.leftCollapsed || state.rightCollapsed) {
                  applyState(state);
                }
              }
            };
            mq.addEventListener('change', mHandler);
            state.mediaQuery = mq;
            state.mediaHandler = mHandler;

            /* Initial check. */
            if (mq.matches) {
              bar.hidden = true;
              gridContainer.classList.remove('apex-sidebar--has-controls');
              restoreOriginal(state);
            }
          }

          /* Store state for cleanup. */
          gridContainer._apexSidebarCollapse = state;
        },
      );
    },

    /**
     * Detach sidebar collapse behavior.
     *
     * @param {HTMLElement} context
     * @param {Object} settings
     * @param {string} trigger
     */
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      once
        .remove('apex-sidebar-collapse', '.apex-main__inner', context)
        .forEach((gridContainer) => {
          const state = gridContainer._apexSidebarCollapse;
          if (!state) {
            return;
          }

          /* Remove click handlers. */
          state.handlers.forEach(({ btn, handler }) => {
            btn.removeEventListener('click', handler);
          });

          /* Hide button bar (Twig owns the markup). */
          if (state.bar) {
            state.bar.hidden = true;
          }

          /* Remove motion listener. */
          if (state.motionQuery) {
            state.motionQuery.removeEventListener(
              'change',
              state.motionHandler,
            );
          }

          /* Remove breakpoint listener. */
          if (state.mediaQuery && state.mediaHandler) {
            state.mediaQuery.removeEventListener('change', state.mediaHandler);
          }

          /* Restore grid and remove classes. */
          restoreOriginal(state);
          gridContainer.classList.remove(
            CLASS_COLLAPSIBLE,
            'apex-sidebar--has-controls',
          );

          delete gridContainer._apexSidebarCollapse;
        });
    },
  };
})(Drupal, once);
