/**
 * @file
 * APEX Admin - folds each field's help text behind a small toggle.
 *
 * Long descriptions made the settings grid ragged, so on the theme settings
 * form every field and group description starts folded behind a compact
 * "More info" button: a field's under the field, a group's under the group
 * title. The button opens and closes it (aria-expanded, aria-controls). The description keeps its id, so the
 * field's aria-describedby still reads it while it is folded. Without this
 * script every description shows as before.
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */
((Drupal, drupalSettings, once) => {
  const SVG_NS = 'http://www.w3.org/2000/svg';

  // Field and group help only; section intros and notices stay visible.
  const DESCRIPTIONS = [
    '.form-item__description',
    '.fieldset__description',
  ].join(', ');

  /**
   * Builds one decorative icon from the settings page sprite.
   *
   * @param {string} prefix
   *   The sprite symbol id prefix.
   * @param {string} name
   *   The icon file name.
   *
   * @return {SVGElement|null}
   *   The icon, or NULL when the sprite has no such symbol.
   */
  const createIcon = (prefix, name) => {
    if (!prefix || !document.getElementById(`${prefix}${name}`)) {
      return null;
    }
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('class', 'apex-icon');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const use = document.createElementNS(SVG_NS, 'use');
    use.setAttribute('href', `#${prefix}${name}`);
    svg.appendChild(use);
    return svg;
  };

  /**
   * Folds the help text of the theme settings form.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Adds a toggle before each description and folds it.
   */
  Drupal.behaviors.apexSettingsHelp = {
    attach(context) {
      const prefix = drupalSettings.apexSettingsNav?.symbolPrefix || '';
      once(
        'apex-settings-help',
        `form.system-theme-settings :is(${DESCRIPTIONS})`,
        context,
      ).forEach((description, index) => {
        if (
          description.closest('.messages') ||
          description.textContent.trim() === ''
        ) {
          return;
        }
        if (!description.id) {
          description.id = `apex-settings-help-${index}`;
        }

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'apex-help__toggle';
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-controls', description.id);
        const info = createIcon(prefix, 'info');
        if (info) {
          toggle.appendChild(info);
        }
        const text = document.createElement('span');
        text.textContent = Drupal.t('More info');
        toggle.appendChild(text);
        const arrow = createIcon(prefix, 'expand_more');
        if (arrow) {
          arrow.classList.add('apex-help__arrow');
          toggle.appendChild(arrow);
        }

        description.classList.add('apex-help__text');
        description.hidden = true;
        // Group help goes above the fields: after them, its button lined up
        // beside the last field as if it belonged to that one.
        if (
          description.matches('.fieldset__description') &&
          description.parentElement.matches('.fieldset__wrapper')
        ) {
          description.parentElement.prepend(description);
        }
        description.before(toggle);

        toggle.addEventListener('click', () => {
          const open = toggle.getAttribute('aria-expanded') !== 'true';
          toggle.setAttribute('aria-expanded', String(open));
          description.hidden = !open;
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
