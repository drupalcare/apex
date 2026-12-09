/**
 * @file
 * APEX Performance - Sizes Auto for Lazy-Loaded Images.
 *
 * Adds `sizes="auto"` to lazy-loaded images that are missing a `sizes`
 * attribute. This lets the browser compute the correct size for responsive
 * images based on their rendered layout width.
 *
 * Only targets images with `loading="lazy"` that do NOT already have a
 * `sizes` attribute, avoiding conflicts with explicitly set sizes from
 * apex_responsive_image or other modules.
 *
 * Progressive enhancement: browsers that don't support `sizes="auto"`
 * treat it as an invalid value and fall back to the default (`100vw`),
 * which is the same behavior as having no `sizes` attribute.
 *
 * @see https://web.dev/articles/sizes-attribute
 *
 * @package Drupal\apex_performance
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * APEX Performance sizes="auto" behavior.
   *
   * @namespace Drupal.behaviors.apexPerformanceSizesAuto
   *
   * @prop {Function} attach
   *   Adds sizes="auto" to qualifying images.
   */
  Drupal.behaviors.apexPerformanceSizesAuto = {
    attach(context) {
      const images = once(
        'apex-performance-sizes-auto',
        'img[loading="lazy"][srcset]:not([sizes])',
        context,
      );

      images.forEach((img) => {
        img.setAttribute('sizes', 'auto');
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once.remove(
        'apex-performance-sizes-auto',
        'img[loading="lazy"][srcset]:not([sizes])',
        context,
      );
    },
  };
})(Drupal, once);
