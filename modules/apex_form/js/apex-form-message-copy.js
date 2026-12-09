/**
 * @file
 * APEX Form: a copy button on every inline status message.
 *
 * Always on. Puts the parent's shared copy button
 * (`Drupal.apex.clipboard.messageButton()`, library apex/clipboard) before
 * the close button the theme's messages.js adds, so a visitor can copy a
 * message (an error to paste into a support request, an order number). The
 * copy routine, its http fallback and the glyph all live in the parent; this
 * file only places the button.
 *
 * Toasts get their own copy button from apex_toast: a toast is a new element
 * without `data-drupal-selector="messages"`, so this never doubles one.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * The inline message element, as the theme's template marks it.
   *
   * @const {string}
   */
  const MESSAGE = '[data-drupal-selector="messages"]';

  /**
   * Places the copy button in one message's button group.
   *
   * The library depends on apex_theme/messages, so the theme's close button
   * group normally exists already; if it does not (another theme, or the
   * close button failed), the group is created here.
   *
   * @param {HTMLElement} message
   *   The message element.
   */
  const addCopyButton = (message) => {
    const button = Drupal.apex.clipboard.messageButton(message);
    let group = message.querySelector('.messages__button');
    if (!group) {
      group = document.createElement('div');
      group.className = 'messages__button';
      (
        message.querySelector('[data-drupal-selector="messages-container"]') ??
        message
      ).append(group);
    }
    group.prepend(button);
  };

  /**
   * Adds the copy button to inline status messages.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexFormMessageCopy = {
    attach(context) {
      once('apex-form-message-copy', MESSAGE, context).forEach(addCopyButton);
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-form-message-copy', MESSAGE, context)
        .forEach((message) => {
          message.querySelector('.messages__copy')?.remove();
        });
    },
  };
})(Drupal, once);
