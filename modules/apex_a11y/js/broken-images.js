/**
 * @file
 * Broken image placeholder for APEX accessibility.
 *
 * Detects images that fail to load and replaces them with accessible
 * placeholder elements. Supports a custom message via theme settings
 * or falls back to "Image not available". Announces the failure to
 * screen readers via Drupal.announce().
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once, drupalSettings) => {
  /**
   * Returns the placeholder message from settings or default.
   *
   * @return {string}
   *   The placeholder text to display.
   */
  const getPlaceholderMessage = () => {
    const custom = drupalSettings.apex_a11y?.brokenImageMessage;
    return custom || Drupal.t('Image not available');
  };

  /**
   * Creates an accessible placeholder for a broken image.
   *
   * @param {HTMLImageElement} img
   *   The broken image element.
   * @param {string} message
   *   The placeholder message text.
   */
  const replaceBrokenImage = (img, message) => {
    if (img.classList.contains('apex-a11y-img--replaced')) {
      return;
    }

    img.classList.add('apex-a11y-img--replaced');

    const placeholder = document.createElement('div');
    placeholder.className = 'apex-a11y-img-placeholder';

    // Copy dimensions only if the image has them.
    if (img.offsetWidth > 0) {
      placeholder.style.inlineSize = `${img.offsetWidth}px`;
    }
    if (img.offsetHeight > 0) {
      placeholder.style.blockSize = `${img.offsetHeight}px`;
    }

    placeholder.textContent = message;
    placeholder.setAttribute('role', 'img');
    placeholder.setAttribute('aria-label', message);

    img.style.display = 'none';
    img.parentNode.insertBefore(placeholder, img);

    if (Drupal.announce) {
      Drupal.announce(Drupal.t('An image failed to load'));
    }
  };

  /**
   * APEX broken image placeholder behavior.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches broken image detection to all images.
   */
  Drupal.behaviors.apexA11yBrokenImages = {
    attach(context) {
      const message = getPlaceholderMessage();

      once('apex-a11y-broken-images', 'img', context).forEach((img) => {
        // Image already loaded and broken.
        if (img.complete && img.naturalHeight === 0 && img.src) {
          replaceBrokenImage(img, message);
          return;
        }

        // Listen for future load failures.
        img.addEventListener(
          'error',
          () => {
            replaceBrokenImage(img, message);
          },
          { once: true },
        );
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once.remove('apex-a11y-broken-images', 'img', context);
    },
  };
})(Drupal, once, drupalSettings);
