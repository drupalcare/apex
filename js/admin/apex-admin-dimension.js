/**
 * @file
 * APEX Admin - generic dimension field behavior (unit toggle + clamp).
 *
 * One shared behavior for every APEX dimension field. It always toggles the
 * unit class (.apex-admin-dim--unit-px / --unit-rem / --unit-gray) that
 * drives apex-admin-dimension.css.
 *
 * When a container carries per-unit range data attributes it also, on unit
 * change, updates the input's min / max, converts the value between px and
 * rem, and clamps to the new unit's range. Each module's PHP owns its ranges
 * and emits them as data attributes on the container:
 *
 *   data-apex-dim-min-px / -max-px   - px bounds
 *   data-apex-dim-min-rem / -max-rem - rem bounds
 *   data-apex-dim-step-px / -step-rem - optional per-unit step
 *   data-apex-dim-root               - px per 1rem (default 16, from
 *                                       FluidScaleCalculatorInterface::ROOT_FONT_SIZE)
 *
 * The MAX attributes are optional: absent means unbounded above, read as
 * Infinity so the clamp and stepper need no branch, and the input's max
 * attribute is removed rather than set. The MIN attributes are required; a
 * container without them declares no range and gets only the color toggle.
 *
 * Step contract: the declared step is applied by this file and never assigned
 * to the input's "step" attribute, which also defines which typed values are
 * valid. A rem step of 0.1 would reject an ordinary "1.1875rem", and an
 * invalid number input blocks submission of the whole theme-settings form;
 * stepMismatch cannot be cleared with setCustomValidity(). A real step would
 * also rewrite an off-grid value on the first spinner click.
 *
 * So this file owns the spinner: native spin buttons are suppressed in
 * apex-admin-dimension.css and replaced with our own, wired to the same
 * nudge() as the arrow keys (native stepping is 1.0 in rem, too coarse).
 * Shift multiplies the step by ten.
 *
 * Mouse wheel: a focused number input changes value when the wheel turns
 * over it, silently altering design values while scrolling the form. The
 * wheel handler blurs instead of preventing, so the page still scrolls.
 *
 * Selector: .apex-admin-dim with a child .apex-admin-dim__unit <select>.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, once) => {
  const DEFAULT_ROOT_PX = 16;

  /**
   * Updates the unit modifier class on a dimension container.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {string} unit
   *   The selected unit value (e.g. "px", "rem", "em", "%").
   */
  const updateUnitClass = (container, unit) => {
    container.classList.remove(
      'apex-admin-dim--unit-px',
      'apex-admin-dim--unit-rem',
      'apex-admin-dim--unit-gray',
    );

    switch (unit) {
      case 'px':
        container.classList.add('apex-admin-dim--unit-px');
        break;
      case 'rem':
      case 'em':
        container.classList.add('apex-admin-dim--unit-rem');
        break;
      default:
        container.classList.add('apex-admin-dim--unit-gray');
        break;
    }
  };

  /**
   * Reads the per-unit range for a container, if it declares one.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {string} unit
   *   The unit to read bounds for ("px" or "rem").
   *
   * @returns {{min: number, max: number, step: (string|null)}|null}
   *   The range, or null when the container declares no minimum. An absent
   *   maximum is not a missing range: it means the field is unbounded above,
   *   and max comes back as Infinity so every clamp is a no-op upwards.
   */
  const readRange = (container, unit) => {
    const suffix = unit === 'rem' ? 'Rem' : 'Px';
    const minRaw = container.dataset[`apexDimMin${suffix}`];
    const maxRaw = container.dataset[`apexDimMax${suffix}`];

    if (minRaw === undefined) {
      return null;
    }

    return {
      min: parseFloat(minRaw),
      max: maxRaw === undefined ? Infinity : parseFloat(maxRaw),
      step: container.dataset[`apexDimStep${suffix}`] ?? null,
    };
  };

  /**
   * Gets the px-per-rem root size a container declares.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   *
   * @returns {number}
   *   The root font size in px (defaults to 16).
   */
  const rootPx = (container) => {
    const raw = parseFloat(container.dataset.apexDimRoot ?? '');
    return Number.isFinite(raw) && raw > 0 ? raw : DEFAULT_ROOT_PX;
  };

  /**
   * Formats a converted value: keep integers, trim rem decimals.
   *
   * @param {number} value
   *   The numeric value.
   *
   * @returns {number}
   *   The rounded value.
   */
  const roundValue = (value) =>
    Number.isInteger(value) ? value : parseFloat(value.toFixed(4));

  /**
   * Applies the range for the selected unit to the input (min/max/clamp).
   *
   * No-op when the container declares no range. 0 is preserved (it means
   * "disable" / "inherit" for width fields). The step is deliberately not
   * assigned - see the STEP CONTRACT in the file docblock.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {HTMLInputElement} input
   *   The number input.
   * @param {string} unit
   *   The selected unit.
   */
  const applyRange = (container, input, unit) => {
    const range = readRange(container, unit);

    if (!range) {
      return;
    }

    input.min = range.min;
    // An unbounded unit carries no max attribute at all. Assigning Infinity
    // would write max="Infinity", which the browser reads as a broken
    // constraint and marks every value invalid.
    if (Number.isFinite(range.max)) {
      input.max = range.max;
    } else {
      input.removeAttribute('max');
    }

    const current = parseFloat(input.value);
    if (Number.isNaN(current) || current === 0) {
      return;
    }
    if (current < range.min) {
      input.value = range.min;
    } else if (current > range.max) {
      input.value = range.max;
    }
  };

  /**
   * Converts the input value between px and rem on a unit change.
   *
   * No-op unless the container declares ranges and the unit actually flips
   * between px and rem. 0 and empty values are left alone.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {HTMLInputElement} input
   *   The number input.
   * @param {string} oldUnit
   *   The previous unit.
   * @param {string} newUnit
   *   The newly selected unit.
   */
  const convertValue = (container, input, oldUnit, newUnit) => {
    if (oldUnit === newUnit || !readRange(container, newUnit)) {
      return;
    }

    const raw = parseFloat(input.value);
    if (Number.isNaN(raw) || raw === 0) {
      return;
    }

    const root = rootPx(container);
    let next = raw;
    if (oldUnit === 'px' && newUnit === 'rem') {
      next = raw / root;
    } else if (oldUnit === 'rem' && newUnit === 'px') {
      next = raw * root;
    } else {
      return;
    }

    input.value = roundValue(next);
  };

  /**
   * Maps a key name to a stepping direction.
   *
   * @param {string} key
   *   The KeyboardEvent key.
   *
   * @returns {number}
   *   1 to step up, -1 to step down, 0 for any other key.
   */
  const arrowDirection = (key) => {
    switch (key) {
      case 'ArrowUp':
        return 1;
      case 'ArrowDown':
        return -1;
      default:
        return 0;
    }
  };

  /**
   * Steps the value by one declared step, clamped to the unit's range.
   *
   * See the step contract in the file docblock. One press moves the same
   * physical distance in either unit (one px, or one px worth of rem).
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {HTMLInputElement} input
   *   The number input.
   * @param {string} unit
   *   The selected unit.
   * @param {number} direction
   *   1 to step up, -1 to step down.
   * @param {number} [multiplier]
   *   Multiplies the declared step; 10 while Shift is held, matching Figma's
   *   big nudge and DevTools' Shift step.
   *
   * @returns {boolean}
   *   TRUE when the value was stepped, FALSE to leave the browser's own
   *   stepping in place (no range or no declared step for this unit).
   */
  const nudge = (container, input, unit, direction, multiplier = 1) => {
    const range = readRange(container, unit);

    if (!range || range.step === null) {
      return false;
    }

    const step = parseFloat(range.step) * multiplier;
    if (!Number.isFinite(step) || step <= 0) {
      return false;
    }

    // An empty field steps from the minimum, matching the browser's own
    // behavior for a valueless number input.
    const current = parseFloat(input.value);
    let next = (Number.isNaN(current) ? range.min : current) + direction * step;

    if (next < range.min) {
      next = range.min;
    } else if (next > range.max) {
      next = range.max;
    }

    input.value = roundValue(next);

    return true;
  };

  /**
   * The multiplier applied while Shift is held.
   */
  const SHIFT_MULTIPLIER = 10;

  /**
   * Applies a step and notifies listeners, as native stepping would have.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {HTMLInputElement} input
   *   The number input.
   * @param {string} unit
   *   The selected unit.
   * @param {number} direction
   *   1 to step up, -1 to step down.
   * @param {boolean} coarse
   *   TRUE to apply the Shift multiplier.
   *
   * @returns {boolean}
   *   TRUE when the value was stepped.
   */
  const step = (container, input, unit, direction, coarse) => {
    if (
      !nudge(container, input, unit, direction, coarse ? SHIFT_MULTIPLIER : 1)
    ) {
      return false;
    }

    // #states and any other listener are watching for this, exactly as they
    // would be for the browser's own spinner.
    input.dispatchEvent(new Event('input', { bubbles: true }));

    return true;
  };

  /**
   * Builds the two spin buttons for one value input.
   *
   * They are out of the tab order and hidden from assistive technology: they
   * duplicate the ArrowUp / ArrowDown the input already answers to, and the
   * input keeps its native spinbutton semantics.
   *
   * @param {HTMLElement} container
   *   The .apex-admin-dim container element.
   * @param {HTMLInputElement} input
   *   The number input the buttons drive.
   * @param {HTMLSelectElement} unitSelect
   *   The unit select, read at click time so the step follows the unit.
   */
  const addSpinButtons = (container, input, unitSelect) => {
    // No range means no declared step; the field keeps the browser's own.
    if (!readRange(container, unitSelect.value)) {
      return;
    }

    const spinner = document.createElement('span');
    spinner.className = 'apex-admin-dim__spin';
    spinner.setAttribute('aria-hidden', 'true');

    [1, -1].forEach((direction) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.tabIndex = -1;
      const modifier = direction === 1 ? 'up' : 'down';
      button.className = `apex-admin-dim__spin-button apex-admin-dim__spin-button--${modifier}`;

      button.addEventListener('click', (event) => {
        step(container, input, unitSelect.value, direction, event.shiftKey);
      });

      spinner.appendChild(button);
    });

    input.insertAdjacentElement('afterend', spinner);
  };

  Drupal.behaviors.apexAdminDimension = {
    attach(context) {
      once('apex-admin-dim', '.apex-admin-dim', context).forEach(
        (container) => {
          const unitSelect = container.querySelector('.apex-admin-dim__unit');

          if (!unitSelect) {
            // No unit dropdown - might be a gray/neutral field.
            return;
          }

          // A field may hold several values governed by one unit select (the
          // typography small/large screen sizes share a single stored unit), so
          // every value in the container converts and clamps together.
          const valueInputs = container.querySelectorAll(
            '.apex-admin-dim__value',
          );

          // Set initial state.
          unitSelect.dataset.apexPreviousUnit = unitSelect.value;
          updateUnitClass(container, unitSelect.value);
          valueInputs.forEach((input) => {
            applyRange(container, input, unitSelect.value);

            addSpinButtons(container, input, unitSelect);

            input.addEventListener('keydown', (event) => {
              const direction = arrowDirection(event.key);

              if (direction === 0) {
                return;
              }
              if (
                step(
                  container,
                  input,
                  unitSelect.value,
                  direction,
                  event.shiftKey,
                )
              ) {
                // Replace the browser's own stepping.
                event.preventDefault();
              }
            });

            // Scrolling the page must never edit a value. Blurring rather than
            // preventing keeps the page scrolling under the pointer, which is
            // what the builder actually asked the wheel to do.
            input.addEventListener('wheel', () => {
              if (document.activeElement === input) {
                input.blur();
              }
            });
          });

          unitSelect.addEventListener('change', (event) => {
            const newUnit = event.target.value;
            const oldUnit = unitSelect.dataset.apexPreviousUnit ?? newUnit;

            valueInputs.forEach((input) => {
              convertValue(container, input, oldUnit, newUnit);
            });
            updateUnitClass(container, newUnit);
            valueInputs.forEach((input) => {
              applyRange(container, input, newUnit);
            });

            unitSelect.dataset.apexPreviousUnit = newUnit;
          });
        },
      );
    },

    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove('apex-admin-dim', '.apex-admin-dim', context);
      }
    },
  };
})(Drupal, once);
