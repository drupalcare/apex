/**
 * @file
 * Font preview and info card for APEX theme settings.
 *
 * When the user selects a font from any font dropdown, this script:
 * 1. Shows an info card with metadata from the YAML definitions
 *    (readability grade, optical class, designer, letter spacing, best-for).
 * 2. Loads the Google Font via a temporary style sheet link.
 * 3. Renders a live preview with heading and body text in the selected font.
 *
 * Font metadata is passed via drupalSettings.apexFontInfo, keyed by the
 * select option value (e.g., 'apex-roboto').
 *
 * @see Drupal\apex_font\EventSubscriber\ThemeSettingsSubscriber
 */

((Drupal, drupalSettings, once) => {
  /**
   * Readability grade descriptions for the info card.
   */
  const GRADE_LABELS = {
    A: 'Excellent for body text',
    B: 'Good for body text',
    C: 'Headings and short text only',
    D: 'Decorative / accent use only',
  };

  /**
   * Sample text for preview rendering, by context.
   */
  const PREVIEW_TEXT = {
    heading: 'The quick brown fox jumps over the lazy dog',
    body: 'Typography is the art and technique of arranging type to make written language legible, readable, and appealing when displayed. Good typography enhances the reading experience and guides the user through the content hierarchy.',
  };

  /**
   * Cache of loaded Google Font style sheet links to avoid duplicates.
   *
   * @type {Set<string>}
   */
  const loadedFonts = new Set();

  /**
   * Loads a Google Font by injecting a style sheet link into the head.
   *
   * @param {string} fontKey - The font option value (e.g., 'apex-roboto').
   * @param {object} fontData - The font metadata from drupalSettings.
   * @return {Promise<void>} Resolves when the font is loaded.
   */
  const loadGoogleFont = (fontKey, fontData) => {
    if (loadedFonts.has(fontKey)) {
      return Promise.resolve();
    }

    // The same google_url the front end loads (data/fonts/*/*.yml). Only a
    // Google Fonts style sheet URL is accepted.
    const url = fontData.google_url || '';
    if (!url.startsWith('https://fonts.googleapis.com/')) {
      return Promise.resolve();
    }

    return new Promise((resolve) => {
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = url;

      link.addEventListener('load', () => {
        loadedFonts.add(fontKey);
        resolve();
      });
      link.addEventListener('error', () => {
        loadedFonts.add(fontKey);
        resolve();
      });
      document.head.appendChild(link);
    });
  };

  /**
   * Builds info card HTML from font metadata.
   *
   * @param {object} data - Font metadata object.
   * @return {string} HTML string for the info card.
   */
  const buildInfoHtml = (data) => {
    const parts = [];
    const esc = Drupal.checkPlain;

    parts.push(`<p class="apex-font-info__label">${esc(data.label)}</p>`);
    parts.push('<div class="apex-font-info__meta">');

    if (data.readability) {
      const gradeLabel = GRADE_LABELS[data.readability] || data.readability;
      parts.push(
        `<span class="apex-font-info__meta-item">` +
          `<span class="apex-font-info__meta-key">Readability:</span> ` +
          `<span class="apex-font-info__grade">${esc(data.readability)}</span> ` +
          `${esc(gradeLabel)}</span>`,
      );
    }

    if (data.generic) {
      parts.push(
        `<span class="apex-font-info__meta-item">` +
          `<span class="apex-font-info__meta-key">Family:</span> ` +
          `${esc(data.generic)}</span>`,
      );
    }

    if (data.optical_class) {
      parts.push(
        `<span class="apex-font-info__meta-item">` +
          `<span class="apex-font-info__meta-key">Optical class:</span> ` +
          `${esc(data.optical_class)}</span>`,
      );
    }

    if (data.variable) {
      parts.push(
        `<span class="apex-font-info__meta-item">` +
          `<span class="apex-font-info__meta-key">Variable font</span></span>`,
      );
    }

    if (data.letter_spacing) {
      const { body, heading } = data.letter_spacing;
      const spacingParts = [];
      if (body && body !== 'normal') {
        spacingParts.push(`body ${esc(body)}`);
      }
      if (heading && heading !== 'normal') {
        spacingParts.push(`heading ${esc(heading)}`);
      }
      if (spacingParts.length > 0) {
        parts.push(
          `<span class="apex-font-info__meta-item">` +
            `<span class="apex-font-info__meta-key">Letter spacing:</span> ` +
            `${spacingParts.join(', ')}</span>`,
        );
      }
    }

    parts.push('</div>');

    if (data.best_for) {
      parts.push(
        `<p class="apex-font-info__best-for">` +
          `<strong>Best for:</strong> ${esc(data.best_for)}</p>`,
      );
    }

    if (data.designer) {
      parts.push(
        `<p class="apex-font-info__designer">` +
          `Designed by ${esc(data.designer)}</p>`,
      );
    }

    return parts.join('');
  };

  /**
   * Builds preview HTML for the selected font.
   *
   * @param {object} data - Font metadata object.
   * @param {string} context - The selector context (global, heading, etc.).
   * @return {string} HTML string for the preview.
   */
  const buildPreviewHtml = (data, context) => {
    // The CSS family and fallback the front end writes, never the label.
    const family = data.family || data.label;
    const fontFamily = `'${family}', ${data.fallback || data.generic || 'sans-serif'}`;
    const esc = Drupal.checkPlain;

    // Use the actual site name for site-name context when available.
    const siteName = drupalSettings?.apexFontSiteName || '';
    const headingText =
      context === 'site-name' && siteName ? siteName : PREVIEW_TEXT.heading;

    let html = `<p class="apex-font-preview__heading" style="font-family:${fontFamily};">${esc(headingText)}</p>`;

    if (context === 'global') {
      html += `<p class="apex-font-preview__body" style="font-family:${fontFamily};">${esc(PREVIEW_TEXT.body)}</p>`;
    }

    return html;
  };

  /**
   * Handles font select change event.
   *
   * @param {HTMLSelectElement} select - The font select element.
   */
  const handleFontChange = (select) => {
    const context = select.getAttribute('data-apex-font-select');
    if (!context) {
      return;
    }

    const infoContainer = document.querySelector(
      `[data-apex-font-info="${context}"]`,
    );
    const previewContainer = document.querySelector(
      `[data-apex-font-preview="${context}"]`,
    );

    if (!infoContainer || !previewContainer) {
      return;
    }

    const fontKey = select.value;
    const fontInfo = drupalSettings?.apexFontInfo ?? {};
    const data = fontInfo[fontKey];

    if (!fontKey || !data) {
      infoContainer.removeAttribute('data-visible');
      previewContainer.removeAttribute('data-visible');
      infoContainer.innerHTML = '';
      previewContainer.innerHTML = '';
      return;
    }

    // Render info card immediately.
    infoContainer.innerHTML = buildInfoHtml(data);
    infoContainer.setAttribute('data-visible', '');

    // Show preview in loading state, then load font.
    previewContainer.innerHTML = buildPreviewHtml(data, context);
    previewContainer.setAttribute('data-visible', '');
    previewContainer.classList.add('apex-font-preview--loading');

    loadGoogleFont(fontKey, data).then(() => {
      previewContainer.classList.remove('apex-font-preview--loading');
    });
  };

  /**
   * Shows the font of the select a switch has put in use.
   *
   * @param {HTMLInputElement} input - The [data-apex-font-switch] checkbox.
   */
  const handleSwitchChange = (input) => {
    const context = input.getAttribute('data-apex-font-switch');
    const select = [
      ...document.querySelectorAll(`[data-apex-font-select="${context}"]`),
    ].find(
      (item) => item.matches('[data-apex-font-switched]') === input.checked,
    );
    if (select) {
      handleFontChange(select);
    }
  };

  /**
   * Drupal behavior: attach font preview to all font select elements.
   */
  Drupal.behaviors.apexFontPreview = {
    attach(context) {
      const selects = once(
        'apex-font-preview',
        '[data-apex-font-select]',
        context,
      );

      selects.forEach((select) => {
        // Store handler reference for detach cleanup.
        select._apexFontChangeHandler = () => {
          handleFontChange(select);
        };

        // Show info/preview for the current value on page load.
        if (select.value) {
          handleFontChange(select);
        }

        select.addEventListener('change', select._apexFontChangeHandler);
      });

      once('apex-font-switch', 'input[data-apex-font-switch]', context).forEach(
        (input) => {
          input._apexFontSwitchHandler = () => {
            handleSwitchChange(input);
          };
          input.addEventListener('change', input._apexFontSwitchHandler);
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-font-preview', '[data-apex-font-select]', context)
        .forEach((select) => {
          if (select._apexFontChangeHandler) {
            select.removeEventListener('change', select._apexFontChangeHandler);
            delete select._apexFontChangeHandler;
          }
        });
      once
        .remove('apex-font-switch', 'input[data-apex-font-switch]', context)
        .forEach((input) => {
          input.removeEventListener('change', input._apexFontSwitchHandler);
          delete input._apexFontSwitchHandler;
        });
    },
  };
})(Drupal, drupalSettings, once);
