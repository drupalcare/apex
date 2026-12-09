/**
 * @file
 * APEX Form: an accessibility helper for CKEditor 5 on APEX pages.
 *
 * Reads the editor's content after each change and lists what would make the
 * published text harder to use with assistive technology: an empty heading, a
 * skipped heading level, a link with no text, vague text ("click here",
 * "here", "read more", "more") or a bare web address as its text, a
 * table with no header cell at all, an APEX callout that does not start
 * with a bold label, and a paragraph, list item or table cell whose only
 * content is an APEX icon (decorative, so it reads as empty). Image alternative text is not checked
 * here: core's image plugin already asks for it.
 *
 * Suggestions only. The helper never changes the editor's model, never
 * blocks saving, and reads the content through `editor.getData()`, parsed
 * into an inert document (DOMParser runs no script and loads nothing). The
 * list is a plain visible list after the editor, built with `textContent`
 * only and tied to the editable through `aria-describedby`. Screen readers
 * hear one channel: Drupal.announce(), and only when the number of
 * suggestions changes after the editor opened (not on load, and not while
 * the same suggestions stand).
 *
 * Registered as the CKEditor 5 plugin `apexForm.ApexA11yHelper`
 * (apex_form.ckeditor5.yml). CKEditor 5 in Drupal resolves custom plugins
 * from the `CKEditor5.{build}.{Class}` global
 * (core/modules/ckeditor5/js/ckeditor5.js, selectPlugins()), which is why
 * this file assigns to it: that global is core's registration channel, not
 * an APEX coordination global. The class name must not match an upstream
 * CKEditor export, because Drupal 12 looks names up on the flat `CKEDITOR`
 * global first. ApexFormHooks::editorJsSettingsAlter() removes the plugin
 * from every editor when the active theme is not APEX (rule 12b).
 *
 * @package apex_form
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, debounce) => {
  /**
   * CKEditor 5's core package.
   *
   * Drupal 12 ships CKEditor's UMD build, which exposes every class flat on
   * `globalThis.CKEDITOR`. Drupal 11 ships the DLL build, whose modules are
   * reached through the `CKEditor5.dll` loader, exactly as core's own Drupal
   * plugins reach it (core/modules/ckeditor5/js/build/*.js). The first one
   * that has `Plugin` wins, so a CKEditor 4 `CKEDITOR` global on a Drupal 11
   * site does not hide the DLL.
   *
   * @type {object|undefined}
   */
  const ckeditorCore = [
    globalThis.CKEDITOR,
    globalThis.CKEditor5?.dll?.('./src/core.js'),
  ].find((candidate) => typeof candidate?.Plugin === 'function');

  if (!ckeditorCore?.Plugin) {
    return;
  }

  /**
   * How long typing must pause before the content is checked, in ms.
   *
   * @type {number}
   */
  const DELAY = 1500;

  /**
   * Link text that says nothing about where the link goes.
   *
   * @type {RegExp}
   */
  const VAGUE_LINK = /^(?:click here|here|read more|more)[.!]?$/i;

  /**
   * Link text that is a web address.
   *
   * @type {RegExp}
   */
  const BARE_URL = /^(?:https?:\/\/|www\.)\S+$/i;

  /**
   * Collapses an element's text to single spaces.
   *
   * @param {Element} element
   *   The element.
   *
   * @return {string}
   *   Its text, trimmed.
   */
  const textOf = (element) => element.textContent.replace(/\s+/g, ' ').trim();

  /**
   * Says whether an element is named by an image's alternative text.
   *
   * @param {Element} element
   *   A heading or a link.
   *
   * @return {boolean}
   *   TRUE when an image inside it has non-empty alt text.
   */
  const hasImageName = (element) =>
    Array.from(element.querySelectorAll('img[alt]')).some(
      (image) => image.getAttribute('alt').trim() !== '',
    );

  /**
   * Checks headings: empty, and levels that skip.
   *
   * The content sits under the page title, which is the page's H1, so the
   * content should start at H2 and each later heading go at most one level
   * deeper than the one before it.
   *
   * @param {Document} doc
   *   The parsed content.
   *
   * @return {string[]}
   *   Suggestions, in document order.
   */
  const checkHeadings = (doc) => {
    const found = [];
    let previous = 0;
    doc.querySelectorAll('h1, h2, h3, h4, h5, h6').forEach((heading) => {
      const level = Number(heading.tagName.charAt(1));
      if (textOf(heading) === '' && !hasImageName(heading)) {
        found.push(
          Drupal.t('An H@level heading is empty.', { '@level': level }),
        );
      }
      if (previous === 0 && level > 2) {
        found.push(
          Drupal.t(
            'The content starts at H@level: start at H2, under the page title.',
            { '@level': level },
          ),
        );
      } else if (previous > 0 && level > previous + 1) {
        found.push(
          Drupal.t(
            'An H@level heading follows an H@previous: a heading level is skipped.',
            { '@level': level, '@previous': previous },
          ),
        );
      }
      previous = level;
    });
    return found;
  };

  /**
   * Checks link text: empty, vague, or a bare web address.
   *
   * The user's text goes in through `!text` (passed through, not escaped)
   * because every message is written with `textContent`, never as HTML: an
   * `@` placeholder is HTML-escaped first and would show `&amp;` for `&`.
   *
   * @param {Document} doc
   *   The parsed content.
   *
   * @return {string[]}
   *   Suggestions, in document order.
   */
  const checkLinks = (doc) => {
    const found = [];
    doc.querySelectorAll('a[href]').forEach((link) => {
      const text = textOf(link);
      if (text === '') {
        if (!hasImageName(link)) {
          found.push(Drupal.t('A link has no text.'));
        }
        return;
      }
      if (VAGUE_LINK.test(text)) {
        found.push(
          Drupal.t('A link says "!text": say where it goes instead.', {
            '!text': text,
          }),
        );
        return;
      }
      const href = link.getAttribute('href').replace(/^https?:\/\//i, '');
      if (BARE_URL.test(text) || text.replace(/^https?:\/\//i, '') === href) {
        found.push(
          Drupal.t(
            'A link shows a bare web address (!text): say where it goes instead.',
            { '!text': text },
          ),
        );
      }
    });
    return found;
  };

  /**
   * Checks tables for header cells.
   *
   * Only a table with no header cell at all is flagged: a header row and a
   * header column (`<th scope="row">`) both identify their cells (WCAG
   * 1.3.1).
   *
   * @param {Document} doc
   *   The parsed content.
   *
   * @return {string[]}
   *   Suggestions, in document order.
   */
  const checkTables = (doc) => {
    const found = [];
    doc.querySelectorAll('table').forEach((table) => {
      if (table.rows.length > 0 && !table.querySelector('th')) {
        found.push(Drupal.t('A table has no header cells.'));
      }
    });
    return found;
  };

  /**
   * Checks that every callout starts with a bold label.
   *
   * A callout's status color is decoration; the label ("Warning:") is what
   * tells every reader which kind it is (WCAG 1.4.1). The class is
   * ApexContentStyles::CALLOUT_CLASS, pinned by
   * ContentStyleVocabularyDriftTest. The callout's text goes in through
   * `!text` for the same reason as in checkLinks().
   *
   * @param {Document} doc
   *   The parsed content.
   *
   * @return {string[]}
   *   Suggestions, in document order.
   */
  /**
   * The longest callout excerpt quoted in a suggestion, in characters.
   *
   * @type {number}
   */
  const CALLOUT_EXCERPT = 40;

  /**
   * How a suggestion names each block checkIconOnly() reads.
   *
   * @type {Object<string, string>}
   */
  const BLOCK_NAMES = {
    P: Drupal.t('paragraph'),
    LI: Drupal.t('list item'),
    TD: Drupal.t('table cell'),
    TH: Drupal.t('table header cell'),
  };

  /**
   * Checks for a paragraph, list item or table cell holding only an icon.
   *
   * An APEX icon is decorative (`aria-hidden` on the page), so a block whose
   * only content is an icon reads as empty to a screen reader: the meaning
   * must be in words beside it. Headings are left to checkHeadings(), which
   * already reports an empty heading.
   *
   * @param {Document} doc
   *   The parsed content.
   *
   * @return {string[]}
   *   Suggestions, in document order.
   */
  const checkIconOnly = (doc) => {
    const found = [];
    doc.querySelectorAll('p, li, td, th').forEach((block) => {
      if (
        block.querySelector('apex-icon') &&
        textOf(block) === '' &&
        !hasImageName(block)
      ) {
        found.push(
          Drupal.t(
            'A @block holds only an icon: icons are hidden from screen readers, so add words that say what it means.',
            { '@block': BLOCK_NAMES[block.tagName] },
          ),
        );
      }
    });
    return found;
  };

  const checkCallouts = (doc) => {
    const found = [];
    doc.querySelectorAll('p.apex-form-callout').forEach((callout) => {
      const first = Array.from(callout.childNodes).find(
        (node) =>
          node.nodeType !== Node.TEXT_NODE || node.textContent.trim() !== '',
      );
      const labelled =
        first?.nodeType === Node.ELEMENT_NODE &&
        ['STRONG', 'B'].includes(first.tagName) &&
        textOf(first) !== '';
      if (labelled) {
        return;
      }
      // An excerpt tells the author WHICH callout; code points, not UTF-16
      // units, so a cut never splits a character.
      const chars = Array.from(textOf(callout));
      const excerpt =
        chars.length > CALLOUT_EXCERPT
          ? `${chars.slice(0, CALLOUT_EXCERPT).join('').trimEnd()}...`
          : chars.join('');
      found.push(
        excerpt === ''
          ? Drupal.t(
              'A callout does not start with a bold label (for example "Warning:"): its color alone does not say what kind it is.',
            )
          : Drupal.t(
              'A callout ("!text") does not start with a bold label (for example "Warning:"): its color alone does not say what kind it is.',
              { '!text': excerpt },
            ),
      );
    });
    return found;
  };

  /**
   * The number of helpers created on this page, for unique region IDs.
   *
   * @type {number}
   */
  let instances = 0;

  /**
   * The accessibility helper plugin.
   */
  class ApexA11yHelper extends ckeditorCore.Plugin {
    /**
     * @inheritdoc
     */
    static get pluginName() {
      return 'ApexA11yHelper';
    }

    /**
     * @inheritdoc
     */
    init() {
      const { editor } = this;

      /**
       * The list region after the editor, once the UI is ready.
       *
       * @type {HTMLElement|null}
       */
      this.region = null;

      /**
       * The suggestions last shown, joined; NULL before the first check.
       *
       * @type {string|null}
       */
      this.shown = null;

      /**
       * The suggestion count last seen; -1 before the first check.
       *
       * @type {number}
       */
      this.announced = -1;

      this.scheduled = debounce(() => this.report(), DELAY);
      editor.model.document.on('change:data', this.scheduled);

      // The editor's `ready`, not the UI's: the UI is ready before the
      // initial data is loaded, so a first check there would read an empty
      // editor and the loaded content would then count as a change.
      editor.once('ready', () => {
        const anchor = editor.ui.element ?? editor.sourceElement;
        if (!anchor) {
          return;
        }
        instances += 1;
        this.region = document.createElement('div');
        this.region.className = 'apex-form-a11y-helper';
        this.region.id = `apex-form-a11y-helper-${instances}`;
        anchor.after(this.region);
        this.describe(this.region.id);
        this.report();
      });
    }

    /**
     * Adds the list to the editable's aria-describedby, keeping what is there.
     *
     * @param {string} id
     *   The list region's ID.
     */
    describe(id) {
      const { view } = this.editor.editing;
      view.change((writer) => {
        const root = view.document.getRoot();
        const current = root.getAttribute('aria-describedby') || '';
        const ids = current.split(/\s+/).filter(Boolean);
        if (!ids.includes(id)) {
          writer.setAttribute('aria-describedby', [...ids, id].join(' '), root);
        }
      });
    }

    /**
     * The field's label text, for the announcement.
     *
     * @return {string}
     *   The label of the textarea the editor replaced, or a generic name.
     */
    label() {
      const source = this.editor.sourceElement;
      const label = source?.id
        ? document.querySelector(`label[for="${CSS.escape(source.id)}"]`)
        : null;
      return label ? textOf(label) : Drupal.t('this text');
    }

    /**
     * Runs every check and shows the result when it changed.
     */
    report() {
      const { editor } = this;
      if (!this.region || editor.state === 'destroyed') {
        return;
      }
      const doc = new DOMParser().parseFromString(
        editor.getData(),
        'text/html',
      );
      const found = [
        ...checkHeadings(doc),
        ...checkLinks(doc),
        ...checkTables(doc),
        ...checkCallouts(doc),
        ...checkIconOnly(doc),
      ];
      const joined = found.join('\n');
      if (joined === this.shown) {
        return;
      }
      this.shown = joined;
      this.render(found);
      this.announce(found.length);
    }

    /**
     * Replaces the region's content with the suggestions.
     *
     * @param {string[]} found
     *   The suggestions; none empties the region.
     */
    render(found) {
      if (found.length === 0) {
        this.region.replaceChildren();
        return;
      }
      const title = document.createElement('p');
      title.className = 'apex-form-a11y-helper__title';
      // Written with textContent, so the label goes in unescaped (`!`).
      title.textContent = Drupal.formatPlural(
        found.length,
        '1 accessibility suggestion for !label',
        '@count accessibility suggestions for !label',
        { '!label': this.label() },
      );
      const list = document.createElement('ul');
      list.className = 'apex-form-a11y-helper__list';
      found.forEach((message) => {
        const item = document.createElement('li');
        item.textContent = message;
        list.append(item);
      });
      this.region.replaceChildren(title, list);
    }

    /**
     * Announces a change in the number of suggestions.
     *
     * Silent on the first check, whatever it finds, because the list is
     * already visible and described; silent while the count stays the same.
     * Drupal.announce() writes HTML, so the label goes in escaped (`@`).
     *
     * @param {number} count
     *   The current number of suggestions.
     */
    announce(count) {
      const first = this.announced === -1;
      const same = count === this.announced;
      this.announced = count;
      if (first || same) {
        return;
      }
      const label = this.label();
      Drupal.announce(
        count === 0
          ? Drupal.t('No accessibility suggestions for @label', {
              '@label': label,
            })
          : Drupal.formatPlural(
              count,
              '1 accessibility suggestion for @label',
              '@count accessibility suggestions for @label',
              { '@label': label },
            ),
      );
    }

    /**
     * @inheritdoc
     */
    destroy() {
      this.editor.model.document.off('change:data', this.scheduled);
      this.region?.remove();
      this.region = null;
      super.destroy();
    }
  }

  // Core's registration channel for custom CKEditor 5 plugins (see @file).
  globalThis.CKEditor5 = globalThis.CKEditor5 ?? {};
  globalThis.CKEditor5.apexForm = { ApexA11yHelper };
})(Drupal, Drupal.debounce);
