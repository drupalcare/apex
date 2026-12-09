/**
 * @file
 * Admin JavaScript for the APEX color scheme add/edit form.
 *
 * Owns the expand-all / collapse-all controls on the 32-region accordion and
 * the "modified" marker on a color input. Nothing here is AI-specific.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * APEX Schemes namespace.
   */
  Drupal.apexSchemes = Drupal.apexSchemes || {};

  /**
   * Opens or closes every accordion panel in the regions wrapper.
   *
   * @param {boolean} open - TRUE to expand all panels, FALSE to collapse.
   */
  Drupal.apexSchemes.setAllRegionsOpen = function (open) {
    const details = document.querySelectorAll('#regions-wrapper details');
    details.forEach((detail) => {
      detail.open = open;
    });
  };

  /**
   * Initialize color field interactions and accordion controls.
   */
  Drupal.behaviors.apexSchemesSchemeForm = {
    attach(context) {
      once('apex-scheme-color-fields', 'input[type="color"]', context).forEach(
        (input) => {
          input.addEventListener('change', () => {
            input.classList.add('color-modified');
          });
        },
      );

      // Bind accordion controls via data attributes.
      once(
        'apex-scheme-accordion-controls',
        '[data-apex-action]',
        context,
      ).forEach((button) => {
        button.addEventListener('click', (event) => {
          event.preventDefault();
          const action = button.getAttribute('data-apex-action');
          if (action === 'expand-all') {
            Drupal.apexSchemes.setAllRegionsOpen(true);
          } else if (action === 'collapse-all') {
            Drupal.apexSchemes.setAllRegionsOpen(false);
          }
        });
      });
    },
    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove('apex-scheme-color-fields', 'input[type="color"]', context);
        once.remove(
          'apex-scheme-accordion-controls',
          '[data-apex-action]',
          context,
        );
      }
    },
  };
})(Drupal, once);
