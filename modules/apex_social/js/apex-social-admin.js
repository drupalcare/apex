/**
 * @file
 * APEX Social Icons - Admin form functionality.
 *
 * Provides color picker functionality for the block configuration form.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
(function (Drupal, once) {
  // Store references for cleanup.
  const eventListeners = new WeakMap();

  // Counter for unique IDs.
  let colorInputCounter = 0;

  /**
   * Validates if a color value is complete and valid.
   *
   * @param {string} value - The color value to validate.
   * @return {boolean} - Whether the color is valid.
   */
  const isValidColor = (value) => {
    if (!value || value === '') {
      return true;
    }
    const hexPattern = /^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/;
    return hexPattern.test(value);
  };

  /**
   * Converts #RGB to #RRGGBB format.
   *
   * @param {string} value - The hex color value.
   * @return {string} - Normalized hex color.
   */
  const toSixDigitHex = (value) => {
    if (!value) {
      return value;
    }

    const match = /^#([A-Fa-f0-9]{3})$/.exec(value);
    if (match) {
      const [r, g, b] = match[1].split('');
      return `#${r}${r}${g}${g}${b}${b}`.toUpperCase();
    }
    return value.toUpperCase();
  };

  /**
   * Synchronizes text and color inputs.
   *
   * @param {HTMLElement} changedInput - Input that was changed.
   * @param {HTMLElement} inputToSync - Input to synchronize.
   */
  const synchronizeInputs = (changedInput, inputToSync) => {
    const { value } = changedInput;

    if (isValidColor(value)) {
      requestAnimationFrame(() => {
        if (value === '') {
          inputToSync.value = inputToSync.type === 'color' ? '#000000' : '';
        } else {
          inputToSync.value =
            inputToSync.type === 'color' ? toSixDigitHex(value) : value;
        }
      });
    }
  };

  /**
   * Creates a color input element.
   *
   * @param {HTMLElement} textInput - The text input element.
   * @return {HTMLElement|null} - The created color input.
   */
  const createColorInput = (textInput) => {
    const colorInput = document.createElement('input');
    colorInput.type = 'color';

    const baseId = textInput.id || 'apex-color-picker';
    colorInput.id = `${baseId}-color-${++colorInputCounter}`;

    colorInput.classList.add(
      'form-color',
      'form-element',
      'form-element--type-color',
    );

    const textValue = textInput.value;
    colorInput.value =
      textValue && isValidColor(textValue)
        ? toSixDigitHex(textValue)
        : '#000000';

    return colorInput;
  };

  /**
   * Wraps text and color inputs.
   *
   * @param {HTMLElement} textInput - The text input.
   * @param {HTMLElement} colorInput - The color input.
   */
  const wrapInputs = (textInput, colorInput) => {
    let wrapper = textInput.closest('.apex-social__color-picker');
    if (!wrapper) {
      wrapper = document.createElement('div');
      wrapper.className = 'apex-social-color-picker';
      if (!textInput.parentNode) {
        return;
      }
      textInput.parentNode.insertBefore(wrapper, textInput);
      wrapper.appendChild(textInput);
      wrapper.appendChild(colorInput);
    } else if (!wrapper.contains(colorInput)) {
      wrapper.appendChild(colorInput);
    }
  };

  /**
   * Adds event listeners to inputs.
   *
   * @param {HTMLElement} textInput - The text input.
   * @param {HTMLElement} colorInput - The color input.
   */
  const addEventListeners = (textInput, colorInput) => {
    let textTimeout;

    const textInputHandler = () => {
      clearTimeout(textTimeout);
      textTimeout = setTimeout(() => {
        synchronizeInputs(textInput, colorInput);
      }, 300);
    };

    const colorInputHandler = () => {
      synchronizeInputs(colorInput, textInput);
    };

    // Named so detach can pass removeEventListener the same reference.
    const textChangeHandler = () => {
      synchronizeInputs(textInput, colorInput);
    };

    textInput.addEventListener('input', textInputHandler);
    colorInput.addEventListener('input', colorInputHandler);
    textInput.addEventListener('change', textChangeHandler);
    colorInput.addEventListener('change', colorInputHandler);

    // Every handler added above is stored; detach removes only what is here.
    eventListeners.set(textInput, {
      textInputHandler,
      colorInputHandler,
      textChangeHandler,
      clearTimeout: () => clearTimeout(textTimeout),
    });
  };

  /**
   * Removes event listeners for cleanup.
   *
   * @param {HTMLElement} textInput - The text input.
   * @param {HTMLElement} colorInput - The color input.
   */
  const removeEventListeners = (textInput, colorInput) => {
    const listeners = eventListeners.get(textInput);
    if (!listeners) {
      return;
    }

    textInput.removeEventListener('input', listeners.textInputHandler);
    colorInput.removeEventListener('input', listeners.colorInputHandler);
    // Remove the `change` listeners too, or each Ajax attach/detach cycle
    // stacks another pair.
    textInput.removeEventListener('change', listeners.textChangeHandler);
    colorInput.removeEventListener('change', listeners.colorInputHandler);
    listeners.clearTimeout?.();
    eventListeners.delete(textInput);
  };

  /**
   * Initializes a color picker for a text input.
   *
   * @param {HTMLElement} textInput - The text input.
   */
  const initColorPicker = (textInput) => {
    if (!textInput || textInput.nodeType !== 1) {
      return;
    }

    const colorInput = createColorInput(textInput);
    if (!colorInput) {
      return;
    }

    textInput.setAttribute('data-color-input-id', colorInput.id);
    textInput.after(colorInput);

    wrapInputs(textInput, colorInput);
    addEventListeners(textInput, colorInput);
  };

  /**
   * Drupal behavior for social icons color picker.
   */
  Drupal.behaviors.apexSocialColorPicker = {
    attach(context) {
      const colorTextInputs = once(
        'apex-social-color-picker',
        '[data-drupal-selector="apex-social-color-picker"] input[type="text"]',
        context,
      );

      colorTextInputs.forEach((textInput) => {
        initColorPicker(textInput);
      });
    },

    detach(context, settings, trigger) {
      if (trigger === 'move') {
        return;
      }

      if (trigger === 'unload') {
        const candidates = context.querySelectorAll(
          '[data-drupal-selector="apex-social-color-picker"] input[type="text"]',
        );
        const processedInputs = once.filter(
          'apex-social-color-picker',
          candidates,
        );

        processedInputs.forEach((textInput) => {
          const colorInputId = textInput.getAttribute('data-color-input-id');
          if (!colorInputId) {
            return;
          }

          const colorInput = document.getElementById(colorInputId);
          if (!colorInput) {
            return;
          }

          removeEventListeners(textInput, colorInput);

          const wrapper = colorInput.closest('.apex-social__color-picker');
          if (wrapper && wrapper.parentNode) {
            wrapper.parentNode.insertBefore(textInput, wrapper);
            wrapper.remove();
          } else {
            colorInput.remove();
          }
        });

        once.remove('apex-social-color-picker', processedInputs);
      }
    },
  };
})(Drupal, once);
