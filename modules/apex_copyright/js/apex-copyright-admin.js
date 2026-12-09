/**
 * @file
 * Admin JavaScript for APEX Copyright block configuration.
 *
 * The "Add New Link" type select fills in the label and URL for the chosen
 * type, and the copyright-text field shows a live preview with %year% and
 * %site_name% substituted. Link types and site name come from
 * drupalSettings.apexCopyright (CopyrightBlock::blockForm()), not a copy here.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, drupalSettings, once) {
  /**
   * Reads the server-provided settings bag, with safe empty defaults.
   *
   * @return {{linkTypes: object, siteName: string}}
   *   The link-type map and the site name.
   */
  function settings() {
    const bag = drupalSettings.apexCopyright || {};
    return {
      linkTypes: bag.linkTypes || {},
      siteName: bag.siteName || '',
    };
  }

  /**
   * Behavior for copyright block admin form enhancements.
   */
  Drupal.behaviors.apexCopyrightAdmin = {
    attach(context) {
      // Auto-fill label and URL from the selected link type.
      once(
        'apex-copyright-link-type',
        'select[name*="new_type"]',
        context,
      ).forEach((select) => {
        select.addEventListener('change', function () {
          const definition = settings().linkTypes[this.value];
          if (!definition) {
            return;
          }

          const scope = this.closest('.details-wrapper, fieldset');
          const urlField = scope?.querySelector('input[name*="new_url"]');
          const labelField = scope?.querySelector('input[name*="new_label"]');

          if (urlField && !urlField.value && definition.defaultUrl) {
            urlField.value = definition.defaultUrl;
          }
          if (labelField && !labelField.value && definition.label) {
            labelField.value = definition.label;
          }
        });
      });

      // Live preview. The field is settings[copyright_tab][copyright__text]
      // (two underscores).
      once(
        'apex-copyright-year-preview',
        'input[name*="copyright__text"]',
        context,
      ).forEach((input) => {
        const preview = document.createElement('div');
        preview.className = 'apex-copyright-preview';

        const updatePreview = function () {
          const siteName = settings().siteName || Drupal.t('Your site');
          const text = input.value
            .replace(/%year%/g, String(new Date().getFullYear()))
            .replace(/%site_name%/g, siteName);
          preview.textContent = Drupal.t('Preview: @line', { '@line': text });
        };

        input.addEventListener('input', updatePreview);
        input.parentNode.appendChild(preview);
        updatePreview();
      });
    },
    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove(
          'apex-copyright-link-type',
          'select[name*="new_type"]',
          context,
        );
        once.remove(
          'apex-copyright-year-preview',
          'input[name*="copyright__text"]',
          context,
        );
      }
    },
  };
})(Drupal, drupalSettings, once);
