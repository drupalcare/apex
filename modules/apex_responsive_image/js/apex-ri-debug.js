/**
 * @file
 * Debug overlay for APEX Responsive Image.
 *
 * Shows the active image style, viewport width, and all srcset entries.
 * Polls currentSrc every 500ms to catch browser source swaps on resize.
 *
 * Enable: drush state:set apex_responsive_image.debug 1
 * Disable: drush state:del apex_responsive_image.debug
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Extracts the image style name from a Drupal image URL.
   *
   * @param {string} src
   *   The image URL.
   *
   * @return {string}
   *   The image style name or 'original'.
   */
  function getStyleName(src) {
    const match = src.match(/\/styles\/([^/]+)\//);
    return match ? match[1] : 'original';
  }

  /**
   * Parses srcset into an array of {url, width, style} objects.
   *
   * @param {string} srcset
   *   The srcset attribute value.
   *
   * @return {Array<{url: string, width: number, style: string}>}
   *   Parsed srcset entries sorted by width ascending.
   */
  function parseSrcset(srcset) {
    return srcset
      .split(',')
      .map((entry) => {
        const parts = entry.trim().split(/\s+/);
        const url = parts[0] || '';
        const width = parseInt(parts[1], 10) || 0;
        return { url, width, style: getStyleName(url) };
      })
      .sort((a, b) => a.width - b.width);
  }

  /**
   * Updates the debug overlay for an image.
   *
   * @param {HTMLImageElement} img
   *   The image element.
   * @param {HTMLElement} overlay
   *   The overlay element.
   * @param {Array<{url: string, width: number, style: string}>} entries
   *   Parsed srcset entries.
   */
  function updateOverlay(img, overlay, entries) {
    const vw = window.innerWidth;
    const dpr = window.devicePixelRatio || 1;
    const currentSrc = img.currentSrc || img.src;
    const currentStyle = getStyleName(currentSrc);

    const lines = [
      `Viewport: ${vw}px | DPR: ${dpr}x`,
      `Loaded:   ${currentStyle}`,
      `Status:   Browser will NOT download a smaller image on resize.`,
      `          Only loads larger when viewport grows past a threshold.`,
      `Tip:      Hard reload (Cmd+Shift+R) at each width to test.`,
      '',
    ];

    for (const entry of entries) {
      const isActive = entry.style === currentStyle;
      const marker = isActive ? '\u25B6 ' : '  ';
      const label = isActive
        ? `${entry.style} (${entry.width}w) \u2190 LOADED`
        : `${entry.style} (${entry.width}w)`;
      lines.push(`${marker}${label}`);
    }

    overlay.textContent = lines.join('\n');
  }

  /**
   * Wrappers positioned for an overlay, keyed by element.
   *
   * Two srcset images in one parent share a wrapper, so its own inline
   * position is saved by the first overlay and restored by the last.
   *
   * @type {WeakMap<HTMLElement, {position: string, count: number}>}
   */
  const positioned = new WeakMap();

  Drupal.behaviors.apexResponsiveImageDebug = {
    /** @type {Array<{img: HTMLImageElement, update: Function, intervalId: number, overlay: HTMLElement, wrapper: HTMLElement}>} */
    _tracked: [],

    attach(context) {
      const images = once('apex-ri-debug', 'img[srcset]', context);

      for (const img of images) {
        const wrapper = img.parentElement;
        if (!wrapper) {
          continue;
        }
        const held = positioned.get(wrapper);
        if (held) {
          held.count += 1;
        } else {
          positioned.set(wrapper, {
            position: wrapper.style.position,
            count: 1,
          });
          wrapper.style.position = 'relative';
        }

        const srcset = img.getAttribute('srcset') || '';
        const entries = parseSrcset(srcset);

        const overlay = document.createElement('pre');
        overlay.style.cssText = [
          'position:absolute',
          'top:8px',
          'left:8px',
          'margin:0',
          'background:rgba(0,0,0,.92)',
          'color:#0f0',
          'font:bold 11px/1.6 monospace',
          'padding:8px 12px',
          'border-radius:4px',
          'z-index:9999',
          'pointer-events:none',
          'white-space:pre',
        ].join(';');

        wrapper.appendChild(overlay);

        const update = () => updateOverlay(img, overlay, entries);

        // Poll currentSrc to catch browser source swaps.
        let lastSrc = '';
        const intervalId = setInterval(() => {
          const src = img.currentSrc || img.src;
          if (src !== lastSrc) {
            lastSrc = src;
            update();
          }
        }, 500);

        img.addEventListener('load', update);
        window.addEventListener('resize', update);

        this._tracked.push({
          img,
          update,
          intervalId,
          overlay,
          wrapper,
        });

        if (img.complete) {
          update();
        }
      }
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Release only images the context is or contains: core detaches Ajax,
      // BigPipe and dialog fragments with 'unload' too, and a fragment
      // without the image must leave its poll and resize listener running.
      this._tracked = this._tracked.filter((entry) => {
        const { img, update, intervalId, overlay, wrapper } = entry;
        if (context === img || context.contains(img)) {
          clearInterval(intervalId);
          img.removeEventListener('load', update);
          window.removeEventListener('resize', update);
          // The mark is released below, so a re-attach would stack a second
          // overlay on this one.
          overlay.remove();
          const held = positioned.get(wrapper);
          if (held) {
            held.count -= 1;
            if (held.count === 0) {
              wrapper.style.position = held.position;
              positioned.delete(wrapper);
            }
          }
          once.remove('apex-ri-debug', img);
          return false;
        }
        return true;
      });
    },
  };
})(Drupal, once);
