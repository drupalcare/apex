/**
 * @file
 * Clickable image detection for APEX display.
 *
 * Adds a CSS class to linked images for full-width display, zoom-in
 * on hover, pointer cursor, and focus ring. Uses broad matching (a img)
 * to catch nested markup, with exclusions for sensitive contexts.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Selectors for ancestor elements that should be excluded.
   *
   * Images inside these containers do not receive the clickable class.
   *
   * @type {string}
   */
  const EXCLUDED_ANCESTORS = [
    '.site-logo',
    '.field--name-user-picture',
    '.field--type-text-long',
    '.field--type-text-with-summary',
    '.apex-comment__picture',
    '.node__author-image',
    '.menu',
    '.toolbar-bar',
    '#toolbar-administration',
    '.form-item',
    '.form-wrapper',
  ].join(', ');

  /**
   * APEX clickable images behavior.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches clickable class to linked images.
   */
  Drupal.behaviors.apexDisplayClickableImages = {
    attach(context) {
      once('apex-display-clickable-img', 'a img, a picture', context).forEach(
        (el) => {
          // Skip if inside excluded containers.
          if (el.closest(EXCLUDED_ANCESTORS)) {
            return;
          }

          // Skip elements with "icon" in their class or parent's class.
          if (
            el.classList.contains('icon') ||
            el.parentElement?.classList.contains('icon')
          ) {
            return;
          }

          // Find the ancestor <a> element.
          const link = el.closest('a');
          if (!link) {
            return;
          }

          // Only the class is added: an <a> is already focusable and
          // announced as a link. No role, tabindex or Space handler, since
          // preventDefault() on Space would block keyboard page scrolling.
          link.classList.add('apex-display-img--clickable');
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-display-clickable-img', 'a img, a picture', context)
        .forEach((el) => {
          const link = el.closest('a');
          if (!link) {
            return;
          }
          link.classList.remove('apex-display-img--clickable');
        });
    },
  };
})(Drupal, once);
