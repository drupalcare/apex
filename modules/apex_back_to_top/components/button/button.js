/**
 * @file
 * Back to top: IntersectionObserver for visibility, scroll progress, smooth scroll.
 *
 * Uses drupalSettings.apexBackToTop (scrollDuration, hideBelowWidth).
 * At or below hideBelowWidth (px) nothing is attached; crossing that width
 * while the page is open attaches or cleans up.
 *
 * The scroll threshold is not a setting here: the sentinel's height IS the
 * threshold, injected as --apex-back-to-top-sentinel-height, and visibility is
 * whatever the IntersectionObserver says about that element.
 */

((Drupal, once, drupalSettings) => {
  /** Cleanup references keyed by wrapper element. *
   * @license   SPDX-License-Identifier: GPL-2.0-or-later
   */
  const cleanupMap = new WeakMap();

  /** Viewport-width listeners keyed by wrapper element. */
  const widthMap = new WeakMap();

  /**
   * Reads and normalizes drupalSettings.apexBackToTop.
   *
   * @return {{scrollDuration: number, hideBelowWidth: number}}
   */
  const getSettings = () => {
    const s = drupalSettings.apexBackToTop ?? {};
    return {
      scrollDuration: Number(s.scrollDuration) || 500,
      hideBelowWidth: Math.max(0, Number(s.hideBelowWidth) || 0),
    };
  };

  /**
   * Initializes the back-to-top button, observer, and scroll handler.
   *
   * @param {Element} context - Parent element containing sentinel and button.
   * @param {Element} wrapper - Sentinel wrapper element (keyed in cleanupMap).
   * @param {object} settings - Normalized settings.
   */
  const init = (context, wrapper, settings) => {
    const sentinel = context.querySelector('#apex-back-to-top-sentinel');
    const button = context.querySelector('#apex-back-to-top');
    if (!sentinel || !button) {
      return;
    }

    const progressRing = button.querySelector('.apex-back-to-top__progress');

    const updateProgress = () => {
      if (!progressRing) {
        return;
      }
      const docHeight =
        document.documentElement.scrollHeight - window.innerHeight;
      const ratio =
        docHeight > 0
          ? Math.min(Math.max(window.scrollY / docHeight, 0), 1)
          : 0;
      progressRing.style.setProperty('--_scroll', `${ratio * 100}%`);
    };

    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          const isVisible = !entry.isIntersecting;
          button.classList.toggle('is-visible', isVisible);
          button.setAttribute('aria-hidden', isVisible ? 'false' : 'true');
          if (isVisible) {
            updateProgress();
          }
        });
      },
      { rootMargin: '0px', threshold: 0 },
    );
    observer.observe(sentinel);

    let ticking = false;
    const onScroll = () => {
      if (ticking) {
        return;
      }
      ticking = true;
      requestAnimationFrame(() => {
        updateProgress();
        ticking = false;
      });
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    updateProgress();

    // Moves focus to the top of the document once the scroll ends, so the
    // next Tab starts from the top instead of from the button at the bottom
    // of the page. The body takes a temporary tabindex because it is not
    // focusable by default; preventScroll keeps the finished scroll intact.
    const focusTop = () => {
      const { body } = document;
      if (!body.hasAttribute('tabindex')) {
        body.setAttribute('tabindex', '-1');
        body.addEventListener('blur', () => body.removeAttribute('tabindex'), {
          once: true,
        });
      }
      body.focus({ preventScroll: true });
    };

    const scrollToTop = () => {
      const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
      ).matches;
      const duration = reducedMotion ? 0 : settings.scrollDuration;

      if (duration <= 0) {
        window.scrollTo({ top: 0 });
        focusTop();
        return;
      }

      const start = window.scrollY;
      const startTime = performance.now();
      const easeOut = (t) => 1 - (1 - t) ** 3;

      const step = (now) => {
        const elapsed = now - startTime;
        const progress = Math.min(elapsed / duration, 1);
        window.scrollTo(0, start * (1 - easeOut(progress)));
        if (progress < 1) {
          requestAnimationFrame(step);
        } else {
          focusTop();
        }
      };
      requestAnimationFrame(step);
    };

    const onClick = (e) => {
      e.preventDefault();
      scrollToTop();
    };

    const onKeydown = (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') {
        return;
      }
      e.preventDefault();
      scrollToTop();
    };

    button.addEventListener('click', onClick);
    button.addEventListener('keydown', onKeydown);

    cleanupMap.set(wrapper, { observer, onScroll, onClick, onKeydown, button });
  };

  /**
   * Tears down observer, scroll, click, and keydown listeners.
   *
   * @param {Element} wrapper - Sentinel wrapper element.
   */
  const cleanup = (wrapper) => {
    const refs = cleanupMap.get(wrapper);
    if (!refs) {
      return;
    }

    refs.observer.disconnect();
    window.removeEventListener('scroll', refs.onScroll);
    refs.button.removeEventListener('click', refs.onClick);
    refs.button.removeEventListener('keydown', refs.onKeydown);
    cleanupMap.delete(wrapper);
  };

  Drupal.behaviors.apexBackToTop = {
    attach(context) {
      const settings = getSettings();
      const root = context.querySelector('.apex-back-to-top-sentinel-wrapper')
        ? context
        : document.body;

      once(
        'apex-back-to-top',
        '.apex-back-to-top-sentinel-wrapper',
        root,
      ).forEach((wrapper) => {
        const start = () =>
          init(wrapper.parentElement ?? document.body, wrapper, settings);

        if (settings.hideBelowWidth === 0) {
          start();
          return;
        }

        // The same query the module's CSS hides the button with.
        const hidden = window.matchMedia(
          `(max-width: ${settings.hideBelowWidth}px)`,
        );
        const onChange = () => (hidden.matches ? cleanup(wrapper) : start());
        hidden.addEventListener('change', onChange);
        widthMap.set(wrapper, { hidden, onChange });
        if (!hidden.matches) {
          start();
        }
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Only wrappers inside the context, the context itself included: core
      // detaches Ajax, BigPipe and dialog fragments with 'unload' too, and a
      // fragment without the wrapper must leave its observer running.
      const selector = '.apex-back-to-top-sentinel-wrapper';
      const wrappers = [...context.querySelectorAll(selector)];
      if (context instanceof Element && context.matches(selector)) {
        wrappers.push(context);
      }

      once.remove('apex-back-to-top', wrappers).forEach((wrapper) => {
        const width = widthMap.get(wrapper);
        if (width) {
          width.hidden.removeEventListener('change', width.onChange);
          widthMap.delete(wrapper);
        }
        cleanup(wrapper);
      });
    },
  };
})(Drupal, once, drupalSettings);
