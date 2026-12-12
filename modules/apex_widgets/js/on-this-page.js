/**
 * @file
 * APEX Widgets - On this page scroll-spy.
 *
 * Marks the link of the section in view with aria-current="location". The
 * links are plain fragment links and work without this file; it is attached
 * only under an APEX theme (rule 12b). It never overrides scrolling, and it
 * creates no markup: it only sets and removes one attribute on links that
 * are already in the DOM.
 */

((Drupal, once) => {
  /**
   * Watchers by <nav> (an observer plus scroll and resize listeners), so
   * detach can disconnect exactly what attach made.
   *
   * @type {Map<HTMLElement, {disconnect: function(): void}>}
   */
  const observers = new Map();

  /**
   * The links of one nav paired with the sections they point at.
   *
   * @param {HTMLElement} nav
   *   The on-this-page navigation.
   *
   * @return {Array<{link: HTMLAnchorElement, target: HTMLElement}>}
   *   Pairs, in list order; links whose target is absent are skipped.
   */
  const pairsOf = (nav) =>
    Array.from(nav.querySelectorAll('a[href^="#"]'))
      .map((link) => {
        let id = '';
        try {
          id = decodeURIComponent(link.getAttribute('href').slice(1));
        } catch {
          // A malformed %-escape: skip this link, keep the others.
          return { link, target: null };
        }
        return { link, target: id ? document.getElementById(id) : null };
      })
      .filter((pair) => pair.target !== null);

  Drupal.behaviors.apexWgOnThisPage = {
    attach(context) {
      if (!('IntersectionObserver' in window)) {
        return;
      }
      once('apex-wg-on-this-page', '[data-apex-wg-toc]', context).forEach(
        (nav) => {
          const pairs = pairsOf(nav);
          if (pairs.length === 0) {
            return;
          }
          // The current section is the LAST one (in list order) whose top
          // edge has passed the reading line: 160px down the viewport (or
          // 30% on a short one), just under a sticky header, so a section
          // reached by its link is the one marked. A band test ("crosses the top 40%") skipped
          // short sections: several fit in the band at once and only the
          // last was marked. Sections laid side by side (cards in one row)
          // share a top edge and are marked together.
          // A link the reader clicked stays marked until they scroll
          // themselves: near the end of a page two short sections can sit
          // on screen together and scrolling alone cannot tell them apart.
          let pinned = null;
          const mark = () => {
            if (pinned) {
              pairs.forEach((pair) => {
                if (pair === pinned) {
                  pair.link.setAttribute('aria-current', 'location');
                } else {
                  pair.link.removeAttribute('aria-current');
                }
              });
              return;
            }
            const line = Math.min(window.innerHeight * 0.3, 160);
            const tops = pairs.map(
              (pair) => pair.target.getBoundingClientRect().top,
            );
            let index = -1;
            tops.forEach((top, i) => {
              if (top <= line) {
                index = i;
              }
            });
            // At the bottom of the page the last section can never reach the
            // line (the page ends first), so it is the current one there.
            const root = document.documentElement;
            if (window.scrollY + window.innerHeight >= root.scrollHeight - 2) {
              index = pairs.length - 1;
            }
            pairs.forEach((pair, i) => {
              const current =
                index >= 0 && Math.abs(tops[i] - tops[index]) <= 8;
              if (current) {
                pair.link.setAttribute('aria-current', 'location');
              } else {
                pair.link.removeAttribute('aria-current');
              }
            });
          };
          // Recompute once per frame while scrolling or resizing; the
          // observer only tells it when sections cross the viewport edge.
          let queued = false;
          const queue = () => {
            if (!queued) {
              queued = true;
              window.requestAnimationFrame(() => {
                queued = false;
                mark();
              });
            }
          };
          const unpin = () => {
            if (pinned) {
              pinned = null;
              queue();
            }
          };
          pairs.forEach((pair) => {
            pair.link.addEventListener('click', () => {
              pinned = pair;
              mark();
            });
          });
          window.addEventListener('scroll', queue, { passive: true });
          window.addEventListener('resize', queue, { passive: true });
          ['wheel', 'touchmove', 'keydown'].forEach((type) =>
            window.addEventListener(type, unpin, { passive: true }),
          );
          const observer = new IntersectionObserver(queue);
          pairs.forEach((pair) => observer.observe(pair.target));
          observers.set(nav, {
            disconnect() {
              observer.disconnect();
              window.removeEventListener('scroll', queue);
              window.removeEventListener('resize', queue);
              ['wheel', 'touchmove', 'keydown'].forEach((type) =>
                window.removeEventListener(type, unpin),
              );
            },
          });
          mark();
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-wg-on-this-page', '[data-apex-wg-toc]', context)
        .forEach((nav) => {
          observers.get(nav)?.disconnect();
          observers.delete(nav);
        });
    },
  };
})(Drupal, once);
