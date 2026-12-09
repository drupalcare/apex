/**
 * @file
 * APEX shared entrance-animation trigger.
 *
 * Adds a `{prefix}--entered` class once, when an element carrying an
 * entrance attribute first enters the viewport. The CSS that holds the
 * element at its start state, and the transition it runs on entering, stay
 * in the consuming module -- this file only decides WHEN.
 *
 * Lives in the parent because apex_social and apex_share need the identical
 * mechanism. It reads the presence-only attribute each module already emits
 * (`data-apex-social-entrance`, `data-apex-share-entrance`) and derives the
 * class prefix from the one that matched, keeping the markup contract as is.
 *
 * ADDING A MODULE: emit `data-apex-<module>-entrance` on the element, add
 * `<module>` to SELECTORS below, and depend on `apex/entrance-animation`.
 * The class written is `apex-<module>--entered`, which is what the module's
 * own entrance CSS already selects.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * The modules that consume this behavior, in attribute order.
   *
   * Each entry yields both its attribute selector and its class prefix, so
   * the two cannot disagree.
   *
   * @const {Array<string>}
   */
  const MODULES = ['social', 'share'];

  /**
   * Viewport ratio at which an element counts as having entered.
   *
   *
   * @const {number}
   */
  const THRESHOLD = 0.1;

  /**
   * The once() id, shared so a second attach cannot double-observe.
   *
   * @const {string}
   */
  const ONCE_ID = 'apex-entrance-animation';

  /**
   * The attribute selector for one module.
   *
   * @param {string} module
   *   The module suffix, e.g. `social`.
   *
   * @return {string}
   *   The attribute selector.
   */
  const selectorFor = (module) => `[data-apex-${module}-entrance]`;

  /**
   * The class this behavior writes for one module.
   *
   * @param {string} module
   *   The module suffix, e.g. `social`.
   *
   * @return {string}
   *   The entered class.
   */
  const enteredClassFor = (module) => `apex-${module}--entered`;

  /**
   * Whether the visitor has asked for reduced motion.
   *
   * @return {boolean}
   *   TRUE when reduced motion is preferred.
   */
  const prefersReducedMotion = () =>
    window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /**
   * Shared entrance-animation behavior.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexEntranceAnimation = {
    attach(context) {
      MODULES.forEach((module) => {
        const elements = once(ONCE_ID, selectorFor(module), context);

        if (elements.length === 0) {
          return;
        }

        const entered = enteredClassFor(module);

        // Reduced motion skips the observer and applies the end state at
        // once, so the element is never held at its start state.
        if (prefersReducedMotion()) {
          elements.forEach((element) => {
            element.classList.add(entered);
          });
          return;
        }

        const observer = new IntersectionObserver(
          (entries) => {
            entries.forEach((entry) => {
              if (entry.isIntersecting) {
                entry.target.classList.add(entered);
                observer.unobserve(entry.target);
              }
            });
          },
          { threshold: THRESHOLD },
        );

        elements.forEach((element) => {
          // Parked on the element so detach() can reach it; the per-module
          // property name keeps modules from overwriting each other.
          element[`_apexEntranceObserver_${module}`] = observer;
          observer.observe(element);
        });
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      MODULES.forEach((module) => {
        const elements = once.remove(ONCE_ID, selectorFor(module), context);

        elements.forEach((element) => {
          const key = `_apexEntranceObserver_${module}`;

          if (element[key]) {
            element[key].unobserve(element);
            delete element[key];
          }
        });
      });
    },
  };
})(Drupal, once);
