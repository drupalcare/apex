/**
 * @file
 * APEX Style - Sticky Header: shadow and scroll offset.
 *
 * Adds/removes the .header-shadow class on the header when it becomes stuck
 * via position: sticky. A zero-height sentinel is inserted at the header's
 * natural position and watched with an IntersectionObserver.
 *
 * apex_theme's _header.html.twig prints .apex-header--sticky only while the
 * Primary Navigation region is empty, so on a page with a menu block this
 * behavior finds nothing to attach to, and nav-sticky.js owns the offsets.
 *
 * The header sticks below a top admin bar: admin-offset.js writes the bar's
 * height as --apex-offset-top (only for users who have one), and
 * header-sticky.css sticks at that value. The observer's top edge moves down
 * by the same amount, so the shadow appears when the header reaches the bar.
 *
 * This file also writes --apex-scroll-offset, the space a scrolled-to element
 * keeps above it (apex_theme declares it as 0 and names apex_style as its
 * owner): the admin bar plus the stuck header. Core Toolbar already pads the
 * root's scroll area by its own height, so only the part it leaves is added.
 *
 * Same logic as nav-sticky.js, copied rather than shared, as before: the two
 * never run on one page, and each stays removable on its own.
 *
 * @package Drupal\apex_style
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Per-header teardown state: observers, listeners and the sentinel node.
   *
   * A WeakMap, not expando properties, so nothing is left on the DOM node.
   */
  const headerState = new WeakMap();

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

  Drupal.behaviors.apexStyleHeaderSticky = {
    attach(context) {
      once('apex-style-header-sticky', '.apex-header--sticky', context).forEach(
        (header) => {
          const root = document.documentElement;
          const sentinel = document.createElement('div');
          sentinel.className = 'apex-sticky-sentinel';
          header.parentNode.insertBefore(sentinel, header);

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
                // the header is stuck only once the sentinel has left past the
                // root's top edge. rootBounds is null for a cross-origin root.
                const rootTop = entry.rootBounds ? entry.rootBounds.top : 0;
                const stuck =
                  !entry.isIntersecting &&
                  entry.boundingClientRect.top < rootTop;

                header.classList.toggle('header-shadow', stuck);
              },
              {
                rootMargin: `${-adminOffset()}px 0px 0px 0px`,
                threshold: 0,
              },
            );
            state.observer.observe(sentinel);
          };

          // The admin bar plus the stuck header, less what core Toolbar's own
          // scroll padding already covers. The header's height is capped at half
          // the window, so an open mobile menu does not push targets away.
          const writeScrollOffset = () => {
            state.frame = 0;
            if (window.getComputedStyle(header).position !== 'sticky') {
              root.style.removeProperty('--apex-scroll-offset');
              return;
            }
            const height = Math.min(
              header.getBoundingClientRect().height,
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
            state.resize.observe(header);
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

          headerState.set(header, state);
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once
          .remove('apex-style-header-sticky', '.apex-header--sticky', context)
          .forEach((header) => {
            const state = headerState.get(header);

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
              headerState.delete(header);
              document.documentElement.style.removeProperty(
                '--apex-scroll-offset',
              );
            }

            header.classList.remove('header-shadow');
          });
      }
    },
  };
})(Drupal, once);
