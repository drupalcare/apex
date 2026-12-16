/**
 * @file
 * APEX Admin - the info buttons and spoken help of the theme settings form.
 *
 * Every field and group with a help text gets one round "i" button right
 * after the last word of its label or title, named "About: LABEL". It opens
 * and closes the help text (aria-expanded, aria-controls). The text keeps its
 * id, so the field's aria-describedby still reads it while it is folded.
 * Without this script every help text shows as before.
 *
 * It also lists a field's error, unit and help in its aria-describedby, in
 * that order, and says politely how many fields appear or go away when the
 * visitor changes a setting other fields depend on.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, once) => {
  const SVG_NS = 'http://www.w3.org/2000/svg';
  const FORM = 'form.system-theme-settings';

  // Field and group help only; section intros and notices stay visible.
  const DESCRIPTIONS = [
    '.form-item__description',
    '.fieldset__description',
    '.apex-admin-dim__description',
  ].join(', ');

  // What counts as one setting when fields appear or go away: a number with
  // its unit, a list of options and a formatted editor are one each.
  const SETTINGS = [
    '.apex-admin-dim',
    'fieldset.form-composite',
    '.js-form-item:not(fieldset, .form-type--vertical-tabs, :has(> .filter-wrapper), .apex-admin-dim *, .form-composite *, .filter-wrapper *)',
  ].join(', ');

  // How core's #states hides a field: an inline display on it or its wrapper.
  const HIDDEN = '[style*="display: none"]';

  let lastId = 0;

  /**
   * Returns the id of an element, giving it one when it has none.
   *
   * @param {HTMLElement} element
   *   The element.
   *
   * @return {string}
   *   The id.
   */
  const idOf = (element) => {
    if (!element.id) {
      lastId += 1;
      element.id = `apex-settings-help-${lastId}`;
    }
    return element.id;
  };

  /**
   * Finds the visible label or group title a help text belongs to.
   *
   * @param {HTMLElement} description
   *   The help text.
   *
   * @return {HTMLElement|null}
   *   The label, or the text element inside the legend.
   */
  const titleOf = (description) => {
    const title = description.matches('.fieldset__description')
      ? description
          .closest('fieldset')
          ?.querySelector(':scope > legend > :first-child')
      : description.parentElement.querySelector('label');
    return title && !title.matches('.visually-hidden, .visually-hidden *')
      ? title
      : null;
  };

  /**
   * Builds the round info button.
   *
   * @param {string} label
   *   The label or title the button explains.
   *
   * @return {HTMLButtonElement}
   *   The button.
   */
  const createToggle = (label) => {
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'apex-help__toggle';
    // "!" inserts the label as it is: an attribute set here needs no escaping.
    toggle.setAttribute(
      'aria-label',
      Drupal.t('About: !label', { '!label': label }),
    );
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 16 16');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute(
      'd',
      'M8 3.05a1.15 1.15 0 1 1 0 2.3 1.15 1.15 0 0 1 0-2.3zM6.9 7h2.2v5.6H6.9z',
    );
    svg.appendChild(path);
    toggle.appendChild(svg);
    return toggle;
  };

  /**
   * Folds one help text behind an info button.
   *
   * @param {HTMLElement} description
   *   The help text.
   */
  const fold = (description) => {
    const title = titleOf(description);
    // No visible title to carry the button: the help stays open.
    if (
      !title ||
      description.closest('.messages') ||
      description.textContent.trim() === ''
    ) {
      return;
    }

    const toggle = createToggle(title.textContent.trim());
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-controls', idOf(description));

    if (title.matches('label')) {
      // One line of words for the label and the button, outside the label.
      const line = document.createElement('div');
      line.className = 'apex-help__label';
      title.before(line);
      line.append(title, toggle);
    } else {
      title.after(toggle);
      // The button sits in the legend; the group's name stays its title.
      const group = title.closest('fieldset');
      if (!group.hasAttribute('aria-labelledby')) {
        group.setAttribute('aria-labelledby', idOf(title));
      }
      // Group help opens under the title, above the fields.
      description.parentElement.prepend(description);
    }

    description.classList.add('apex-help__text');
    description.hidden = true;
    toggle.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') !== 'true';
      toggle.setAttribute('aria-expanded', String(open));
      description.hidden = !open;
    });
  };

  /**
   * Lists error, unit and help, in that order, in aria-describedby.
   *
   * @param {HTMLElement} item
   *   A form item or a group.
   */
  const describe = (item) => {
    const isGroup = item.matches('fieldset');
    const box = isGroup
      ? item.querySelector(':scope > .fieldset__wrapper')
      : item;
    if (!box) {
      return;
    }
    const parts = [
      '.form-item__error-message, :scope > .fieldset__error-message',
      '.form-item__suffix',
      '.form-item__description, :scope > .fieldset__description',
    ].map((selector) => box.querySelector(`:scope > ${selector}`));
    // A number with a unit keeps its help beside its inputs, not in them.
    if (!parts[2] && item.parentElement.matches('.apex-admin-dim__inputs')) {
      parts[2] = item.parentElement.parentElement.querySelector(
        ':scope > .apex-admin-dim__description',
      );
    }
    const ids = parts
      .filter((part) => part && part.textContent.trim() !== '')
      .map(idOf);
    if (ids.length === 0) {
      return;
    }

    const controls = isGroup
      ? [item]
      : [
          ...item.querySelectorAll(
            'input:not([type="hidden"]), select, textarea',
          ),
        ].filter((control) => control.closest('.form-item') === item);
    controls.forEach((control) => {
      const known = (control.getAttribute('aria-describedby') || '')
        .split(/\s+/)
        .filter(Boolean);
      control.setAttribute(
        'aria-describedby',
        [...new Set([...ids, ...known])].join(' '),
      );
    });
  };

  /**
   * Returns the name of the setting a control belongs to.
   *
   * @param {HTMLElement} control
   *   The control the visitor changed.
   *
   * @return {string}
   *   The group title for an option in a list, else the field's label.
   */
  const nameOf = (control) => {
    const title =
      control
        .closest('fieldset.form-composite')
        ?.querySelector(':scope > legend > :first-child') ||
      control.closest('.apex-admin-dim')?.querySelector('label') ||
      control.labels?.[0];
    return title ? title.textContent.trim() : '';
  };

  /**
   * Says how many settings the visitor's own change showed or hid.
   *
   * @param {HTMLFormElement} form
   *   The theme settings form.
   */
  const announceChanges = (form) => {
    const onChange = (event) => {
      // Only the visitor's own action, never a script's event on load.
      if (!event.isTrusted) {
        return;
      }
      const section = event.target.closest('[data-apex-section]');
      if (!section) {
        return;
      }
      // Captured before core's #states handlers run on the control, compared
      // after them. A field in another tab is hidden both times.
      const before = [...section.querySelectorAll(SETTINGS)].map((setting) => [
        setting,
        setting.closest(HIDDEN) !== null,
      ]);
      setTimeout(() => {
        let shown = 0;
        let hidden = 0;
        before.forEach(([setting, wasHidden]) => {
          const isHidden = setting.closest(HIDDEN) !== null;
          shown += wasHidden && !isHidden ? 1 : 0;
          hidden += !wasHidden && isHidden ? 1 : 0;
        });
        const args = { '@label': nameOf(event.target) };
        if (shown) {
          Drupal.announce(
            Drupal.formatPlural(
              shown,
              '1 setting shown under @label.',
              '@count settings shown under @label.',
              args,
            ),
          );
        }
        if (hidden) {
          Drupal.announce(
            Drupal.formatPlural(
              hidden,
              '1 setting hidden under @label.',
              '@count settings hidden under @label.',
              args,
            ),
          );
        }
      });
    };
    // The two events core's #states answers for a checkbox, list or text.
    form.addEventListener('change', onChange, true);
    form.addEventListener('keyup', onChange, true);
  };

  /**
   * Adds the info buttons and the spoken help to the theme settings form.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Describes the fields, folds the help and watches for changes.
   */
  Drupal.behaviors.apexSettingsHelp = {
    attach(context) {
      once('apex-settings-describe', `${FORM} .form-item`, context).forEach(
        describe,
      );
      once(
        'apex-settings-help',
        `${FORM} :is(${DESCRIPTIONS})`,
        context,
      ).forEach(fold);
      once('apex-settings-announce', FORM, context).forEach(announceChanges);
    },
  };
})(Drupal, once);
