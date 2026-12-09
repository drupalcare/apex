/**
 * @file
 * APEX Form: CKEditor 5 floating UI takes the active editor's region colors.
 *
 * CKEditor 5 renders its link balloon and tooltips in `.ck-body-wrapper`,
 * which it appends to `<body>`: outside `.apex-page` and every region, so the
 * `--r-*` tokens css/components/apex-form-ckeditor5.css reads are not there,
 * and CSS cannot read them from another element. When an editor on an APEX
 * page is focused or pointed at, this copies the tokens that style sheet
 * reads from that editor onto the wrapper and marks the wrapper with
 * `apex-form-ckeditor-body`, which is what the stylesheet's floating-UI
 * selector matches. Until then the wrapper keeps CKEditor's own colors.
 *
 * One wrapper serves every editor on the page, and CKEditor shows floating
 * UI only for the editor in use, so the last one interacted with wins.
 * Listening on the document (delegation) is deliberate: CKEditor builds its
 * DOM asynchronously, after Drupal behaviors have attached.
 *
 * @package apex_form
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * The region tokens apex-form-ckeditor5.css reads.
   *
   * `--apex-form-border-color` is one of them: apex_theme recomputes it at
   * every color boundary, so it is a region token, not a global one.
   * CkeditorRegionPaletteDriftTest fails when this list and the stylesheet's
   * region-token set differ.
   *
   * @type {string[]}
   */
  const TOKENS = [
    '--r-background',
    '--r-form-background',
    '--r-text',
    '--r-link',
    '--r-link-hover',
    '--r-border',
    '--r-menu-background',
    '--r-menu-background-hover',
    '--r-menu-text',
    '--r-menu-text-hover',
    '--r-button-background',
    '--r-button-background-hover',
    '--r-button-text',
    '--r-button-text-hover',
    '--apex-form-border-color',
  ];

  /**
   * The class the stylesheet's floating-UI selector requires.
   *
   * @type {string}
   */
  const BODY_CLASS = 'apex-form-ckeditor-body';

  /**
   * The editor last mirrored, so pointer moves inside it cost nothing.
   *
   * @type {Element|null}
   */
  let lastEditor = null;

  /**
   * Copies an editor's region tokens onto CKEditor's body wrapper.
   *
   * @param {Element} wrapper
   *   CKEditor's `.ck-body-wrapper`.
   * @param {Element} editor
   *   The `.ck-editor` element the user is working in.
   */
  const mirror = (wrapper, editor) => {
    const computed = getComputedStyle(editor);
    TOKENS.forEach((token) => {
      const value = computed.getPropertyValue(token).trim();
      if (wrapper.style.getPropertyValue(token) !== value) {
        wrapper.style.setProperty(token, value);
      }
    });
    wrapper.classList.add(BODY_CLASS);
  };

  /**
   * Gives the wrapper the palette of the editor an event happened in.
   *
   * CKEditor has one body wrapper for every editor on the page, so an editor
   * outside `.apex-page` (a Layout Builder dialog, an off-canvas tray) must
   * hand it back to CKEditor's own colors: the class comes off.
   *
   * @param {Event} event
   *   A focusin or pointerover event.
   */
  const onInteract = (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }
    const editor = event.target.closest('.ck-editor');
    if (!editor) {
      return;
    }
    const wrapper = document.querySelector('.ck-body-wrapper');
    if (!wrapper) {
      return;
    }
    // Focus always re-reads; a pointer crossing inside the same editor that
    // is already mirrored does not.
    if (
      event.type === 'pointerover' &&
      editor === lastEditor &&
      wrapper.classList.contains(BODY_CLASS)
    ) {
      return;
    }
    lastEditor = editor;
    if (editor.closest('.apex-page')) {
      mirror(wrapper, editor);
    } else {
      wrapper.classList.remove(BODY_CLASS);
    }
  };

  /**
   * Drupal behavior for the CKEditor 5 region palette.
   *
   * @type {Drupal~behavior}
   */
  Drupal.behaviors.apexFormCkeditor5 = {
    attach(context) {
      once('apex-form-ckeditor5', 'html', context).forEach(() => {
        document.addEventListener('focusin', onInteract);
        document.addEventListener('pointerover', onInteract, { passive: true });
      });
    },
  };
})(Drupal, once);
