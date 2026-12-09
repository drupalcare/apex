/**
 * @file
 * APEX slide animation utilities.
 *
 * Provides slideUp, slideDown, and slideToggle functions for collapsible
 * content. Used by comments, accordions, menus, and other expandable elements.
 *
 * @namespace Drupal.apex
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal) {
  /**
   * APEX helper functions namespace.
   *
   * @namespace
   */
  Drupal.apex = Drupal.apex || {};

  /**
   * Animation duration in milliseconds.
   *
   * @const {number}
   */
  const ANIMATION_DURATION = 300;

  /**
   * Store active animations for cleanup.
   *
   * @type {WeakMap}
   */
  const activeAnimations = new WeakMap();

  /**
   * Check if user prefers reduced motion.
   *
   * @returns {boolean}
   *   TRUE if user prefers reduced motion.
   */
  const prefersReducedMotion = () =>
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /**
   * Clears animation timeout for an element.
   *
   * @param {HTMLElement} element
   *   The element with active animation.
   */
  const clearAnimationTimeout = (element) => {
    const timeoutId = activeAnimations.get(element);
    if (timeoutId) {
      clearTimeout(timeoutId);
      activeAnimations.delete(element);
    }
  };

  /**
   * Slides up (collapse) an element.
   *
   * @param {HTMLElement} element
   *   The element to collapse.
   * @param {number} [duration]
   *   Animation duration in milliseconds.
   * @param {Function} [callback]
   *   Optional callback after animation.
   *
   * @returns {boolean}
   *   Success status.
   */
  Drupal.apex.slideUp = (
    element,
    duration = ANIMATION_DURATION,
    callback = null,
  ) => {
    if (!element || !(element instanceof HTMLElement)) {
      return false;
    }

    // Clear any existing animation.
    clearAnimationTimeout(element);

    if (prefersReducedMotion()) {
      element.style.display = 'none';
      element.classList.add('hidden');
      if (callback) {
        callback();
      }
      return true;
    }

    element.style.overflow = 'hidden';
    element.style.height = `${element.offsetHeight}px`;
    element.style.transition = `height ${duration}ms ease-in-out`;

    requestAnimationFrame(() => {
      element.style.height = '0';
    });

    const timeoutId = setTimeout(() => {
      element.style.display = 'none';
      element.classList.add('hidden');
      element.style.removeProperty('height');
      element.style.removeProperty('overflow');
      element.style.removeProperty('transition');
      activeAnimations.delete(element);
      if (callback) {
        callback();
      }
    }, duration);

    activeAnimations.set(element, timeoutId);
    return true;
  };

  /**
   * Slides down (expand) an element.
   *
   * @param {HTMLElement} element
   *   The element to expand.
   * @param {number} [duration]
   *   Animation duration in milliseconds.
   * @param {string} [displayValue]
   *   The display value when shown.
   * @param {Function} [callback]
   *   Optional callback after animation.
   *
   * @returns {boolean}
   *   Success status.
   */
  Drupal.apex.slideDown = (
    element,
    duration = ANIMATION_DURATION,
    displayValue = 'block',
    callback = null,
  ) => {
    if (!element || !(element instanceof HTMLElement)) {
      return false;
    }

    // Clear any existing animation.
    clearAnimationTimeout(element);

    element.classList.remove('hidden');
    element.style.display = displayValue;

    if (prefersReducedMotion()) {
      if (callback) {
        callback();
      }
      return true;
    }

    const height = element.scrollHeight;
    element.style.overflow = 'hidden';
    element.style.height = '0';
    element.style.transition = `height ${duration}ms ease-in-out`;

    requestAnimationFrame(() => {
      element.style.height = `${height}px`;
    });

    const timeoutId = setTimeout(() => {
      element.style.removeProperty('height');
      element.style.removeProperty('overflow');
      element.style.removeProperty('transition');
      activeAnimations.delete(element);
      if (callback) {
        callback();
      }
    }, duration);

    activeAnimations.set(element, timeoutId);
    return true;
  };

  /**
   * Toggles slide animation on an element.
   *
   * @param {HTMLElement} element
   *   The element to toggle.
   * @param {number} [duration]
   *   Animation duration in milliseconds.
   * @param {string} [displayValue]
   *   The display value when shown.
   * @param {Function} [callback]
   *   Optional callback after animation.
   *
   * @returns {boolean}
   *   Success status.
   */
  Drupal.apex.slideToggle = (
    element,
    duration = ANIMATION_DURATION,
    displayValue = 'block',
    callback = null,
  ) => {
    if (!element || !(element instanceof HTMLElement)) {
      return false;
    }

    // Prevent rapid toggling during animation.
    if (activeAnimations.has(element)) {
      return false;
    }

    const isHidden =
      element.classList.contains('hidden') ||
      window.getComputedStyle(element).display === 'none';

    if (isHidden) {
      return Drupal.apex.slideDown(element, duration, displayValue, callback);
    }
    return Drupal.apex.slideUp(element, duration, callback);
  };

  /**
   * Cleanup function for module unload.
   */
  Drupal.apex.cleanupAnimations = () => {
    activeAnimations.forEach((timeoutId) => {
      clearTimeout(timeoutId);
    });
  };
})(Drupal);
