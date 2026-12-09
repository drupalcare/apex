/**
 * @file
 * APEX Share - More toggle behavior for float positions.
 *
 * Toggles visibility of overflow share buttons behind a "+" button.
 * Overflow items use display:none when collapsed, removing them from
 * the tab order. Expanding restores them to the document flow.
 *
 * Uses Drupal.behaviors with once() for proper attach/detach lifecycle.
 *
 * @package Drupal\apex_share
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * More toggle behavior for float positions.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexShareMoreToggle = {
    attach(context) {
      const navs = once(
        'apex-share-more-toggle',
        '[data-apex-share-more-toggle]',
        context,
      );

      navs.forEach((nav) => {
        const toggle = nav.querySelector('.apex-share__more-toggle');

        if (!toggle) {
          return;
        }

        const overflowCount = nav.querySelectorAll(
          '.apex-share__item--overflow',
        ).length;

        const handleClick = () => {
          const isExpanded = nav.hasAttribute('data-apex-share-expanded');

          if (isExpanded) {
            nav.removeAttribute('data-apex-share-expanded');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute(
              'aria-label',
              Drupal.t('Show more share options'),
            );
            Drupal.announce(Drupal.t('Showing fewer share options'), 'polite');
          } else {
            nav.setAttribute('data-apex-share-expanded', '');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.setAttribute(
              'aria-label',
              Drupal.t('Show fewer share options'),
            );
            Drupal.announce(
              Drupal.t('@count more share options shown', {
                '@count': overflowCount,
              }),
              'polite',
            );
          }
        };

        toggle.addEventListener('click', handleClick);
        nav._apexShareMoreToggleHandler = handleClick;
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      const navs = once.remove(
        'apex-share-more-toggle',
        '[data-apex-share-more-toggle]',
        context,
      );

      navs.forEach((nav) => {
        const toggle = nav.querySelector('.apex-share__more-toggle');

        if (toggle && nav._apexShareMoreToggleHandler) {
          toggle.removeEventListener('click', nav._apexShareMoreToggleHandler);
        }

        delete nav._apexShareMoreToggleHandler;
      });
    },
  };
})(Drupal, once);
