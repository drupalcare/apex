/**
 * @file
 * APEX Performance - Embed Facade.
 *
 * Replaces heavy third-party iframes (YouTube, Vimeo) with lightweight
 * placeholders. Clicking the facade loads the actual iframe, saving
 * 600KB+ per embed on initial page load.
 *
 * Supports both direct embeds (youtube.com/embed/ID) and Drupal's
 * oEmbed proxy pattern (/media/oembed?url=https://youtube.com/watch?v=ID).
 *
 * Configuration is read from drupalSettings.apexPerformance.embedFacades:
 *   - youtube: {boolean} Enable YouTube facade.
 *   - vimeo: {boolean} Enable Vimeo facade.
 *   - customSelector: {string} CSS selector for additional iframes.
 *   - display: {string} 'thumbnail', 'thumbnail_logo', 'logo', or 'play'.
 *   - playStyle: {string} 'provider' for branded icons, 'minimal' for neutral.
 *   - logoUrl: {string} Site logo URL (present when display includes logo).
 *
 * Vimeo never gets a real thumbnail: unlike YouTube's static, ID-derived
 * CDN URL, Vimeo's is only revealed by an oEmbed/API request, which this
 * facade exists to avoid. In thumbnail display modes Vimeo falls back to the
 * CSS provider-tinted gradient and branded play button.
 *
 * @package Drupal\apex_performance
 *
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, drupalSettings, once) => {
  /**
   * Inline SVG play button icons by provider.
   *
   * Inline SVG: no HTTP requests, resolution-independent.
   *
   * @type {Object<string, string>}
   */
  const PLAY_ICONS = {
    youtube:
      '<svg viewBox="0 0 68 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M66.52 7.74c-.78-2.93-2.49-5.41-5.42-6.19C55.79.13 34 0 34 0S12.21.13 6.9 1.55c-2.93.78-4.63 3.26-5.42 6.19C.06 13.05 0 24 0 24s.06 10.95 1.48 16.26c.78 2.93 2.49 5.41 5.42 6.19C12.21 47.87 34 48 34 48s21.79-.13 27.1-1.55c2.93-.78 4.64-3.26 5.42-6.19C67.94 34.95 68 24 68 24s-.06-10.95-1.48-16.26z" fill="#f00"/><path d="M45 24L27 14v20" fill="#fff"/></svg>',
    vimeo:
      '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><circle cx="32" cy="32" r="32" fill="#00adef"/><path d="M42 32L26 22v20" fill="#fff"/></svg>',
    minimal:
      '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><circle cx="32" cy="32" r="30" fill="rgba(0,0,0,.65)" stroke="#fff" stroke-width="2"/><path d="M42 32L26 22v20" fill="#fff"/></svg>',
  };

  /**
   * Extracts YouTube video ID from a URL string.
   *
   * Matches both direct embed URLs and watch URLs (from oEmbed proxy).
   *   - youtube.com/embed/ID
   *   - youtube.com/watch?v=ID
   *   - youtu.be/ID
   *
   * @param {string} url
   *   The URL to extract from.
   *
   * @return {string|null}
   *   The video ID or null if not a YouTube URL.
   */
  const getYouTubeId = (url) => {
    const patterns = [
      /youtube\.com\/embed\/([a-zA-Z0-9_-]+)/,
      /youtube\.com\/watch\?v[=]([a-zA-Z0-9_-]+)/,
      /youtube\.com%2Fwatch%3Fv%3D([a-zA-Z0-9_-]+)/i,
      /youtu\.be\/([a-zA-Z0-9_-]+)/,
    ];
    for (const pattern of patterns) {
      const match = url.match(pattern);
      if (match) {
        return match[1];
      }
    }
    return null;
  };

  /**
   * Extracts Vimeo video ID from a URL string.
   *
   * Matches both direct player URLs and standard URLs (from oEmbed proxy).
   *   - player.vimeo.com/video/ID
   *   - vimeo.com/ID
   *
   * @param {string} url
   *   The URL to extract from.
   *
   * @return {string|null}
   *   The video ID or null if not a Vimeo URL.
   */
  const getVimeoId = (url) => {
    const patterns = [
      /player\.vimeo\.com\/video\/(\d+)/,
      /vimeo\.com\/(\d+)/,
      /vimeo\.com%2F(\d+)/i,
    ];
    for (const pattern of patterns) {
      const match = url.match(pattern);
      if (match) {
        return match[1];
      }
    }
    return null;
  };

  /**
   * Resolves the effective URL from an iframe src.
   *
   * Drupal's media module uses an oEmbed proxy: the iframe src points to
   * /media/oembed?url=ENCODED_URL. This function extracts the original
   * video URL from the proxy query parameter when present.
   *
   * @param {string} src
   *   The iframe src attribute value.
   *
   * @return {string}
   *   The effective URL to match against video patterns.
   */
  const resolveEffectiveUrl = (src) => {
    if (src.includes('/media/oembed')) {
      try {
        const parsed = new URL(src, window.location.origin);
        const originalUrl = parsed.searchParams.get('url');
        if (originalUrl) {
          return originalUrl;
        }
      } catch (e) {
        // Malformed URL, fall through to return raw src.
      }
    }
    return src;
  };

  /**
   * Builds a direct embed URL with autoplay for a video provider.
   *
   * For YouTube and Vimeo, returns a direct embed URL that bypasses
   * Drupal's oEmbed proxy. This avoids the hash validation issue and
   * enables autoplay on first click.
   *
   * @param {string} provider
   *   The provider name: 'youtube', 'vimeo', or 'unknown'.
   * @param {string} videoId
   *   The extracted video ID.
   *
   * @return {string|null}
   *   A direct embed URL with autoplay, or null if unknown provider.
   */
  const buildDirectEmbedUrl = (provider, videoId) => {
    if (provider === 'youtube' && videoId) {
      return `https://www.youtube.com/embed/${videoId}?autoplay=1&rel=0`;
    }
    if (provider === 'vimeo' && videoId) {
      return `https://player.vimeo.com/video/${videoId}?autoplay=1`;
    }
    return null;
  };

  /**
   * Creates a facade element for an iframe.
   *
   * When clicked, the facade replaces the original iframe src with a
   * direct embed URL that includes autoplay. For Drupal oEmbed proxy
   * iframes, this bypasses the hash-protected proxy URL entirely.
   *
   * @param {HTMLIFrameElement} iframe
   *   The original iframe element.
   * @param {string} thumbnailUrl
   *   URL for the thumbnail image.
   * @param {string} title
   *   Accessible title for the facade.
   * @param {string} provider
   *   The video provider: 'youtube', 'vimeo', or 'custom'.
   * @param {string|null} videoId
   *   The extracted video ID, or null for custom embeds.
   *
   * @return {HTMLElement}
   *   The facade element.
   */
  const createFacade = (iframe, thumbnailUrl, title, provider, videoId) => {
    const facade = document.createElement('div');
    facade.className = `apex-performance-facade apex-performance-facade--${provider}`;
    facade.setAttribute('role', 'button');
    facade.setAttribute('tabindex', '0');
    facade.setAttribute(
      'aria-label',
      Drupal.t('Play @title', { '@title': title }),
    );

    // Read the iframe's width/height attributes to preserve the original
    // aspect ratio. Falls back to 16/9 via CSS if attributes are missing.
    const iframeWidth = parseInt(iframe.getAttribute('width'), 10);
    const iframeHeight = parseInt(iframe.getAttribute('height'), 10);
    if (iframeWidth > 0 && iframeHeight > 0) {
      facade.style.aspectRatio = `${iframeWidth} / ${iframeHeight}`;
    }

    // Display mode determines the facade visual:
    //   'thumbnail'      - video thumbnail from the provider.
    //   'thumbnail_logo' - video thumbnail + site logo badge.
    //   'logo'           - site logo on dark background.
    //   'play'           - play button only, zero external requests.
    const facadeConfig = drupalSettings?.apexPerformance?.embedFacades ?? {};
    const displayMode = facadeConfig.display || 'thumbnail';
    const showThumbnail =
      displayMode === 'thumbnail' || displayMode === 'thumbnail_logo';
    const showLogo =
      (displayMode === 'logo' || displayMode === 'thumbnail_logo') &&
      facadeConfig.logoUrl;

    if (showThumbnail && thumbnailUrl) {
      const thumbnail = document.createElement('img');
      thumbnail.className = 'apex-performance-facade__thumbnail';
      thumbnail.src = thumbnailUrl;
      thumbnail.alt = '';
      thumbnail.loading = 'lazy';

      // YouTube maxresdefault (1280x720, 16:9) is not always available.
      // Fall back to mqdefault (320x180, 16:9) which is always available
      // for valid videos. If both fail (deleted video, bad ID), remove
      // the img entirely so the facade shows just the play button.
      if (provider === 'youtube' && thumbnailUrl.includes('maxresdefault')) {
        thumbnail.addEventListener(
          'error',
          () => {
            const fallbackUrl = thumbnailUrl.replace(
              'maxresdefault',
              'mqdefault',
            );
            thumbnail.addEventListener(
              'error',
              () => {
                thumbnail.remove();
              },
              { once: true },
            );
            thumbnail.src = fallbackUrl;
          },
          { once: true },
        );
      }

      facade.appendChild(thumbnail);
    }

    if (showLogo) {
      const logo = document.createElement('img');
      logo.className = 'apex-performance-facade__logo';
      logo.src = facadeConfig.logoUrl;
      logo.alt = '';
      logo.loading = 'lazy';
      facade.appendChild(logo);
    }

    // Select the SVG icon based on play style setting and provider.
    // 'provider' style uses branded icons; 'minimal' uses a neutral icon.
    const playStyle = facadeConfig.playStyle || 'provider';
    const iconKey = playStyle === 'minimal' ? 'minimal' : provider;
    const svgMarkup = PLAY_ICONS[iconKey] || PLAY_ICONS.minimal;

    const play = document.createElement('div');
    play.className = 'apex-performance-facade__play';
    play.innerHTML = svgMarkup;
    facade.appendChild(play);

    // Store the original src before hiding. Needed for custom embeds
    // where we cannot build a direct URL and must reload the original.
    const originalSrc = iframe.getAttribute('src') ?? '';

    // Stop the hidden iframe loading the provider's player. Hiding it only
    // with CSS still downloads everything the facade exists to defer;
    // loadIframe() below restores the real URL on click.
    iframe.setAttribute('src', 'about:blank');

    const loadIframe = () => {
      // Make the iframe fill its container (override Drupal's tiny defaults).
      iframe.classList.add('apex-performance-facade--expanded');
      iframe.removeAttribute('width');
      iframe.removeAttribute('height');
      iframe.setAttribute('allow', 'autoplay; encrypted-media');

      // Carry the original aspect ratio to the expanded iframe so it
      // matches the facade dimensions exactly (no layout shift).
      if (iframeWidth > 0 && iframeHeight > 0) {
        iframe.style.aspectRatio = `${iframeWidth} / ${iframeHeight}`;
      }

      // For known providers, replace src with a direct embed URL that
      // autoplays. This bypasses Drupal's oEmbed proxy (whose hash
      // cannot be modified) and gives a single-click play experience.
      // For custom/unknown providers, re-set the original src to force
      // the browser to load the iframe content that was hidden.
      const directUrl = buildDirectEmbedUrl(provider, videoId);
      iframe.setAttribute('src', directUrl || originalSrc);

      // Ensure the parent is a positioning context so the facade can
      // overlay the iframe during the fade-out transition.
      const parent = iframe.parentNode;
      if (window.getComputedStyle(parent).position === 'static') {
        parent.style.position = 'relative';
      }

      // Show iframe behind the facade.
      iframe.classList.remove('apex-performance-facade--active');

      // Disable further clicks while transitioning.
      facade.classList.add('apex-performance-facade--leaving');

      const removeFacade = () => {
        if (facade.parentNode) {
          facade.remove();
        }
      };

      // When iframe content loads, fade out the facade to reveal the
      // playing video. This avoids the jarring flash of an empty space.
      iframe.addEventListener(
        'load',
        () => {
          requestAnimationFrame(() => {
            facade.classList.add('apex-performance-facade--fade-out');
            facade.addEventListener('transitionend', removeFacade, {
              once: true,
            });
            // Safety: remove if transitionend does not fire.
            setTimeout(removeFacade, 400);
          });
        },
        { once: true },
      );

      // Fallback: if iframe load never fires (blocked, network error),
      // remove facade after a generous timeout.
      setTimeout(removeFacade, 5000);
    };

    facade.addEventListener('click', loadIframe);
    facade.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        loadIframe();
      }
    });

    return facade;
  };

  /**
   * APEX Performance embed facade behavior.
   *
   * @namespace Drupal.behaviors.apexPerformanceEmbedFacade
   *
   * @prop {Function} attach
   *   Replaces matching iframes with facades.
   * @prop {Function} detach
   *   Restores original iframes on detach.
   */
  Drupal.behaviors.apexPerformanceEmbedFacade = {
    attach(context) {
      const config = drupalSettings?.apexPerformance?.embedFacades ?? {};
      const selectors = [];

      if (config.youtube) {
        selectors.push(
          'iframe[src*="youtube.com/embed"]',
          'iframe.media-oembed-content[src*="/media/oembed"]',
        );
      }
      if (config.vimeo) {
        selectors.push(
          'iframe[src*="player.vimeo.com"]',
          'iframe.media-oembed-content[src*="/media/oembed"]',
        );
      }
      if (config.customSelector) {
        // The selector is admin-typed. An invalid one would make the joined
        // selector below throw and disable every facade, so it is checked on
        // its own first and skipped, loudly, when the browser rejects it.
        try {
          document
            .createDocumentFragment()
            .querySelector(config.customSelector);
          selectors.push(config.customSelector);
        } catch (err) {
          // eslint-disable-next-line no-console
          console.warn(
            `APEX Performance: ignoring invalid custom embed selector "${config.customSelector}".`,
            err,
          );
        }
      }

      if (selectors.length === 0) {
        return;
      }

      // Deduplicate selectors (oEmbed selector may appear twice).
      const uniqueSelectors = [...new Set(selectors)];
      const iframes = once(
        'apex-performance-embed-facade',
        uniqueSelectors.join(', '),
        context,
      );

      iframes.forEach((iframe) => {
        const src = iframe.getAttribute('src') ?? '';
        const effectiveUrl = resolveEffectiveUrl(src);
        const youtubeId = getYouTubeId(effectiveUrl);
        const vimeoId = getVimeoId(effectiveUrl);
        let facade = null;

        if (youtubeId && config.youtube) {
          facade = createFacade(
            iframe,
            `https://img.youtube.com/vi/${youtubeId}/maxresdefault.jpg`,
            iframe.getAttribute('title') ?? 'video',
            'youtube',
            youtubeId,
          );
        } else if (vimeoId && config.vimeo) {
          // No thumbnail URL (see file docblock); the empty string is the
          // "no thumbnail" sentinel and skips the <img>.
          facade = createFacade(
            iframe,
            '',
            iframe.getAttribute('title') ?? 'video',
            'vimeo',
            vimeoId,
          );
        } else if (
          config.customSelector &&
          iframe.matches(config.customSelector)
        ) {
          facade = createFacade(
            iframe,
            '',
            iframe.getAttribute('title') ?? 'embedded content',
            'custom',
            null,
          );
        }

        if (facade) {
          iframe.classList.add('apex-performance-facade--active');
          iframe.parentNode.insertBefore(facade, iframe);
        }
      });
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }

      // Release once() registrations so facades can re-attach if needed.
      const iframes = once.remove(
        'apex-performance-embed-facade',
        'iframe',
        context,
      );

      iframes.forEach((iframe) => {
        iframe.classList.remove('apex-performance-facade--active');
        iframe.classList.remove('apex-performance-facade--expanded');
        iframe.style.removeProperty('aspect-ratio');
      });

      const facades = context.querySelectorAll('.apex-performance-facade');
      facades.forEach((facade) => {
        facade.remove();
      });
    },
  };
})(Drupal, drupalSettings, once);
