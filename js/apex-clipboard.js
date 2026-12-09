/**
 * @file
 * APEX shared copy-to-clipboard: the one copy routine and copy button.
 *
 * Lives in the parent because apex_share (copy link), apex_form (copy an
 * inline status message), apex_toast (copy a toast) and apex_blueprint (copy
 * a selector) all copy text. Each used to carry its own routine, and they had
 * drifted: apex_share announced "Link copied" even when the fallback copied
 * nothing. One routine means one behavior and one fix.
 *
 * The write path is the one apex_blueprint proved: the Clipboard API exists
 * only in a secure context (https, localhost), so a site served over plain
 * http has no navigator.clipboard and a hidden textarea plus
 * execCommand('copy') does it there. execCommand is deprecated but is the
 * only way to copy outside a secure context, and copy is always on.
 *
 * The icon is the Google Material `content_copy` file (and `check` once
 * copied) in images/icons/material/, drawn by
 * css/components/apex-icon-button.css on `.apex-copy__icon`. This file emits
 * no SVG.
 *
 * ADDING A CONSUMER: depend on `apex/clipboard`, then call
 * `Drupal.apex.clipboard.copy(button, text, {done, failed})` with your own
 * translated strings, or `messageButton(message)` for a status message.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal) => {
  Drupal.apex = Drupal.apex || {};

  /**
   * How long the button shows the copied state, in milliseconds.
   *
   * @const {number}
   */
  const DONE_MS = 2000;

  /**
   * The class a button carries while it shows the copied state.
   *
   * @const {string}
   */
  const DONE_CLASS = 'apex-copy--done';

  /**
   * The pending "back to normal" timer per button, so a second copy restarts
   * the confirmation instead of cutting it short.
   *
   * @type {WeakMap<HTMLElement, number>}
   */
  const doneTimers = new WeakMap();

  /**
   * Copies text with the fallback that works without a secure context.
   *
   * @param {string} text
   *   The text to copy.
   *
   * @return {Promise<void>}
   *   Resolves when copied; rejects when nothing was copied.
   */
  const write = (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise((resolve, reject) => {
      // Selecting the textarea takes focus; give it back afterwards so a
      // keyboard user stays on the button they pressed.
      const active = document.activeElement;
      const area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.className = 'visually-hidden';
      document.body.appendChild(area);
      area.select();
      let copied = false;
      try {
        copied = document.execCommand('copy');
      } catch {
        copied = false;
      }
      area.remove();
      if (active instanceof HTMLElement) {
        active.focus({ preventScroll: true });
      }
      if (copied) {
        resolve();
        return;
      }
      reject(new Error('execCommand copy failed'));
    });
  };

  /**
   * Shows the copied state on a button for DONE_MS.
   *
   * @param {HTMLElement} button
   *   The button that was pressed.
   */
  const showDone = (button) => {
    clearTimeout(doneTimers.get(button));
    button.classList.add(DONE_CLASS);
    doneTimers.set(
      button,
      setTimeout(() => {
        button.classList.remove(DONE_CLASS);
        doneTimers.delete(button);
      }, DONE_MS),
    );
  };

  /**
   * Copies text, confirms on the button, and announces the result.
   *
   * The strings are the caller's, so each feature keeps its own wording and
   * every Drupal.t() call stays a literal the translation extractor can see.
   *
   * @param {HTMLElement} button
   *   The button that was pressed; it carries the copied state.
   * @param {string} text
   *   The text to copy.
   * @param {{done: string, failed: string}} messages
   *   Translated announcements for success and failure.
   *
   * @return {Promise<boolean>}
   *   TRUE when the text was copied.
   */
  const copy = (button, text, messages) => {
    if (!text) {
      Drupal.announce(messages.failed, 'assertive');
      return Promise.resolve(false);
    }
    return write(text).then(
      () => {
        showDone(button);
        Drupal.announce(messages.done);
        return true;
      },
      () => {
        Drupal.announce(messages.failed, 'assertive');
        return false;
      },
    );
  };

  /**
   * Builds an icon-only copy button: the icon plus a visually hidden label.
   *
   * The label is written as text and as an attribute, never inside a markup
   * string: a translation is data.
   *
   * @param {string} label
   *   The translated button label.
   *
   * @return {HTMLButtonElement}
   *   The button, not yet in the document.
   */
  const createButton = (label) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'apex-icon-button apex-copy';
    button.title = label;
    const icon = document.createElement('span');
    icon.className = 'apex-icon-button__icon apex-copy__icon';
    icon.setAttribute('aria-hidden', 'true');
    const text = document.createElement('span');
    text.className = 'visually-hidden';
    text.textContent = label;
    button.append(icon, text);
    return button;
  };

  /**
   * Builds the copy button for one status message (inline or toast).
   *
   * Copies the rendered text of the message's `.messages__content`, so a
   * grouped list becomes one line per item and the visually hidden type
   * heading (in `.messages__header`) is never copied. Reads it at click
   * time, so content moved in later (the toast moves nodes) is what counts.
   *
   * @param {HTMLElement} message
   *   The element holding `.messages__content`.
   *
   * @return {HTMLButtonElement}
   *   The wired button, with the `messages__copy` class for designs.
   */
  const messageButton = (message) => {
    const button = createButton(Drupal.t('Copy message'));
    button.classList.add('messages__copy');
    button.addEventListener('click', () => {
      const content = message.querySelector('.messages__content') ?? message;
      copy(button, (content.innerText || content.textContent || '').trim(), {
        done: Drupal.t('Message copied'),
        failed: Drupal.t('Could not copy the message'),
      });
    });
    return button;
  };

  /**
   * Public API.
   *
   * @namespace
   */
  Drupal.apex.clipboard = Object.freeze({
    write,
    copy,
    createButton,
    messageButton,
    DONE_CLASS,
  });
})(Drupal);
