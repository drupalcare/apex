/**
 * @file
 * APEX Preloader (load + navigation aware).
 *
 * - Runs only when html has class apex-preloader-enabled (set by PHP).
 * - Shows on real navigation clicks and submits (capture phase) and locks
 *   scroll; hides on page load after the min/max display times.
 * - When viewport width <= hideBelowWidth (px), init returns without
 *   attaching.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once, drupalSettings) => {
  const HIDDEN_TRANSITION_MS = 350;
  const FORCE_SHOW_MS = 30000;

  /**
   * Aborts every document- and window-level listener this behavior adds.
   *
   * The listeners are anonymous arrows, so one signal replaces three named
   * handlers. Behavior-scoped: `#apex-preloader` is an id, so there is at most
   * one per document.
   *
   * @type {?AbortController}
   */
  let navController = null;

  /**
   * Reads and normalizes drupalSettings.apexPreloader.
   *
   * @return {{hideBelowWidth: number, minDisplayTime: number, maxDisplayTime: number, transition: string, progress: string, forceShow30s: boolean}}
   */
  const getSettings = () => {
    const s = drupalSettings.apexPreloader ?? {};
    return {
      hideBelowWidth: Math.max(0, Number(s.hideBelowWidth) || 0),
      minDisplayTime: Math.max(0, Number(s.minDisplayTime) || 300),
      maxDisplayTime: Math.max(500, Number(s.maxDisplayTime) || 5000),
      transition: typeof s.transition === 'string' ? s.transition : 'fade',
      progress: typeof s.progress === 'string' ? s.progress : 'none',
      forceShow30s: Boolean(s.forceShow30s),
      hideOn: typeof s.hideOn === 'string' ? s.hideOn : 'load',
    };
  };

  /**
   * Returns the current scrollbar width (px) so we can reserve it and avoid layout shift.
   *
   * @return {number}
   */
  function getScrollbarWidth() {
    return window.innerWidth - document.documentElement.clientWidth;
  }

  function lockPage() {
    const scrollbarWidth = getScrollbarWidth();
    if (scrollbarWidth > 0) {
      document.body.style.paddingInlineEnd = `${scrollbarWidth}px`;
    }
    document.documentElement.classList.add('apex-preloader-active');
  }

  function unlockPage() {
    document.documentElement.classList.remove('apex-preloader-active');
    document.body.style.paddingInlineEnd = '';
  }

  /**
   * Updates percentage display and progress bar fill (0-100).
   * Bar fills left-to-right in sync with the percentage; animation (e.g. dots) is independent.
   *
   * @param {Element} preloader
   * @param {number} percent
   */
  function setPercent(preloader, percent) {
    const value = Math.min(100, Math.max(0, Math.round(percent)));
    const valuePct = `${value}%`;

    preloader
      .querySelectorAll('[data-apex-preloader-percent]')
      .forEach((node) => {
        node.textContent = valuePct;
      });

    preloader
      .querySelectorAll('.apex-preloader__progress-fill')
      .forEach((fill) => {
        fill.style.inlineSize = valuePct;
      });
  }

  /**
   * Pending failsafe timer for a click/submit-triggered show.
   *
   * @type {number|null}
   */
  let strandedTimeoutId = null;

  /**
   * Show preloader (e.g. on navigation click). Reset state, lock scroll.
   *
   * @param {Element} el
   * @param {number} failsafeMs
   *   Hide again after this many ms if the expected navigation never starts;
   *   nothing else hides a post-load show.
   */
  function showPreloader(el, failsafeMs) {
    if (!el) {
      return;
    }

    setPercent(el, 0);
    el.classList.remove('apex-preloader--is-hidden');
    el.classList.remove('apex-preloader--removed');
    el.classList.add('apex-preloader--instant-show');
    el.setAttribute('aria-hidden', 'false');
    lockPage();

    if (strandedTimeoutId !== null) {
      clearTimeout(strandedTimeoutId);
    }
    strandedTimeoutId = window.setTimeout(() => {
      strandedTimeoutId = null;
      hidePreloader(el, HIDDEN_TRANSITION_MS);
    }, failsafeMs);
  }

  /**
   * Hides the preloader: transition class, then removed + unlock (respects prefers-reduced-motion).
   *
   * @param {Element} el
   * @param {number} delayMs
   *   Delay before adding --removed and unlocking (0 if reduced motion).
   */
  function hidePreloader(el, delayMs) {
    if (!el) {
      return;
    }

    if (strandedTimeoutId !== null) {
      clearTimeout(strandedTimeoutId);
      strandedTimeoutId = null;
    }

    el.setAttribute('aria-hidden', 'true');
    el.classList.add('apex-preloader--is-hidden');

    const delay = delayMs >= 0 ? delayMs : HIDDEN_TRANSITION_MS;

    const finish = () => {
      if (el.parentNode) {
        el.classList.add('apex-preloader--removed');
      }
      unlockPage();
    };

    const reducedMotion = window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches;
    if (reducedMotion) {
      finish();
      return;
    }

    const afterTransition = () => {
      el.removeEventListener('transitionend', afterTransition);
      finish();
    };
    el.addEventListener('transitionend', afterTransition);
    window.setTimeout(() => {
      if (!el.classList.contains('apex-preloader--removed')) {
        finish();
      }
    }, delay);
  }

  /**
   * Selector matching an element that is open AND modal right now.
   *
   * Only open-state selectors: `[aria-modal="true"]` is static markup that
   * matches whether or not the overlay is open.
   */
  const OPEN_MODAL_SELECTOR = ':popover-open, dialog[open]';

  /**
   * True when a modal is open anywhere on the page.
   *
   * @return {boolean}
   */
  function isModalOpen() {
    try {
      return document.querySelector(OPEN_MODAL_SELECTOR) !== null;
    } catch {
      // Engine without :popover-open support: fall back to <dialog> alone
      // rather than throwing out of a capture-phase document listener.
      return document.querySelector('dialog[open]') !== null;
    }
  }

  /**
   * True when the link opens a modal instead of navigating away.
   *
   * Uses generic platform signals (popover attribute, ARIA) so it names no
   * sub-module.
   *
   * @param {HTMLAnchorElement} link
   * @return {boolean}
   */
  function opensModal(link) {
    return (
      link.hasAttribute('popovertarget') ||
      link.getAttribute('aria-haspopup') === 'dialog'
    );
  }

  /**
   * True if the click is a real same-origin navigation (full page load).
   *
   * @param {MouseEvent} event
   * @param {HTMLAnchorElement|null} link
   * @return {boolean}
   */
  function isRealNavigationClick(event, link) {
    if (!link) {
      return false;
    }

    if (event.button !== 0) {
      return false;
    }
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return false;
    }

    const href = link.getAttribute('href');
    if (!href) {
      return false;
    }

    if (href.startsWith('#')) {
      return false;
    }
    // This guard rejects javascript: URLs; the lint rule matches the literal.
    // eslint-disable-next-line no-script-url
    if (href.startsWith('javascript:')) {
      return false;
    }
    if (link.hasAttribute('download')) {
      return false;
    }
    if (link.target && link.target !== '_self') {
      return false;
    }

    try {
      if (link.origin !== window.location.origin) {
        return false;
      }
    } catch {
      return false;
    }

    if (
      link.closest('#toolbar-bar') ||
      link.closest('[data-drupal-selector="toolbar-bar"]')
    ) {
      return false;
    }
    if (link.hasAttribute('data-apex-preloader-ignore')) {
      return false;
    }

    // A link that opens a modal never navigates; arming would strand the
    // preloader behind the modal. Must precede isModalOpen(): no modal is
    // open yet on the click that opens one.
    if (opensModal(link)) {
      return false;
    }

    // While a modal owns the page, the preloader stays out of it entirely.
    if (isModalOpen()) {
      return false;
    }

    return true;
  }

  /**
   * Attach click (and submit) listeners to show preloader before navigation.
   *
   * @param {Element} el
   * @param {number} failsafeMs
   *   How long a click-triggered preloader may stay up without a navigation.
   */
  function attachNavigationListener(el, failsafeMs) {
    if (document.body.hasAttribute('data-apex-preloader-nav')) {
      return;
    }

    document.body.setAttribute('data-apex-preloader-nav', 'true');
    navController = navController ?? new AbortController();
    const { signal } = navController;

    document.addEventListener(
      'click',
      (event) => {
        const link = event.target.closest('a');
        if (!isRealNavigationClick(event, link)) {
          return;
        }
        showPreloader(el, failsafeMs);
      },
      { capture: true, signal },
    );

    document.addEventListener(
      'submit',
      (event) => {
        if (!event.target) {
          return;
        }
        if (event.target.closest('#toolbar-bar')) {
          return;
        }
        if (event.target.closest('[data-drupal-selector="toolbar-bar"]')) {
          return;
        }
        // A form inside an open modal (the overlay login form, a modal filter)
        // is the modal's business, not the page's.
        if (isModalOpen()) {
          return;
        }
        showPreloader(el, failsafeMs);
      },
      { capture: true, signal },
    );
  }

  /**
   * Wall-clock timestamp of the event the minimum display time counts from.
   *
   * The navigation entry measures from performance.timeOrigin, so shifting by
   * it gives a value comparable with Date.now(), which is what doHide() uses.
   *
   * @param {string} hideOn
   *   Resolved hide trigger: 'dom_ready' or 'load'.
   * @return {number}
   *   Date.now()-comparable time of that event, falling back to now when the
   *   navigation entry is unavailable or the event carries no timestamp yet.
   */
  function anchorEventTime(hideOn) {
    const now = Date.now();
    const nav = performance.getEntriesByType('navigation')[0];
    if (!nav) {
      return now;
    }

    const stamp =
      hideOn === 'dom_ready' ? nav.domContentLoadedEventEnd : nav.loadEventEnd;
    if (!stamp) {
      return now;
    }

    // Never report a future time: that would extend the wait, not shorten it.
    return Math.min(now, performance.timeOrigin + stamp);
  }

  /**
   * Initializes preloader: lock page, attach nav listener, wait for load or fallback.
   *
   * @param {Element} preloader
   * @param {object} settings
   */
  function init(preloader, settings) {
    if (
      settings.hideBelowWidth > 0 &&
      window.innerWidth <= settings.hideBelowWidth
    ) {
      preloader.style.display = 'none';
      preloader.setAttribute('aria-hidden', 'true');
      return;
    }

    const { minDisplayTime, maxDisplayTime, progress, forceShow30s, hideOn } =
      settings;
    const hideOnAttr = preloader.getAttribute('data-hide-on');
    const resolvedHideOn =
      hideOnAttr === 'dom_ready' || hideOn === 'dom_ready'
        ? 'dom_ready'
        : 'load';
    const prefersReducedMotion = window.matchMedia(
      '(prefers-reduced-motion: reduce)',
    ).matches;
    const transitionDelay = prefersReducedMotion ? 0 : HIDDEN_TRANSITION_MS;

    lockPage();
    attachNavigationListener(preloader, maxDisplayTime);

    // Hide on bfcache restore: showPreloader() fired on the outgoing click
    // and load does not re-fire. Aborted on unload, since detach() re-runs
    // init() and would otherwise add another window listener each cycle.
    navController = navController ?? new AbortController();
    window.addEventListener(
      'pageshow',
      (event) => {
        if (event.persisted) {
          hidePreloader(preloader, 0);
        }
      },
      { signal: navController.signal },
    );

    const percentNodes = preloader.querySelectorAll(
      '[data-apex-preloader-percent]',
    );
    const fillNodes = preloader.querySelectorAll(
      '.apex-preloader__progress-fill',
    );
    const hasPercent = percentNodes.length > 0;
    const hasBar = fillNodes.length > 0;
    const hasBarOrPercent = hasBar || hasPercent;
    const progressActive =
      progress === 'bar' || progress === 'percentage' || progress === 'both';
    let fallbackTimeoutId = null;
    let percentIntervalId = null;

    function clearFallback() {
      if (fallbackTimeoutId !== null) {
        clearTimeout(fallbackTimeoutId);
        fallbackTimeoutId = null;
      }
    }

    function stopPercent() {
      if (percentIntervalId !== null) {
        clearInterval(percentIntervalId);
        percentIntervalId = null;
      }
    }

    function doHide() {
      clearFallback();
      stopPercent();
      window.removeEventListener('load', doHide);
      document.removeEventListener('DOMContentLoaded', doHide);
      setPercent(preloader, 100);
      const loadTime = preloader._apexLoadTime;
      const wait =
        typeof loadTime === 'number'
          ? Math.max(0, minDisplayTime - (Date.now() - loadTime))
          : 0;
      window.setTimeout(() => hidePreloader(preloader, transitionDelay), wait);
    }

    if (forceShow30s) {
      if (hasBarOrPercent) {
        setPercent(preloader, 0);
        const start = Date.now();
        percentIntervalId = setInterval(() => {
          const elapsed = (Date.now() - start) / FORCE_SHOW_MS;
          setPercent(preloader, Math.min(100, elapsed * 100));
          if (elapsed >= 1) {
            stopPercent();
          }
        }, 100);
      }

      fallbackTimeoutId = window.setTimeout(() => {
        clearFallback();
        stopPercent();
        setPercent(preloader, 100);
        hidePreloader(preloader, transitionDelay);
      }, FORCE_SHOW_MS);

      return;
    }

    if (
      document.readyState === 'complete' ||
      (resolvedHideOn === 'dom_ready' && document.readyState === 'interactive')
    ) {
      // The anchor event fired before this behavior attached (Drupal attaches
      // at DOMContentLoaded), but the minimum display time still counts from
      // it: recover its timestamp from the navigation entry and let doHide()
      // apply the remainder.
      preloader._apexLoadTime = anchorEventTime(resolvedHideOn);
      doHide();
      return;
    }

    if (hasBarOrPercent && progressActive) {
      setPercent(preloader, 0);
      const start = Date.now();
      percentIntervalId = setInterval(() => {
        const elapsed = (Date.now() - start) / maxDisplayTime;
        setPercent(preloader, Math.min(99, elapsed * 95));
      }, 80);
    }

    if (resolvedHideOn === 'dom_ready') {
      document.addEventListener('DOMContentLoaded', () => {
        preloader._apexLoadTime = Date.now();
        doHide();
      });
    } else {
      window.addEventListener('load', () => {
        preloader._apexLoadTime = Date.now();
        doHide();
      });
    }

    fallbackTimeoutId = window.setTimeout(doHide, maxDisplayTime);
  }

  Drupal.behaviors.apexPreloader = {
    attach(context) {
      if (
        !document.documentElement.classList.contains('apex-preloader-enabled')
      ) {
        return;
      }
      const settings = getSettings();
      const root = context.querySelector('#apex-preloader')
        ? context
        : document.body;

      once('apex-preloader', '#apex-preloader', root).forEach((preloader) => {
        init(preloader, settings);
      });
    },
    detach(context, _settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      // Core detaches Ajax, BigPipe and dialog fragments with 'unload' too, so
      // the page-level teardown below runs only when this context held the
      // preloader. Any other fragment leaves navigation armed.
      const removed = once.remove('apex-preloader', '#apex-preloader', context);
      if (removed.length === 0) {
        return;
      }

      // `once.remove()` does not remove the listeners init() put on
      // `document` and `window`. Abort them and clear the nav stamp, or a
      // re-attach gets no listeners while the old closure keeps acting on a
      // detached node, and `pageshow` listeners accumulate.
      navController?.abort();
      navController = null;
      document.body.removeAttribute('data-apex-preloader-nav');
    },
  };
})(Drupal, once, drupalSettings);
