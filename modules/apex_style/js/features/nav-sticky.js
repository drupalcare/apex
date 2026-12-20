/**
 * @file
 * APEX Style - Sticky Navigation: shadow and scroll offset.
 *
 * Adds/removes the .nav-primary-shadow class on the primary navigation
 * when it becomes stuck via position: sticky. A zero-height sentinel is
 * inserted at the nav's natural position and watched with an
 * IntersectionObserver.
 *
 * The nav sticks below a top admin bar: admin-offset.js writes the bar's
 * height as --apex-offset-top (only for users who have one), and
 * nav-sticky.css sticks at that value. The observer's top edge moves down by
 * the same amount, so the shadow appears when the nav reaches the bar.
 *
 * This file also owns --apex-scroll-offset, the space a scrolled-to element
 * keeps above it (apex_theme declares it as 0 and names apex_style as its
 * owner): the admin bar plus the stuck nav, so skip links and anchor jumps
 * land below both. Core Toolbar already pads the root's scroll area by its
 * own height, so only the part it leaves is added.
 *
 * @package Drupal\apex_style
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Per-nav teardown state: observers, listeners and the sentinel node.
   *
   * A WeakMap, not expando properties, so nothing is left on the DOM node.
   */
  const navState = new WeakMap();

  /**
   * The height of a top admin bar, from admin-offset.js; 0 when none.
   *
   * @return {number}
   *   The offset in px.
   */
  const adminOffset = () =>
    parseFloat(
      window
        .getComputedStyle(document.documentElement)
        .getPropertyValue('--apex-offset-top'),
    ) || 0;

  Drupal.behaviors.apexStyleNavSticky = {
    attach(context) {
      once('apex-style-nav-sticky', '.apex-nav-primary', context).forEach(
        (nav) => {
          const root = document.documentElement;
          const sentinel = document.createElement('div');
          sentinel.className = 'apex-sticky-sentinel';
          nav.parentNode.insertBefore(sentinel, nav);

          const state = { sentinel, observer: null, frame: 0 };

          // Watches the sentinel against the window's top edge, moved down by
          // the admin bar. Made again when the bar's height changes, because
          // an observer's margin cannot be changed.
          const watch = () => {
            if (state.observer) {
              state.observer.disconnect();
            }
            state.observer = new IntersectionObserver(
              ([entry]) => {
                // "Not intersecting" is true on both sides of the viewport, so
                // the nav is stuck only once the sentinel has left past the
                // root's top edge. rootBounds is null for a cross-origin root.
                const rootTop = entry.rootBounds ? entry.rootBounds.top : 0;
                const stuck =
                  !entry.isIntersecting &&
                  entry.boundingClientRect.top < rootTop;

                nav.classList.toggle('nav-primary-shadow', stuck);
              },
              {
                rootMargin: `${-adminOffset()}px 0px 0px 0px`,
                threshold: 0,
              },
            );
            state.observer.observe(sentinel);
          };

          // The admin bar plus the stuck nav, less what core Toolbar's own
          // scroll padding already covers. The nav's height is capped at half
          // the window, so an open mobile menu does not push targets away.
          const writeScrollOffset = () => {
            state.frame = 0;
            if (window.getComputedStyle(nav).position !== 'sticky') {
              root.style.removeProperty('--apex-scroll-offset');
              return;
            }
            const height = Math.min(
              nav.getBoundingClientRect().height,
              window.innerHeight / 2,
            );
            const padding =
              parseFloat(
                window.getComputedStyle(root).scrollPaddingBlockStart,
              ) || 0;
            const value = Math.ceil(
              Math.max(height, adminOffset() + height - padding),
            );
            root.style.setProperty('--apex-scroll-offset', `${value}px`);
          };

          const schedule = () => {
            if (!state.frame) {
              state.frame = window.requestAnimationFrame(writeScrollOffset);
            }
          };

          const onOffset = () => {
            watch();
            schedule();
          };

          watch();
          schedule();
          if (typeof window.ResizeObserver === 'function') {
            state.resize = new window.ResizeObserver(schedule);
            state.resize.observe(nav);
          }
          window.addEventListener('resize', schedule, { passive: true });
          document.addEventListener('apex:offset-top', onOffset);
          // Core Toolbar rewrites the root's scroll padding on this event,
          // which core sends through jQuery only (displace.js). Used only
          // when the page already has jQuery; this module never adds it.
          if (window.jQuery) {
            window.jQuery(document).on('drupalViewportOffsetChange', schedule);
          }
          Object.assign(state, { schedule, onOffset });

          navState.set(nav, state);
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once
          .remove('apex-style-nav-sticky', '.apex-nav-primary', context)
          .forEach((nav) => {
            const state = navState.get(nav);

            if (state) {
              if (state.observer) {
                state.observer.disconnect();
              }
              if (state.resize) {
                state.resize.disconnect();
              }
              window.removeEventListener('resize', state.schedule);
              document.removeEventListener('apex:offset-top', state.onOffset);
              if (window.jQuery) {
                window
                  .jQuery(document)
                  .off('drupalViewportOffsetChange', state.schedule);
              }
              window.cancelAnimationFrame(state.frame);
              state.sentinel.remove();
              navState.delete(nav);
              document.documentElement.style.removeProperty(
                '--apex-scroll-offset',
              );
            }

            nav.classList.remove('nav-primary-shadow');
          });
      }
    },
  };
})(Drupal, once);
