/**
 * @file
 * APEX - Enhanced with performance, accessibility, state manager, and cleanup
 *
 * Filename:     apex-menu-repositions-submenus.js
 * Website:      https://www.flashwebcenter.com
 * Developer:    Alaa Haddad https://www.alaahaddad.com.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  // Component name for state manager
  const COMPONENT_NAME = 'repositions';

  // Constants
  const SUBMENU_BUFFER = 30; // Buffer space for submenu positioning
  const _RESIZE_DEBOUNCE_DELAY = 150; // Debounce delay for resize events
  let resizeHandler = null;

  /**
   * The listeners attach() bound on each wired item, so detach() can remove
   * exactly those and a re-attach does not stack a second set.
   *
   * @type {WeakMap<HTMLElement, Array<[string, Function]>>}
   */
  const itemListeners = new WeakMap();

  /**
   * Standard and mega menus the resize listener serves.
   *
   * A menu loaded below the breakpoint has no wired item yet, and only the
   * resize listener wires it later, so the listener's last-one-out check
   * counts menus, not wired items.
   *
   * @type {Set<HTMLElement>}
   */
  const menus = new Set();

  // Register component with state manager
  if (Drupal.apexMenu.menuState) {
    Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
      name: 'APEX Menu Repositions',
      version: '1.0',
    });
  }

  Drupal.behaviors.apexMenuFix = {
    attach(context) {
      const breakpoint = Drupal.apexMenu.getBreakpointNumber('mn');

      // Below the breakpoint submenus stack in flow, so nothing is
      // repositioned. Do not return here: the resize handler at the bottom of
      // attach() is what applies the fix when the window later widens past
      // the breakpoint. Only the initial application below is skipped, and
      // every adjust function re-checks the width itself.

      // Function 1: Get full window width
      function getWindowWidth() {
        // Add state manager support with fallback
        if (
          Drupal.apexMenu.menuState &&
          Drupal.apexMenu.menuState.getCurrentWidth
        ) {
          return Drupal.apexMenu.menuState.getCurrentWidth();
        }
        return window.innerWidth;
      }

      // Function 2: Get full width of the `li`
      function _getLiWidth(li) {
        return li.offsetWidth;
      }

      // Function 3: Get X and Y position of the `li`
      function getLiPosition(li) {
        return li.getBoundingClientRect();
      }

      // Function 4: Get full width of the opening submenu `ul`.
      //
      // It is measured while still hidden: callers run on `mouseenter`, which
      // in click mode fires before anything opens the submenu, so the element
      // is `display: none` and offsetWidth is 0, and the submenu would never
      // flip away from a viewport edge.
      //
      // Lay it out without showing it: force display only when not rendered,
      // and pin visibility for the duration so nothing flashes.
      function getSubmenuWidth(submenu) {
        if (submenu.offsetWidth) {
          return submenu.offsetWidth;
        }

        const originalDisplay = submenu.style.display;
        const originalVisibility = submenu.style.visibility;

        submenu.style.visibility = 'hidden';
        submenu.style.display = 'block';
        const width = submenu.offsetWidth;
        submenu.style.display = originalDisplay;
        submenu.style.visibility = originalVisibility;

        return width;
      }

      // Function 5: Get X and Y position of the submenu `ul`
      function _getSubmenuPosition(submenu) {
        return submenu.getBoundingClientRect();
      }

      // Function 6: Get space from `li` start to the left window edge
      function getSpaceLeft(liRect) {
        return liRect.left;
      }

      // Function 7: Get space from `li` end to the right window edge
      function getSpaceRight(liRect, windowWidth) {
        return windowWidth - liRect.right;
      }

      // Function to reposition second-level submenus
      function adjustSecondLevelSubmenu(li) {
        const windowWidth = getWindowWidth();
        if (windowWidth < breakpoint) {
          return;
        }
        const submenu = li.querySelector(':scope > .apex-menu__submenu');
        if (!submenu) {
          return;
        }
        submenu.style.visibility = 'hidden';
        const liRect = getLiPosition(li);
        const submenuWidth = getSubmenuWidth(submenu);
        const spaceLeft = getSpaceLeft(liRect);
        const spaceRight = getSpaceRight(liRect, windowWidth);
        if (submenuWidth + SUBMENU_BUFFER > spaceRight) {
          submenu.style.left = 'auto';
          submenu.style.right = '0';
        } else if (submenuWidth + SUBMENU_BUFFER > spaceLeft) {
          submenu.style.right = 'auto';
          submenu.style.left = '0';
        } else {
          submenu.style.left = '';
          submenu.style.right = '';
        }
        submenu.style.visibility = 'visible';
      }

      // Function to reposition third-level submenus
      function adjustThirdLevelSubmenu(li) {
        const windowWidth = getWindowWidth();
        if (windowWidth < breakpoint) {
          return;
        }
        const submenu = li.querySelector(':scope > .apex-menu__submenu');
        if (!submenu) {
          return;
        }
        const parentLi = li.closest('li.apex-menu__item--has-children');
        if (!parentLi) {
          return;
        }
        submenu.style.visibility = 'hidden';
        const parentRect = getLiPosition(parentLi);
        const submenuWidth = getSubmenuWidth(submenu);
        const spaceLeft = getSpaceLeft(parentRect);
        const spaceRight = getSpaceRight(parentRect, windowWidth);
        // Dynamically get 4th-level submenu width (if present); measuring a
        // hidden submenu is done by getSubmenuWidth() for every level.
        const fourthLevelLi = submenu.querySelector(
          'li.apex-menu__item--has-children',
        );
        let fourthLevelWidth = 0;
        if (fourthLevelLi) {
          const fourthSubmenu = fourthLevelLi.querySelector(
            ':scope > .apex-menu__submenu',
          );
          if (fourthSubmenu) {
            fourthLevelWidth = getSubmenuWidth(fourthSubmenu);
          }
        }
        const totalNeededWidth =
          submenuWidth + fourthLevelWidth + SUBMENU_BUFFER;
        if (totalNeededWidth > spaceRight && spaceLeft > spaceRight) {
          submenu.style.left = 'auto';
          submenu.style.right = '100%';
          submenu.dataset.flipped = 'left';
          li.classList.add('submenu-flipped-left');
          li.classList.remove('submenu-flipped-right');
        } else if (submenuWidth + SUBMENU_BUFFER > spaceLeft) {
          submenu.style.right = 'auto';
          submenu.style.left = '100%';
          submenu.dataset.flipped = 'right';
          li.classList.add('submenu-flipped-right');
          li.classList.remove('submenu-flipped-left');
        } else {
          submenu.style.left = '';
          submenu.style.right = '';
        }
        submenu.style.visibility = 'visible';
      }

      function adjustFourthLevelSubmenu(li) {
        const windowWidth = getWindowWidth();
        if (windowWidth < breakpoint) {
          return;
        }
        const submenu = li.querySelector(':scope > .apex-menu__submenu');
        if (!submenu) {
          return;
        }
        const parentLi = li
          .closest('ul.apex-menu__submenu')
          .closest('li.apex-menu__item--has-children');
        if (!parentLi) {
          return;
        }
        const parentSubmenu = parentLi.querySelector(
          ':scope > .apex-menu__submenu',
        );
        if (!parentSubmenu) {
          return;
        }
        submenu.style.visibility = 'hidden';
        // Determine if parent (3rd level) is flipped left
        const isParentFlippedLeft = parentSubmenu.dataset.flipped === 'left';
        if (isParentFlippedLeft) {
          submenu.style.left = 'auto';
          submenu.style.right = '100%';
        } else {
          submenu.style.right = 'auto';
          submenu.style.left = '100%';
        }
        submenu.style.visibility = 'visible';
      }

      // Function to apply submenu fix for both hover and click
      function applySubmenuFix(menuSelector, adjustFunction) {
        once(
          'apex-menu-fix',
          document.querySelectorAll(menuSelector, context),
        ).forEach((li) => {
          // Simple ARIA initialization only - don't interfere with positioning
          const button = li.querySelector(':scope > button.apex-menu__toggler');
          const submenu = li.querySelector(':scope > .apex-menu__submenu');

          if (button && submenu) {
            // Disclosure pattern (W3C APG): the toggler carries aria-expanded;
            // no aria-haspopup (that announces a menu widget) and no
            // aria-hidden on the list (display decides what is hidden).
            if (!button.hasAttribute('aria-expanded')) {
              button.setAttribute('aria-expanded', 'false');
            }
          }

          // Keep the original event listeners EXACTLY as they are
          const onPointer = function () {
            adjustFunction(this);
          };

          // Reposition on keyboard activation too. Must not call
          // preventDefault(): on a <button>, the Enter/Space keydown default
          // is the activation that dispatches the click, so cancelling it
          // stops the submenu opening. The adjust functions are safe before
          // the submenu opens.
          const onKeydown = function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
              if (event.target === button) {
                adjustFunction(this);
              }
            }
          };

          const listeners = [
            ['mouseenter', onPointer],
            ['click', onPointer],
            ['keydown', onKeydown],
          ];
          listeners.forEach(([eventType, listener]) => {
            li.addEventListener(eventType, listener);
          });
          itemListeners.set(li, listeners);

          // Mark element as having handlers for cleanup
          li.dataset.apexMenuHandler = 'true';
        });
      }
      // BEM selectors for standard and mega menus that need submenu repositioning
      // Applies to both type-standard and type-mega on horizontal display
      const baseSelectors = [
        '.apex-menu--type-standard .apex-menu__menubar',
        '.apex-menu--type-mega .apex-menu__megamenu',
      ];

      // Attach the handlers to every level. once() inside applySubmenuFix
      // makes this idempotent, so the initial call and every resize call
      // share one implementation.
      function applyAllLevels() {
        if (window.innerWidth < breakpoint) {
          return;
        }
        baseSelectors.forEach((base) => {
          applySubmenuFix(
            `${base} > li.apex-menu__item--has-children`,
            adjustSecondLevelSubmenu,
          );
          applySubmenuFix(
            `${base} > li.apex-menu__item--has-children > ul > li.apex-menu__item--has-children`,
            adjustThirdLevelSubmenu,
          );
          applySubmenuFix(
            `${base} > li.apex-menu__item--has-children > ul > li.apex-menu__item--has-children > ul > li.apex-menu__item--has-children`,
            adjustFourthLevelSubmenu,
          );
        });
      }

      document
        .querySelectorAll('.apex-menu--type-standard, .apex-menu--type-mega')
        .forEach((menu) => menus.add(menu));

      applyAllLevels();

      // Listen for window resize and reapply the fix; registered even below
      // the breakpoint (see the top of attach()). Guarded so a second attach()
      // (Ajax) does not stack a duplicate listener.
      if (!resizeHandler) {
        resizeHandler = applyAllLevels;
        window.addEventListener('resize', resizeHandler);
        // Registered again here because the last menu out unregisters it;
        // registering twice is a Set add.
        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
            name: 'APEX Menu Repositions',
            version: '1.0',
          });
        }
      }
    },

    // Cleanup method for proper event removal
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Release only the items inside the context: core detaches Ajax,
      // BigPipe and dialog fragments with 'unload' too. Removing the marks
      // and the listeners lets a re-attach wire them once again.
      once
        .remove('apex-menu-fix', '.apex-menu__item--has-children', context)
        .forEach((li) => {
          (itemListeners.get(li) || []).forEach(([eventType, listener]) => {
            li.removeEventListener(eventType, listener);
          });
          itemListeners.delete(li);
          delete li.dataset.apexMenuHandler;
        });

      // The resize listener serves every menu on the page, including ones
      // loaded below the breakpoint and not wired yet, so it ends only when
      // this detach took the last menu.
      const menusBefore = menus.size;
      menus.forEach((menu) => {
        if (context === menu || context.contains(menu)) {
          menus.delete(menu);
        }
      });

      if (menusBefore > 0 && menus.size === 0) {
        // Unregister from state manager
        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.unregisterComponent(COMPONENT_NAME);
        }

        // Remove resize handler
        if (resizeHandler) {
          window.removeEventListener('resize', resizeHandler);
          resizeHandler = null;
        }
      }
    },
  };
})(Drupal, drupalSettings, once);
