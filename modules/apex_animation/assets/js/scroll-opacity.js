/**
 * @file
 * APEX Animation - scroll opacity fade for elements with 'apex-fade'.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, drupalSettings, once) {
  /**
   * APEX Animation scroll opacity animation behavior.
   *
   * @namespace Drupal.behaviors.apexAnimationScrollOpacity
   *
   * @prop {Function} attach
   *   Attaches the fade animation behavior to apex-fade elements.
   * @prop {Function} detach
   *   Detaches the behavior and cleans up event listeners.
   */
  Drupal.behaviors.apexAnimationScrollOpacity = {
    /**
     * Every handler this behavior has created, for teardown.
     *
     * Behavior-scoped: attach() adds window listeners per call, and once()
     * guards elements, not listeners, so Ajax insertions create further
     * handlers that detach() must all reach.
     */
    handlers: new Set(),

    /**
     * Attach the fade opacity behavior.
     *
     * @param {HTMLDocument|HTMLElement} context
     *   The context for attaching the behavior.
     * @param {object} settings
     *   The drupalSettings object.
     */
    attach(context, _settings) {
      // Skip if in Layout Builder mode
      if (document.getElementById('layout-builder')) {
        return;
      }

      // Process each apex-fade container only once
      const fadeContainers = once(
        'apex-animation-scroll-opacity',
        '.apex-fade',
        context,
      );

      if (fadeContainers.length === 0) {
        return;
      }

      // Check viewport and preferences
      const viewportCheck = this.checkViewportAndPreferences();

      // If animations should be disabled, set full opacity and exit
      if (viewportCheck.shouldDisable) {
        fadeContainers.forEach((el) => {
          el.style.opacity = '1';
          el.style.transition = 'none';
          el.classList.add('apex-animation-scroll-opacity__processed');
          el.classList.add('apex-animation-scroll-opacity__disabled');
        });
        return;
      }

      // Initialize the animation handler
      const animationHandler = this.createAnimationHandler(
        fadeContainers,
        viewportCheck.breakpoint,
      );

      if (!animationHandler) {
        return;
      }

      // Store the handler for cleanup
      this.handlers.add(animationHandler);

      // Initial fade calculation
      animationHandler.calculateFade();

      // Attach event listeners
      window.addEventListener(
        'scroll',
        animationHandler.throttledFadeCalculation,
        { passive: true },
      );
      window.addEventListener('resize', animationHandler.debouncedRecalculate, {
        passive: true,
      });
      window.addEventListener('load', animationHandler.debouncedRecalculate, {
        passive: true,
      });

      // Add orientationchange for mobile devices
      if ('orientationchange' in window) {
        window.addEventListener(
          'orientationchange',
          animationHandler.debouncedRecalculate,
          { passive: true },
        );
      }
    },

    /**
     * Detach the behavior and clean up.
     *
     * @param {HTMLDocument|HTMLElement} context
     *   The context being detached.
     * @param {object} settings
     *   The drupalSettings object.
     * @param {string} trigger
     *   The trigger for the detach ('unload', 'move', 'serialize').
     */
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Core defaults the trigger to 'unload', and Ajax and BigPipe detach
      // replaced fragments with it. The listeners are on window, so a
      // whole-document detach ends every handler; a fragment detach ends only
      // the handlers whose elements are all inside the fragment.
      const wholePage = context === document;
      this.handlers.forEach((handler) => {
        if (
          !wholePage &&
          !handler.elements.every((element) => context.contains(element))
        ) {
          return;
        }

        window.removeEventListener('scroll', handler.throttledFadeCalculation);
        window.removeEventListener('resize', handler.debouncedRecalculate);
        window.removeEventListener('load', handler.debouncedRecalculate);

        if ('orientationchange' in window) {
          window.removeEventListener(
            'orientationchange',
            handler.debouncedRecalculate,
          );
        }

        // A closure over the live frame id; a copied property would be stale.
        handler.cancelPendingFrame();

        if (handler.observer) {
          handler.observer.disconnect();
        }
        this.handlers.delete(handler);
      });

      // Remove processed classes from the elements in this context.
      const processedElements = context.querySelectorAll(
        '.apex-fade.apex-animation-scroll-opacity__processed',
      );
      processedElements.forEach((element) => {
        element.classList.remove(
          'apex-animation-scroll-opacity__processed',
          'apex-animation-scroll-opacity__disabled',
        );
      });
    },

    /**
     * Checks viewport size and user preferences.
     *
     * @return {object}
     *   Object containing shouldDisable flag and breakpoint value.
     */
    checkViewportAndPreferences() {
      // AnimationAttacher passes the breakpoint in drupalSettings from the
      // service that owns it. The fallback applies only if that block is
      // missing, and the library is attached only alongside it.
      const breakpoint =
        drupalSettings.apex_theme?.fullOpacity?.mobileBreakpoint || 992;

      // Check if viewport is narrow
      const isNarrow = window.matchMedia
        ? window.matchMedia(`(max-width: ${breakpoint - 1}px)`).matches
        : window.innerWidth < breakpoint;

      // Check for reduced motion preference
      const prefersReducedMotion =
        window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

      return {
        shouldDisable: isNarrow || prefersReducedMotion,
        breakpoint,
        isNarrow,
        prefersReducedMotion,
      };
    },

    /**
     * Creates an animation handler with all necessary methods.
     *
     * @param {NodeList|Array} elements
     *   The elements to animate.
     * @param {number} breakpoint
     *   The responsive breakpoint value.
     *
     * @return {object|null}
     *   The animation handler object or null if creation fails.
     */
    createAnimationHandler(elements, _breakpoint) {
      try {
        // Configuration with sensible defaults
        const config = {
          animationHeightRatio:
            drupalSettings.apex_theme?.fullOpacity?.animationHeightRatio ||
            0.15,
          fadeInDuration:
            drupalSettings.apex_theme?.fullOpacity?.fadeInDuration || '1s',
          fadeOutDuration:
            drupalSettings.apex_theme?.fullOpacity?.fadeOutDuration || '0.5s',
          throttleDelay:
            drupalSettings.apex_theme?.fullOpacity?.throttleDelay || 16, // ~60fps
          debounceDelay:
            drupalSettings.apex_theme?.fullOpacity?.debounceDelay || 250,
          useIntersectionObserver:
            drupalSettings.apex_theme?.fullOpacity?.useIntersectionObserver !==
            false,
        };

        // Calculate animation metrics
        let animationHeight = window.innerHeight * config.animationHeightRatio;
        let ratio = this.calculateRatio(animationHeight);
        let animationFrame = null;

        /**
         * Whether the IntersectionObserver has delivered anything yet.
         *
         * Every .apex-fade element starts at `opacity: 0` and only
         * calculateFade() reveals it. That function narrows to elements the
         * observer marked in-viewport, but `isInViewport` starts false, and an
         * observer can be late or silent (background tab, view transition).
         * Until the first callback lands, calculateFade() therefore considers
         * every element, so the page cannot stay blank.
         *
         * @type {boolean}
         */
        let observerHasReported = false;

        // Convert NodeList to Array for better performance
        const elementArray = Array.from(elements);

        // Cache element data for performance
        const elementCache = elementArray.map((element) => {
          // Set initial opacity
          element.style.opacity = '0';
          element.classList.add('apex-animation-scroll-opacity__processed');

          return {
            element,
            height: element.offsetHeight,
            offset: 0,
            isInViewport: false,
          };
        });

        /**
         * Updates cached offsets for all elements.
         */
        const updateOffsets = () => {
          elementCache.forEach((item) => {
            if (item.element.isConnected) {
              const rect = item.element.getBoundingClientRect();
              item.offset = rect.top + window.pageYOffset;
              item.height = rect.height;
            }
          });
        };

        /**
         * Calculates fade opacity for all elements.
         */
        const calculateFade = () => {
          try {
            // Cancel any pending animation frame
            if (animationFrame) {
              cancelAnimationFrame(animationFrame);
            }

            const windowBottom = window.pageYOffset + window.innerHeight;

            // Use requestAnimationFrame for smooth animations
            animationFrame = requestAnimationFrame(() => {
              // Narrow only once the observer has reported (see above).
              const workset =
                // `observer` is created below; this callback cannot fire first.
                // eslint-disable-next-line no-use-before-define
                observer && observerHasReported
                  ? elementCache.filter((i) => i.isInViewport)
                  : elementCache;
              workset.forEach((item) => {
                if (!item.element.isConnected) {
                  return; // Skip if element is no longer in DOM
                }

                const opacity = this.calculateOpacity(
                  item.offset,
                  windowBottom,
                  animationHeight,
                  ratio,
                );

                const transition =
                  opacity === 1
                    ? `opacity ${config.fadeInDuration} linear`
                    : `opacity ${config.fadeOutDuration} linear`;

                // Only update if values have changed to avoid reflows
                if (item.element.style.opacity !== String(opacity)) {
                  if (item.element.style.transition !== transition) {
                    item.element.style.transition = transition;
                  }
                  item.element.style.opacity = String(opacity);
                }
              });
            });
          } catch (_error) {
            // Fade calculation failed silently.
          }
        };

        /**
         * Checks if animations should be disabled and handles the transition.
         */
        const checkAndToggleAnimations = () => {
          const viewportCheck = this.checkViewportAndPreferences();

          if (viewportCheck.shouldDisable) {
            // Disable animations - set all elements to full opacity
            elementCache.forEach((item) => {
              if (item.element.isConnected) {
                item.element.style.transition = 'opacity 0.3s ease';
                item.element.style.opacity = '1';
                item.element.classList.add(
                  'apex-animation-scroll-opacity__disabled',
                );
              }
            });
            return false; // Animations disabled
          }
          // Re-enable animations if they were disabled
          elementCache.forEach((item) => {
            if (
              item.element.isConnected &&
              item.element.classList.contains(
                'apex-animation-scroll-opacity__disabled',
              )
            ) {
              item.element.classList.remove(
                'apex-animation-scroll-opacity__disabled',
              );
            }
          });
          return true; // Animations enabled
        };

        /**
         * Recalculates animation metrics on resize.
         */
        const recalculate = () => {
          // Check if animations should be active
          if (!checkAndToggleAnimations()) {
            return; // Exit if animations are disabled
          }

          animationHeight = window.innerHeight * config.animationHeightRatio;
          ratio = this.calculateRatio(animationHeight);
          updateOffsets();
          calculateFade();
        };

        // Create throttled and debounced versions
        const throttledFadeCalculation = this.throttle(
          calculateFade,
          config.throttleDelay,
        );

        const debouncedRecalculate = this.debounce(
          recalculate,
          config.debounceDelay,
        );

        // Initial setup
        updateOffsets();

        // Use IntersectionObserver if available and enabled
        let observer = null;
        if (
          config.useIntersectionObserver &&
          'IntersectionObserver' in window
        ) {
          try {
            observer = new IntersectionObserver(
              (entries) => {
                observerHasReported = true;
                entries.forEach((entry) => {
                  const cacheItem = elementCache.find(
                    (item) => item.element === entry.target,
                  );
                  if (cacheItem) {
                    cacheItem.isInViewport = entry.isIntersecting;
                  }
                });
                // Only calculate fade for visible elements
                calculateFade();
              },
              {
                rootMargin: `${animationHeight}px 0px ${animationHeight}px 0px`,
                threshold: [0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 1],
              },
            );

            // Observe all elements
            elementCache.forEach((item) => {
              observer.observe(item.element);
            });
          } catch (_error) {
            // Fallback to scroll-based detection
            observer = null;
          }
        }

        /**
         * Cancels a pending frame, reading the live variable.
         *
         * A plain property would capture the value when the object is built.
         */
        const cancelPendingFrame = () => {
          if (animationFrame) {
            cancelAnimationFrame(animationFrame);
            animationFrame = null;
          }
        };

        return {
          elements: elementArray,
          calculateFade,
          throttledFadeCalculation,
          debouncedRecalculate,
          updateOffsets,
          cancelPendingFrame,
          observer,
        };
      } catch (_error) {
        // Animation handler creation failed.
        return null;
      }
    },

    /**
     * Calculates the ratio for opacity transitions.
     *
     * @param {number} animationHeight
     *   The height of the animation zone.
     *
     * @return {number}
     *   The calculated ratio.
     */
    calculateRatio(animationHeight) {
      // Prevent division by zero
      if (animationHeight <= 0) {
        return 0;
      }
      return Math.round((1 / animationHeight) * 10000) / 10000;
    },

    /**
     * Calculates opacity based on element position.
     *
     * @param {number} objectTop
     *   The top position of the object.
     * @param {number} windowBottom
     *   The bottom position of the viewport.
     * @param {number} animationHeight
     *   The height of the animation zone.
     * @param {number} ratio
     *   The opacity change ratio.
     *
     * @return {number}
     *   The calculated opacity (0-1).
     */
    calculateOpacity(objectTop, windowBottom, animationHeight, ratio) {
      // Element is above the animation zone - fully visible
      if (objectTop < windowBottom - animationHeight) {
        return 1;
      }

      // Element is below the viewport - hidden
      if (objectTop >= windowBottom) {
        return 0;
      }

      // Element is in the animation zone - calculate opacity
      const opacity = (windowBottom - objectTop) * ratio;

      // Clamp between 0 and 1
      return Math.max(0, Math.min(1, opacity));
    },

    /**
     * Throttle function to limit execution frequency.
     *
     * @param {Function} func
     *   The function to throttle.
     * @param {number} delay
     *   The throttle delay in milliseconds.
     *
     * @return {Function}
     *   The throttled function.
     */
    throttle(func, delay) {
      let timeoutId;
      let lastExecTime = 0;

      return function throttled(...args) {
        const context = this;
        const currentTime = Date.now();

        const execute = () => {
          lastExecTime = Date.now();
          func.apply(context, args);
        };

        const remaining = delay - (currentTime - lastExecTime);

        clearTimeout(timeoutId);

        if (remaining <= 0 || remaining > delay) {
          execute();
        } else {
          timeoutId = setTimeout(execute, remaining);
        }
      };
    },

    /**
     * Debounce function to delay execution until after wait period.
     *
     * @param {Function} func
     *   The function to debounce.
     * @param {number} wait
     *   The debounce delay in milliseconds.
     *
     * @return {Function}
     *   The debounced function.
     */
    debounce(func, wait) {
      let timeoutId;

      return function debounced(...args) {
        const context = this;

        clearTimeout(timeoutId);

        timeoutId = setTimeout(() => {
          func.apply(context, args);
        }, wait);
      };
    },
  };
})(Drupal, drupalSettings, once);
