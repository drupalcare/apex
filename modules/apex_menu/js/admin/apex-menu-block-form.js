/**
 * @file
 * Admin form behavior for APEX Menu block configuration.
 *
 * Handles the visibility of tabs in the vertical tabs based on menu type.
 *
 * The px/rem dimension fields are not handled here: they are built by
 * apex.form.dimension_field_builder and driven by Drupal.behaviors.apexAdminDimension
 * (apex/js/admin/apex-admin-dimension.js, library apex/admin-dimension).
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  /**
   * Core's own class for a vertical tab that is not currently available.
   *
   * Set by Drupal.verticalTab.tabHide() and styled by core's vertical-tabs
   * CSS, so reusing it keeps the separators consistent.
   *
   * @type {string}
   */
  const HIDDEN_TAB = 'vertical-tab--hidden';

  /**
   * The one capability this file names, because a numeric bound needs it.
   *
   * Mega panels are larger, so their animation may run longer. Everything
   * else is driven purely by the data attributes.
   *
   * @type {string}
   */
  const CAP_MEGA_LAYOUT = 'mega_layout';

  /**
   * Behavior to toggle tab visibility based on menu type.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexMenuBlockForm = {
    attach(context, settings) {
      const menuTypeInputs = once(
        'apex-menu-block-form',
        'input[name="settings[menu_display][menu__type]"]',
        context,
      );

      if (!menuTypeInputs.length) {
        return;
      }

      /**
       * Update tab visibility in vertical tabs navigation.
       *
       * Hides both the tab menu link and the details pane it points at, and
       * marks them with core's `vertical-tab--hidden` class so "is this tab
       * showing" is readable from one class.
       *
       * @param {string} selector - The href selector for the tab link.
       * @param {boolean} isVisible - Whether the tab should be visible.
       * @param {HTMLElement|null} detailsPane - The details pane element.
       */
      const updateTabVisibility = (selector, isVisible, detailsPane) => {
        const tabLink = document.querySelector(
          `.vertical-tabs__menu-item a[href="${selector}"]`,
        );
        const tabItem = tabLink
          ? tabLink.closest('.vertical-tabs__menu-item')
          : null;

        // Inline display does the hiding, as core does (jQuery .hide()); the
        // `hidden` attribute is a UA rule any author `display` overrides.
        if (tabItem) {
          tabItem.classList.toggle(HIDDEN_TAB, !isVisible);
          tabItem.style.display = isVisible ? '' : 'none';
        }

        if (detailsPane) {
          detailsPane.classList.toggle(HIDDEN_TAB, !isVisible);
          if (isVisible) {
            // Do NOT force it visible: a pane is shown only when its tab is
            // selected, which is core's job. Just stop hiding it.
            detailsPane.style.display = '';
          } else {
            detailsPane.style.display = 'none';
            // A hidden pane must not stay expanded, or its fields stay in the
            // tab order behind a tab the user can no longer see.
            detailsPane.removeAttribute('open');
          }
        }

        // If the tab being hidden is the selected one, move to the first tab
        // that is still showing -- otherwise the form is left with no visible
        // pane at all.
        if (
          !isVisible &&
          tabItem &&
          tabItem.classList.contains('is-selected')
        ) {
          const firstVisible = document.querySelector(
            `.vertical-tabs__menu-item:not(.${HIDDEN_TAB}) a`,
          );
          if (firstVisible) {
            firstVisible.click();
          }
        }
      };

      /**
       * Update animation speed field max limits based on menu type.
       *
       * @param {boolean} isMega - Whether mega menu is selected.
       */
      const updateAnimationMaxLimits = (isMega) => {
        // Mega menu panels are larger, so allow higher max for large screen.
        const largeScreenMax = isMega ? 700 : 200;

        const animationLargeInput = document.querySelector(
          'input[name="settings[responsive][menu__animation_speed_large]"]',
        );

        if (animationLargeInput) {
          animationLargeInput.max = largeScreenMax;
        }
      };

      /**
       * Update visibility of all conditional tabs and field constraints.
       *
       * Nothing here knows a menu type or feature name: each conditional
       * element declares the capability it needs via `data-apex-menu-requires`
       * (space-separated means "any of these"), and PHP supplies each type's
       * capabilities (MenuTypeManager).
       *
       * @param {string} selectedType - The currently selected menu type.
       */
      const updateAllTabVisibility = (selectedType) => {
        const capabilities =
          (settings.apexMenu &&
            settings.apexMenu.typeCapabilities &&
            settings.apexMenu.typeCapabilities[selectedType]) ||
          [];

        document
          .querySelectorAll('[data-apex-menu-requires]')
          .forEach((element) => {
            const required = element.dataset.apexMenuRequires
              .split(' ')
              .filter(Boolean);
            const isVisible = required.some((capability) =>
              capabilities.includes(capability),
            );

            updateTabVisibility(`#${element.id}`, isVisible, element);
          });

        updateAnimationMaxLimits(capabilities.includes(CAP_MEGA_LAYOUT));
      };

      // Initial state check.
      const checkedInput = document.querySelector(
        'input[name="settings[menu_display][menu__type]"]:checked',
      );
      if (checkedInput) {
        updateAllTabVisibility(checkedInput.value);
      }

      // Listen for changes.
      menuTypeInputs.forEach((input) => {
        input.addEventListener('change', (event) => {
          updateAllTabVisibility(event.target.value);
        });
      });
    },
    detach(context, _settings, trigger) {
      if (trigger === 'unload') {
        once.remove(
          'apex-menu-block-form',
          'input[name="settings[menu_display][menu__type]"]',
          context,
        );
      }
    },
  };
})(Drupal, once);
