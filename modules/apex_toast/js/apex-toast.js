/**
 * @file
 * APEX Toast Notifications.
 *
 * Intercepts Drupal status messages and converts them into auto-dismissing
 * toast notifications. Reads configuration from drupalSettings.apex_toast.
 *
 * Toast markup mirrors the system message structure (same classes, icon
 * slot and close button) so that --apex-msg-{type}-* CSS variables apply
 * identically to both inline messages and toasts. The icon and the close
 * glyph are Google Material SVG files drawn by apex_theme's messages.css
 * (mask on `.messages__icon::before` / `.messages__close::before`, picked by
 * the `.apex-message--{type}` class); this file emits no SVG markup.
 *
 * Each toast carries three buttons, always: copy (the parent's shared
 * `Drupal.apex.clipboard.messageButton()`, library apex/clipboard), move
 * (flips every toast between the top and bottom edge, keeping the side, so a
 * visitor can uncover what a toast sits on) and close. The move choice is
 * kept for the browser tab in sessionStorage.
 *
 * @package apex_toast
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, drupalSettings, once) => {
  /**
   * Active toast elements for cleanup.
   *
   * @type {Set<HTMLElement>}
   */
  const activeToasts = new Set();

  /**
   * Dismiss state per toast - tracks remaining time for pause/resume.
   *
   * @type {Map<HTMLElement, {timerId: number, remaining: number, startedAt: number}>}
   */
  const dismissState = new Map();

  /**
   * sessionStorage key holding the visitor's chosen edge: 'top' or 'bottom'.
   *
   * Per visitor and per tab only; never sent to the server.
   *
   * @const {string}
   */
  const EDGE_KEY = 'apex_toast.edge';

  /**
   * The edge the visitor chose earlier in this tab, if any.
   *
   * Storage can be absent or throw (private windows, blocked site data);
   * the site's configured position applies then.
   *
   * @return {string|null}
   *   'top', 'bottom', or NULL.
   */
  const storedEdge = () => {
    try {
      const edge = globalThis.sessionStorage?.getItem(EDGE_KEY);
      return edge === 'top' || edge === 'bottom' ? edge : null;
    } catch {
      return null;
    }
  };

  /**
   * Remembers the visitor's edge for this tab; silently skipped if storage
   * is unavailable.
   *
   * @param {string} edge
   *   'top' or 'bottom'.
   */
  const storeEdge = (edge) => {
    try {
      globalThis.sessionStorage?.setItem(EDGE_KEY, edge);
    } catch {
      // Storage unavailable: the move still works for this page.
    }
  };

  /**
   * The position with the visitor's stored edge applied, keeping the side.
   *
   * @param {string} position
   *   The configured position, e.g. `top-end`.
   *
   * @return {string}
   *   The position to use, e.g. `bottom-end`.
   */
  const applyStoredEdge = (position) => {
    const edge = storedEdge();
    const side = position.split('-')[1] ?? 'end';
    return edge ? `${edge}-${side}` : position;
  };

  /**
   * Copies --apex-msg-* base color variables from .apex-page to a target.
   *
   * The toast container lives outside .apex-page, so user-set colors
   * (injected on .apex-page.apex-page) don't cascade to it. This reads
   * the computed values and sets them as inline styles on the container.
   *
   * @param {HTMLElement} target
   *   The element to receive the variables.
   */
  const copyMessageColors = (target) => {
    const apexPage = document.querySelector('.apex-page');
    if (!apexPage) {
      return;
    }
    const computed = getComputedStyle(apexPage);
    const types = ['error', 'warning', 'status', 'info'];
    types.forEach((type) => {
      const value = computed.getPropertyValue(`--apex-msg-${type}`).trim();
      if (value) {
        target.style.setProperty(`--apex-msg-${type}`, value);
      }
    });
  };

  /**
   * Gets or creates the toast container element.
   *
   * @param {string} position
   *   Position key: top-start, top-end, bottom-start, bottom-end.
   *
   * @return {HTMLElement}
   *   The container element.
   */
  const getContainer = (position) => {
    let container = document.querySelector('.apex-toast-container');
    if (!container) {
      const current = applyStoredEdge(position);
      container = document.createElement('div');
      container.className = `apex-toast-container apex-toast-container--${current}`;
      container.dataset.apexToastPosition = current;
      container.setAttribute('role', 'log');
      container.setAttribute('aria-live', 'polite');
      container.setAttribute('aria-label', Drupal.t('Notifications'));
      document.body.appendChild(container);

      // Copy user's message colors from .apex-page to this container.
      copyMessageColors(container);
    }
    return container;
  };

  /**
   * The container's current edge.
   *
   * @param {HTMLElement} container
   *   The toast container.
   *
   * @return {string}
   *   'top' or 'bottom'.
   */
  const edgeOf = (container) =>
    (container.dataset.apexToastPosition ?? '').startsWith('top')
      ? 'top'
      : 'bottom';

  /**
   * Writes the move button's label for where the toasts would go next.
   *
   * The label is text and an attribute, never markup: a translation is data.
   *
   * @param {HTMLElement} button
   *   A move button.
   * @param {string} edge
   *   The container's current edge.
   */
  const labelMoveButton = (button, edge) => {
    const label =
      edge === 'top'
        ? Drupal.t('Move notifications to the bottom')
        : Drupal.t('Move notifications to the top');
    button.title = label;
    button.querySelector('.visually-hidden').textContent = label;
  };

  /**
   * Flips every toast between the top and bottom edge, keeping the side.
   *
   * All toasts share one container, so they move together. Focus stays on
   * the pressed button: it is moved with its toast, never re-created.
   *
   * @param {HTMLElement} container
   *   The toast container.
   */
  const flipEdge = (container) => {
    const from = container.dataset.apexToastPosition ?? '';
    const side = from.split('-')[1] ?? 'end';
    const edge = edgeOf(container) === 'top' ? 'bottom' : 'top';
    const to = `${edge}-${side}`;
    container.classList.remove(`apex-toast-container--${from}`);
    container.classList.add(`apex-toast-container--${to}`);
    container.dataset.apexToastPosition = to;
    storeEdge(edge);
    container.querySelectorAll('.apex-toast__move').forEach((button) => {
      labelMoveButton(button, edge);
    });
    Drupal.announce(
      edge === 'top'
        ? Drupal.t('Notifications moved to the top')
        : Drupal.t('Notifications moved to the bottom'),
    );
  };

  /**
   * Builds a toast's move button (icon drawn by apex-toast.css).
   *
   * @param {HTMLElement} container
   *   The toast container, whose edge sets the label and icon.
   *
   * @return {HTMLButtonElement}
   *   The wired button.
   */
  const createMoveButton = (container) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'apex-icon-button apex-toast__move';
    const icon = document.createElement('span');
    icon.className = 'apex-icon-button__icon apex-toast__move-icon';
    icon.setAttribute('aria-hidden', 'true');
    const text = document.createElement('span');
    text.className = 'visually-hidden';
    button.append(icon, text);
    labelMoveButton(button, edgeOf(container));
    button.addEventListener('click', () => {
      flipEdge(container);
    });
    return button;
  };

  /**
   * Creates a single toast element.
   *
   * Mirrors the system message markup structure:
   *   .apex-message.apex-message--{type} > .messages__container
   *     > .messages__header > .messages__icon
   *     > .messages__content
   *     > .messages__button > .messages__copy, .apex-toast__move,
   *       .messages__close
   *
   * The icon slot and the close button are empty: the shared messages.css
   * draws both glyphs from SVG files, keyed on `.apex-message--{type}`.
   *
   * The message itself is MOVED from the server-rendered element into the
   * toast, never re-parsed from an HTML string: the nodes, their listeners
   * and any reference held to them survive, and nothing the server escaped is
   * ever turned back into markup. Only the static shell below is a string.
   *
   * @param {HTMLElement} source
   *   The element whose child nodes are the message.
   * @param {string} type
   *   Message type: status, warning, error, info.
   * @param {Object} config
   *   Toast configuration from drupalSettings.
   * @param {HTMLElement} container
   *   The toast container (the move button flips it).
   *
   * @return {HTMLElement}
   *   The toast element.
   */
  const createToast = (source, type, config, container) => {
    const toast = document.createElement('div');
    const isCritical = type === 'error' || type === 'warning';
    toast.className = `apex-toast apex-message apex-message--${type} messages messages--${type}`;
    toast.setAttribute('role', isCritical ? 'alert' : 'status');
    toast.setAttribute('aria-live', isCritical ? 'assertive' : 'polite');
    toast.setAttribute('aria-atomic', 'true');

    const toastId = `apex-toast-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;
    toast.id = toastId;

    // The shell is constant markup (fixed classes only, no SVG). The two
    // translated strings are written as an attribute value and as text, never
    // inside the markup string: a translation is data, and
    // locale_string_is_safe() does not stop a quote closing an attribute.
    toast.innerHTML =
      `<div class="messages__container">` +
      `<div class="messages__header">` +
      `<div class="messages__icon" aria-hidden="true"></div>` +
      `</div>` +
      `<div class="messages__content"></div>` +
      `<div class="messages__button">` +
      `<button type="button" class="messages__close"><span class="visually-hidden"></span></button>` +
      `</div>` +
      `</div>`;
    const closeLabel = Drupal.t('Close message');
    const closeButton = toast.querySelector('.messages__close');
    closeButton.setAttribute('aria-label', closeLabel);
    closeButton.setAttribute('aria-controls', toastId);
    closeButton.querySelector('.visually-hidden').textContent = closeLabel;
    toast.querySelector('.messages__content').append(...source.childNodes);

    // Copy and move sit before close, in that order.
    closeButton.before(
      Drupal.apex.clipboard.messageButton(toast),
      createMoveButton(container),
    );

    // Errors are sticky - no progress bar, no auto-dismiss.
    const isSticky = type === 'error';

    // Add progress bar for auto-dismiss (non-error types only).
    if (!isSticky && config.delay > 0) {
      const progress = document.createElement('div');
      progress.className = 'apex-toast__progress';
      progress.style.setProperty('--apex-toast-duration', `${config.delay}ms`);
      toast.appendChild(progress);
    }

    toast.classList.add(`apex-toast--${config.animation}-enter`);
    return toast;
  };

  /**
   * Dismisses a toast with exit animation.
   *
   * @param {HTMLElement} toast
   *   The toast element.
   * @param {Object} config
   *   Toast configuration.
   */
  const dismissToast = (toast, config) => {
    if (!toast.parentNode) {
      return;
    }

    // Clear any pending timer.
    const state = dismissState.get(toast);
    if (state) {
      clearTimeout(state.timerId);
      dismissState.delete(toast);
    }

    // Remove enter class, add exit class.
    toast.classList.remove(`apex-toast--${config.animation}-enter`);
    toast.classList.add(`apex-toast--${config.animation}-exit`);

    const remove = () => {
      toast.remove();
      activeToasts.delete(toast);
    };

    // Ask the element whether an animation will run, not the user preference:
    // the CSS media query decides, and waiting for an `animationend` the
    // style sheet guarantees never fires would strand the toast in the DOM on
    // every dismissal path.
    const style = globalThis.getComputedStyle?.(toast);
    // `animationMs` is defined below; this runs per toast, after init.
    // eslint-disable-next-line no-use-before-define
    const duration = animationMs(style);

    if (!style || style.animationName === 'none' || duration <= 0) {
      remove();
      return;
    }

    // Guard even when an animation is promised: `animationend` does not fire
    // if the element is hidden or the animation is canceled mid-flight, which
    // would strand the toast permanently.
    let removed = false;
    const finish = () => {
      if (removed) {
        return;
      }
      removed = true;
      // `guard` is `setTimeout(finish, ...)` and `finish` clears `guard`, so
      // no ordering satisfies no-use-before-define.
      // eslint-disable-next-line no-use-before-define
      clearTimeout(guard);
      remove();
    };

    const guard = setTimeout(finish, duration + 250);
    toast.addEventListener('animationend', finish, { once: true });
  };

  /**
   * The element's animation duration in milliseconds, or 0 if it has none.
   *
   * `getComputedStyle().animationDuration` is a CSS <time> that may be `s` or
   * `ms`, so the unit is read rather than assumed; a factor-of-1000 error
   * would turn the guard into a 200-second wait.
   *
   * @param {CSSStyleDeclaration|undefined} style
   *   The computed style, or undefined where getComputedStyle is unavailable.
   *
   * @return {number}
   *   Milliseconds. Zero means "no animation will run".
   */
  const animationMs = (style) => {
    if (!style) {
      return 0;
    }
    const raw = (style.animationDuration || '').split(',')[0].trim();
    const value = Number.parseFloat(raw);
    if (!Number.isFinite(value) || value <= 0) {
      return 0;
    }
    return raw.endsWith('ms') ? value : value * 1000;
  };

  /**
   * Pauses the dismiss timer and progress bar for a toast.
   *
   * Calculates remaining time so resume continues from where it left off.
   *
   * @param {HTMLElement} toast
   *   The toast element.
   */
  const pauseDismiss = (toast) => {
    const state = dismissState.get(toast);
    if (!state) {
      return;
    }

    clearTimeout(state.timerId);
    state.remaining = Math.max(
      0,
      state.remaining - (Date.now() - state.startedAt),
    );
    state.timerId = 0;

    // Pause progress bar animation.
    const progress = toast.querySelector('.apex-toast__progress');
    if (progress) {
      progress.style.animationPlayState = 'paused';
    }
  };

  /**
   * Resumes the dismiss timer and progress bar for a toast.
   *
   * Uses the remaining time from when it was paused, keeping
   * timer and progress bar in sync.
   *
   * @param {HTMLElement} toast
   *   The toast element.
   * @param {Object} config
   *   Toast configuration.
   */
  const resumeDismiss = (toast, config) => {
    const state = dismissState.get(toast);
    if (!state || state.remaining <= 0) {
      return;
    }

    state.startedAt = Date.now();
    state.timerId = setTimeout(() => {
      dismissState.delete(toast);
      dismissToast(toast, config);
    }, state.remaining);

    // Resume progress bar animation.
    const progress = toast.querySelector('.apex-toast__progress');
    if (progress) {
      progress.style.animationPlayState = 'running';
    }
  };

  /**
   * Schedules auto-dismiss for a toast with pause/resume on hover and focus.
   *
   * Errors are never auto-dismissed - they require manual close.
   *
   * @param {HTMLElement} toast
   *   The toast element.
   * @param {string} type
   *   The message type.
   * @param {Object} config
   *   Toast configuration.
   */
  const scheduleDismiss = (toast, type, config) => {
    // Errors are sticky - no auto-dismiss.
    if (type === 'error' || config.delay <= 0) {
      return;
    }

    const timerId = setTimeout(() => {
      dismissState.delete(toast);
      dismissToast(toast, config);
    }, config.delay);

    dismissState.set(toast, {
      timerId,
      remaining: config.delay,
      startedAt: Date.now(),
    });

    // Pause on hover.
    toast.addEventListener('mouseenter', () => {
      pauseDismiss(toast);
    });

    toast.addEventListener('mouseleave', () => {
      resumeDismiss(toast, config);
    });

    // Pause on keyboard focus (accessibility).
    toast.addEventListener('focusin', () => {
      pauseDismiss(toast);
    });

    toast.addEventListener('focusout', (event) => {
      // Only resume if focus left the toast entirely.
      if (!toast.contains(event.relatedTarget)) {
        resumeDismiss(toast, config);
      }
    });
  };

  /**
   * Enforces max visible limit by dismissing the oldest non-error toasts.
   *
   * Errors are sticky (see scheduleDismiss), so the limit never removes one:
   * a burst of status messages must not hide the error that explains a
   * failed action.
   *
   * @param {HTMLElement} container
   *   The toast container.
   * @param {Object} config
   *   Toast configuration.
   */
  const enforceMaxVisible = (container, config) => {
    const excess =
      container.querySelectorAll('.apex-toast').length - config.maxVisible;
    const dismissible = container.querySelectorAll(
      '.apex-toast:not(.messages--error)',
    );
    for (let i = 0; i < Math.min(excess, dismissible.length); i++) {
      dismissToast(dismissible[i], config);
    }
  };

  Drupal.behaviors.apexToast = {
    attach(context, settings) {
      const config = settings?.apex_toast;
      if (!config) {
        return;
      }

      const messagesContainers = once(
        'apex-toast',
        '[data-drupal-messages]',
        context,
      );

      if (!messagesContainers.length) {
        return;
      }

      const container = getContainer(config.position);

      /**
       * Creates a toast, appends it, and wires up events.
       *
       * @param {HTMLElement} source
       *   The element whose child nodes become the toast's message.
       * @param {string} type
       *   Message type: status, warning, error, info.
       */
      const addToast = (source, type) => {
        // Same test the old `innerHTML.trim()` made: skip a source holding
        // nothing but whitespace text.
        const hasContent = Array.from(source.childNodes).some(
          (node) =>
            node.nodeType !== Node.TEXT_NODE || node.textContent.trim() !== '',
        );
        if (!hasContent) {
          return;
        }

        const toast = createToast(source, type, config, container);
        container.appendChild(toast);
        activeToasts.add(toast);

        // Close button handler.
        const closeBtn = toast.querySelector('.messages__close');
        closeBtn?.addEventListener('click', () => {
          dismissToast(toast, config);
        });

        // Schedule auto-dismiss (errors are excluded inside).
        scheduleDismiss(toast, type, config);

        // Announce to screen readers. Drupal.announce() writes its text with
        // innerHTML (core/misc/announce.js), and textContent has already
        // decoded what the server escaped, so the text is escaped again here
        // or a message such as a node title becomes live markup.
        const textContent =
          toast.querySelector('.messages__content')?.textContent ?? '';
        if (textContent) {
          Drupal.announce(
            Drupal.checkPlain(textContent),
            type === 'error' ? 'assertive' : 'polite',
          );
        }
      };

      messagesContainers.forEach((messagesEl) => {
        // Find per-type message wrappers.
        const typeContainers = messagesEl.querySelectorAll(
          '.messages--status, .messages--warning, .messages--error, .messages--info, [data-drupal-message]',
        );

        if (!typeContainers.length) {
          return;
        }

        typeContainers.forEach((typeEl) => {
          // Determine message type.
          const type =
            typeEl.dataset.drupalMessageType ??
            (typeEl.classList.contains('messages--error') ? 'error' : null) ??
            (typeEl.classList.contains('messages--warning')
              ? 'warning'
              : null) ??
            (typeEl.classList.contains('messages--info') ? 'info' : null) ??
            'status';

          // Drupal groups multiple messages of same type into a list.
          // Split each .messages__item into its own toast.
          const items = typeEl.querySelectorAll('.messages__item');

          if (items.length > 1) {
            items.forEach((item) => {
              addToast(item, type);
            });
          } else {
            // Single message - move it out of .messages__content.
            const contentEl = typeEl.querySelector('.messages__content');
            addToast(contentEl ?? typeEl, type);
          }
        });

        // Hide original messages. Important, because the theme's
        // `.messages-list { display: grid !important }` beats a plain inline
        // value, which left the emptied message in the page with focusable
        // copy and close buttons nobody could see.
        messagesEl.style.setProperty('display', 'none', 'important');

        // Enforce max visible.
        enforceMaxVisible(container, config);
      });
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        const removed = once.remove(
          'apex-toast',
          '[data-drupal-messages]',
          context,
        );

        if (removed.length) {
          // Clear all timers.
          dismissState.forEach((state) => clearTimeout(state.timerId));
          dismissState.clear();

          // Remove all active toasts.
          activeToasts.forEach((toast) => toast.remove());
          activeToasts.clear();

          // Remove container.
          document.querySelector('.apex-toast-container')?.remove();
        }
      }
    },
  };

  // Keyboard: Escape dismisses focused toast.
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
      return;
    }

    const focusedToast = document.activeElement?.closest('.apex-toast');
    if (focusedToast) {
      const config = drupalSettings?.apex_toast ?? {
        animation: 'slide',
        delay: 8000,
      };
      dismissToast(focusedToast, config);
    }
  });
})(Drupal, drupalSettings, once);
