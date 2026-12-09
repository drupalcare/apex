/**
 * @file
 * APEX Menu: "Fold on small screens" for the sidebar menu type.
 *
 * Below the menu's breakpoint the sidebar list is closed behind one button
 * (a disclosure: aria-expanded on the button, aria-controls on the list), so
 * a long section menu does not push the page content down. Which widths fold
 * is decided by the breakpoint CSS (css/breakpoints/sidebar/*), never here:
 * above the breakpoint the button is not shown and the list is always open,
 * whatever this script last set.
 *
 * @package apex_menu
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Opens or closes one fold.
   *
   * @param {HTMLButtonElement} toggle
   *   The fold button.
   * @param {boolean} open
   *   TRUE to open.
   */
  const setOpen = (toggle, open) => {
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    const nav = toggle.closest('.apex-menu');
    if (nav) {
      nav.classList.toggle('is-unfolded', open);
    }
  };

  /**
   * Wires the fold buttons.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexMenuSideFold = {
    attach(context) {
      once(
        'apex-menu-side-fold',
        '[data-apex-menu-fold-toggle]',
        context,
      ).forEach((toggle) => {
        const fold = document.getElementById(
          toggle.getAttribute('aria-controls'),
        );
        if (!fold) {
          return;
        }

        toggle.addEventListener('click', () => {
          setOpen(toggle, toggle.getAttribute('aria-expanded') !== 'true');
        });

        // Escape inside an open fold closes it and returns focus to the
        // button, but only while the button is on screen (small screens):
        // above the breakpoint Escape belongs to the menu's own submenus.
        fold.addEventListener('keydown', (event) => {
          if (
            event.key !== 'Escape' ||
            toggle.getAttribute('aria-expanded') !== 'true' ||
            toggle.offsetParent === null
          ) {
            return;
          }
          event.preventDefault();
          setOpen(toggle, false);
          toggle.focus();
        });
      });
    },
  };
})(Drupal, once);
