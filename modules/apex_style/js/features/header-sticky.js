/**
 * @file
 * APEX Style - Sticky Header Shadow.
 *
 * Adds/removes the .header-shadow class on the header when it becomes stuck
 * via position: sticky. A zero-height sentinel is inserted at the header's
 * natural position and watched with an IntersectionObserver.
 *
 * apex_theme's _header.html.twig prints .apex-header--sticky only while the
 * Primary Navigation region is empty, so on a page with a menu block this
 * behavior finds nothing to attach to.
 *
 * Same logic as nav-sticky.js, copied rather than shared: a shared helper
 * would mean changing nav-sticky.js, which this feature does not touch.
 *
 * @package Drupal\apex_style
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Per-header teardown state: the observer and the sentinel node it watches.
   *
   * A WeakMap, not expando properties, so nothing is left on the DOM node.
   */
  const headerState = new WeakMap();

  Drupal.behaviors.apexStyleHeaderSticky = {
    attach(context) {
      once('apex-style-header-sticky', '.apex-header--sticky', context).forEach(
        (header) => {
          const sentinel = document.createElement('div');
          sentinel.className = 'apex-sticky-sentinel';
          header.parentNode.insertBefore(sentinel, header);

          const observer = new IntersectionObserver(
            ([entry]) => {
              // "Not intersecting" is true on both sides of the viewport, so
              // the header is stuck only once the sentinel has left past the
              // root's top edge. rootBounds is null for a cross-origin root.
              const rootTop = entry.rootBounds ? entry.rootBounds.top : 0;
              const stuck =
                !entry.isIntersecting && entry.boundingClientRect.top < rootTop;

              header.classList.toggle('header-shadow', stuck);
            },
            {
              rootMargin: '0px',
              threshold: 0,
            },
          );

          observer.observe(sentinel);

          headerState.set(header, { observer, sentinel });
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
              state.observer.disconnect();
              state.sentinel.remove();
              headerState.delete(header);
            }

            header.classList.remove('header-shadow');
          });
      }
    },
  };
})(Drupal, once);
