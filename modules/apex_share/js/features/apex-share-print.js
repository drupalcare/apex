/**
 * @file
 * APEX Share - Print button behavior.
 *
 * Attaches a click handler to the print button that triggers window.print().
 *
 * Uses Drupal.behaviors with once() for proper attach/detach lifecycle.
 *
 * @package Drupal\apex_share
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Handles print button click.
   *
   * @param {Event} event
   *   The click event.
   */
  function handlePrintClick(event) {
    event.preventDefault();
    window.print();
  }

  /**
   * Print button behavior.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexSharePrint = {
    attach(context) {
      const buttons = once(
        'apex-share-print',
        '[data-apex-share-print]',
        context,
      );

      buttons.forEach((button) => {
        button.addEventListener('click', handlePrintClick);
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const buttons = once.remove(
        'apex-share-print',
        '[data-apex-share-print]',
        context,
      );

      buttons.forEach((button) => {
        button.removeEventListener('click', handlePrintClick);
      });
    },
  };
})(Drupal, once);
