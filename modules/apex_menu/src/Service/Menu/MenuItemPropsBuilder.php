<?php

declare(strict_types=1);

namespace Drupal\apex_menu\Service\Menu;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;

/**
 * Builds flat props for the apex_menu:item SDC.
 *
 * The projection layer of docs/architecture/sdc-migration/apex_menu_item.md:
 * all business rules (link type, render case, aria-current, BEM flavor, URL
 * option class merging) live here so the SDC's Twig stays presentational.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MenuItemPropsBuilder implements MenuItemPropsBuilderInterface {

  public function __construct(
    private readonly RendererInterface $renderer,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function fromLink(array $item, array $context): array {
    $url = $item['url'] ?? NULL;
    $menuName = (string) ($context['menu_name'] ?? '');
    $menuLevel = (int) ($context['menu_level'] ?? 1);
    $loopIndex = (int) ($context['loop_index'] ?? 1);
    $itemClassesPrefix = (string) ($context['item_classes_prefix'] ?? 'combined');
    $hasDataParent = (bool) ($context['has_data_parent'] ?? FALSE);
    $togglerSelectorValue = (string) ($context['toggler_selector_value'] ?? '');
    $ariaId = (string) ($context['aria_id'] ?? '');
    $svgIconMarkup = (string) ($context['svg_icon_markup'] ?? '');
    $currentPathString = (string) ($context['current_path_string'] ?? '');

    $linkType = $this->deriveLinkType($url);
    $urlString = $url instanceof Url ? $url->toString() : '';
    $isExternal = $url instanceof Url ? $url->isExternal() : FALSE;
    $isLinkable = $linkType !== 'nolink' && $urlString !== '';
    // A parent counts as expanded only when it has links to show: Drupal drops
    // the children a visitor cannot open (unpublished pages) from 'below',
    // and a parent with an empty 'below' would show an arrow that opens
    // nothing.
    $isExpanded = !empty($item['is_expanded']) && !empty($item['below']);
    $inActiveTrail = !empty($item['in_active_trail']);

    $systemPath = $this->deriveSystemPath($url);
    $isCurrent = $inActiveTrail
      && $urlString !== ''
      && $urlString === $currentPathString;

    $renderCase = $this->deriveRenderCase(
      $isExpanded,
      $isLinkable,
      $linkType,
      $isExternal,
    );

    $title = $this->coerceTitle($item['title'] ?? '');

    // Core fires hook_link_alter only inside LinkGenerator::generate(); the
    // SDC emits the anchor directly, so it is re-fired here.
    $linkExtraAttrs = [];
    if ($url instanceof Url && $isLinkable) {
      $alterVariables = [
        'text' => $title,
        'url' => $url,
        'options' => $url->getOptions(),
      ];
      $this->moduleHandler->alter('link', $alterVariables);
      if (isset($alterVariables['options']) && is_array($alterVariables['options'])) {
        $url->setOptions($alterVariables['options']);
      }
      // Attributes beyond class/title/target/rel pass through verbatim.
      $linkExtraAttrs = $this->extractExtraLinkAttributes(
        $alterVariables['options']['attributes'] ?? [],
      );
    }

    $urlOptionsAttributes = $this->extractUrlOptionsAttributes($url);
    // The Target saved on the link wins. An external link with no saved
    // Target opens in a new tab, and a new tab gets rel="noopener" unless
    // the link saved its own rel.
    $linkTarget = $urlOptionsAttributes['target'] ?? '';
    if ($linkTarget === '' && $isExternal) {
      $linkTarget = '_blank';
    }
    $linkRel = $urlOptionsAttributes['rel'] ?? '';
    if ($linkRel === '' && $linkTarget === '_blank') {
      $linkRel = 'noopener';
    }

    $liClasses = $this->buildLiClasses(
      $item,
      $menuName,
      $menuLevel,
      $itemClassesPrefix,
      $isExpanded,
      $isLinkable,
      $linkType,
      $isExternal,
      $inActiveTrail,
    );

    $linkClasses = $this->buildLinkClasses(
      $menuName,
      $itemClassesPrefix,
      $renderCase,
      $urlOptionsAttributes['class'],
    );

    $nolinkClasses = $this->buildNolinkClasses(
      $menuName,
      $urlOptionsAttributes['class'],
    );

    $buttonClasses = $this->buildButtonClasses(
      $menuName,
      $urlOptionsAttributes['class'],
    );

    $expandableButtonClasses = $this->buildExpandableButtonClasses(
      $menuName,
      $menuLevel,
      $urlOptionsAttributes['class'],
    );

    $isExpandable = $renderCase === 'expandable_link'
      || $renderCase === 'expandable_button';

    return [
      'render_case' => $renderCase,
      'title' => $title,
      'url' => $isLinkable ? $urlString : NULL,
      'link_classes' => $linkClasses,
      'nolink_classes' => $nolinkClasses,
      'button_classes' => $buttonClasses,
      'expandable_button_classes' => $expandableButtonClasses,
      'li_classes' => $liClasses,
      'system_path' => $systemPath,
      'in_active_trail' => $inActiveTrail,
      'is_current' => $isCurrent,
      'target_blank' => $linkTarget === '_blank',
      'url_title' => $urlOptionsAttributes['title'] ?? NULL,
      'url_target' => $linkTarget !== '' ? $linkTarget : NULL,
      'url_rel' => $linkRel !== '' ? $linkRel : NULL,
      'toggler_selector_value' => $togglerSelectorValue,
      'aria_controls' => $ariaId !== '' ? $ariaId : NULL,
      'data_menu_item_id' => $loopIndex,
      // data-menu-parent is emitted only on expandable items, so gate on
      // render_case too.
      'has_data_parent' => $hasDataParent && $isExpandable,
      'data_link_type' => $linkType,
      'menu_name' => $menuName,
      'menu_level' => $menuLevel,
      'toggler_level_class' => $menuLevel === 1
        ? 'apex-menu__toggler--parent'
        : 'apex-menu__toggler--child',
      'svg_icon_markup' => $svgIconMarkup,
      'icon' => $item['icon'] ?? NULL,
      'badge' => $item['badge'] ?? NULL,
      'link_extra_attrs' => $linkExtraAttrs,
    ];
  }

  /**
   * Filters altered link attributes to the set the SDC emits verbatim.
   *
   * The SDC already handles `class`, `title`, `target`, and `rel` via
   * dedicated props. Skip those here so the alter-path doesn't emit
   * them twice with mismatched formats.
   *
   * @param mixed $attrs
   *   Raw attributes array from the altered URL options. Non-array
   *   inputs yield an empty result.
   *
   * @return array<string, string>
   *   Map of attribute name => stringified value, ready to emit on
   *   the `<a>` element as-is.
   */
  private function extractExtraLinkAttributes(mixed $attrs): array {
    if (!is_array($attrs)) {
      return [];
    }
    $reserved = ['class', 'title', 'target', 'rel'];
    $out = [];
    foreach ($attrs as $name => $value) {
      if (!is_string($name) || $name === '') {
        continue;
      }
      if (in_array($name, $reserved, TRUE)) {
        continue;
      }
      if (is_array($value)) {
        $value = implode(' ', array_filter($value, 'is_scalar'));
      }
      if (!is_scalar($value) && !$value instanceof MarkupInterface) {
        continue;
      }
      $out[$name] = (string) $value;
    }
    return $out;
  }

  /**
   * Derives the link type from the URL object.
   *
   * @param \Drupal\Core\Url|null $url
   *   The URL.
   *
   * @return string
   *   One of 'nolink', 'button', 'link'.
   */
  private function deriveLinkType(?Url $url): string {
    if (!$url instanceof Url || !$url->isRouted()) {
      return 'link';
    }
    return match ($url->getRouteName()) {
      '<nolink>' => 'nolink',
      '<button>' => 'button',
      default => 'link',
    };
  }

  /**
   * Derives the render case from link state.
   */
  private function deriveRenderCase(
    bool $isExpanded,
    bool $isLinkable,
    string $linkType,
    bool $isExternal,
  ): string {
    if ($isExpanded) {
      return $isLinkable ? 'expandable_link' : 'expandable_button';
    }
    if ($linkType === 'nolink') {
      return 'nolink';
    }
    if ($linkType === 'button') {
      return 'button';
    }
    return $isExternal ? 'external' : 'link';
  }

  /**
   * Derives the data-drupal-link-system-path attribute.
   */
  private function deriveSystemPath(?Url $url): string {
    if (!$url instanceof Url) {
      return '<front>';
    }
    $path = $url->isRouted()
      ? $url->getInternalPath()
      : $url->toString();
    return $path === '' ? '<front>' : $path;
  }

  /**
   * Coerces the title (which may be a render array or Markup) to a string.
   *
   * @param mixed $title
   *   The title value.
   *
   * @return string
   *   String-coerced title. Render arrays are rendered; Markup is cast.
   */
  private function coerceTitle(mixed $title): string {
    if (is_string($title)) {
      return $title;
    }
    if ($title instanceof MarkupInterface) {
      return (string) $title;
    }
    if (is_array($title)) {
      return (string) $this->renderer->renderInIsolation($title);
    }
    return (string) $title;
  }

  /**
   * Extracts attributes from the Url's 'attributes' option.
   *
   * @param \Drupal\Core\Url|null $url
   *   The URL.
   *
   * @return array{class: string, title: ?string, target: ?string, rel: ?string}
   *   Normalized URL attribute options.
   */
  private function extractUrlOptionsAttributes(?Url $url): array {
    $out = ['class' => '', 'title' => NULL, 'target' => NULL, 'rel' => NULL];
    if (!$url instanceof Url) {
      return $out;
    }
    $attrs = $url->getOption('attributes') ?? [];
    if (!is_array($attrs)) {
      return $out;
    }
    $rawClass = $attrs['class'] ?? '';
    $out['class'] = is_array($rawClass)
      ? implode(' ', $rawClass)
      : (string) $rawClass;
    if (isset($attrs['title']) && is_string($attrs['title'])) {
      $out['title'] = $attrs['title'];
    }
    if (isset($attrs['target']) && is_string($attrs['target'])) {
      $out['target'] = $attrs['target'];
    }
    if (isset($attrs['rel']) && is_string($attrs['rel'])) {
      $out['rel'] = $attrs['rel'];
    }
    return $out;
  }

  /**
   * Builds the <li> class list, honoring the separate/combined BEM flavor.
   *
   * @param array<string, mixed> $item
   *   Drupal menu-tree item array.
   * @param string $menuName
   *   The menu machine name.
   * @param int $menuLevel
   *   Current depth (1-based).
   * @param string $itemClassesPrefix
   *   The BEM flavor, 'separate' or 'combined'.
   * @param bool $isExpanded
   *   Whether the item has visible children.
   * @param bool $isLinkable
   *   Whether the item renders as a link rather than a nolink.
   * @param string $linkType
   *   The derived link type.
   * @param bool $isExternal
   *   Whether the link target is external.
   * @param bool $inActiveTrail
   *   Whether the item is in the active trail.
   *
   * @return array<string>
   *   Filtered class-list array (no null / empty entries).
   */
  private function buildLiClasses(
    array $item,
    string $menuName,
    int $menuLevel,
    string $itemClassesPrefix,
    bool $isExpanded,
    bool $isLinkable,
    string $linkType,
    bool $isExternal,
    bool $inActiveTrail,
  ): array {
    $menuClass = $this->cleanClass($menuName);

    if ($itemClassesPrefix === 'separate') {
      $classes = [
        'apex-menu__item',
        'apex-menu__item--' . $menuClass,
      ];
    }
    else {
      $classes = [
        'apex-menu__item apex-menu__item-' . $menuClass,
      ];
    }

    $classes[] = $menuLevel === 1 ? 'apex-menu__item--menubar' : NULL;
    $classes[] = $menuLevel > 1 ? 'apex-menu__item--submenu' : NULL;
    $classes[] = $isExpanded ? 'apex-menu__item--has-children' : NULL;
    $classes[] = $isExpanded && $isLinkable ? 'apex-menu__item--expandable-link' : NULL;
    $classes[] = $isExpanded && !$isLinkable ? 'apex-menu__item--expandable-button' : NULL;
    $classes[] = !$isExpanded && $isLinkable ? 'apex-menu__item--link' : NULL;
    $classes[] = !$isExpanded && $linkType === 'nolink' ? 'apex-menu__item--nolink' : NULL;
    $classes[] = !$isExpanded && $linkType === 'button' ? 'apex-menu__item--keyboard' : NULL;
    $classes[] = !$isExpanded && $isExternal ? 'apex-menu__item--external' : NULL;
    $classes[] = $inActiveTrail ? 'is-active' : NULL;

    $extra = $item['extra_classes'] ?? [];
    if (is_array($extra)) {
      foreach ($extra as $class) {
        $classes[] = is_string($class) ? $class : NULL;
      }
    }

    return array_values(array_filter($classes, static fn($v) => $v !== NULL && $v !== ''));
  }

  /**
   * Builds the <a> class list for the leaf 'link'/'external' case.
   *
   * @return array<string>
   *   Class-list array for the inner link element.
   */
  private function buildLinkClasses(
    string $menuName,
    string $itemClassesPrefix,
    string $renderCase,
    string $additionalClasses,
  ): array {
    $menuClass = $this->cleanClass($menuName);

    if ($renderCase === 'expandable_link') {
      if ($itemClassesPrefix === 'separate') {
        $classes = [
          'apex-menu__link',
          'apex-menu__link--' . $menuClass,
          'apex-menu__link--url-added',
        ];
      }
      else {
        $classes = [
          'apex-menu__link apex-menu__link--' . $menuClass,
          'apex-menu__link--url-added',
        ];
      }
      $classes[] = 'apex-menu__control';
    }
    else {
      if ($itemClassesPrefix === 'separate') {
        $classes = [
          'apex-menu__link',
          'apex-menu__link--' . $menuClass,
          'apex-menu__control',
        ];
      }
      else {
        $classes = [
          'apex-menu__link apex-menu__link--' . $menuClass,
          'apex-menu__control',
        ];
      }
    }

    if ($additionalClasses !== '') {
      $classes[] = $additionalClasses;
    }

    return $classes;
  }

  /**
   * Builds the <span class="apex-menu__nolink"> class list for nolink case.
   *
   * @return array<string>
   *   Class-list array for the <span> element.
   */
  private function buildNolinkClasses(
    string $menuName,
    string $additionalClasses,
  ): array {
    $menuClass = $this->cleanClass($menuName);
    $classes = [
      'apex-menu__nolink',
      'apex-menu__nolink-' . $menuClass,
    ];
    if ($additionalClasses !== '') {
      $classes[] = $additionalClasses;
    }
    return $classes;
  }

  /**
   * Builds the <button class="apex-menu__button"> class list for button case.
   *
   * @return array<string>
   *   Class-list array for the leaf <button> element.
   */
  private function buildButtonClasses(
    string $menuName,
    string $additionalClasses,
  ): array {
    $menuClass = $this->cleanClass($menuName);
    $classes = [
      'apex-menu__button',
      'apex-menu__button-' . $menuClass,
    ];
    if ($additionalClasses !== '') {
      $classes[] = $additionalClasses;
    }
    return $classes;
  }

  /**
   * Builds the <button> class list for the expandable-button case.
   *
   * @return array<string>
   *   Class-list array for the expandable <button> toggler.
   */
  private function buildExpandableButtonClasses(
    string $menuName,
    int $menuLevel,
    string $additionalClasses,
  ): array {
    $menuClass = $this->cleanClass($menuName);
    $classes = [
      'apex-menu__link',
      'apex-menu__link--disabled',
      'apex-menu__toggler',
      'apex-menu__control',
      'apex-menu__button',
      'apex-menu__button--' . $menuClass,
      $menuLevel === 1
        ? 'apex-menu__toggler--parent'
        : 'apex-menu__toggler--child',
    ];
    if ($additionalClasses !== '') {
      $classes[] = $additionalClasses;
    }
    return $classes;
  }

  /**
   * Applies the Twig |clean_class filter algorithm in PHP.
   */
  private function cleanClass(string $name): string {
    // Matches HTML::getClass() which Twig's clean_class ultimately calls.
    // Lowercase, replace non-alnum with '-', collapse repeats.
    $name = strtolower($name);
    $name = preg_replace('/[^a-z0-9_-]+/', '-', $name) ?? $name;
    $name = preg_replace('/-+/', '-', $name) ?? $name;
    return trim($name, '-');
  }

}
