/**
 * @file
 * APEX Capability Classes - primitive.
 *
 * Emits stable classes on <body> reflecting the visitor's input
 * capabilities, preferences, environment, and current modality. The
 * classes are a PRIMITIVE - a hook site builders and APEX module
 * authors can target with their own CSS selectors. This file does
 * not apply any styling; it only sets the labels.
 *
 * See docs/architecture/apex-capabilities.md for the class list and
 * usage examples.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

(function (Drupal, once) {
  // Each entry maps a media query to a class. `peers` are sibling
  // classes in the same axis cleared when this one matches.
  const MEDIA_CAPABILITIES = [
    {
      q: '(pointer: fine)',
      cls: 'apex-pointer--fine',
      peers: ['apex-pointer--coarse', 'apex-pointer--none'],
    },
    {
      q: '(pointer: coarse)',
      cls: 'apex-pointer--coarse',
      peers: ['apex-pointer--fine', 'apex-pointer--none'],
    },
    {
      q: '(pointer: none)',
      cls: 'apex-pointer--none',
      peers: ['apex-pointer--fine', 'apex-pointer--coarse'],
    },
    { q: '(hover: hover)', cls: 'apex-hover--yes', peers: ['apex-hover--no'] },
    { q: '(hover: none)', cls: 'apex-hover--no', peers: ['apex-hover--yes'] },
    { q: '(any-pointer: coarse)', cls: 'apex-has-touch', peers: [] },
    {
      q: '(prefers-reduced-motion: reduce)',
      cls: 'apex-motion--reduce',
      peers: [],
    },
    {
      q: '(prefers-contrast: more)',
      cls: 'apex-contrast--more',
      peers: ['apex-contrast--less'],
    },
    {
      q: '(prefers-contrast: less)',
      cls: 'apex-contrast--less',
      peers: ['apex-contrast--more'],
    },
    { q: '(forced-colors: active)', cls: 'apex-colors--forced', peers: [] },
  ];

  let controller = null;

  Drupal.behaviors.apexCapabilities = {
    attach(context) {
      once('apex-capabilities', 'body', context).forEach((body) => {
        controller = new AbortController();
        const { signal } = controller;

        // Media query classes: applied now and re-applied on `change`.
        for (const { q, cls, peers } of MEDIA_CAPABILITIES) {
          const mql = window.matchMedia(q);
          const apply = () => {
            if (mql.matches) {
              body.classList.add(cls);
              peers.forEach((p) => body.classList.remove(p));
            } else {
              body.classList.remove(cls);
            }
          };
          apply();
          mql.addEventListener('change', apply, { signal });
        }

        // Modality: set on the first pointerdown; absent until then. An
        // unknown `pointerType` leaves the current class as-is.
        body.addEventListener(
          'pointerdown',
          (e) => {
            if (e.pointerType === 'touch') {
              body.classList.add('apex-modality--touch');
              body.classList.remove('apex-modality--mouse');
            } else if (e.pointerType === 'mouse' || e.pointerType === 'pen') {
              body.classList.add('apex-modality--mouse');
              body.classList.remove('apex-modality--touch');
            }
          },
          { signal, passive: true },
        );
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      // Drupal fires detach('unload') for unrelated contexts too (ajax,
      // toolbar, BigPipe); only tear down when body is in this context.
      const removed = once.remove('apex-capabilities', 'body', context);
      if (removed.length > 0) {
        controller?.abort();
        controller = null;
      }
    },
  };
})(Drupal, once);
