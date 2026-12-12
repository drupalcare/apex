/**
 * @file
 * The group page's width bar: Full page, or the page in a frame at a width.
 *
 * The widths come from drupalSettings.apexPatterns.preview.widths, which the
 * PHP fills from PatternLibraryController::PREVIEW_WIDTHS; nothing here names
 * a width. A chosen width shows the bare preview route (same ?region=) in an
 * iframe that IS that many CSS pixels wide, so the theme's media queries see
 * a real viewport of that width. When the frame is wider than the space
 * available it is scaled down with a transform, which leaves its viewport
 * width alone. Its height follows the framed document (same origin) through
 * a ResizeObserver, disconnected whenever the frame goes away or reloads.
 *
 * Without JavaScript the bar is never drawn and the page is the full page.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  const ONCE_ID = 'apex-patterns-preview';
  const STAGE = '[data-apex-patterns-stage]';
  const FULL = 'full';
  const STORAGE_KEY = 'apexPatterns.previewWidth';

  /**
   * How many equal height steps in a row mean the frame feeds itself.
   *
   * Content sized in vh (a 100vh hero) grows by the same amount every time
   * the frame grows. After this many identical steps the height is left as
   * it is and the frame scrolls instead.
   *
   * @type {number}
   */
  const SAME_STEP_LIMIT = 5;

  /**
   * Below this scale the framed text is too small to read (zoomed or narrow
   * windows), so a note next to the frame points back to Full page.
   *
   * @type {number}
   */
  const READABLE_SCALE = 0.5;

  /**
   * Teardown functions of the stages this file has processed.
   *
   * @type {Map<HTMLElement, Function>}
   */
  const teardowns = new Map();

  /**
   * Reads the viewer's last choice, if storage is available.
   *
   * @return {string|null}
   *   'full', a width as a string, or NULL.
   */
  function readChoice() {
    try {
      return window.sessionStorage.getItem(STORAGE_KEY);
    } catch {
      return null;
    }
  }

  /**
   * Remembers the viewer's choice for this tab; silently skipped without it.
   *
   * @param {string} value
   *   'full' or a width as a string.
   */
  function writeChoice(value) {
    try {
      window.sessionStorage.setItem(STORAGE_KEY, value);
    } catch {
      // Private mode or storage disabled: the bar still works, unremembered.
    }
  }

  /**
   * The frame's accessible title.
   *
   * @param {Object} config
   *   drupalSettings.apexPatterns.preview.
   * @param {number} width
   *   The chosen width.
   *
   * @return {string}
   *   The translated title.
   */
  function frameTitle(config, width) {
    if (config.region) {
      return Drupal.t('@group on the @region region at @width px', {
        '@group': config.group,
        '@region': config.region,
        '@width': width,
      });
    }
    return Drupal.t('@group at @width px', {
      '@group': config.group,
      '@width': width,
    });
  }

  /**
   * Builds the bar and the frame for one stage.
   *
   * @param {HTMLElement} stage
   *   The element holding the page's items.
   * @param {Object} config
   *   drupalSettings.apexPatterns.preview.
   * @param {Array<number>} widths
   *   The validated widths.
   *
   * @return {Function}
   *   Undoes everything this call did.
   */
  function init(stage, config, widths) {
    const host = stage.parentElement;

    const bar = document.createElement('div');
    bar.className = 'apex-patterns-preview';
    bar.setAttribute('role', 'group');
    bar.setAttribute('aria-label', Drupal.t('Preview width'));

    const choices = [FULL].concat(widths.map(String));
    const buttons = choices.map((value) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'apex-patterns-preview__button';
      button.dataset.apexPatternsWidth = value;
      button.setAttribute('aria-pressed', 'false');
      button.textContent =
        value === FULL
          ? Drupal.t('Full page')
          : Drupal.t('@width px', { '@width': value });
      bar.appendChild(button);
      return button;
    });

    const viewport = document.createElement('div');
    viewport.className = 'apex-patterns-preview__viewport';
    viewport.hidden = true;

    const note = document.createElement('p');
    note.className = 'apex-patterns-preview__note';
    note.hidden = true;

    stage.before(bar);
    stage.after(viewport);
    viewport.before(note);

    let frame = null;
    let width = 0;
    let frameHeight = 0;
    let lastStep = 0;
    let sameSteps = 0;
    let heightObserver = null;
    let hostWidth = 0;

    /**
     * The inline space the frame may take.
     *
     * @return {number}
     *   Pixels inside the host's padding.
     */
    function available() {
      const style = getComputedStyle(host);
      return (
        host.clientWidth -
        parseFloat(style.paddingLeft || '0') -
        parseFloat(style.paddingRight || '0')
      );
    }

    /**
     * Sizes and scales the frame, and sizes its box to the scaled result.
     */
    function layout() {
      if (!frame || !width) {
        return;
      }
      const room = available();
      const scale = room > 0 && room < width ? room / width : 1;
      frame.style.inlineSize = `${width}px`;
      if (frameHeight) {
        frame.style.blockSize = `${frameHeight}px`;
      }
      frame.style.transform = scale < 1 ? `scale(${scale})` : '';
      viewport.style.inlineSize = `${width * scale}px`;
      viewport.style.blockSize = `${frame.offsetHeight * scale}px`;
      if (scale < READABLE_SCALE) {
        note.textContent = Drupal.t(
          'Scaled to @percent%. Choose Full page to read at normal size.',
          { '@percent': Math.round(scale * 100) },
        );
        note.hidden = false;
      } else {
        note.hidden = true;
        note.textContent = '';
      }
    }

    /**
     * Stops following the framed document's height.
     */
    function stopHeight() {
      if (heightObserver) {
        heightObserver.disconnect();
        heightObserver = null;
      }
    }

    /**
     * Follows the framed document's height; on every load of the frame.
     */
    function watchHeight() {
      stopHeight();
      sameSteps = 0;
      lastStep = 0;
      let doc = null;
      try {
        doc = frame.contentDocument;
      } catch {
        doc = null;
      }
      const view = doc ? doc.defaultView : null;
      if (!doc || !doc.documentElement || !view) {
        // Not same origin: keep the stylesheet's height; the frame scrolls.
        return;
      }
      const Observer = view.ResizeObserver || window.ResizeObserver;
      if (!Observer) {
        return;
      }
      heightObserver = new Observer(() => {
        const height = Math.ceil(doc.documentElement.scrollHeight);
        const step = height - frameHeight;
        if (Math.abs(step) < 2) {
          return;
        }
        sameSteps =
          step > 0 && Math.abs(step - lastStep) < 2 ? sameSteps + 1 : 0;
        lastStep = step;
        if (sameSteps >= SAME_STEP_LIMIT) {
          stopHeight();
          return;
        }
        frameHeight = height;
        layout();
      });
      heightObserver.observe(doc.documentElement);
      if (doc.body) {
        heightObserver.observe(doc.body);
      }
    }

    /**
     * Removes the frame and everything that watched it.
     */
    function removeFrame() {
      stopHeight();
      if (frame) {
        frame.removeEventListener('load', watchHeight);
        frame.remove();
        frame = null;
      }
      frameHeight = 0;
      width = 0;
      note.hidden = true;
      note.textContent = '';
      viewport.hidden = true;
      viewport.style.inlineSize = '';
      viewport.style.blockSize = '';
    }

    /**
     * Shows the choice: the full page, or the frame at a width.
     *
     * Focus is not moved: it stays on the button that was pressed.
     *
     * @param {string} value
     *   'full' or a width as a string.
     */
    function choose(value) {
      buttons.forEach((button) => {
        button.setAttribute(
          'aria-pressed',
          String(button.dataset.apexPatternsWidth === value),
        );
      });
      if (value === FULL) {
        removeFrame();
        stage.hidden = false;
        return;
      }
      stage.hidden = true;
      viewport.hidden = false;
      width = Number(value);
      if (!frame) {
        frame = document.createElement('iframe');
        frame.className = 'apex-patterns-preview__frame';
        frame.setAttribute('loading', 'lazy');
        frame.addEventListener('load', watchHeight);
        frame.src = config.url;
        viewport.appendChild(frame);
      }
      frame.title = frameTitle(config, width);
      layout();
    }

    const onClick = (event) => {
      const button = event.target.closest('.apex-patterns-preview__button');
      if (!button || !bar.contains(button)) {
        return;
      }
      const value = button.dataset.apexPatternsWidth;
      choose(value);
      writeChoice(value);
    };
    bar.addEventListener('click', onClick);

    // Rescale when the space changes; only the width matters.
    const hostObserver = window.ResizeObserver
      ? new ResizeObserver(() => {
          const now = host.clientWidth;
          if (now !== hostWidth) {
            hostWidth = now;
            layout();
          }
        })
      : null;
    if (hostObserver) {
      hostObserver.observe(host);
    }

    const stored = readChoice();
    choose(stored && choices.includes(stored) ? stored : FULL);

    return () => {
      bar.removeEventListener('click', onClick);
      if (hostObserver) {
        hostObserver.disconnect();
      }
      removeFrame();
      bar.remove();
      note.remove();
      viewport.remove();
      stage.hidden = false;
    };
  }

  /**
   * Draws the width bar on a library group page.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Adds the bar above the page's items, once per stage.
   * @prop {Drupal~behaviorDetach} detach
   *   On unload, removes the bar and the frame and disconnects observers.
   */
  Drupal.behaviors.apexPatternsPreview = {
    attach(context, settings) {
      const config =
        settings && settings.apexPatterns && settings.apexPatterns.preview;
      if (!config || !config.url || !Array.isArray(config.widths)) {
        return;
      }
      const widths = config.widths.filter(
        (value) => Number.isInteger(value) && value > 0,
      );
      if (!widths.length) {
        return;
      }
      once(ONCE_ID, STAGE, context).forEach((stage) => {
        teardowns.set(stage, init(stage, config, widths));
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once.remove(ONCE_ID, STAGE, context).forEach((stage) => {
        const teardown = teardowns.get(stage);
        if (teardown) {
          teardown();
          teardowns.delete(stage);
        }
      });
    },
  };
})(Drupal, once);
