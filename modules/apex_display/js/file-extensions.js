/**
 * @file
 * File extension detection for APEX display.
 *
 * Adds CSS classes and SVG file type icons to file field elements
 * based on file extension. Icons are set via a CSS custom property
 * (--apex-file-icon) so a single CSS rule handles all 70+ file types.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once, drupalSettings) => {
  /**
   * Map of file extensions to SVG icon filenames.
   *
   * Extensions not in this map receive the generic fallback icon.
   * Grouped by category for maintainability.
   *
   * @type {Object<string, string>}
   */
  const ICON_MAP = {
    // Document.
    pdf: 'pdf',
    txt: 'txt',
    doc: 'doc',
    docx: 'docx',
    dot: 'dot',
    odt: 'odt',
    ott: 'ott',
    rtf: 'rtf',

    // Spreadsheet.
    xls: 'xls',
    xlsx: 'xlsx',
    csv: 'csv',
    ods: 'ods',
    ots: 'ots',

    // Presentation.
    ppt: 'ppt',
    pptx: 'ppt',
    odp: 'odp',
    otp: 'otp',
    odf: 'odf',
    key: 'key',

    // Image.
    jpg: 'jpeg',
    jpeg: 'jpeg',
    png: 'png',
    gif: 'gif',
    svg: 'svg',
    bmp: 'bmp',
    tiff: 'tiff',
    tga: 'tga',
    pxm: 'pxm',

    // Video.
    mp4: 'mp4',
    mkv: 'mkv',
    mpeg: 'mpeg',
    mov: 'mov',
    wmv: 'wmv',
    avi: 'avi',
    flv: 'flv',

    // Audio.
    mp3: 'mp3',
    aac: 'aac',
    ogg: 'ogg',
    wav: 'wav',
    wma: 'wma',
    aiff: 'aiff',
    midi: 'midi',
    m3u: 'm3u',

    // Archive.
    zip: 'zip',
    '7z': '7z',
    gz: 'gz',
    rar: 'rar',
    tar: 'tar',
    bz: 'bz',
    bz2: 'bz2',
    iso: 'iso',
    dmg: 'dmg',

    // Code and scripts.
    html: 'html',
    css: 'css',
    js: 'js',
    json: 'json',
    xml: 'xml',
    yml: 'yml',
    sql: 'sql',
    php: 'php',
    c: 'c',
    cpp: 'cpp',
    java: 'java',
    jar: 'jar',
    rb: 'rb',
    pl: 'pl',
    pyz: 'pyz',
    exe: 'exe',
    dll: 'dll',

    // Database.
    sqlite2: 'sqlite2',
    sqlite3: 'sqlite3',

    // Calendar.
    ics: 'ics',
  };

  /**
   * Fallback icon for unknown extensions.
   *
   * @type {string}
   */
  const FALLBACK_ICON = 'application-octet-stream';

  /**
   * Resolves the base path to the file icons directory.
   *
   * @return {string}
   *   The base URL path to the icons directory.
   */
  function getIconBasePath() {
    const basePath = drupalSettings.path?.baseUrl || '/';
    const modulePath =
      drupalSettings.apex_display?.modulePath ||
      `${basePath}modules/contrib/apex/modules/apex_display`;
    return `${modulePath}/images/file`;
  }

  /**
   * APEX file extension behavior.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Detects file extensions and sets icon custom property.
   */
  Drupal.behaviors.apexDisplayFileExtensions = {
    attach(context) {
      const iconBase = getIconBasePath();

      once(
        'apex-display-file-ext',
        '.field--type-file span.file',
        context,
      ).forEach((span) => {
        const link = span.querySelector('a');
        if (!link) {
          return;
        }

        const href = link.getAttribute('href');
        if (!href) {
          return;
        }

        // Extract extension from URL, handling query strings and fragments.
        try {
          const url = new URL(href, window.location.origin);
          const parts = url.pathname.split('.');
          if (parts.length <= 1) {
            return;
          }

          const ext = parts.pop().toLowerCase();
          if (!ext || !/^[a-z0-9]+$/.test(ext)) {
            return;
          }

          // Add extension class.
          span.classList.add('apex-display-file');
          span.classList.add(`apex-display-file--${ext}`);

          // Set icon via CSS custom property.
          const iconFile = ICON_MAP[ext] || FALLBACK_ICON;
          span.style.setProperty(
            '--apex-file-icon',
            `url("${iconBase}/${iconFile}.svg")`,
          );
        } catch {
          // Invalid URL - skip silently.
        }
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      // Undo attach(): clearing the once marker alone would leave the classes
      // and inline icon on markup this behavior no longer owns.
      once
        .remove('apex-display-file-ext', '.field--type-file span.file', context)
        .forEach((span) => {
          // Match the extension modifier by prefix; re-parsing the href would
          // miss the class when the href has since changed.
          Array.from(span.classList)
            .filter((name) => name.startsWith('apex-display-file'))
            .forEach((name) => span.classList.remove(name));
          span.style.removeProperty('--apex-file-icon');
        });
    },
  };
})(Drupal, once, drupalSettings);
