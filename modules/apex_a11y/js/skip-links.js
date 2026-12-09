/**
 * @file
 * Enhanced skip link behavior for APEX accessibility.
 *
 * Provides smooth scrolling, programmatic focus management, and ARIA
 * live region announcements for skip link navigation. Improves mobile
 * screen reader (TalkBack) support.
 *
 * @copyright Copyright (c) 2025 Flash Web Center, LLC
 * @license   SPDX-License-Identifier: GPL-2.0-or-later
 */

((Drupal, once) => {
  /**
   * Human-readable labels for landmark sections.
   *
   * Maps target element IDs to translatable labels for screen reader
   * announcements when skip link navigation occurs.
   *
   * @type {Object<string, Function>}
   */
  const SECTION_LABELS = {
    'header-content': () => Drupal.t('Header'),
    'main-navigation-content': () => Drupal.t('Main navigation'),
    'main-content': () => Drupal.t('Content'),
    'footer-content': () => Drupal.t('Footer'),
  };

  /**
   * Gets a human-readable label for a section element.
   *
   * Priority order:
   * 1. aria-label attribute (most specific, already translatable)
   * 2. Predefined translatable label from SECTION_LABELS
   * 3. Formatted ID as fallback for custom sections
   * 4. Generic fallback
   *
   * @param {HTMLElement} element
   *   The target section element.
   *
   * @return {string}
   *   The human-readable label.
   */
  const getSectionLabel = (element) => {
    const ariaLabel = element.getAttribute('aria-label');
    if (ariaLabel) {
      return ariaLabel;
    }

    const id = element.getAttribute('id');
    if (id && Object.hasOwn(SECTION_LABELS, id)) {
      return SECTION_LABELS[id]();
    }

    if (id) {
      const cleanId = id.replace(/-content$/i, '').replace(/-/g, ' ');
      return cleanId.charAt(0).toUpperCase() + cleanId.slice(1);
    }

    return Drupal.t('Target section');
  };

  /**
   * Handles skip link click with enhanced screen reader support.
   *
   * @param {Event} event
   *   The click event.
   */
  const handleSkipLink = (event) => {
    const link = event.currentTarget;
    const targetId = link.getAttribute('href')?.replace('#', '');
    if (!targetId) {
      return;
    }

    const targetElement = document.getElementById(targetId);
    if (!targetElement) {
      return;
    }

    event.preventDefault();

    // Make the target element focusable if it is not already.
    // Using -1 allows programmatic focus without adding to tab order.
    if (!targetElement.hasAttribute('tabindex')) {
      targetElement.setAttribute('tabindex', '-1');
    }

    // Use scrollIntoView for better screen reader compatibility.
    // 'start' alignment works better with TalkBack than other options.
    targetElement.scrollIntoView({
      behavior: 'smooth',
      block: 'start',
    });

    // Small delay before focusing helps TalkBack register the target.
    // 100ms is enough for DOM/SR sync without noticeable UX delay.
    setTimeout(() => {
      targetElement.focus();

      const announcement = getSectionLabel(targetElement);

      // Create temporary live region for screen reader announcement.
      const liveRegion = document.createElement('div');
      liveRegion.setAttribute('role', 'status');
      liveRegion.setAttribute('aria-live', 'polite');
      liveRegion.className = 'visually-hidden';
      liveRegion.textContent = Drupal.t('Navigated to @section', {
        '@section': announcement,
      });
      document.body.appendChild(liveRegion);

      // Remove live region after announcement is read.
      setTimeout(() => {
        liveRegion.remove();
      }, 1000);
    }, 100);
  };

  /**
   * APEX skip links behavior.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches enhanced skip link handlers.
   */
  Drupal.behaviors.apexA11ySkipLinks = {
    attach(context) {
      once('apex-a11y-skip-links', '.apex-skip-link', context).forEach(
        (link) => {
          link.addEventListener('click', handleSkipLink);
        },
      );
    },

    detach(context, settings, trigger) {
      if (trigger !== 'unload') {
        return;
      }
      once
        .remove('apex-a11y-skip-links', '.apex-skip-link', context)
        .forEach((link) => {
          link.removeEventListener('click', handleSkipLink);
        });
    },
  };
})(Drupal, once);
