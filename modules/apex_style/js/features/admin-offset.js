/**
 * @file
 * APEX Style - measures the admin bars pinned to the top of the window.
 *
 * Core Toolbar, core Navigation's top bar and Gin's versions of them sit fixed
 * at the top of the window for logged-in users. This script writes the height
 * of that stack as --apex-offset-top on <html>, so the sticky primary
 * navigation and the sticky header stick below it instead of under it. It
 * measures the bars itself: Gin publishes a fixed 54px as
 * --drupal-displace-offset-top even when its bar is taller or not fixed, so
 * that value is not read.
 *
 * Borrowed pattern, and why it applies: core's displace.js measures fixed
 * elements marked data-offset-top; this does the same for the bars actually
 * pinned at the top, because the published value cannot be trusted here.
 *
 * The gate is rendered, not fetched: ApexStyleHooks attaches this file only
 * when a sticky feature is on and the user has Toolbar or Navigation and its
 * permission (Service\Style\AdminBarOffset). On a page with no admin bar it
 * stops at once and writes nothing.
 *
 * nav-sticky.js and header-sticky.js read the value and write
 * --apex-scroll-offset, the space a scrolled-to element keeps above it.
 *
 * @package Drupal\apex_style
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * The CSS custom property this script owns.
   */
  const PROPERTY = '--apex-offset-top';

  /**
   * Elements that mark an admin bar at the top of the window.
   *
   * data-offset-top is core's contract for an element that displaces the
   * viewport. The others cover the bars when a theme drops that attribute
   * (Gin prints it on its top bar only when the page has tabs).
   */
  const BAR_SELECTOR = [
    '[data-offset-top]',
    '[data-drupal-admin-styles].top-bar',
    '#toolbar-administration .toolbar-bar',
    '#toolbar-administration .toolbar-tray-horizontal',
    '#gin-toolbar-bar',
    '#toolbar-administration-secondary',
  ].join(', ');

  /**
   * Finds the element that pins this one to the window, if any.
   *
   * @param {HTMLElement} element
   *   A bar, or an element inside one (core Toolbar's tray is absolute inside
   *   its fixed bar).
   *
   * @return {HTMLElement|null}
   *   The element itself or its closest ancestor that is fixed or sticky.
   */
  const pinnedAncestor = (element) => {
    let node = element;
    while (
      node &&
      node !== document.body &&
      node !== document.documentElement
    ) {
      const { position } = window.getComputedStyle(node);
      if (position === 'fixed' || position === 'sticky') {
        return node;
      }
      node = node.parentElement;
    }
    return null;
  };

  /**
   * Where a bar sits while it is pinned, in window coordinates.
   *
   * @param {HTMLElement} bar
   *   A bar element.
   *
   * @return {{top: number, bottom: number}|null}
   *   Its top and bottom edge once pinned, or null when it is hidden or not
   *   pinned (core's top bar is in the page flow below 64rem).
   */
  const pinnedBox = (bar) => {
    const pin = pinnedAncestor(bar);
    if (!pin) {
      return null;
    }
    const box = bar.getBoundingClientRect();
    const style = window.getComputedStyle(bar);
    if (box.height <= 0 || style.visibility === 'hidden') {
      return null;
    }
    if (window.getComputedStyle(pin).position === 'fixed') {
      return { top: box.top, bottom: box.bottom };
    }
    // A sticky bar: where it sits once stuck, wherever the page is scrolled.
    const pinTop =
      parseFloat(window.getComputedStyle(pin).insetBlockStart) || 0;
    const shift = pinTop - pin.getBoundingClientRect().top;
    return { top: box.top + shift, bottom: box.bottom + shift };
  };

  /**
   * Adds up the bars that stack down from the top edge of the window.
   *
   * @param {HTMLElement[]} bars
   *   The bar elements on the page.
   *
   * @return {number}
   *   The bottom edge of the last bar that touches the stack, in px; 0 when
   *   no bar is pinned at the top.
   */
  const measure = (bars) => {
    const boxes = bars
      .map(pinnedBox)
      .filter(Boolean)
      .sort((a, b) => a.top - b.top);
    let edge = 0;
    boxes.forEach((box) => {
      // One px of tolerance for rounding between stacked bars.
      if (box.top <= edge + 1 && box.bottom > edge) {
        edge = box.bottom;
      }
    });
    return Math.max(0, Math.ceil(edge));
  };

  /**
   * Per-page teardown state: the observer, the listeners and the pending frame.
   */
  let state = null;

  Drupal.behaviors.apexStyleAdminOffset = {
    attach() {
      const [root] = once('apex-style-admin-offset', 'html');
      if (!root) {
        return;
      }
      if (!document.querySelector(BAR_SELECTOR)) {
        return;
      }

      let current = null;
      let frame = 0;
      const watched = new WeakSet();
      // Watches each bar's size; set once schedule exists.
      let observer = null;

      // Core Toolbar and Gin add data-offset-top by script after load, so the
      // bars are looked up again on every measure and new ones are watched.
      const update = () => {
        frame = 0;
        const bars = Array.from(document.querySelectorAll(BAR_SELECTOR));
        if (observer) {
          bars
            .filter((bar) => !watched.has(bar))
            .forEach((bar) => {
              watched.add(bar);
              observer.observe(bar);
            });
        }
        const offset = measure(bars);
        if (offset === current) {
          return;
        }
        current = offset;
        if (offset) {
          root.style.setProperty(PROPERTY, `${offset}px`);
        } else {
          root.style.removeProperty(PROPERTY);
        }
        document.dispatchEvent(
          new CustomEvent('apex:offset-top', { detail: { offset } }),
        );
      };

      const schedule = () => {
        if (!frame) {
          frame = window.requestAnimationFrame(update);
        }
      };

      if (typeof window.ResizeObserver === 'function') {
        observer = new window.ResizeObserver(schedule);
      }

      update();
      // Core Toolbar sets its classes and the body padding after attach.
      schedule();
      window.addEventListener('resize', schedule, { passive: true });
      // Core announces offset changes through jQuery only (displace.js), so
      // this listener needs jQuery, which core's admin bars already load. It
      // is used only when the page has it; this module never adds it.
      if (window.jQuery) {
        window.jQuery(document).on('drupalViewportOffsetChange', schedule);
      }

      state = { root, observer, schedule, frame: () => frame };
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload' || !state) {
        return;
      }
      // A fragment detach (Ajax, BigPipe, a dialog) does not hold <html>, so
      // nothing is removed and the page-level listeners stay.
      const removed = once.remove('apex-style-admin-offset', 'html', context);
      if (removed.length > 0) {
        window.removeEventListener('resize', state.schedule);
        if (window.jQuery) {
          window
            .jQuery(document)
            .off('drupalViewportOffsetChange', state.schedule);
        }
        if (state.observer) {
          state.observer.disconnect();
        }
        window.cancelAnimationFrame(state.frame());
        state.root.style.removeProperty(PROPERTY);
        state = null;
      }
    },
  };
})(Drupal, once);
