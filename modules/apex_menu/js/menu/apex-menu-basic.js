/**
 * @file
 * Basic menu: the disclosure buttons and Escape (W3C APG disclosure navigation).
 *
 * The basic type is otherwise CSS: a submenu opens on pointer hover. This
 * file makes it a disclosure navigation for the keyboard and for assistive
 * technology, and nothing more:
 *
 * - each toggler button opens and closes its submenu (Enter, Space, click)
 *   and keeps aria-expanded true exactly while it is open;
 * - Escape closes the open submenu that holds focus and returns focus to its
 *   button, and dismisses a submenu shown only by hover (WCAG 1.4.13);
 * - focus leaving an open branch closes it.
 *
 * It adds .apex-menu--disclosure to the <nav>, which switches the style sheet
 * from opening on :focus-within to opening on .is-open, so a submenu is never
 * visible to the keyboard while its button says collapsed.
 *
 * @see https://www.w3.org/WAI/ARIA/apg/patterns/disclosure/examples/disclosure-navigation-hybrid/
 */
((Drupal, once) => {
  const NAV = '.apex-menu--type-basic';
  const OPEN = 'is-open';
  const DISMISSED = 'apex-menu__item--dismissed';

  // The basic menus this behavior is bound to (last one out for Escape).
  const boundNavs = new Set();

  /**
   * Opens or closes one branch, and every branch inside it on close.
   *
   * @param {HTMLElement} li - The parent item.
   * @param {boolean} open - TRUE to open.
   */
  const setOpen = (li, open) => {
    const branches = open ? [li] : [li, ...li.querySelectorAll(`li.${OPEN}`)];
    branches.forEach((item) => {
      item.classList.toggle(OPEN, open);
      item
        .querySelector(':scope > button.apex-menu__toggler')
        ?.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  };

  /**
   * A toggler click opens its branch and closes its open siblings.
   *
   * @param {MouseEvent} event - The click.
   */
  const onClick = (event) => {
    const button = event.target.closest('button.apex-menu__toggler');
    if (!button || !event.currentTarget.contains(button)) {
      return;
    }

    const li = button.closest('li');
    const open = !li.classList.contains(OPEN);
    if (open) {
      li.parentElement
        .querySelectorAll(`:scope > li.${OPEN}`)
        .forEach((sibling) => setOpen(sibling, false));
    }
    li.classList.remove(DISMISSED);
    setOpen(li, open);
  };

  /**
   * Focus leaving an open branch closes it.
   *
   * @param {FocusEvent} event - The focusout.
   */
  const onFocusOut = (event) => {
    event.currentTarget.querySelectorAll(`li.${OPEN}`).forEach((li) => {
      if (!event.relatedTarget || !li.contains(event.relatedTarget)) {
        setOpen(li, false);
      }
    });
  };

  /**
   * Escape, from anywhere on the page: closes the innermost open branch that
   * holds focus, else dismisses a submenu shown only by hover.
   *
   * @param {KeyboardEvent} event - The key event.
   */
  const onEscape = (event) => {
    if (event.key !== 'Escape') {
      return;
    }

    const focused =
      event.target instanceof Element
        ? event.target.closest(`${NAV}.apex-menu--disclosure li.${OPEN}`)
        : null;
    if (focused) {
      const inner = Array.from(focused.querySelectorAll(`li.${OPEN}`))
        .filter((li) => li.contains(event.target))
        .pop();
      const li = inner || focused;
      setOpen(li, false);
      li.querySelector(':scope > button.apex-menu__toggler')?.focus();
      event.preventDefault();
      return;
    }

    const hovered = Array.from(
      document.querySelectorAll(
        `${NAV}.apex-menu--disclosure li.apex-menu__item--has-children:hover`,
      ),
    ).pop();
    if (hovered) {
      hovered.classList.add(DISMISSED);
      event.preventDefault();
    }
  };

  /**
   * The pointer leaving a dismissed branch lets hover open it again.
   *
   * @param {PointerEvent} event - The pointerleave.
   */
  const onPointerLeave = (event) => {
    event.currentTarget.classList.remove(DISMISSED);
  };

  /**
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexMenuBasic = {
    attach(context) {
      once('apex-menu-basic', NAV, context).forEach((nav) => {
        boundNavs.add(nav);
        nav.classList.add('apex-menu--disclosure');
        nav.addEventListener('click', onClick);
        nav.addEventListener('focusout', onFocusOut);
        nav
          .querySelectorAll('li.apex-menu__item--has-children')
          .forEach((li) => li.addEventListener('pointerleave', onPointerLeave));
      });
      // One document listener serves every basic menu on the page.
      if (once('apex-menu-basic-escape', document.documentElement).length) {
        document.addEventListener('keydown', onEscape);
      }
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      const removed = once.remove('apex-menu-basic', NAV, context);
      if (removed.length) {
        removed.forEach((nav) => {
          nav.classList.remove('apex-menu--disclosure');
          nav.removeEventListener('click', onClick);
          nav.removeEventListener('focusout', onFocusOut);
          nav
            .querySelectorAll('li.apex-menu__item--has-children')
            .forEach((li) =>
              li.removeEventListener('pointerleave', onPointerLeave),
            );
          boundNavs.delete(nav);
        });
        // Last one out: the document Escape listener serves every basic menu.
        if (boundNavs.size === 0) {
          once.remove('apex-menu-basic-escape', document.documentElement);
          document.removeEventListener('keydown', onEscape);
        }
      }
    },
  };
})(Drupal, once);
