/**
 * @file
 * APEX Form: Float Label Behavior.
 *
 * Adds float label interaction to form items. Labels start inside the input
 * and float up when the input is focused or has a value. Only fields that can
 * be empty float: text-like inputs and textareas. Selects (never empty, and
 * wrapped in .apex-select-wrapper with their own arrow), date/time inputs,
 * fields with a prefix or suffix and fields with more than one control keep
 * the normal label above.
 *
 * @package apex_form
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Default input types to exclude from float labels.
   *
   * @type {Set<string>}
   */
  const DEFAULT_EXCLUDE = new Set([
    'checkbox',
    'radio',
    'file',
    'hidden',
    'range',
    'color',
    'submit',
    'button',
    'reset',
    'image',
  ]);

  /**
   * Input types that support float labels.
   *
   * @type {Set<string>}
   */
  const SUPPORTED_TYPES = new Set([
    'text',
    'email',
    'tel',
    'url',
    'search',
    'password',
    'number',
  ]);

  /**
   * CSS class constants.
   *
   * @type {Object<string, string>}
   */
  const CSS = {
    wrapper: 'apex-float-label',
    active: 'apex-float-label--active',
    focused: 'apex-float-label--focused',
  };

  /**
   * Returns the set of excluded input types.
   *
   * Hardcoded: these types are incompatible with the float label pattern.
   *
   * @returns {Set<string>} Set of excluded input types.
   */
  const getExcludedTypes = () => DEFAULT_EXCLUDE;

  /**
   * Checks whether an input element has a non-empty value.
   *
   * @param {HTMLElement} input - The form input element.
   * @returns {boolean} True if the input has a value.
   */
  const hasValue = (input) => input.value.length > 0;

  /**
   * Finds the floatable input element within a form item.
   *
   * Returns the input or textarea that qualifies for
   * float label behavior. Returns null if no qualifying element exists.
   *
   * @param {HTMLElement} formItem - The .form-item wrapper element.
   * @param {Set<string>} excludedTypes - Set of excluded input types.
   * @returns {HTMLElement|null} The qualifying input element, or null.
   */
  const findFloatableInput = (formItem, excludedTypes) => {
    // Only a field that can be empty and has one control in a plain box can
    // float. A field with two controls (password confirm, date + time) or a
    // prefix/suffix (the label would sit on the prefix) keeps its label above;
    // a nested single control still floats as its own form item.
    const controls = formItem.querySelectorAll(
      'input:not([type="hidden"]), select, textarea',
    );
    if (
      controls.length !== 1 ||
      formItem.querySelector('.field-prefix, .field-suffix')
    ) {
      return null;
    }

    /** @type {HTMLInputElement|null} */
    const input = formItem.querySelector('input');

    if (input) {
      const type = input.type?.toLowerCase() ?? 'text';

      if (excludedTypes.has(type)) {
        return null;
      }

      if (SUPPORTED_TYPES.has(type)) {
        return input;
      }

      return null;
    }

    /** @type {HTMLTextAreaElement|null} */
    const textarea = formItem.querySelector('textarea');

    if (textarea) {
      return textarea;
    }

    return null;
  };

  /**
   * Updates the active state of a float label wrapper.
   *
   * @param {HTMLElement} wrapper - The .apex-float-label wrapper.
   * @param {HTMLElement} input - The form input element.
   */
  const updateActiveState = (wrapper, input) => {
    wrapper.classList.toggle(CSS.active, hasValue(input));
  };

  /**
   * Initializes float label behavior on a single form item.
   *
   * @param {HTMLElement} formItem - The .form-item element.
   * @param {Set<string>} excludedTypes - Set of excluded input types.
   */
  const initFloatLabel = (formItem, excludedTypes) => {
    const label = formItem.querySelector('label');

    if (!label) {
      return;
    }

    const input = findFloatableInput(formItem, excludedTypes);

    if (!input) {
      return;
    }

    /* Apply wrapper class. */
    formItem.classList.add(CSS.wrapper);

    /* Set initial active state. */
    updateActiveState(formItem, input);

    /**
     * Handles focus events - adds focused modifier.
     */
    const onFocus = () => {
      formItem.classList.add(CSS.focused);
      formItem.classList.add(CSS.active);
    };

    /**
     * Handles blur events - removes focused modifier, updates active.
     */
    const onBlur = () => {
      formItem.classList.remove(CSS.focused);
      updateActiveState(formItem, input);
    };

    /**
     * Handles input/change events - updates active state.
     */
    const onInput = () => {
      updateActiveState(formItem, input);
    };

    /**
     * Handles animationstart events for autofill detection.
     *
     * Browsers animate autofilled inputs without firing input events.
     *
     * @param {AnimationEvent} event - The animationstart event.
     */
    const onAnimationStart = (event) => {
      if (event.animationName.includes('autofill')) {
        formItem.classList.add(CSS.active);
      }
    };

    /* Bind events. */
    input.addEventListener('focus', onFocus);
    input.addEventListener('blur', onBlur);
    input.addEventListener('input', onInput);
    input.addEventListener('change', onInput);
    input.addEventListener('animationstart', onAnimationStart);

    /* Store cleanup references on the element for detach. */
    formItem._apexFloatLabelCleanup = () => {
      input.removeEventListener('focus', onFocus);
      input.removeEventListener('blur', onBlur);
      input.removeEventListener('input', onInput);
      input.removeEventListener('change', onInput);
      input.removeEventListener('animationstart', onAnimationStart);
      formItem.classList.remove(CSS.wrapper, CSS.active, CSS.focused);
    };
  };

  /**
   * Drupal behavior for APEX float labels.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexFloatLabel = {
    attach(context) {
      const excludedTypes = getExcludedTypes();

      once('apex-float-label', '.form-item', context).forEach((formItem) =>
        initFloatLabel(formItem, excludedTypes),
      );
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        const elements = once.remove('apex-float-label', '.form-item', context);

        elements.forEach((formItem) => {
          if (typeof formItem._apexFloatLabelCleanup === 'function') {
            formItem._apexFloatLabelCleanup();
            delete formItem._apexFloatLabelCleanup;
          }
        });
      }
    },
  };
})(Drupal, once);
