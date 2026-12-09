/**
 * @file
 * APEX Form: place a catalog icon in text from CKEditor 5.
 *
 * Adds the "Icon" toolbar dropdown: a toolbar of the catalogue's icons, each
 * a button named by its label (keyboard: arrow keys move, Enter places). The
 * chosen icon is stored as `<apex-icon name="…"></apex-icon>`, the same
 * pattern as core's `<drupal-media>`, and shown in the editor as an inline,
 * non-editable widget holding the catalog SVG. The `apex_form_icon` filter
 * renders it on the page (ApexIconFilter). The icon is decorative: the SVG
 * carries `aria-hidden="true"`, so the words beside it carry the meaning.
 *
 * The icons (name, label, SVG) come from the catalog through dynamic plugin
 * config (`apexIcon.icons`, ApexIcon::getDynamicPluginConfig()); this file
 * keeps no list of its own. The SVG strings are the module's shipped,
 * sanitized files, and are parsed into an inert SVG document (DOMParser runs
 * no script), never assigned as HTML.
 *
 * Registered as `CKEditor5.apexFormIcons.ApexIcon`, core's registration
 * channel for custom plugins (core/modules/ckeditor5/js/ckeditor5.js,
 * selectPlugins()). The build is not `apexForm`, so the editor keeps the
 * element under every theme (see apex_form.ckeditor5.yml).
 *
 * @package apex_form
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal) => {
  /**
   * Finds a CKEditor 5 export on Drupal 12 or Drupal 11.
   *
   * Drupal 12 ships CKEditor's UMD build, every class flat on
   * `globalThis.CKEDITOR`. Drupal 11 ships the DLL build, whose packages are
   * reached through the `CKEditor5.dll` loader, as core's own plugins do
   * (core/modules/ckeditor5/js/build/drupalMedia.js). A CKEditor 4
   * `CKEDITOR` global on a Drupal 11 site has none of these names, so the
   * DLL is still found.
   *
   * @param {string} name
   *   The export name.
   * @param {string} dllModule
   *   The DLL module that exports it on Drupal 11.
   *
   * @return {Function|undefined}
   *   The export, or undefined.
   */
  const ck = (name, dllModule) => {
    const flat = globalThis.CKEDITOR?.[name];
    if (typeof flat === 'function') {
      return flat;
    }
    const fromDll = globalThis.CKEditor5?.dll?.(dllModule)?.[name];
    return typeof fromDll === 'function' ? fromDll : undefined;
  };

  /**
   * Every export this plugin needs, by name, with the DLL module holding it.
   *
   * @type {Object<string, string>}
   */
  const NEEDED = {
    Plugin: './src/core.js',
    Command: './src/core.js',
    Widget: './src/widget.js',
    toWidget: './src/widget.js',
    viewToModelPositionOutsideModelElement: './src/widget.js',
    ButtonView: './src/ui.js',
    createDropdown: './src/ui.js',
    addToolbarToDropdown: './src/ui.js',
  };
  const found = Object.fromEntries(
    Object.entries(NEEDED).map(([name, dllModule]) => [
      name,
      ck(name, dllModule),
    ]),
  );
  const missing = Object.keys(NEEDED).filter((name) => !found[name]);
  if (missing.length) {
    // Without these the plugin cannot register, and core then reports only
    // "Failed to load apexFormIcons - ApexIcon"; name the cause instead.
    // eslint-disable-next-line no-console
    console.error(
      `APEX icons: CKEditor 5 export(s) not found: ${missing.join(', ')}.`,
    );
    return;
  }
  const {
    Plugin,
    Command,
    Widget,
    toWidget,
    viewToModelPositionOutsideModelElement,
    ButtonView,
    createDropdown,
    addToolbarToDropdown,
  } = found;

  /**
   * The model element and its attribute.
   *
   * @type {string}
   */
  const MODEL = 'apexIcon';
  const NAME = 'apexIconName';

  /**
   * The class that mirrors a directional icon in right-to-left text.
   *
   * WysiwygIconDiscoveryInterface::FLIP_CLASS; the filter adds it on the page, this file
   * in the editor (css/components/apex-form-ckeditor5-icons.css).
   *
   * @type {string}
   */
  const FLIP_CLASS = 'apex-wysiwyg-icon--flip-rtl';

  /**
   * The class that marks the widget in the editing view.
   *
   * @type {string}
   */
  const WIDGET_CLASS = 'apex-form-icon-widget';

  /**
   * Parses a catalog SVG into an element for this document.
   *
   * @param {string} markup
   *   The SVG markup.
   *
   * @return {Element|null}
   *   The SVG element, or null when the markup is not a single SVG.
   */
  const parseSvg = (markup) => {
    const doc = new DOMParser().parseFromString(markup, 'image/svg+xml');
    const root = doc.documentElement;
    if (
      root.localName !== 'svg' ||
      doc.getElementsByTagName('parsererror').length
    ) {
      return null;
    }
    return document.importNode(root, true);
  };

  /**
   * The longest the logo request may wait for the server, in milliseconds.
   *
   * A hung request never settles, and the memoized promise below would then
   * block every later editor from retrying. On timeout the request rejects,
   * the `.catch()` clears the memo, and the button keeps its text label.
   *
   * @type {number}
   */
  const FETCH_TIMEOUT_MS = 15000;

  /**
   * Combines a controller's signal with the request timeout.
   *
   * @param {AbortSignal} signal
   *   The signal that aborts when the last waiting editor is destroyed.
   *
   * @return {AbortSignal}
   *   A signal that aborts on either, or after FETCH_TIMEOUT_MS.
   */
  const withTimeout = (signal) =>
    AbortSignal.any([signal, AbortSignal.timeout(FETCH_TIMEOUT_MS)]);

  /**
   * The shared request for the toolbar logo, memoized for every editor.
   *
   * @type {Promise<string>|null}
   */
  let logoPromise = null;

  /**
   * The controller of the shared request while it is in flight.
   *
   * @type {AbortController|null}
   */
  let pending = null;

  /**
   * Per-editor controllers of editors still waiting on the logo.
   *
   * @type {Set<AbortController>}
   */
  const waiting = new Set();

  /**
   * Whether the logo failure was already reported.
   *
   * @type {boolean}
   */
  let iconErrorReported = false;

  /**
   * Fetches the toolbar logo once, and checks it is an SVG document.
   *
   * fetch() resolves on 403/404/500, so `response.ok` is checked first; the
   * body is then parsed inert (DOMParser runs no script) and must be one
   * svg root element, never an error page.
   *
   * @param {string} url
   *   The logo URL.
   *
   * @return {Promise<string>}
   *   The SVG markup.
   */
  const fetchButtonIcon = (url) => {
    if (!logoPromise) {
      pending = new AbortController();
      logoPromise = fetch(url, { signal: withTimeout(pending.signal) })
        .then((response) => {
          if (!response.ok) {
            throw new Error(`HTTP ${response.status} for ${url}`);
          }
          return response.text();
        })
        .then((markup) => {
          const doc = new DOMParser().parseFromString(markup, 'image/svg+xml');
          if (
            doc.documentElement.localName !== 'svg' ||
            doc.getElementsByTagName('parsererror').length
          ) {
            throw new Error(`Not an SVG document: ${url}`);
          }
          return markup;
        })
        .catch((error) => {
          // A failed request is not memoized, so a later editor may retry.
          logoPromise = null;
          throw new Error('APEX icons: toolbar logo request failed.', {
            cause: error,
          });
        })
        .finally(() => {
          pending = null;
        });
    }
    return logoPromise;
  };

  /**
   * Builds the command that places an icon at the selection.
   *
   * A plain Command instance rather than a subclass: this file keeps one
   * class (eslint max-classes-per-file). Command calls `this.refresh()` on
   * every model change and fires a decorated `execute` event that it stops
   * while the command is disabled (read-only mode included), so both hooks
   * below behave exactly as a subclass's would.
   *
   * @param {object} editor
   *   The editor.
   *
   * @return {object}
   *   The command.
   */
  const createInsertCommand = (editor) => {
    const { model } = editor;
    const command = new Command(editor);
    command.refresh = () => {
      command.isEnabled =
        model.schema.findAllowedParent(
          model.document.selection.getFirstPosition(),
          MODEL,
        ) !== null;
    };
    command.on('execute', (event, [options]) => {
      model.change((writer) => {
        model.insertObject(
          writer.createElement(MODEL, { [NAME]: options.name }),
          null,
          null,
          { setSelection: 'after' },
        );
      });
    });
    command.refresh();
    return command;
  };

  /**
   * The APEX icon picker and inline icon widget.
   */
  class ApexIcon extends Plugin {
    /**
     * @inheritdoc
     */
    static get requires() {
      return [Widget];
    }

    /**
     * @inheritdoc
     */
    static get pluginName() {
      return 'ApexIcon';
    }

    /**
     * @inheritdoc
     */
    init() {
      const { editor } = this;
      const list = editor.config.get('apexIcon.icons');
      this.icons = new Map(
        (Array.isArray(list) ? list : []).map((icon) => [icon.name, icon]),
      );

      editor.model.schema.register(MODEL, {
        inheritAllFrom: '$inlineObject',
        allowAttributes: [NAME],
      });
      this.defineConverters();
      editor.editing.mapper.on(
        'viewToModelPosition',
        viewToModelPositionOutsideModelElement(editor.model, (viewElement) =>
          viewElement.hasClass(WIDGET_CLASS),
        ),
      );
      editor.commands.add(MODEL, createInsertCommand(editor));
      editor.ui.componentFactory.add(MODEL, (locale) =>
        this.createPicker(locale),
      );
    }

    /**
     * Reads `<apex-icon name>`, writes it back, and shows it as a widget.
     */
    defineConverters() {
      const { conversion } = this.editor;

      conversion.for('upcast').elementToElement({
        view: { name: 'apex-icon', attributes: { name: true } },
        model: (viewElement, { writer }) =>
          writer.createElement(MODEL, {
            [NAME]: viewElement.getAttribute('name'),
          }),
      });

      conversion.for('dataDowncast').elementToElement({
        model: MODEL,
        // An empty element: a container would be stored with a filler
        // `&nbsp;` inside it.
        view: (modelElement, { writer }) =>
          writer.createEmptyElement('apex-icon', {
            name: modelElement.getAttribute(NAME),
          }),
      });

      conversion.for('editingDowncast').elementToElement({
        model: MODEL,
        view: (modelElement, { writer }) => {
          const name = modelElement.getAttribute(NAME);
          const icon = this.icons.get(name);
          const label = icon
            ? Drupal.t('Icon: @label', { '@label': icon.label })
            : Drupal.t('Unknown icon "@name": it will not show on the page.', {
                '@name': name,
              });
          // Decorative on the page, but in the editor the author must hear
          // which icon this is: the widget is an image named by its label.
          const wrapper = writer.createContainerElement('span', {
            class: WIDGET_CLASS,
            role: 'img',
            'aria-label': label,
            title: label,
          });
          const content = writer.createRawElement(
            'span',
            { class: `${WIDGET_CLASS}__content`, 'aria-hidden': 'true' },
            (domElement) => {
              const svg = icon ? parseSvg(icon.svg) : null;
              if (svg && icon.flipRtl) {
                svg.classList.add(FLIP_CLASS);
              }
              domElement.append(svg ?? `[${name}]`);
            },
          );
          writer.insert(writer.createPositionAt(wrapper, 0), content);
          return toWidget(wrapper, writer, { label });
        },
      });
    }

    /**
     * Shows the APEX logo on the button once it has loaded.
     *
     * The logo (ApexIcon::BUTTON_ICON, the same file the text format form
     * shows) is fetched from `apexIcon.buttonIconUrl`, once for every editor
     * on the page (fetchButtonIcon()). This editor's AbortController stops it
     * from applying the result after destroy(). On any failure the button
     * keeps its text label.
     *
     * @param {object} buttonView
     *   The dropdown's button.
     */
    loadButtonIcon(buttonView) {
      const url = this.editor.config.get('apexIcon.buttonIconUrl');
      if (!url) {
        return;
      }
      this.iconController = new AbortController();
      const { signal } = this.iconController;
      waiting.add(this.iconController);
      fetchButtonIcon(url)
        .then((svg) => {
          if (!signal.aborted) {
            buttonView.set({ icon: svg, withText: false });
          }
        })
        .catch((error) => {
          if (!signal.aborted && !iconErrorReported) {
            iconErrorReported = true;
            // eslint-disable-next-line no-console
            console.error('APEX icons: the toolbar logo did not load.', error);
          }
        })
        .finally(() => waiting.delete(this.iconController));
    }

    /**
     * @inheritdoc
     */
    destroy() {
      if (this.iconController) {
        this.iconController.abort();
        waiting.delete(this.iconController);
        // The last editor waiting on the shared request cancels it.
        if (!waiting.size && pending) {
          pending.abort();
          pending = null;
          logoPromise = null;
        }
      }
      super.destroy();
    }

    /**
     * Builds the toolbar dropdown of icons.
     *
     * Keyboard: Enter or Space on "Icon" opens the panel and focuses the first
     * icon (enableActiveItemFocusOnDropdownOpen). The panel is CKEditor's
     * ToolbarView, so the arrow keys move through the icons in reading order,
     * one at a time and wrapping at either end: the grid is visual only, and
     * Up/Down do not jump a row. Enter places the focused icon and returns
     * focus to the text; Escape closes the panel and returns focus to "Icon".
     *
     * @param {object} locale
     *   The editor locale.
     *
     * @return {object}
     *   The dropdown view.
     */
    createPicker(locale) {
      const { editor } = this;
      const command = editor.commands.get(MODEL);
      const dropdown = createDropdown(locale);
      const icons = Array.from(this.icons.values());
      dropdown.buttonView.set({
        label: Drupal.t('Icon'),
        // Text until the logo arrives, so the button is never empty.
        withText: true,
        tooltip: true,
      });
      this.loadButtonIcon(dropdown.buttonView);
      dropdown.bind('isEnabled').to(command, 'isEnabled');

      const buttons = icons.map((icon) => {
        const button = new ButtonView(locale);
        button.set({ label: icon.label, icon: icon.svg, tooltip: true });
        button.on('execute', () => {
          editor.execute(MODEL, { name: icon.name });
          editor.editing.view.focus();
        });
        return button;
      });
      addToolbarToDropdown(dropdown, buttons, {
        ariaLabel: Drupal.t('Icons'),
        enableActiveItemFocusOnDropdownOpen: true,
        // Six 24-icon buttons a row, so the panel is a grid, not one long
        // line wider than the editor.
        maxWidth: '15em',
      });
      return dropdown;
    }
  }

  // Core's registration channel for custom CKEditor 5 plugins (see @file).
  globalThis.CKEditor5 = globalThis.CKEditor5 ?? {};
  globalThis.CKEditor5.apexFormIcons = { ApexIcon };
})(Drupal);
