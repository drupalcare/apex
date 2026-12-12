/**
 * @file
 * APEX Menu System - Refactored with State Manager
 *
 * Filename:     apex-menu.js
 * Website:      https://www.flashwebcenter.com
 * Developer:    Alaa Haddad https://www.alaahaddad.com.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, _drupalSettings, once) => {
  // Component name for state manager
  const COMPONENT_NAME = 'main';

  const { animations } = Drupal.apexMenu;

  // Register component with state manager
  if (Drupal.apexMenu.menuState) {
    Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
      name: 'APEX Main Menu',
      version: '1.0',
    });
  }

  // Configuration
  // Uses BEM pattern: .apex-menu--type-{type}.apex-menu--mode-{mode} for precise scoping
  // Note: .apex-menu__inner is the wrapper div inside the nav element
  const CONFIG = {
    selectors: {
      menuBar: '.apex-menu__inner .apex-menu__menubar',
      subMenus: '.apex-menu__inner .apex-menu__menubar ul',
      svgIcons:
        '.apex-menu__inner .apex-menu__menubar .apex-menu__toggler-icon>svg',
      // Mega menu selectors (type-mega + mode)
      megaMenuClick: {
        big: '.apex-menu--type-mega.apex-menu--mode-click .apex-menu__inner .apex-menu__megamenu>li>.apex-menu__toggler',
        small:
          '.apex-menu--type-mega.apex-menu--mode-click .apex-menu__inner .apex-menu__megamenu li .apex-menu__toggler',
      },
      megaMenuHover:
        '.apex-menu--type-mega.apex-menu--mode-hover .apex-menu__inner .apex-menu__megamenu li .apex-menu__toggler',
      // Standard menu selectors (type-standard + mode)
      standardHover:
        '.apex-menu--type-standard.apex-menu--mode-hover .apex-menu__inner .apex-menu__menubar .apex-menu__toggler',
      standardClick:
        '.apex-menu--type-standard.apex-menu--mode-click .apex-menu__inner .apex-menu__menubar .apex-menu__toggler',
      // Legacy responsive selectors (kept for backward compatibility)
      responsiveHover:
        '.apex-menu.apex-menu--mode-hover .apex-menu__inner .apex-menu__menubar:not(.apex-menu__megamenu) .apex-menu__toggler',
      responsiveClick:
        '.apex-menu.apex-menu--mode-click .apex-menu__inner .apex-menu__menubar:not(.apex-menu__megamenu) .apex-menu__toggler',
      // Sidebar menu selectors (type-sidebar + mode)
      sidebarHover:
        '.apex-menu--type-sidebar.apex-menu--mode-hover .apex-menu__inner li .apex-menu__toggler',
      sidebarClick:
        '.apex-menu--type-sidebar.apex-menu--mode-click .apex-menu__inner li .apex-menu__toggler',
      // The click-mode dropdown menus: closeOnEscape() and
      // closeOnFocusLeave() (see there).
      standardClickMenu:
        '.apex-menu--type-standard.apex-menu--mode-click, .apex-menu--type-mega.apex-menu--mode-click',
      // A click-mode sidebar expands its branches in place, so it takes
      // Escape but not the focus-leave close (nothing floats over the page).
      sidebarClickMenu: '.apex-menu--type-sidebar.apex-menu--mode-click',
      // The menus with a hamburger, whose small-screen Escape
      // closeMobileOnEscape() owns (see there).
      responsiveMenu: '.apex-menu--type-standard, .apex-menu--type-mega',
    },
  };

  // Set on a hover-mode parent item while its branch is dismissed; the hover
  // style sheets carry a matching :not() on every :hover / :focus-within rule.
  const DISMISSED_CLASS = 'apex-menu__item--dismissed';

  Drupal.apexMenu.DISMISSED_CLASS = DISMISSED_CLASS;

  // Arrow rotation mappings
  const ARROW_ROTATIONS = {
    default: 'rotate(180deg)',
    'ltr-right': 'rotate(-90deg)',
    'ltr-left': 'rotate(90deg)',
    'rtl-right': 'rotate(90deg)',
    'rtl-left': 'rotate(-90deg)',
  };

  // State management
  const state = {
    resizeHandler: null,
    isClicked: false,
    currentWidth: 0,
    currentLayout: null,
    previousLayout: null,
    brNum: 0,
    animationQueue: new Map(),
  };

  const getCurrentWidth = () => Drupal.apexMenu.menuState.getCurrentWidth();

  // Utility functions
  const utils = {
    querySelectorElements: (selector, context) => {
      if (!context || !selector) {
        return [];
      }
      try {
        return Array.from(context.querySelectorAll(selector) || []);
      } catch (_error) {
        return [];
      }
    },

    hasParentWithClass: (element, className) =>
      !!element.closest(`.${className}`),

    getNavTagId: (dropdownTogglerButton) =>
      dropdownTogglerButton.closest('nav')?.id,

    getRotated: (dropdownTogglerButton) =>
      dropdownTogglerButton.querySelector('.apex-menu__toggler-icon svg'),

    setSubMenuAttributes: (element, attributes) => {
      for (const key in attributes) {
        if (Drupal.apexMenu.menuState && key.startsWith('aria-')) {
          Drupal.apexMenu.menuState.setAriaAttribute(
            element,
            key,
            attributes[key],
            COMPONENT_NAME,
          );
        } else {
          element.setAttribute(key, attributes[key]);
        }
      }
    },

    delay: (duration) =>
      new Promise((resolve) => {
        setTimeout(resolve, duration);
      }),
  };

  // Click handler with debounce
  const clickedHandler = async (callback) => {
    if (!state.isClicked) {
      state.isClicked = true;
      await callback();
      await utils.delay(animations.clickDelay);
      state.isClicked = false;
    }
  };

  // Arrow direction logic
  const getArrowDirection = (verticalNav) => {
    const shouldRotate = state.currentWidth >= state.brNum && !verticalNav;

    if (!shouldRotate) {
      return ARROW_ROTATIONS.default;
    }

    const isRtl = document.documentElement.dir === 'rtl';
    const isExpandLeft =
      document.querySelector('#nav-primary .apex-menu--expand-left') !== null;

    const key = `${isRtl ? 'rtl' : 'ltr'}-${isExpandLeft ? 'left' : 'right'}`;
    return ARROW_ROTATIONS[key];
  };

  // Menu visibility functions
  const menuVisibility = {
    hideSubMenus: (subMenu) => {
      Drupal.apexMenu.menuState.hideSubmenu(subMenu, COMPONENT_NAME);
    },

    closeMenuHelper: (rotated, dropdownTogglerButton, subMenu) => {
      if (!subMenu) {
        return;
      }

      const elementKey = subMenu.id || subMenu.className;
      if (Drupal.apexMenu.animationQueue.has(elementKey)) {
        return; // Animation already in progress
      }

      // Calculate dynamic duration based on item count and screen size.
      // Uses state.currentWidth which is updated on resize.
      const isLargeScreen = state.currentWidth >= state.brNum;
      const duration = Drupal.apexMenu.calculateDuration(
        subMenu,
        isLargeScreen,
      );

      Drupal.apexMenu.animationQueue.add(elementKey, 'closing', duration);
      rotated.style.removeProperty('transform');
      Drupal.apexMenu.menuState.setExpanded(
        dropdownTogglerButton,
        false,
        COMPONENT_NAME,
      );
      // The true parameter enables announcements for menu operations.
      Drupal.apexMenu.slideUp(subMenu, duration, COMPONENT_NAME, true);
    },

    openMenuHelper: (dropdownTogglerButton, subMenu) => {
      if (!subMenu) {
        return;
      }

      const elementKey = subMenu.id || subMenu.className;
      if (Drupal.apexMenu.animationQueue.has(elementKey)) {
        return; // Animation already in progress
      }

      state.currentWidth = getCurrentWidth();

      // Calculate dynamic duration based on item count and screen size.
      // Uses state.currentWidth which is updated on resize.
      const isLargeScreen = state.currentWidth >= state.brNum;
      const duration = Drupal.apexMenu.calculateDuration(
        subMenu,
        isLargeScreen,
      );

      const isMegaPanel =
        subMenu.classList.contains('apex-menu__submenu--mega') && isLargeScreen;
      const displayType = isMegaPanel ? 'grid' : 'block';

      Drupal.apexMenu.animationQueue.add(elementKey, 'opening', duration);
      // The true parameter enables announcements for menu operations.
      Drupal.apexMenu.slideDown(
        subMenu,
        duration,
        displayType,
        COMPONENT_NAME,
        true,
      );

      Drupal.apexMenu.menuState.setExpanded(
        dropdownTogglerButton,
        true,
        COMPONENT_NAME,
      );
    },
  };

  // Icon management
  const iconManagement = {
    revertIcons: (navId) => {
      if (!navId) {
        return;
      }

      const escapedId = Drupal.apexMenu.escapeSelector(navId);
      if (!escapedId) {
        return;
      }

      const svgIcons = document.querySelectorAll(
        `#${escapedId} .apex-menu__inner .apex-menu__toggler-icon svg`,
      );
      svgIcons.forEach((svgIcon) => svgIcon.style.removeProperty('transform'));
    },

    resetSubMenus: (siteSubMenus, svgIcons) => {
      svgIcons.forEach((el) => el.style.removeProperty('transform'));
      // Reset operations do not announce, so pass false explicitly.
      siteSubMenus.forEach((el) => {
        Drupal.apexMenu.slideUp(el, animations.slideUp, COMPONENT_NAME, false);
        // Reset aria-expanded on ALL parent buttons/links to flip arrows back via CSS
        const parentLi = el.closest('li.apex-menu__item--has-children');
        if (parentLi) {
          parentLi
            .querySelectorAll(
              ':scope > a[aria-expanded], :scope > button[aria-expanded]',
            )
            .forEach((trigger) => {
              trigger.setAttribute('aria-expanded', 'false');
            });
        }
      });

      setTimeout(() => {
        siteSubMenus.forEach((el) => el.style.removeProperty('transform'));
      }, animations.reset);
    },

    resetSpecificSubMenus: (specificSubMenus, specificSvgIcons) => {
      specificSvgIcons.forEach((el) => el.style.removeProperty('transform'));
      // Reset operations do not announce, so pass false explicitly.
      specificSubMenus.forEach((el) => {
        Drupal.apexMenu.slideUp(el, animations.slideUp, COMPONENT_NAME, false);
        // Reset aria-expanded on ALL parent buttons/links to flip arrows back via CSS
        const parentLi = el.closest('li.apex-menu__item--has-children');
        if (parentLi) {
          parentLi
            .querySelectorAll(
              ':scope > a[aria-expanded], :scope > button[aria-expanded]',
            )
            .forEach((trigger) => {
              trigger.setAttribute('aria-expanded', 'false');
            });
        }
      });

      setTimeout(() => {
        specificSubMenus.forEach((el) => el.style.removeProperty('transform'));
      }, animations.reset);
    },
  };

  // A mega panel's nested lists are columns the layout always shows above the
  // breakpoint (apex-menu-mega-*.css makes every list inside the panel static
  // and visible), so they have no open or closed state of their own there.
  // The close paths mark nested lists inert, aria-hidden and their links
  // tabindex="-1"; applied to a column that stays painted, that leaves visible
  // links unreachable by keyboard and hidden from screen readers (WCAG 2.1.1,
  // 4.1.2). Below the breakpoint the same lists are accordion sections.
  const MEGA_COLUMN = '.apex-menu__megamenu > li > ul.apex-menu__submenu';

  const isLayoutColumn = (subMenu) =>
    getCurrentWidth() >= state.brNum &&
    !!subMenu?.parentElement?.closest(MEGA_COLUMN);

  // Opening a mega panel shows all of its columns: lift what the close paths
  // left on them, at every depth, and let each column header's button report
  // the column it shows.
  const revealLayoutColumns = (subMenu) => {
    if (getCurrentWidth() < state.brNum || !subMenu.matches(MEGA_COLUMN)) {
      return;
    }
    subMenu.querySelectorAll('ul.apex-menu__submenu').forEach((column) => {
      Drupal.apexMenu.setInert(column, false);
      Drupal.apexMenu.menuState.setHidden(column, false, COMPONENT_NAME);
      column.style.removeProperty('display');
    });
    subMenu
      .querySelectorAll('ul.apex-menu__submenu a, ul.apex-menu__submenu button')
      .forEach((control) => control.removeAttribute('tabindex'));
    subMenu
      .querySelectorAll('li > button.apex-menu__toggler')
      .forEach((toggler) =>
        Drupal.apexMenu.menuState.setExpanded(toggler, true, COMPONENT_NAME),
      );
  };

  // Menu operations
  const menuOperations = {
    openMenubar: (dropdownTogglerButton, subMenu) => {
      // Remove inert before opening
      Drupal.apexMenu.setInert(subMenu, false);
      const navTagId = utils.getNavTagId(dropdownTogglerButton);
      const subMenuClasses = Drupal.apexMenu.getSubMenuClasses(navTagId);
      const rotated = utils.getRotated(dropdownTogglerButton);

      subMenuClasses?.forEach((subMenuClass) => {
        if (subMenuClass !== subMenu) {
          menuVisibility.hideSubMenus(subMenuClass);
          iconManagement.revertIcons(navTagId);
        }
      });

      rotated.style.transform = ARROW_ROTATIONS.default;
      menuVisibility.openMenuHelper(dropdownTogglerButton, subMenu);
      revealLayoutColumns(subMenu);
    },

    closeMenubar: (dropdownTogglerButton, subMenu) => {
      if (!subMenu) {
        return;
      }

      // Move focus out of the menu before hiding it: straight to the toggle
      // button, which stays inside the item. A blur() first would send a
      // focusout with no relatedTarget, which closeOnFocusLeave() reads as
      // focus leaving the page. Blur only when the button cannot take it.
      if (subMenu.contains(document.activeElement)) {
        if (dropdownTogglerButton && document.contains(dropdownTogglerButton)) {
          dropdownTogglerButton.focus();
        }
        // The button could not take focus (gone, inert or hidden).
        if (subMenu.contains(document.activeElement)) {
          document.activeElement.blur();
        }
      }

      const navTagId = utils.getNavTagId(dropdownTogglerButton);
      const subMenuClasses = Drupal.apexMenu.getSubMenuClasses(navTagId);
      const rotated = utils.getRotated(dropdownTogglerButton);

      subMenuClasses?.forEach((subMenuClass) => {
        // Remove focus before hiding
        if (subMenuClass.contains(document.activeElement)) {
          document.activeElement.blur();
        }
        menuVisibility.hideSubMenus(subMenuClass);
        iconManagement.revertIcons(navTagId);
        Drupal.apexMenu.setInert(subMenuClass, true);
      });

      menuVisibility.closeMenuHelper(rotated, dropdownTogglerButton, subMenu);

      // Set inert on main submenu if available
      Drupal.apexMenu.setInert(subMenu, true);
    },

    openSubMenu: (dropdownTogglerButton, subMenu) => {
      // Remove inert before opening
      Drupal.apexMenu.setInert(subMenu, false);
      const togglerSibling = dropdownTogglerButton.closest(
        '.apex-menu__inner ul',
      );
      const nestedSubMenus = [
        ...togglerSibling.querySelectorAll(
          ':scope > li > ul.apex-menu__submenu',
        ),
      ];
      const nestedTogglers = [
        ...togglerSibling.querySelectorAll(
          ':scope > li > button.apex-menu__toggler svg',
        ),
      ];
      const rotated = utils.getRotated(dropdownTogglerButton);
      const verticalNav = subMenu.closest(
        '.apex-menu--type-sidebar, .navigation-sidebar',
      );

      // Close siblings and revert icons
      nestedSubMenus.forEach((nestedSubMenu) => {
        if (nestedSubMenu !== subMenu) {
          menuVisibility.hideSubMenus(nestedSubMenu);
        }
      });

      nestedTogglers.forEach((nestedToggler) => {
        if (nestedToggler !== rotated) {
          nestedToggler.style.removeProperty('transform');
        }
      });

      rotated.style.transform = getArrowDirection(verticalNav);
      menuVisibility.openMenuHelper(dropdownTogglerButton, subMenu);
    },

    closeSubMenu: (dropdownTogglerButton, subMenu) => {
      if (!subMenu) {
        return;
      }

      // Move focus out of the submenu before hiding it: straight to the
      // toggle button that controls it. A blur() first would send a focusout
      // with no relatedTarget, which closeOnFocusLeave() reads as focus
      // leaving the page, and it would close the parent dropdown too: one
      // Escape, two levels. Blur only when the button cannot take it.
      if (subMenu.contains(document.activeElement)) {
        if (dropdownTogglerButton && document.contains(dropdownTogglerButton)) {
          dropdownTogglerButton.focus();
        }
        // The button could not take focus (gone, inert or hidden).
        if (subMenu.contains(document.activeElement)) {
          document.activeElement.blur();
        }
      }

      const rotated = utils.getRotated(dropdownTogglerButton);
      menuVisibility.closeMenuHelper(rotated, dropdownTogglerButton, subMenu);

      // Clean up flipped classes and attributes
      const parentLi = dropdownTogglerButton.closest(
        'li.apex-menu__item--has-children',
      );
      parentLi?.classList.remove(
        'submenu-flipped-left',
        'submenu-flipped-right',
      );

      if (subMenu?.dataset.flipped) {
        delete subMenu.dataset.flipped;
      }

      // Close nested submenus
      const nestedSubMenus = subMenu.querySelectorAll('ul.apex-menu__submenu');
      const nestedTogglers = subMenu.querySelectorAll(
        'button.apex-menu__toggler',
      );

      // Remove focus from nested elements before closing
      nestedSubMenus.forEach((nested) => {
        if (nested.contains(document.activeElement)) {
          document.activeElement.blur();
        }
        Drupal.apexMenu.slideUp(nested, animations.slideUp, COMPONENT_NAME);
        nested.classList.remove('is-toggled');
        Drupal.apexMenu.setInert(nested, true);
      });

      nestedTogglers.forEach((toggler) => {
        const icon = toggler.querySelector('.apex-menu__toggler-icon svg');
        icon?.style.removeProperty('transform');
        Drupal.apexMenu.menuState.setExpanded(toggler, false, COMPONENT_NAME);
      });

      // Set inert on the main submenu if available
      Drupal.apexMenu.setInert(subMenu, true);
    },
  };

  // Event handlers
  const eventHandlers = {
    clickHandlers: new WeakMap(),

    dropdownTogglerButtonIsClicked: (dropdownTogglerButton, subMenu) => {
      // A mega column is shown by the layout; its header toggles nothing.
      if (isLayoutColumn(subMenu)) {
        return;
      }
      clickedHandler(() => {
        const isMenubar =
          dropdownTogglerButton.parentElement.classList.contains(
            'apex-menu__item--menubar',
          );
        let isToggled = false;

        if (Drupal.apexMenu.menuState) {
          const state = Drupal.apexMenu.menuState.getMenuState(subMenu);
          isToggled = state.isOpen;
        } else {
          isToggled = subMenu.classList.contains('is-toggled');
        }

        if (isMenubar) {
          if (isToggled) {
            menuOperations.closeMenubar(dropdownTogglerButton, subMenu);
          } else {
            menuOperations.openMenubar(dropdownTogglerButton, subMenu);
          }
        } else if (isToggled) {
          menuOperations.closeSubMenu(dropdownTogglerButton, subMenu);
        } else {
          menuOperations.openSubMenu(dropdownTogglerButton, subMenu);
        }
      });
    },

    addRemoveListener(event) {
      const button = event.currentTarget;
      const subMenu = button.nextElementSibling;
      eventHandlers.dropdownTogglerButtonIsClicked(button, subMenu);
    },

    addEventListenerToButtons: (buttons) => {
      buttons.forEach((button) => {
        if (eventHandlers.clickHandlers.has(button)) {
          return; // Skip if already has handler
        }

        // CREATE NEW FUNCTION for each button - THIS IS THE FIX
        const handler = function (event) {
          event.stopPropagation();
          const button = event.currentTarget;
          const subMenu = button.nextElementSibling;
          eventHandlers.dropdownTogglerButtonIsClicked(button, subMenu);
        };

        eventHandlers.clickHandlers.set(button, handler);
        button.addEventListener('click', handler);
      });
    },

    removeEventListenerToButtons: (buttons) => {
      buttons.forEach((button) => {
        const handler = eventHandlers.clickHandlers.get(button);
        if (handler) {
          button.removeEventListener('click', handler);
          eventHandlers.clickHandlers.delete(button);
          // Listener removed successfully.
        }
      });
    },
  };

  // Hover functionality
  // Uses same behavior as click mode but triggered by mouseenter/mouseleave
  // Items whose hover listeners are bound. Detach clears data-hover-added but
  // cannot remove the anonymous listeners, so a re-attach of the same element
  // must not bind a second set: the toggler click listener flips state, and
  // two of them cancel out, leaving Enter and Space dead.
  const hoverBound = new WeakSet();

  const addHoverFunctionality = (searchContext = document) => {
    if (getCurrentWidth() < state.brNum) {
      return;
    }

    // Check for hover mode menus using BEM pattern (standard, mega, or sidebar)
    const hoverMenus = searchContext.querySelector('.apex-menu--mode-hover');
    if (!hoverMenus) {
      return;
    }

    // Target hover items in all hover mode menus
    const menuItems = searchContext.querySelectorAll(
      '.apex-menu--mode-hover li.apex-menu__item--has-children',
    );

    menuItems.forEach((item) => {
      if (hoverBound.has(item)) {
        item.setAttribute('data-hover-added', 'true');
        return;
      }
      hoverBound.add(item);

      const toggler = item.querySelector(':scope > button.apex-menu__toggler');
      const subMenu = item.querySelector(':scope > ul');

      // Inside a mega panel the lists are layout columns, not disclosures
      // (see isLayoutColumn()); binding the hover state machine to them would
      // make a visible column inert when focus or the pointer leaves it.
      if (item.closest(MEGA_COLUMN)) {
        item.setAttribute('data-hover-added', 'true');
        return;
      }

      if (toggler && subMenu) {
        // Determine if this is a top-level (menubar) item
        const isMenubar = item.classList.contains('apex-menu__item--menubar');
        const verticalNav = item.closest(
          '.apex-menu--type-sidebar, .navigation-sidebar',
        );
        const rotated = utils.getRotated(toggler);

        // Hover mode's open state has two inputs, following the W3C APG
        // disclosure navigation: the pointer over the item, or the toggler
        // button pressed (Enter, Space, click). Keyboard focus alone does not
        // open a branch, so the button's aria-expanded is the only thing that
        // shows the keyboard a submenu. The style sheets open on `:hover` or
        // on the `apex-menu__item--open` class openItem() sets.
        let pointerInside = false;
        let buttonOpen = false;

        // Focus inside the item is a hold, not an opener: it keeps an open
        // branch open when the pointer leaves (tab into a submenu, let the
        // mouse drift off), but never opens a closed one by itself.
        let focusInside = false;

        // WCAG 2.1 AA 1.4.13 (Content on Hover or Focus): hover/focus content
        // must be dismissible without moving the pointer or focus. Dismissal
        // is a third input to this one state machine, never a second owner:
        // syncState() writes every attribute and the class the style sheets
        // read, so the visual state and the ARIA cannot disagree.
        let dismissed = false;

        const openItem = () => {
          // Remove inert before showing
          Drupal.apexMenu.setInert(subMenu, false);

          // Set arrow rotation (same as click mode)
          if (rotated) {
            if (isMenubar || verticalNav) {
              rotated.style.transform = ARROW_ROTATIONS.default;
            } else {
              rotated.style.transform = getArrowDirection(verticalNav);
            }
          }

          // Set ARIA attributes for accessibility
          Drupal.apexMenu.menuState.setExpanded(toggler, true, COMPONENT_NAME);
          Drupal.apexMenu.menuState.setHidden(subMenu, false, COMPONENT_NAME);

          // Add is-toggled class for CSS hooks
          subMenu.classList.add('is-toggled');
          item.classList.add('apex-menu__item--open');
          revealLayoutColumns(subMenu);
        };

        const closeItem = () => {
          // Reset arrow rotation
          if (rotated) {
            rotated.style.removeProperty('transform');
          }

          // Set ARIA attributes for accessibility
          Drupal.apexMenu.menuState.setExpanded(toggler, false, COMPONENT_NAME);
          Drupal.apexMenu.menuState.setHidden(subMenu, true, COMPONENT_NAME);

          // Remove is-toggled class
          subMenu.classList.remove('is-toggled');
          item.classList.remove('apex-menu__item--open');

          // Above the breakpoint the style sheets own display; an inline value
          // left by the slide animation would outrank every closing rule.
          subMenu.style.removeProperty('display');

          // Set inert after hiding
          Drupal.apexMenu.setInert(subMenu, true);
        };

        // Open while either input holds it open and the branch has not been
        // dismissed; close when both let go, or the moment Escape asks.
        const syncState = () => {
          // Only apply hover effect on large screens
          if (getCurrentWidth() < state.brNum) {
            return;
          }

          item.classList.toggle(DISMISSED_CLASS, dismissed);

          const focusHolds =
            focusInside && item.classList.contains('apex-menu__item--open');

          if ((pointerInside || buttonOpen || focusHolds) && !dismissed) {
            openItem();
          } else {
            closeItem();
          }
        };

        item.addEventListener('mouseenter', () => {
          pointerInside = true;
          // Bringing the pointer back ends any dismissal; otherwise the item
          // stays dead to the mouse until focus moves away.
          dismissed = false;
          syncState();
        });

        item.addEventListener('mouseleave', () => {
          pointerInside = false;
          syncState();
        });

        // The toggler opens and closes the branch for the keyboard (Enter and
        // Space fire click) and for a click. Below the breakpoint the click
        // path owns the accordion, so this stands down.
        toggler.addEventListener('click', () => {
          if (getCurrentWidth() < state.brNum) {
            return;
          }
          buttonOpen = dismissed ? true : !buttonOpen;
          dismissed = false;
          syncState();
        });

        // Capture, so this runs before any other keydown handler on the item
        // and Escape is settled before anything can re-open the branch.
        item.addEventListener(
          'keydown',
          (event) => {
            // Below the breakpoint this is an accordion the click path owns and
            // syncState() stands down; setting the flag would leave it true on an
            // open menu and close a submenu nobody dismissed on resize up.
            if (getCurrentWidth() < state.brNum) {
              return;
            }

            if (event.key !== 'Escape') {
              return;
            }

            // Only the innermost OPEN branch around the focus answers: a
            // focused link may sit in an item whose own submenu is closed,
            // and Escape then belongs to the dropdown that contains it.
            let owner = event.target.closest(
              'li.apex-menu__item--has-children',
            );
            while (
              owner &&
              !owner
                .querySelector(':scope > ul')
                ?.classList.contains('is-toggled')
            ) {
              owner = owner.parentElement?.closest(
                'li.apex-menu__item--has-children',
              );
            }
            if (owner !== item) {
              return;
            }

            // APG: Escape closes the dropdown and returns focus to its button.
            const focusWasInside = subMenu.contains(event.target);
            dismissed = true;
            buttonOpen = false;
            syncState();
            if (focusWasInside) {
              toggler.focus();
            }
            event.preventDefault();
          },
          true,
        );

        item.addEventListener('focusin', () => {
          focusInside = true;
        });

        item.addEventListener('focusout', (event) => {
          // `focusout` also fires while focus moves within this item; closing
          // then would shut the menu on the first Tab inside it. A null
          // relatedTarget (focus left the document) is a real exit.
          if (event.relatedTarget && item.contains(event.relatedTarget)) {
            return;
          }

          focusInside = false;
          buttonOpen = false;
          // Focus has genuinely left, so the dismissal has served its purpose;
          // holding it would make the next Tab back in land on a dead item.
          dismissed = false;
          syncState();
        });
      }

      item.setAttribute('data-hover-added', 'true');
    });
  };

  // Escape for a click-mode standard, mega or sidebar menu above the
  // breakpoint.
  //
  // The hover-mode Escape (addHoverFunctionality(), the `dismissed` flag) is
  // bound only to `.apex-menu--mode-hover` items, so a click-mode dropdown had
  // no Escape at all. This closes the innermost open submenu
  // that holds focus, or whose toggler has it, and returns focus to its
  // toggler: one level per press. It calls the same operations as a click,
  // without clickedHandler(), so a key right after a click is not dropped.
  //
  // Bound in the capture phase on the <nav>, and an Escape it answers stops
  // there, so one press closes one level. An Escape this does not answer
  // (nothing open, or below the breakpoint, where closeMobileOnEscape() owns
  // it) passes on untouched.
  const closeOnEscape = (event) => {
    if (event.key !== 'Escape' || getCurrentWidth() < state.brNum) {
      return;
    }

    const target = event.target instanceof Element ? event.target : null;
    let item = target?.closest('li.apex-menu__item--has-children');

    while (item && event.currentTarget.contains(item)) {
      const toggler = item.querySelector(':scope > button.apex-menu__toggler');
      const subMenu = item.querySelector(':scope > ul');

      if (toggler && subMenu && subMenu.classList.contains('is-toggled')) {
        event.preventDefault();
        event.stopPropagation();
        if (item.classList.contains('apex-menu__item--menubar')) {
          menuOperations.closeMenubar(toggler, subMenu);
        } else {
          menuOperations.closeSubMenu(toggler, subMenu);
        }
        toggler.focus();

        return;
      }

      item = item.parentElement?.closest('li.apex-menu__item--has-children');
    }
  };

  // Escape below the breakpoint, for standard and mega menus in either mode.
  //
  // W3C APG disclosure navigation: Escape closes the open dropdown and returns
  // focus to the button that controls it. Above the breakpoint
  // closeOnEscape() and the hover handler own this; below it the menu is a
  // hamburger panel of accordions and nothing answered Escape. One level per
  // press: the innermost open section that holds focus closes first, then the
  // panel itself (through apex-menu-mobile.js closeMobilePanel(), so the
  // mobile script's own state handling runs unchanged).
  const closeMobileOnEscape = (event) => {
    if (event.key !== 'Escape' || getCurrentWidth() >= state.brNum) {
      return;
    }

    const nav = event.currentTarget;
    const target = event.target instanceof Element ? event.target : null;
    let item = target?.closest('li.apex-menu__item--has-children');

    while (item && nav.contains(item)) {
      const toggler = item.querySelector(':scope > button.apex-menu__toggler');
      const subMenu = item.querySelector(':scope > ul');
      if (
        toggler &&
        subMenu &&
        toggler.getAttribute('aria-expanded') === 'true'
      ) {
        event.preventDefault();
        event.stopPropagation();
        // The close operations directly, not toggler.click(): a click goes
        // through clickedHandler(), which drops clicks for clickDelay after the
        // last one, so an Escape right after Enter would be lost.
        if (item.classList.contains('apex-menu__item--menubar')) {
          menuOperations.closeMenubar(toggler, subMenu);
        } else {
          menuOperations.closeSubMenu(toggler, subMenu);
        }
        toggler.focus();

        return;
      }
      item = item.parentElement?.closest('li.apex-menu__item--has-children');
    }

    const hamburger = nav.querySelector('.mobile-menubar-toggler-button');
    if (hamburger && hamburger.getAttribute('aria-expanded') === 'true') {
      event.preventDefault();
      event.stopPropagation();
      // Not hamburger.click(), for the clickedHandler() reason above.
      if (typeof Drupal.apexMenu.closeMobilePanel === 'function') {
        Drupal.apexMenu.closeMobilePanel(hamburger);
      } else {
        hamburger.click();
      }
      hamburger.focus();
    }
  };

  // Close a click-mode dropdown when keyboard focus leaves its branch.
  //
  // Hover mode already does this (addHoverFunctionality(), `focusout`), and
  // the outside-click listener covers the pointer, but Tab out of an open
  // click-mode dropdown left it painted over the page with nothing focused
  // inside it. Bound and scoped exactly like closeOnEscape(). Below the
  // breakpoint the mobile accordion owns open state, so it stands down.
  const closeOnFocusLeave = (event) => {
    if (getCurrentWidth() < state.brNum) {
      return;
    }

    const target = event.target instanceof Element ? event.target : null;
    const item = target?.closest('li.apex-menu__item--menubar');

    // A null relatedTarget (focus left the document) is a real exit.
    if (!item || (event.relatedTarget && item.contains(event.relatedTarget))) {
      return;
    }

    const toggler = item.querySelector(':scope > button.apex-menu__toggler');
    const subMenu = item.querySelector(':scope > ul');

    if (toggler && subMenu && subMenu.classList.contains('is-toggled')) {
      menuOperations.closeMenubar(toggler, subMenu);
    }
  };

  // BEM pattern for click mode menus (standard, mega, sidebar)
  const CLICK_MODE_MENUBARS = [
    '.apex-menu--type-standard.apex-menu--mode-click .apex-menu__inner .apex-menu__menubar',
    '.apex-menu--type-mega.apex-menu--mode-click .apex-menu__inner .apex-menu__menubar',
    '.apex-menu--type-sidebar.apex-menu--mode-click .apex-menu__inner .apex-menu__menubar',
  ];

  // The document click listener closeSubMenusOnClick() binds. Named, so the
  // last menubar out can remove it.
  //
  // Not through clickedHandler(): every click on the page bubbles here, and
  // its shared debounce would then drop a toggler click made within
  // clickDelay of an unrelated click (the hamburger, for one). Closing is
  // idempotent, so this listener needs no debounce of its own.
  const onOutsideClick = (event) => {
    const isInsideMenu = CLICK_MODE_MENUBARS.some((selector) =>
      event.target.closest(selector),
    );

    if (isInsideMenu) {
      return;
    }

    const specificNavMenus = document.querySelectorAll(
      CLICK_MODE_MENUBARS.join(', '),
    );
    const specificSubMenus = [];
    const specificSvgIcons = [];

    // A sidebar menu inside an off-canvas panel keeps its tree when the click
    // is in that panel or on a button that opens or closes it. Otherwise the
    // click that opens the panel would collapse the active-trail branch the
    // sidebar opens on load (owner 2026-10-23, the open-trail block in
    // attach() below). The panel is the `.apex-offcanvas` ancestor and the
    // triggers are `.apex-menu__off-canvas-trigger`, the same contract
    // apex-menu-side.js findPanel() and its OPEN/CLOSE selectors use.
    const onOffCanvasTrigger =
      event.target.closest('.apex-menu__off-canvas-trigger') !== null;

    specificNavMenus.forEach((menu) => {
      const panel = menu.closest('.apex-offcanvas');
      if (
        panel &&
        menu.closest('.apex-menu--type-sidebar') &&
        (onOffCanvasTrigger || panel.contains(event.target))
      ) {
        return;
      }
      specificSubMenus.push(
        ...menu.querySelectorAll('ul.apex-menu__menubar ul'),
      );
      specificSvgIcons.push(
        ...menu.querySelectorAll('.apex-menu__toggler-icon svg'),
      );
    });

    iconManagement.resetSpecificSubMenus(specificSubMenus, specificSvgIcons);
  };

  // Close submenus on outside click
  const closeSubMenusOnClick = () => {
    // One document listener per page. attach() runs again for every Ajax,
    // BigPipe and dialog fragment, and the listener already serves the whole
    // document. The Element form of once() ignores the context, so the mark
    // lands on <html> whichever attach comes first.
    if (
      once('apex-menu-outside-click', document.documentElement).length === 0
    ) {
      return;
    }

    document.addEventListener('click', onOutsideClick);
  };

  // Menu helper for responsive behavior
  const menusHelper = (currentWidth, _searchContext = document) => {
    const buttons = {
      // Mega menu click togglers
      mmClickSmall: document.querySelectorAll(
        CONFIG.selectors.megaMenuClick.small,
      ),
      mmClickBig: document.querySelectorAll(CONFIG.selectors.megaMenuClick.big),
      // Mega menu hover togglers
      mmHoverSmall: document.querySelectorAll(CONFIG.selectors.megaMenuHover),
      // Sidebar hover togglers
      sidebarHover: document.querySelectorAll(CONFIG.selectors.sidebarHover),
      // Standard menu hover togglers (new BEM selector)
      standardHover: document.querySelectorAll(CONFIG.selectors.standardHover),
    };

    const largeScreenActions = [
      { remove: buttons.mmClickSmall, add: buttons.mmClickBig },
      { remove: buttons.mmHoverSmall, add: null },
      { remove: buttons.sidebarHover, add: null },
      { remove: buttons.standardHover, add: null },
    ];

    const smallScreenActions = [
      { remove: buttons.mmClickBig, add: buttons.mmClickSmall },
      { remove: null, add: buttons.mmHoverSmall },
      { remove: null, add: buttons.sidebarHover },
      { remove: null, add: buttons.standardHover },
    ];

    const siteMenuBars = document.querySelectorAll(CONFIG.selectors.menuBar);
    siteMenuBars.forEach((siteMenuBar) => siteMenuBar.removeAttribute('style'));

    const actions =
      currentWidth >= state.brNum ? largeScreenActions : smallScreenActions;

    actions.forEach(({ remove, add }) => {
      if (remove) {
        eventHandlers.removeEventListenerToButtons(remove);
      }
      if (add) {
        eventHandlers.addEventListenerToButtons(add);
      }
    });
  };

  // Active menu item marking
  const markActiveMenuItem = () => {
    const currentPath = window.location.pathname;
    const links = document.querySelectorAll(
      '.views-page .apex-menu__menubar li a',
    );

    links?.forEach((link) => {
      if (link.getAttribute('href') === currentPath) {
        let currentElement = link;

        while (
          currentElement &&
          !currentElement.matches('ul.apex-menu__menubar')
        ) {
          if (currentElement.tagName === 'LI') {
            currentElement.classList.add('is-active');
          }
          currentElement = currentElement.parentElement;
        }
      }
    });
  };

  // Expose public API
  const exposePublicAPI = () => {
    // Utility functions
    Drupal.apexMenu.clickedHandler = clickedHandler;
    Drupal.apexMenu.hideSubMenus = menuVisibility.hideSubMenus;
    Drupal.apexMenu.revertIcons = iconManagement.revertIcons;

    // DOM query helpers
    Drupal.apexMenu.getNavigationMenubarClass = (menuBar) => {
      if (!menuBar) {
        return null;
      }

      const escapedId = Drupal.apexMenu.escapeSelector(menuBar);
      if (!escapedId) {
        return null;
      }

      return document.querySelector(
        `#${escapedId} .apex-menu__inner .apex-menu__menubar`,
      );
    };

    Drupal.apexMenu.getSubMenuClasses = (subMenus) => {
      if (!subMenus) {
        return [];
      }

      const escapedId = Drupal.apexMenu.escapeSelector(subMenus);
      if (!escapedId) {
        return [];
      }

      return document.querySelectorAll(
        `#${escapedId} .apex-menu__inner .apex-menu__menubar ul.apex-menu__submenu`,
      );
    };

    // Menu operations (for keyboard support)
    Drupal.apexMenu.menuOperations = menuOperations;
    Drupal.apexMenu.menuVisibility = menuVisibility;
    Drupal.apexMenu.eventHandlers = eventHandlers;
  };

  // Menubars attach() has claimed and detach() has not released.
  //
  // Core detaches every Ajax, BigPipe and dialog fragment with the 'unload'
  // trigger (core/misc/drupal.js defaults it), so 'unload' is not the end of
  // the page. The page-level state (the 'main' component, its resize handler,
  // the document click listener) serves every menubar, so it ends only when
  // detach() releases the last one.
  //
  // @type {Set<HTMLElement>}
  const menubars = new Set();

  // Adds or removes the focus-in class on a menubar click. Named, so the
  // release of a menubar can remove it.
  const onMenubarClick = (event) => {
    const siteMenuBar = event.currentTarget;
    const shouldRemoveFocus =
      siteMenuBar.closest('.apex-menu--type-sidebar') ||
      state.currentWidth <= state.brNum;

    siteMenuBar.classList[shouldRemoveFocus ? 'remove' : 'add']('focus-in');
  };

  // Re-wires the menus after a layout change. It queries the document, not an
  // attach context, because one handler serves every live menubar, including
  // those a later fragment brings.
  const onLayoutChange = () => {
    if (state.previousLayout !== state.currentLayout) {
      menusHelper(state.currentWidth, document);
      iconManagement.resetSubMenus(
        utils.querySelectorElements(CONFIG.selectors.subMenus, document),
        utils.querySelectorElements(CONFIG.selectors.svgIcons, document),
      );
      state.previousLayout = state.currentLayout;

      // Remove inert from all menus when layout changes
      // This ensures menus work correctly after resize
      document
        .querySelectorAll('.apex-menu__menubar, .apex-menu__submenu')
        .forEach((element) => {
          Drupal.apexMenu.setInert(element, false);
        });
    }

    addHoverFunctionality();
  };

  // The state manager's resize callback for the 'main' component.
  const onStateResize = (screenInfo) => {
    state.currentLayout = Drupal.apexMenu.getLayout();
    state.currentWidth = screenInfo.width;
    onLayoutChange();
  };

  Drupal.behaviors.apexMenuAction = {
    attach(context, _settings) {
      // Verify dependencies
      if (!Drupal.apexMenu || !Drupal.apexMenu.animations) {
        return;
      }

      if (!Drupal.apexMenu.getBreakpointNumber || !Drupal.apexMenu.getLayout) {
        return;
      }

      // Claim the menubars in this context. A context holding none (most
      // Ajax, BigPipe and dialog fragments) binds nothing for the page.
      const claimed = once(
        'apex-menu-action',
        CONFIG.selectors.menuBar,
        context,
      );

      if (claimed.length > 0) {
        claimed.forEach((siteMenuBar) => {
          menubars.add(siteMenuBar);
          siteMenuBar.addEventListener('click', onMenubarClick);
        });

        // Initialize state
        state.brNum = Drupal.apexMenu.getBreakpointNumber('mn');
        state.previousLayout = Drupal.apexMenu.getLayout();
        state.currentWidth = getCurrentWidth();
        state.currentLayout = state.previousLayout;

        // Initialize components
        markActiveMenuItem();
        addHoverFunctionality();

        // Add event listeners for click mode menus. A toggler already in the
        // click-handler WeakMap is skipped, so a context overlapping an
        // earlier one binds nothing twice.
        eventHandlers.addEventListenerToButtons(
          utils.querySelectorElements(CONFIG.selectors.standardClick, context),
        );
        eventHandlers.addEventListenerToButtons(
          utils.querySelectorElements(CONFIG.selectors.sidebarClick, context),
        );
      }

      // A sidebar menu opens the branch of the page being read (owner
      // 2026-10-23: the sidebar tree is open on load, not collapsed). It goes
      // through the same call a click makes, so aria-expanded, inert and the
      // arrow stay in step with what is shown. Parents come before children
      // in document order, so a nested active branch opens inside its parent.
      once(
        'apex-menu-open-trail',
        '.apex-menu--type-sidebar li.is-active.apex-menu__item--has-children',
        context,
      ).forEach((item) => {
        const toggler = item.querySelector(':scope > .apex-menu__toggler');
        const subMenu = item.querySelector(':scope > ul.apex-menu__submenu');
        if (toggler && subMenu) {
          menuOperations.openSubMenu(toggler, subMenu);
        }
      });
      once(
        'apex-menu-escape',
        CONFIG.selectors.standardClickMenu,
        context,
      ).forEach((nav) => {
        nav.addEventListener('keydown', closeOnEscape, true);
        nav.addEventListener('focusout', closeOnFocusLeave);
      });
      once(
        'apex-menu-sidebar-escape',
        CONFIG.selectors.sidebarClickMenu,
        context,
      ).forEach((nav) => {
        nav.addEventListener('keydown', closeOnEscape, true);
      });
      once(
        'apex-menu-mobile-escape',
        CONFIG.selectors.responsiveMenu,
        context,
      ).forEach((nav) => {
        nav.addEventListener('keydown', closeMobileOnEscape, true);
      });

      if (claimed.length > 0) {
        // Initialize responsive behavior
        menusHelper(state.currentWidth, context);

        // Page-level state. Registered again here because the last menubar
        // out unregisters it; registering twice is a Set add and a Map set.
        if (Drupal.apexMenu.menuState) {
          Drupal.apexMenu.menuState.registerComponent(COMPONENT_NAME, {
            name: 'APEX Main Menu',
            version: '1.0',
          });
          Drupal.apexMenu.menuState.addResizeHandler(
            COMPONENT_NAME,
            onStateResize,
            250,
          );
        } else if (!state.resizeHandler) {
          state.resizeHandler = () => {
            state.currentLayout = Drupal.apexMenu.getLayout();
            state.currentWidth = getCurrentWidth();
            onLayoutChange();
          };

          window.addEventListener('resize', state.resizeHandler);
        }

        // Initialize close on outside click
        closeSubMenusOnClick();
      }

      // Expose public API
      exposePublicAPI();
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      once
        .remove('apex-menu-escape', CONFIG.selectors.standardClickMenu, context)
        .forEach((nav) => {
          nav.removeEventListener('keydown', closeOnEscape, true);
          nav.removeEventListener('focusout', closeOnFocusLeave);
        });
      once
        .remove(
          'apex-menu-sidebar-escape',
          CONFIG.selectors.sidebarClickMenu,
          context,
        )
        .forEach((nav) => {
          nav.removeEventListener('keydown', closeOnEscape, true);
        });
      once
        .remove(
          'apex-menu-mobile-escape',
          CONFIG.selectors.responsiveMenu,
          context,
        )
        .forEach((nav) => {
          nav.removeEventListener('keydown', closeMobileOnEscape, true);
        });

      // Release only the menubars inside the context. Every toggler lives
      // inside its menubar (the sidebar's fold button is not a toggler), so
      // the release removes exactly the listeners this behavior bound there
      // and leaves the elements, and every other behavior's listeners, alone.
      const released = once.remove(
        'apex-menu-action',
        CONFIG.selectors.menuBar,
        context,
      );

      if (released.length === 0) {
        return;
      }

      released.forEach((siteMenuBar) => {
        siteMenuBar.removeEventListener('click', onMenubarClick);
        siteMenuBar.classList.remove('focus-in');
        eventHandlers.removeEventListenerToButtons(
          siteMenuBar.querySelectorAll('.apex-menu__toggler'),
        );

        // The hover listeners stay bound (hoverBound in
        // addHoverFunctionality() keeps a re-attach from binding a second
        // set); the mark goes so the next attach() sets it again.
        siteMenuBar
          .querySelectorAll('[data-hover-added]')
          .forEach((item) => item.removeAttribute('data-hover-added'));

        menubars.delete(siteMenuBar);
      });

      // A menubar removed from the page without a detach can serve nothing.
      menubars.forEach((siteMenuBar) => {
        if (!siteMenuBar.isConnected) {
          menubars.delete(siteMenuBar);
        }
      });

      // Last one out ends the page-level state.
      if (menubars.size > 0) {
        return;
      }

      if (state.resizeHandler) {
        window.removeEventListener('resize', state.resizeHandler);
        state.resizeHandler = null;
      }

      // Also removes the 'main' resize handler.
      if (Drupal.apexMenu.menuState) {
        Drupal.apexMenu.menuState.unregisterComponent(COMPONENT_NAME);
      }

      if (
        once.remove('apex-menu-outside-click', document.documentElement)
          .length > 0
      ) {
        document.removeEventListener('click', onOutsideClick);
      }

      // Clear animation queue
      if (state.animationQueue) {
        state.animationQueue.clear();
      }
    },
  };
})(Drupal, drupalSettings, once);
