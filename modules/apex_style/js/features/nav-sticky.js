/**
 * @file
 * APEX Style - Sticky Navigation Shadow.
 *
 * Adds/removes the .nav-primary-shadow class on the primary navigation
 * when it becomes stuck via position: sticky. A zero-height sentinel is
 * inserted at the nav's natural position and watched with an
 * IntersectionObserver.
 *
 * @package Drupal\apex_style
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Per-nav teardown state: the observer and the sentinel node it watches.
   *
   * A WeakMap, not expando properties, so nothing is left on the DOM node.
   */
  const navState = new WeakMap();

  Drupal.behaviors.apexStyleNavSticky = {
    attach(context) {
      once('apex-style-nav-sticky', '.apex-nav-primary', context).forEach(
        (nav) => {
          const sentinel = document.createElement('div');
          sentinel.className = 'apex-sticky-sentinel';
          nav.parentNode.insertBefore(sentinel, nav);

          const observer = new IntersectionObserver(
            ([entry]) => {
              // "Not intersecting" is true on both sides of the viewport, so
              // the nav is stuck only once the sentinel has left past the
              // root's top edge. rootBounds is null for a cross-origin root.
              const rootTop = entry.rootBounds ? entry.rootBounds.top : 0;
              const stuck =
                !entry.isIntersecting && entry.boundingClientRect.top < rootTop;

              nav.classList.toggle('nav-primary-shadow', stuck);
            },
            {
              rootMargin: '0px',
              threshold: 0,
            },
          );

          observer.observe(sentinel);

          navState.set(nav, { observer, sentinel });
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
              state.observer.disconnect();
              state.sentinel.remove();
              navState.delete(nav);
            }

            nav.classList.remove('nav-primary-shadow');
          });
      }
    },
  };
})(Drupal, once);
