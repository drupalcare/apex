/**
 * @file
 * APEX Share - Copy link and Web Share API behaviors.
 *
 * Provides two features:
 * 1. Copy Link: Copies the page URL to clipboard with visual feedback.
 * 2. Web Share API: Shows a native share button on supported browsers.
 *
 * Uses Drupal.behaviors with once() for proper attach/detach lifecycle.
 *
 * @package Drupal\apex_share
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Handles copy button click.
   *
   * The copy itself, its http fallback, the copied state (`apex-copy--done`,
   * which swaps the icon) and the announcement are the parent's shared
   * routine (apex/clipboard); this supplies only the URL and the wording.
   *
   * @param {Event} event
   *   The click event.
   */
  const handleCopyClick = (event) => {
    const button = event.currentTarget;
    const url = button.getAttribute('data-apex-share-copy');

    if (!url) {
      return;
    }

    Drupal.apex.clipboard.copy(button, url, {
      done: Drupal.t('Link copied to clipboard'),
      failed: Drupal.t('Failed to copy link'),
    });
  };

  /**
   * Handles Web Share API button click.
   *
   * @param {Event} event
   *   The click event.
   */
  const handleWebShareClick = async (event) => {
    const button = event.currentTarget;
    const nav = button.closest('.apex-share');

    if (!nav) {
      return;
    }

    const url = nav.getAttribute('data-apex-share-url') ?? window.location.href;
    const title = nav.getAttribute('data-apex-share-title') ?? document.title;

    try {
      await navigator.share({ title, url });
    } catch (error) {
      if (error.name !== 'AbortError') {
        Drupal.announce(Drupal.t('Share failed'));
      }
    }
  };

  /**
   * Copy link behavior.
   *
   * Listens for clicks on [data-apex-share-copy] buttons, copies the
   * page URL to the clipboard, shows a checkmark icon for feedback,
   * and announces the result to screen readers via Drupal.announce().
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexShareCopy = {
    attach(context) {
      const buttons = once(
        'apex-share-copy',
        '[data-apex-share-copy]',
        context,
      );

      buttons.forEach((button) => {
        button.addEventListener('click', handleCopyClick);
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const buttons = once.remove(
        'apex-share-copy',
        '[data-apex-share-copy]',
        context,
      );

      buttons.forEach((button) => {
        button.removeEventListener('click', handleCopyClick);
      });
    },
  };

  /**
   * Web Share API behavior.
   *
   * Reveals the native share button when navigator.share is available.
   * On click, triggers the browser's native share sheet with the page
   * URL and title from data attributes on the parent nav element.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexShareWebShare = {
    attach(context) {
      if (typeof navigator.share !== 'function') {
        return;
      }

      const buttons = once(
        'apex-share-webshare',
        '[data-apex-share-native]',
        context,
      );

      buttons.forEach((button) => {
        const listItem = button.closest('.apex-share__item--webshare');

        if (listItem) {
          listItem.removeAttribute('hidden');
        }

        button.addEventListener('click', handleWebShareClick);
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const buttons = once.remove(
        'apex-share-webshare',
        '[data-apex-share-native]',
        context,
      );

      buttons.forEach((button) => {
        button.removeEventListener('click', handleWebShareClick);
      });
    },
  };
})(Drupal, once);
