<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Render;

use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\NestedArray;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\EventSubscriber\MainContentViewSubscriber;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Renders the settings rail and marks the one section that is open.
 *
 * Runs as a #pre_render callback on the finished theme settings form, so the
 * first frame the browser paints is already the two-column page. It works on
 * the rendered copy only: it adds markup and attributes, never a form element,
 * so no submitted value and no saved setting can change.
 *
 * The open section is the first one holding a validation error, then the one
 * named in the address (?section=KEY), then the first in the rail.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SettingsRail implements TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * The query parameter that names the open section.
   */
  public const QUERY_KEY = 'section';

  /**
   * Constructs a SettingsRail object.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

  /**
   * Pre-render callback: adds the rail and opens one section.
   *
   * @param array<string, mixed> $form
   *   The built theme settings form.
   *
   * @return array<string, mixed>
   *   The form with the rail in front.
   */
  public function preRender(array $form): array {
    $sections = [];
    $this->collect($form, [], $sections);
    if ($sections === []) {
      return $form;
    }

    $groups = $this->group($sections);
    $open = $this->openSection($sections, $groups);
    $title = '';
    foreach ($groups as &$group) {
      foreach ($group['links'] as &$link) {
        $link['current'] = $link['key'] === $open;
        if ($link['current']) {
          $title = $link['title'];
        }
      }
      unset($link);
    }
    unset($group);

    $parents = $sections[$open]['parents'];
    if (NestedArray::getValue($form, [...$parents, '#type']) === 'inline_template') {
      NestedArray::setValue($form, [...$parents, '#context', 'current'], TRUE);
    }
    else {
      NestedArray::setValue($form, [...$parents, '#attributes', 'data-apex-current'], '');
    }

    if ($sections[$open]['error']) {
      // The address still names the section that was open before the failed
      // save; the next save has to return to the one being corrected.
      $query = [self::QUERY_KEY => $open] + ($this->requestStack->getCurrentRequest()?->query->all() ?? []);
      unset($query[FormBuilderInterface::AJAX_FORM_REQUEST], $query[MainContentViewSubscriber::WRAPPER_FORMAT]);
      $form['#action'] = '?' . UrlHelper::buildQuery($query);
    }

    $form['#attributes']['class'][] = 'apex-settings--rail';
    $form['#cache']['contexts'][] = 'url.query_args:' . self::QUERY_KEY;

    // First by position and by weight: the form may be sorted already.
    return ['apex_settings_rail' => $this->build($groups, $title)] + $form;
  }

  /**
   * Collects the top-level sections in the order they are printed.
   *
   * @param array<string, mixed> $element
   *   The form, or a container in it.
   * @param string[] $parents
   *   The keys leading to $element.
   * @param array<string, array{title: string, error: bool, parents: string[]}> $sections
   *   The sections found so far, by section key.
   */
  private function collect(array $element, array $parents, array &$sections): void {
    foreach (Element::children($element, TRUE) as $key) {
      $child = $element[$key];
      if (!is_array($child) || !Element::isVisibleElement($child)) {
        continue;
      }
      $path = [...$parents, (string) $key];
      $section = $child['#attributes']['data-apex-section'] ?? NULL;
      $title = $child['#title'] ?? '';
      if ($section === NULL && $key === 'apex_status_dashboard' && ($child['#type'] ?? '') === 'inline_template') {
        $section = $key;
        $title = $child['#context']['title'] ?? '';
      }
      if ($section !== NULL) {
        $sections[(string) $section] = [
          'title' => trim(PlainTextOutput::renderFromHtml($title)),
          'error' => !empty($child['#errors']) || !empty($child['#children_errors']),
          'parents' => $path,
        ];
      }
      elseif ($key === 'apex_settings') {
        $this->collect($child, $path, $sections);
      }
    }
  }

  /**
   * Sorts the sections into the rail groups.
   *
   * @param array<string, array{title: string, error: bool, parents: string[]}> $sections
   *   The sections by key.
   *
   * @return array<int, array{id: string, label: string|\Stringable, icon: \Stringable, links: array<int, array<string, mixed>>}>
   *   The groups that hold a section, in rail order.
   */
  private function group(array $sections): array {
    $labels = [
      'start' => $this->t('Start'),
      'site' => $this->t('Site-wide'),
      'top' => $this->t('Top of the page'),
      'content' => $this->t('Page content'),
      'footer' => $this->t('Footer'),
      'features' => $this->t('Features'),
      'core' => $this->t('Drupal core'),
      'other' => $this->t('Other'),
    ];
    $groups = [];
    foreach (AccordionIconRegistry::GROUP_ICONS as $id => $icon) {
      $links = [];
      foreach ($sections as $key => $section) {
        if (AccordionIconRegistry::groupOf((string) $key) !== $id) {
          continue;
        }
        $links[] = [
          'key' => (string) $key,
          'title' => $section['title'],
          'icon' => Markup::create(AccordionIconRegistry::getIcon((string) $key) ?: AccordionIconRegistry::useIcon($icon)),
        ];
      }
      if ($links !== []) {
        $groups[] = [
          'id' => $id,
          'label' => $labels[$id],
          'icon' => Markup::create(AccordionIconRegistry::useIcon($icon)),
          'links' => $links,
        ];
      }
    }
    return $groups;
  }

  /**
   * Picks the section to open.
   *
   * @param array<string, array{title: string, error: bool, parents: string[]}> $sections
   *   The sections by key.
   * @param array<int, array<string, mixed>> $groups
   *   The rail groups.
   *
   * @return string
   *   A key of $sections.
   */
  private function openSection(array $sections, array $groups): string {
    foreach ($sections as $key => $section) {
      if ($section['error']) {
        return (string) $key;
      }
    }
    // all() and not get(): get() throws on an array value (?section[]=x).
    $asked = $this->requestStack->getCurrentRequest()?->query->all()[self::QUERY_KEY] ?? NULL;
    if (is_string($asked) && isset($sections[$asked])) {
      return $asked;
    }
    return $groups[0]['links'][0]['key'];
  }

  /**
   * Builds the rail.
   *
   * The search field has no name, so it is never submitted, and stays
   * disabled until the script is there to answer it.
   *
   * @param array<int, array<string, mixed>> $groups
   *   The rail groups.
   * @param string $title
   *   The title of the open section.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function build(array $groups, string $title): array {
    $icon = static fn (string $name) => Markup::create(AccordionIconRegistry::useIcon($name));
    return [
      '#type' => 'inline_template',
      '#weight' => -1001,
      '#template' => '<nav class="apex-nav" aria-label="{{ nav_label }}">
  <div class="apex-nav__panel">
    <p class="apex-nav__brand">{{ icons.brand }}<span>{{ brand }}</span></p>
    <button type="button" class="apex-nav__toggle" aria-expanded="false" aria-controls="apex-nav-body">{{ icons.menu }}<span class="apex-nav__toggle-text"><span class="apex-nav__toggle-label">{{ toggle }}</span><span class="apex-nav__toggle-title">{{ title }}</span></span>{{ icons.arrow }}</button>
    <div class="apex-nav__body" id="apex-nav-body">
      <div class="apex-nav__searchbox">{{ icons.search }}<input type="search" class="apex-nav__search" placeholder="{{ placeholder }}" aria-label="{{ search_label }}" disabled></div>
      <p class="apex-nav__count" role="status"></p>
{% for group in groups %}
      <p class="apex-nav__group" id="apex-nav-group-{{ group.id }}">{{ group.icon }}<span>{{ group.label }}</span></p>
      <ul class="apex-nav__list" aria-labelledby="apex-nav-group-{{ group.id }}">
{% for link in group.links %}
        <li><a class="apex-nav__link" href="?{{ query_key }}={{ link.key|url_encode }}" data-apex-target="{{ link.key }}"{% if link.current %} aria-current="true"{% endif %}>{{ link.icon }}<span>{{ link.title }}</span></a></li>
{% endfor %}
      </ul>
{% endfor %}
    </div>
  </div>
</nav>',
      '#context' => [
        'nav_label' => $this->t('Settings sections'),
        'brand' => $this->t('APEX settings'),
        'toggle' => $this->t('Sections'),
        'placeholder' => $this->t('Search sections and fields...'),
        'search_label' => $this->t('Filter settings by section name or field label'),
        'title' => $title,
        'query_key' => self::QUERY_KEY,
        'groups' => $groups,
        'icons' => [
          'brand' => $icon('apex_logo'),
          'menu' => $icon('menu'),
          'arrow' => $icon('expand_more'),
          'search' => $icon('search'),
        ],
      ],
    ];
  }

}
