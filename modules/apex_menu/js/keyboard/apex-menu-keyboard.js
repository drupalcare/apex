/**
 * @file
 * Optional navigation keys for an APEX menu (W3C APG disclosure navigation).
 *
 * The menu is a disclosure navigation: plain lists of links, and buttons with
 * aria-expanded that show and hide each dropdown. Tab, Shift+Tab, Enter,
 * Space and Escape are the required keys and need nothing from this file.
 * These are the optional keys of the APG example "Disclosure Navigation Menu
 * with Top-Level Links", which supplement Tab and never replace it:
 *
 * - Down / Right: next top-level link or button; on a top-level button whose
 *   dropdown is open, the first link in the dropdown; inside an open
 *   dropdown, the next link.
 * - Up / Left: previous top-level item, or previous link in the dropdown.
 * - Home / End: first / last item of the current group.
 *
 * None of them wrap, and none move focus from the last or first item, as in
 * the APG example. In right-to-left text Left and Right swap.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation-hybrid/
 */
((Drupal, once) => {
  /**
   * Whether an element is rendered and can take focus.
   *
   * @param {HTMLElement} el - The candidate control.
   * @return {boolean} TRUE when it is shown.
   */
  const isShown = (el) =>
    el.getClientRects().length > 0 &&
    window.getComputedStyle(el).visibility !== 'hidden';

  /**
   * The controls of one group, in document order.
   *
   * @param {HTMLElement} bar - The top-level list.
   * @param {HTMLElement|null} dropdown - The open dropdown, or NULL for the top level.
   * @return {HTMLElement[]} The focusable links and buttons.
   */
  const groupControls = (bar, dropdown) => {
    const controls = dropdown
      ? dropdown.querySelectorAll('a[href], button')
      : bar.querySelectorAll(':scope > li > a[href], :scope > li > button');

    return Array.from(controls).filter(isShown);
  };

  /**
   * Handles one keydown inside the navigation.
   *
   * @param {KeyboardEvent} event - The key event.
   */
  const onKeydown = (event) => {
    if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
      return;
    }

    const nav = event.currentTarget;
    const bar = nav.querySelector('.apex-menu__inner > ul');
    const current = event.target;

    if (!bar || !(current instanceof HTMLElement) || !bar.contains(current)) {
      return;
    }

    const topItem = current.closest('li');
    let topLi = topItem;
    while (topLi && topLi.parentElement !== bar) {
      topLi = topLi.parentElement.closest('li');
    }
    if (!topLi) {
      return;
    }

    const isTopLevel = current.parentElement === topLi;
    const dropdown = isTopLevel ? null : topLi.querySelector(':scope > ul');
    const controls = groupControls(bar, dropdown);
    const index = controls.indexOf(current);
    if (index === -1) {
      return;
    }

    const rtl = window.getComputedStyle(nav).direction === 'rtl';
    const forwardKeys = ['ArrowDown', rtl ? 'ArrowLeft' : 'ArrowRight'];
    const backKeys = ['ArrowUp', rtl ? 'ArrowRight' : 'ArrowLeft'];
    let target = null;

    if (forwardKeys.includes(event.key)) {
      const ownDropdown = topLi.querySelector(':scope > ul');
      if (
        isTopLevel &&
        current.matches('button[aria-expanded="true"]') &&
        ownDropdown
      ) {
        [target] = groupControls(bar, ownDropdown);
      } else {
        target = controls[index + 1];
      }
    } else if (backKeys.includes(event.key)) {
      target = controls[index - 1];
    } else if (event.key === 'Home') {
      [target] = controls;
    } else if (event.key === 'End') {
      target = controls[controls.length - 1];
    } else {
      return;
    }

    // The key belongs to the menu even at the end of a group, so the page
    // does not scroll under the visitor (APG: arrow keys do not scroll here).
    event.preventDefault();
    target?.focus();
  };

  /**
   * Binds the optional keys to every APEX menu.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexMenuKeyboard = {
    attach(context) {
      once('apex-menu-keyboard', '.apex-menu', context).forEach((nav) => {
        nav.addEventListener('keydown', onKeydown);
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-menu-keyboard', '.apex-menu', context)
        .forEach((nav) => {
          nav.removeEventListener('keydown', onKeydown);
        });
    },
  };
})(Drupal, once);
