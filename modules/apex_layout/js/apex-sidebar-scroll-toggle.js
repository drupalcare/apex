/**
 * @file
 * APEX Layout - Sidebar toggle bar scroll behavior.
 *
 * Detects scroll direction and toggles visibility of the sidebar toggle bar.
 * The bar starts hidden, shows on scroll up and hides on scroll down.
 *
 * Below the main region collapse breakpoint (data-apex-breakpoint on HTML)
 * the bar is hidden and scroll detection is paused.
 *
 * @package Drupal\apex_layout
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC, Alaa Haddad
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Minimum scroll delta in pixels before toggling visibility.
   *
   * @type {number}
   */
  const SCROLL_THRESHOLD = 10;

  /**
   * CSS class applied when the bar is hidden (slid below the top border).
   *
   * @type {string}
   */
  const CLASS_HIDDEN = 'apex-sidebar__toggle-bar--scroll-hidden';

  /**
   * Reads the global collapse breakpoint from the HTML element.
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
   * Scroll direction detection and toggle behavior for sidebar toggle bar.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexSidebarScrollToggle = {
    attach(context) {
      const bars = once(
        'apex-sidebar-scroll-toggle',
        '[data-apex-sidebar-scroll-toggle]',
        context,
      );

      bars.forEach((bar) => {
        let lastScrollY = window.scrollY;
        let scrollActive = true;

        /* Start hidden - bar slides in on first scroll up. */
        bar.classList.add(CLASS_HIDDEN);

        const onScroll = () => {
          if (!scrollActive) {
            return;
          }

          const currentY = window.scrollY;
          const delta = currentY - lastScrollY;

          if (Math.abs(delta) < SCROLL_THRESHOLD) {
            return;
          }

          if (delta > 0) {
            bar.classList.add(CLASS_HIDDEN);
          } else {
            bar.classList.remove(CLASS_HIDDEN);
          }

          lastScrollY = currentY;
        };

        bar._apexSidebarScrollHandler = onScroll;
        window.addEventListener('scroll', onScroll, { passive: true });

        /* Breakpoint-based activation: disable below collapse breakpoint. */
        const breakpoint = getGlobalBreakpoint();
        if (breakpoint > 0) {
          const mq = window.matchMedia(belowBreakpointQuery(breakpoint));
          const mHandler = (e) => {
            scrollActive = !e.matches;
            if (e.matches) {
              bar.classList.add(CLASS_HIDDEN);
            }
          };
          mq.addEventListener('change', mHandler);
          bar._apexSidebarScrollMq = mq;
          bar._apexSidebarScrollMqHandler = mHandler;

          /* Initial check. */
          if (mq.matches) {
            scrollActive = false;
          }
        }
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const bars = once.remove(
        'apex-sidebar-scroll-toggle',
        '[data-apex-sidebar-scroll-toggle]',
        context,
      );

      bars.forEach((bar) => {
        if (bar._apexSidebarScrollHandler) {
          window.removeEventListener('scroll', bar._apexSidebarScrollHandler);
          delete bar._apexSidebarScrollHandler;
        }
        if (bar._apexSidebarScrollMq && bar._apexSidebarScrollMqHandler) {
          bar._apexSidebarScrollMq.removeEventListener(
            'change',
            bar._apexSidebarScrollMqHandler,
          );
          delete bar._apexSidebarScrollMq;
          delete bar._apexSidebarScrollMqHandler;
        }
        bar.classList.remove(CLASS_HIDDEN);
      });
    },
  };
})(Drupal, once);
