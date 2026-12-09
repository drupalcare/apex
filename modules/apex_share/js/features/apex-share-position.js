/**
 * @file
 * APEX Share - Position scroll behavior.
 *
 * Detects scroll direction and toggles the .apex-share--scroll-hidden class
 * on floating and bottom-bar share navigations. Hides on scroll down,
 * shows on scroll up.
 *
 * Uses Drupal.behaviors with once() for proper attach/detach lifecycle.
 *
 * @package Drupal\apex_share
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Minimum scroll delta in pixels before toggling visibility.
   *
   * @type {number}
   */
  const SCROLL_THRESHOLD = 10;

  /**
   * Scroll direction detection and toggle behavior.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexSharePosition = {
    attach(context) {
      const navs = once(
        'apex-share-position',
        '[data-apex-share-scroll-toggle]',
        context,
      );

      navs.forEach((nav) => {
        let lastScrollY = window.scrollY;

        const onScroll = () => {
          const currentY = window.scrollY;
          const delta = currentY - lastScrollY;

          if (Math.abs(delta) < SCROLL_THRESHOLD) {
            return;
          }

          if (delta > 0) {
            nav.classList.add('apex-share--scroll-hidden');
          } else {
            nav.classList.remove('apex-share--scroll-hidden');
          }

          lastScrollY = currentY;
        };

        nav._apexShareScrollHandler = onScroll;
        window.addEventListener('scroll', onScroll, { passive: true });
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const navs = once.remove(
        'apex-share-position',
        '[data-apex-share-scroll-toggle]',
        context,
      );

      navs.forEach((nav) => {
        if (nav._apexShareScrollHandler) {
          window.removeEventListener('scroll', nav._apexShareScrollHandler);
          delete nav._apexShareScrollHandler;
        }
      });
    },
  };
})(Drupal, once);
