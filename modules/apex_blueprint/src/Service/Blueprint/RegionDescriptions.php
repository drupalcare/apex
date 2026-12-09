<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * The teaching prose for each region, which exists nowhere else.
 *
 * Moved verbatim from `BlueprintRenderer::prose()` (2026-10-04) so the admin
 * blueprint and the public blueprint page read one copy. Region ids, labels
 * and selectors are not here: they belong to `apex.regions.yml` through
 * `RegionsProviderInterface`.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionDescriptions implements RegionDescriptionsInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function getDescriptions(): array {
    return [
      'overlay_login' => [
        'purpose' => $this->t('User authentication, member areas, subscription forms'),
        'examples' => $this->t('Modal login, registration forms, social media login'),
      ],
      'overlay_search' => [
        'purpose' => $this->t('Always-accessible search, e-commerce product search'),
        'examples' => $this->t('Floating search bar, autocomplete search, filter options'),
      ],
      'highlight' => [
        'purpose' => $this->t('Hero sections, special announcements, promotional banners'),
        'examples' => $this->t('Seasonal promotions, breaking news, welcome messages'),
      ],
      'nav_offcanvas' => [
        'purpose' => $this->t('Mobile-friendly navigation, off-canvas menus'),
        'examples' => $this->t('Hamburger menu, category navigation, user account links'),
      ],
      'header' => [
        'purpose' => $this->t('Logo placement, contact info, social media icons'),
        'examples' => $this->t('Company branding, phone numbers, follow-us links'),
      ],
      'nav_primary' => [
        'purpose' => $this->t('Main site navigation, mega menus, dropdown categories'),
        'examples' => $this->t('Horizontal nav bar, multi-level menus, call-to-action buttons'),
      ],
      'hero' => [
        'purpose' => $this->t('Hero content, value propositions, mission statements'),
        'examples' => $this->t('Company intro, featured services, headline statements'),
      ],
      'top_first' => [
        'purpose' => $this->t('Key metrics, testimonials'),
        'examples' => $this->t('Client counts, a featured review'),
      ],
      'top_second' => [
        'purpose' => $this->t('Service highlights, features'),
        'examples' => $this->t('Support hours, key benefits'),
      ],
      'top_third' => [
        'purpose' => $this->t('Call-to-action, special offers'),
        'examples' => $this->t('Get-started prompts, discount banners'),
      ],
      'messages' => [
        'purpose' => $this->t('User feedback, form confirmations, error notifications'),
        'examples' => $this->t('Save confirmations, login errors, update notices'),
      ],
      'title' => [
        'purpose' => $this->t('SEO-friendly headings, page identification'),
        'examples' => $this->t('Page titles such as About Us or Our Services'),
      ],
      'breadcrumb' => [
        'purpose' => $this->t('User orientation, SEO, site hierarchy'),
        'examples' => $this->t('A navigation trail from the front page to the current page'),
      ],
      'content_above' => [
        'purpose' => $this->t('Content above the main content area but below the breadcrumb'),
        'examples' => $this->t('Featured content, promotional banners, intro blocks, lead text'),
      ],
      'sidebar_first' => [
        'purpose' => $this->t('Secondary navigation, widgets, ads'),
        'examples' => $this->t('Category filters, recent posts, newsletter signup'),
      ],
      'content' => [
        'purpose' => $this->t('Your primary content, articles, products'),
        'examples' => $this->t('Blog posts, product listings, page content'),
      ],
      'sidebar_second' => [
        'purpose' => $this->t('Related content, social feeds, promotions'),
        'examples' => $this->t('Related items, social feeds, special offers'),
      ],
      'content_below' => [
        'purpose' => $this->t('Content below the main content area but above the bottom container'),
        'examples' => $this->t('Related posts, call-to-action, author bio, comments section'),
      ],
      'bottom_first' => [
        'purpose' => $this->t('Company info, contact details'),
        'examples' => $this->t('Office locations, business hours'),
      ],
      'bottom_second' => [
        'purpose' => $this->t('Quick links, resources'),
        'examples' => $this->t('Useful links, download center'),
      ],
      'bottom_third' => [
        'purpose' => $this->t('Support info, help center'),
        'examples' => $this->t('FAQ links, support tickets'),
      ],
      'bottom_fourth' => [
        'purpose' => $this->t('News, updates, blog feed'),
        'examples' => $this->t('Latest articles, company news'),
      ],
      'footer_first' => [
        'purpose' => $this->t('Essential links, legal pages'),
        'examples' => $this->t('Privacy policy, terms of service'),
      ],
      'footer_second' => [
        'purpose' => $this->t('Contact forms, newsletters'),
        'examples' => $this->t('Newsletter signup, contact details'),
      ],
      'footer_third' => [
        'purpose' => $this->t('Social media, location info'),
        'examples' => $this->t('Social icons, office addresses'),
      ],
      'nav_footer' => [
        'purpose' => $this->t('Secondary navigation, sitemap links'),
        'examples' => $this->t('Quick links, footer navigation, accessibility links'),
      ],
      'copyright' => [
        'purpose' => $this->t('Legal information, theme credits'),
        'examples' => $this->t('Copyright line, powered-by credit'),
      ],
      'top_container' => [
        'purpose' => $this->t('Three-column band directly below the header'),
        'examples' => $this->t('Metrics strip, feature highlights, promotional row'),
      ],
      'main_container' => [
        'purpose' => $this->t('The main content area and its two optional sidebars'),
        'examples' => $this->t('Article with a sidebar, a full-width landing page'),
      ],
      'bottom_container' => [
        'purpose' => $this->t('Four-column band above the footer'),
        'examples' => $this->t('Contact details, quick links, support, news'),
      ],
      'footer_container' => [
        'purpose' => $this->t('Three-column footer band'),
        'examples' => $this->t('Legal links, newsletter signup, social icons'),
      ],
    ];
  }

}
