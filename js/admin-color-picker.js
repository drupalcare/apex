/**
 * @file
 * APEX Color Picker functionality for admin theme settings.
 *
 * Creates color picker with: [color square] [hex input] [clear button]
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
(function (Drupal, once) {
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
    const m = /^#([A-Fa-f0-9]{3})$/.exec(value);
    if (m) {
      const [r, g, b] = m[1].split('');
      return `#${r}${r}${g}${g}${b}${b}`.toUpperCase();
    }
    return value.toUpperCase();
  };

  /**
   * Updates the empty state class on the wrapper.
   *
   * @param {HTMLElement} wrapper - The color picker wrapper.
   * @param {string} value - Current value.
   */
  const updateEmptyState = (wrapper, value) => {
    const card = wrapper.closest('[data-drupal-selector="apex-color-picker"]');
    if (card) {
      if (!value || value === '') {
        card.classList.add('apex-color-empty');
      } else {
        card.classList.remove('apex-color-empty');
      }
    }
  };

  /**
   * Synchronizes inputs.
   *
   * @param {HTMLElement} source - Source input.
   * @param {HTMLElement} target - Target input.
   * @param {HTMLElement} wrapper - The wrapper element.
   */
  const syncInputs = (source, target, wrapper) => {
    const { value } = source;
    if (!isValidColor(value)) {
      return;
    }

    requestAnimationFrame(() => {
      if (value === '') {
        if (target.type === 'color') {
          target.value = '#000000';
        } else {
          target.value = '';
        }
      } else {
        target.value =
          target.type === 'color' ? toSixDigitHex(value) : value.toUpperCase();
      }
      updateEmptyState(wrapper, value);
    });
  };

  /**
   * Clears the color value.
   *
   * @param {HTMLElement} textInput - Text input.
   * @param {HTMLElement} colorInput - Color input.
   * @param {HTMLElement} wrapper - The wrapper element.
   */
  const clearColor = (textInput, colorInput, wrapper) => {
    textInput.value = '';
    colorInput.value = '#000000';
    updateEmptyState(wrapper, '');
    textInput.dispatchEvent(new Event('change', { bubbles: true }));
  };

  /**
   * Creates the color input element.
   *
   * @param {HTMLElement} textInput - The text input.
   * @return {HTMLElement} - The color input.
   */
  const createColorInput = (textInput) => {
    const colorInput = document.createElement('input');
    colorInput.type = 'color';
    colorInput.className = 'form-color form-element form-element--type-color';

    // The swatch has no label of its own; borrow the text field's. "!" inserts
    // it as it is: an attribute set here needs no escaping.
    const label = textInput.labels?.[0]?.textContent.trim();
    colorInput.setAttribute(
      'aria-label',
      label
        ? Drupal.t('!label: color picker', { '!label': label })
        : Drupal.t('Color picker'),
    );

    const textValue = textInput.value;
    colorInput.value =
      textValue && isValidColor(textValue)
        ? toSixDigitHex(textValue)
        : '#000000';

    return colorInput;
  };

  /**
   * Creates the clear button element.
   *
   * @return {HTMLElement} - The clear button.
   */
  const createClearButton = () => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'apex-color__clear-btn';
    btn.setAttribute('aria-label', Drupal.t('Clear color'));
    btn.setAttribute('title', Drupal.t('Clear color'));
    btn.innerHTML = '&times;';
    return btn;
  };

  /**
   * Initializes a color picker.
   *
   * @param {HTMLElement} textInput - The text input element.
   */
  const initColorPicker = (textInput) => {
    if (!textInput || textInput.nodeType !== 1) {
      return;
    }

    // Create elements
    const colorInput = createColorInput(textInput);
    const clearBtn = createClearButton();

    // Create wrapper
    const wrapper = document.createElement('div');
    wrapper.className = 'apex-color-picker__wrapper';

    // Insert wrapper and move elements
    textInput.parentNode.insertBefore(wrapper, textInput);
    wrapper.appendChild(colorInput);
    wrapper.appendChild(textInput);
    wrapper.appendChild(clearBtn);

    // Set initial empty state
    updateEmptyState(wrapper, textInput.value);

    // Event listeners
    let textTimeout;
    textInput.addEventListener('input', () => {
      clearTimeout(textTimeout);
      textTimeout = setTimeout(
        () => syncInputs(textInput, colorInput, wrapper),
        300,
      );
    });

    textInput.addEventListener('change', () => {
      syncInputs(textInput, colorInput, wrapper);
    });

    colorInput.addEventListener('input', () => {
      syncInputs(colorInput, textInput, wrapper);
    });

    colorInput.addEventListener('change', () => {
      syncInputs(colorInput, textInput, wrapper);
    });

    clearBtn.addEventListener('click', (e) => {
      e.preventDefault();
      clearColor(textInput, colorInput, wrapper);
    });
  };

  /**
   * Drupal behavior for APEX Color Picker.
   */
  Drupal.behaviors.apexColorPicker = {
    attach(context) {
      const colorTextInputs = once(
        'apex-color-picker',
        '[data-drupal-selector="apex-color-picker"] input[type="text"]',
        context,
      );

      colorTextInputs.forEach((textInput) => {
        initColorPicker(textInput);
      });
    },

    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove(
          'apex-color-picker',
          '[data-drupal-selector="apex-color-picker"] input[type="text"]',
          context,
        );
      }
    },
  };
})(Drupal, once);
