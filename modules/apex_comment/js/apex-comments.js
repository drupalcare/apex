/**
 * @file
 * Comment replies toggle behavior.
 *
 * Uses shared APEX slide animation utilities from apex/slide-animation.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * What `attach()` built, per comments wrapper, so `detach()` can undo it.
   *
   * Everything this behavior adds is created here, not by a template: a toggle
   * wrapper per parent comment, a click listener on each button, and a marker
   * class on comments with replies. Clearing only the `once` marker on detach
   * would let a detach/attach cycle (what Drupal's Ajax does) append a second
   * toggle and leave the first button's listener live.
   *
   * A WeakMap keyed by the wrapper, so a removed comments element takes its
   * entry with it.
   *
   * @type {WeakMap<Element, {controller: AbortController, wrappers:
   *   Array<Element>, marked: Array<Element>}>}
   */
  const built = new WeakMap();

  /**
   * Initialize show/hide button for comment replies.
   *
   * @param {Element} comments
   *   The comment wrapper element.
   */
  function init(comments) {
    // One controller for every listener this pass binds; aborting it removes
    // them all.
    const controller = new AbortController();
    const wrappers = [];
    const marked = [];
    comments
      .querySelectorAll('[data-drupal-selector="comment"]')
      .forEach((comment) => {
        if (comment.nextElementSibling?.matches('.indented')) {
          comment.classList.add('apex-comment--has-children');
          marked.push(comment);
        }
      });

    comments.querySelectorAll('.indented').forEach((commentGroup) => {
      const parentComment = commentGroup.previousElementSibling;
      if (!parentComment) {
        return;
      }

      const footer = parentComment.querySelector('.apex-comment__footer');
      if (!footer) {
        return;
      }

      const replyCount = commentGroup.querySelectorAll(
        '[data-drupal-selector="comment"]',
      ).length;

      const toggleWrapper = document.createElement('div');
      toggleWrapper.setAttribute('class', 'apex-comment__replies-wrapper');

      const toggleButton = document.createElement('button');
      toggleButton.setAttribute('type', 'button');
      toggleButton.setAttribute(
        'class',
        'apex-comment__replies-toggle apex-button',
      );
      toggleButton.setAttribute('aria-expanded', 'true');
      toggleButton.setAttribute(
        'aria-controls',
        `replies-${parentComment.getAttribute('data-comment-id')}`,
      );

      // Minus icon for the open state.
      const iconOpen = document.createElement('span');
      iconOpen.setAttribute(
        'class',
        'apex-comment__replies-icon apex-comment__replies-icon--open',
      );
      iconOpen.innerHTML =
        '<svg class="apex-icon" fill="var(--r-text)" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M240-440v-80h480v80H240Z"/></svg>';

      // Plus icon for the closed state.
      const iconClose = document.createElement('span');
      iconClose.setAttribute(
        'class',
        'apex-comment__replies-icon apex-comment__replies-icon--close',
      );
      iconClose.setAttribute('hidden', '');
      iconClose.innerHTML =
        '<svg class="apex-icon" fill="var(--r-text)" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M440-80v-340H120v-120h320v-340h80v340h320v120H520v340h-80Z"/></svg>';

      const text = document.createElement('span');
      text.setAttribute('class', 'apex-comment__replies-text');
      text.textContent = `${Drupal.t('Replies')} (${replyCount})`;

      toggleButton.appendChild(iconOpen);
      toggleButton.appendChild(iconClose);
      toggleButton.appendChild(text);
      toggleWrapper.appendChild(toggleButton);
      footer.appendChild(toggleWrapper);

      // Target of aria-controls; clicks use the shared APEX slide utilities.
      commentGroup.id = `replies-${parentComment.getAttribute('data-comment-id')}`;

      const onClick = (e) => {
        e.preventDefault();
        const isExpanded =
          toggleButton.getAttribute('aria-expanded') === 'true';

        if (isExpanded) {
          Drupal.apex.slideUp(commentGroup);
          toggleButton.setAttribute('aria-expanded', 'false');
        } else {
          Drupal.apex.slideDown(commentGroup);
          toggleButton.setAttribute('aria-expanded', 'true');
        }
      };
      toggleButton.addEventListener('click', onClick, {
        signal: controller.signal,
      });
      wrappers.push(toggleWrapper);
    });

    built.set(comments, { controller, wrappers, marked });
  }

  /**
   * Toggle threaded comment replies visibility.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexCommentRepliesToggle = {
    attach(context) {
      once(
        'apex-comment-replies-toggle',
        '[data-drupal-selector="comments"]',
        context,
      ).forEach(init);
    },
    detach(context, _settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      // once.remove() returns the un-marked elements, exactly the set
      // attach() will run over next time.
      once
        .remove(
          'apex-comment-replies-toggle',
          '[data-drupal-selector="comments"]',
          context,
        )
        .forEach((comments) => {
          const state = built.get(comments);
          if (!state) {
            return;
          }
          state.controller.abort();
          state.wrappers.forEach((wrapper) => wrapper.remove());
          state.marked.forEach((comment) =>
            comment.classList.remove('apex-comment--has-children'),
          );
          built.delete(comments);
        });
    },
  };
})(Drupal, once);
