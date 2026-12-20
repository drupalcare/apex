/**
 * hover-check.js — finds hover and focus states with too little contrast.
 *
 * THE ONE COPY lives in apex_schemes (js/hover-check.js), which ships it for
 * its "Check the active scheme" page. The repo's company tool
 * tools/hover-check/ links to this file (its gate, runner, self-test and
 * generated bookmarklet), as does apex_sites tools/mockups; never edit a
 * copy.
 *
 * Owner 2026-10-24: "we must have some kind tools to catch these mistakes for
 * hover". A real :hover cannot be forced from script, so every same-origin CSS
 * rule whose selector holds :hover or :focus-visible is copied with that
 * pseudo-class replaced by the class .qa-hov, inside the same @layer and
 * @media as the original. Then, for each visible link and button, .qa-hov is
 * put on the element and its ancestors (hover applies to ancestors too), and
 * the label, the icon and the background are measured. Icons: inline SVG by
 * the color its shapes paint (stroke or fill), mask icons (on the element or
 * its ::before/::after) by their background-color.
 *
 * Usage (in the page, or through hover-check.html which loads a page in an
 * iframe): `await qaHoverCheck()` returns {checked, failures:[...]}.
 * A failure: label below 4.5:1 (3:1 when the control has no text, i.e. an
 * icon), or an icon below 3:1, against the effective background in the hover
 * state. `footerBgChanges` lists footer menu links whose background changes on
 * hover (owner rule: footer menus hover on the text only).
 *
 * Limits (said plainly): background images and gradients are not read (the
 * nearest solid background color is used); cross-origin style sheets are
 * skipped; :hover written on an ancestor of a different branch than the
 * element's own ancestors is not simulated.
 */
(function () {
  // rgb()/rgba() give 0-255 channels; color(srgb r g b / a), which
  // color-mix() computes to, gives 0-1 channels. Both normalized to 0-255.
  function channels(c) {
    const m = (c.match(/[\d.]+/g) || []).map(Number);
    if (c.startsWith('color(')) {
      return m.map((v, i) => (i < 3 ? v * 255 : v));
    }
    return m;
  }
  function lum(c) {
    const m = channels(c);
    if (m.length < 3) {
      return null;
    }
    const f = (channel) => {
      const v = channel / 255;
      return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * f(m[0]) + 0.7152 * f(m[1]) + 0.0722 * f(m[2]);
  }
  function alpha(c) {
    const m = channels(c);
    return m.length > 3 ? m[3] : 1;
  }
  function ratio(a, b) {
    const x = lum(a);
    const y = lum(b);
    if (x === null || y === null) {
      return null;
    }
    return (
      Math.round(((Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)) * 100) /
      100
    );
  }
  function effectiveBg(el, win) {
    for (let e = el; e && e.nodeType === 1; e = e.parentElement) {
      const bg = win.getComputedStyle(e).backgroundColor;
      if (bg && alpha(bg) > 0.5) {
        return bg;
      }
    }
    return 'rgb(255, 255, 255)';
  }

  // The color an icon is actually painted in. Covers: inline SVG (the first
  // shape that paints: its stroke if it has one, else its fill), mask icons
  // (an element or a ::before/::after with mask-image paints its
  // background-color), and font/currentColor icons (color).
  function paintOf(c) {
    return c && c !== 'none' && !c.startsWith('url') && alpha(c) > 0 ? c : null;
  }
  function iconColourOf(el, win) {
    const svg = el.querySelector('svg');
    if (svg) {
      for (const shape of svg.querySelectorAll(
        'path, circle, rect, line, polyline, polygon, ellipse, use, text',
      )) {
        const ss = win.getComputedStyle(shape);
        if (ss.display === 'none' || ss.visibility === 'hidden') {
          continue;
        }
        const c =
          paintOf(ss.stroke) && parseFloat(ss.strokeWidth) > 0
            ? ss.stroke
            : paintOf(ss.fill);
        if (c) {
          return { colour: c, host: svg.parentElement || el };
        }
      }
    }
    const cands = [
      el,
      ...el.querySelectorAll(
        '.apex-icon, [class*="__icon"], [class*="-icon"], i, span',
      ),
    ].slice(0, 12);
    for (const e of cands) {
      for (const ps of [null, '::before', '::after']) {
        const s = win.getComputedStyle(e, ps);
        if (ps && (s.content === 'none' || s.content === 'normal')) {
          continue;
        }
        const masked =
          (s.maskImage && s.maskImage !== 'none') ||
          (s.webkitMaskImage && s.webkitMaskImage !== 'none');
        // A masked element paints its own background-color, so its ground is
        // its parent's; a masked pseudo-element sits on the element itself.
        if (masked && paintOf(s.backgroundColor)) {
          return {
            colour: s.backgroundColor,
            host: ps ? e : e.parentElement || e,
          };
        }
      }
    }
    return null;
  }

  function cloneHoverRules(doc) {
    const out = [];
    const walk = (rules, wrap) => {
      for (const r of rules) {
        if (r.selectorText !== undefined) {
          if (/:hover|:focus-visible|:focus-within/.test(r.selectorText)) {
            const sel = r.selectorText.replace(
              /:hover|:focus-visible|:focus-within/g,
              '.qa-hov',
            );
            out.push(
              wrap.reduce(
                (inner, w) => `${w}{${inner}}`,
                `${sel}{${r.style.cssText}}`,
              ),
            );
          }
        } else if (r.cssRules) {
          let w = null;
          if (r.constructor.name === 'CSSLayerBlockRule') {
            w = `@layer ${r.name}`;
          } else if (r.media) {
            w = `@media ${r.media.mediaText}`;
          } else if (r.conditionText) {
            w = `@supports ${r.conditionText}`;
          }
          walk(r.cssRules, w ? [w, ...wrap] : wrap);
        }
      }
    };
    for (const sh of doc.styleSheets) {
      let rules;
      try {
        rules = sh.cssRules;
      } catch (e) {
        continue;
      }
      walk(rules, []);
    }
    return out;
  }

  async function qaHoverCheck(doc = document, opts = {}) {
    const win = doc.defaultView;
    const style = doc.createElement('style');
    style.id = 'qa-hover-clones';
    style.textContent = cloneHoverRules(doc).join('\n');
    doc.head.appendChild(style);
    // Freeze transitions so the measured color is the end state.
    const still = doc.createElement('style');
    still.textContent =
      '*,*::before,*::after{transition:none!important;animation:none!important}';
    doc.head.appendChild(still);

    const sel =
      opts.selector ||
      'a[href], button, [role="button"], summary, input[type="submit"], input[type="button"]';
    const items = [...doc.querySelectorAll(sel)].filter((e) => {
      if (
        e.closest(
          '.contextual, #toolbar-administration, .gin-toolbar, [data-drupal-messages]',
        )
      ) {
        return false;
      }
      const r = e.getBoundingClientRect();
      const s = win.getComputedStyle(e);
      return (
        r.width > 2 &&
        r.height > 2 &&
        s.visibility !== 'hidden' &&
        s.display !== 'none' &&
        e.offsetParent !== null
      );
    });
    const failures = [];
    const footerBgChanges = [];
    for (const el of items) {
      const before = win.getComputedStyle(el).backgroundColor;
      const chain = [];
      for (let e = el; e && e.nodeType === 1; e = e.parentElement) {
        e.classList.add('qa-hov');
        chain.push(e);
      }
      const s = win.getComputedStyle(el);
      // Computed styles are live: copy what is needed before the class comes off.
      const hoverColour = s.color;
      const hoverFont = { size: s.fontSize, weight: s.fontWeight };
      const bg = effectiveBg(el, win);
      const text = (el.innerText || '').trim();
      const label = text ? ratio(hoverColour, bg) : null;
      const ic = iconColourOf(el, win);
      const iconColour = ic ? ic.colour : null;
      const iconRatio = ic
        ? ratio(iconColour, effectiveBg(ic.host, win))
        : null;
      const after = s.backgroundColor;
      chain.forEach((e) => e.classList.remove('qa-hov'));

      const where = (el.closest('[id]') || {}).id || '';
      const name = (
        text ||
        el.getAttribute('aria-label') ||
        el.title ||
        el.className.toString()
      ).slice(0, 50);
      // WCAG 1.4.3: large text (>= 24px, or >= 18.66px bold) needs 3:1.
      const fs = parseFloat(hoverFont.size) || 16;
      const fw = parseInt(hoverFont.weight, 10) || 400;
      const large = fs >= 24 || (fs >= 18.66 && fw >= 700);
      const need = text && !large ? 4.5 : 3;
      if (
        (label !== null && label < need) ||
        (iconRatio !== null && iconRatio < 3)
      ) {
        failures.push({
          where,
          name,
          hoverBg: bg,
          label: label === null ? null : `${hoverColour} ${label}:1`,
          icon: iconRatio === null ? null : `${iconColour} ${iconRatio}:1`,
        });
      }
      if (
        el.closest(
          '.apex-footer, .apex-nav-footer, .apex-copyright, .apex-bottom',
        ) &&
        el.closest('nav') &&
        before !== after &&
        alpha(after) > 0
      ) {
        footerBgChanges.push({ where, name, before, after });
      }
    }
    style.remove();
    still.remove();
    return {
      url: doc.location.pathname,
      checked: items.length,
      failures,
      footerBgChanges,
    };
  }

  // A small fixed panel listing the failures (used by the bookmarklet, which
  // runs on any site). It is a QA overlay on the tester's own screen, not
  // site styling.
  function qaHoverReport(res) {
    const old = document.getElementById('qa-hover-panel');
    if (old) {
      old.remove();
    }
    const p = document.createElement('div');
    p.id = 'qa-hover-panel';
    p.setAttribute('role', 'dialog');
    p.setAttribute('aria-label', 'Hover check results');
    p.style.cssText =
      'position:fixed;z-index:2147483647;inset-block-start:12px;inset-inline-end:12px;max-inline-size:min(720px,95vw);max-block-size:80vh;overflow:auto;background:#fff;color:#052853;border:2px solid #052853;border-radius:6px;padding:12px;font:13px/1.4 system-ui,sans-serif;box-shadow:0 8px 24px rgb(0 0 0/.3)';
    const esc = (t) =>
      String(t).replace(
        /[&<>"]/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c],
      );
    const head = `<strong>Hover check</strong> \u2014 ${res.checked} checked \u2014 ${res.failures.length ? `<b style="color:#b00020">${res.failures.length} fail</b>` : '<b style="color:#157784">0 fail</b>'}${res.footerBgChanges.length ? ` \u2014 <b style="color:#b00020">${res.footerBgChanges.length} footer bg change</b>` : ''} <button type="button" style="float:right">Close</button>`;
    const rows = res.failures
      .map(
        (x) =>
          `<tr><td>${esc(x.where)}</td><td>${esc(x.name)}</td><td>${esc(x.hoverBg)}</td><td>${esc(x.label || '')}</td><td>${esc(x.icon || '')}</td></tr>`,
      )
      .join('');
    p.innerHTML =
      head +
      (rows
        ? `<table style="border-collapse:collapse;margin-top:8px"><tr><th>Region</th><th>Control</th><th>Hover bg</th><th>Label</th><th>Icon</th></tr>${rows}</table>`
        : '');
    p.querySelectorAll('td,th').forEach((c) => {
      c.style.cssText =
        'border:1px solid #ccd;padding:2px 6px;text-align:start;vertical-align:top';
    });
    p.querySelector('button').addEventListener('click', () => p.remove());
    document.body.appendChild(p);
    // eslint-disable-next-line no-console
    console.table(res.failures);
    return res;
  }

  window.qaHoverCheck = qaHoverCheck;
  window.qaHoverReport = qaHoverReport;
})();
