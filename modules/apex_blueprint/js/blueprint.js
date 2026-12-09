/**
 * @file
 * The admin blueprint page map: one region's details at a time.
 *
 * Without this script every details panel shows, in page order. With it, the
 * map's buttons choose which panel shows, the chosen button is
 * aria-pressed="true", and a Copy button puts a CSS class on the clipboard and
 * announces it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Shows one region's panel and marks its button.
   *
   * @param {HTMLElement} root - The .apex-blueprint element.
   * @param {string} regionId - The region to show.
   */
  const select = (root, regionId) => {
    root.querySelectorAll('[data-apex-blueprint-target]').forEach((button) => {
      button.setAttribute(
        'aria-pressed',
        String(button.dataset.apexBlueprintTarget === regionId),
      );
    });
    root.querySelectorAll('[data-apex-blueprint-panel]').forEach((panel) => {
      panel.hidden = panel.dataset.apexBlueprintPanel !== regionId;
    });
    const empty = root.querySelector('.apex-blueprint__empty');
    if (empty) {
      empty.hidden = true;
    }
  };

  /**
   * Copies a selector, confirms on the button, and announces it.
   *
   * @param {HTMLButtonElement} button - The Copy button.
   */
  const copy = (button) => {
    const text = button.dataset.apexBlueprintCopy;
    const label = button.textContent;
    // The parent's one copy routine (apex/clipboard), http fallback included.
    Drupal.apex.clipboard
      .write(text)
      .then(() => {
        button.textContent = Drupal.t('Copied');
        Drupal.announce(Drupal.t('Copied @text', { '@text': text }));
        window.setTimeout(() => {
          button.textContent = label;
        }, 1500);
      })
      .catch(() => {
        Drupal.announce(Drupal.t('Could not copy. Select the text instead.'));
      });
  };

  Drupal.behaviors.apexBlueprint = {
    attach(context) {
      once('apex-blueprint', '[data-apex-blueprint]', context).forEach(
        (root) => {
          root.classList.add('apex-blueprint--js');
          root
            .querySelectorAll('[data-apex-blueprint-panel]')
            .forEach((panel) => {
              panel.hidden = true;
            });

          root.addEventListener('click', (event) => {
            const target = event.target.closest('[data-apex-blueprint-target]');
            if (target && root.contains(target)) {
              select(root, target.dataset.apexBlueprintTarget);
              return;
            }
            const copyButton = event.target.closest(
              '[data-apex-blueprint-copy]',
            );
            if (copyButton && root.contains(copyButton)) {
              copy(copyButton);
            }
          });
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-blueprint', '[data-apex-blueprint]', context)
        .forEach((root) => {
          root.classList.remove('apex-blueprint--js');
        });
    },
  };
})(Drupal, once);
