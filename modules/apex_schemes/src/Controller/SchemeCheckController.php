<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Controller;

use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Checks the hover and focus contrast of the active scheme.
 *
 * The page renders one sample per region the active scheme styles: the
 * wrappers are read from the scheme's own generated CSS (every
 * `.apex-x > .apex-y` selector it writes), so each sample sits exactly where
 * that region's colors apply. Each sample holds a paragraph, a link, a button
 * and a menu link with an icon. js/scheme-check.js then runs the hover check
 * (js/hover-check.js) on them and lists every control whose hover or focus
 * state falls below WCAG AA.
 *
 * It checks the ACTIVE scheme only (the theme's `schemes__active`): the site
 * attaches that scheme's style sheet to every front-end page. To check a newly
 * generated scheme, make it active, then open this page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeCheckController extends ControllerBase {

  /**
   * Constructs a SchemeCheckController.
   *
   * @param \Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface $cssGenerator
   *   Writes a scheme's CSS, which names the regions it styles.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettings
   *   Reads the theme's `schemes__active` setting.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   Names the theme this page renders in.
   */
  public function __construct(
    private readonly CustomSchemeCssGeneratorInterface $cssGenerator,
    private readonly ThemeSettingsProvider $themeSettings,
    private readonly ThemeManagerInterface $themeManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(CustomSchemeCssGeneratorInterface::class),
      $container->get(ThemeSettingsProvider::class),
      $container->get('theme.manager'),
    );
  }

  /**
   * Builds the check page.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function page(): array {
    $scheme = $this->activeScheme();
    $build = [
      '#cache' => [
        'contexts' => ['user.permissions', 'theme'],
        'tags' => ['config:' . $this->themeManager->getActiveTheme()->getName() . '.settings'],
      ],
    ];

    if ($scheme === NULL) {
      $build['empty'] = [
        '#markup' => $this->t('No saved color scheme is active in this theme, so there is nothing to check. Make a scheme active in the theme settings, then open this page again.'),
      ];
      return $build;
    }
    $build['#cache']['tags'] = array_merge($build['#cache']['tags'], $scheme->getCacheTags());

    $build['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Checks every link, button and menu link below in its hover and focus state, in the colors of the active scheme %scheme. Each sample sits in one region the scheme styles. Pass marks: text 4.5:1 (large text 3:1), icons 3:1.', ['%scheme' => $scheme->label()]),
    ];
    $build['results'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $this->t('Checking…'),
      '#attributes' => [
        'class' => ['apex-scheme-check__results'],
        'data-apex-scheme-check-results' => '',
        'aria-live' => 'polite',
      ],
    ];
    $build['samples'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-scheme-check'],
        'data-apex-scheme-check' => '',
      ],
    ];

    foreach ($this->regionWrappers($this->cssGenerator->generateCss($scheme)) as $i => [$outer, $inner]) {
      $build['samples']['region_' . $i] = [
        '#type' => 'container',
        '#attributes' => ['class' => array_merge($outer, ['apex-scheme-check__region'])],
        'inner' => [
          '#type' => 'container',
          '#attributes' => [
            'class' => $inner,
            // The id is what the check reports as a failure's place.
            'id' => 'apex-scheme-check-' . $i,
            'data-apex-scheme-check-region' => implode(' ', $outer),
          ],
          'sample' => $this->sample(implode(' ', $outer)),
        ],
      ];
    }

    $build['#attached']['library'][] = 'apex_schemes/scheme-check';
    return $build;
  }

  /**
   * Loads the scheme the active theme names in `schemes__active`.
   *
   * Both forms are accepted: a saved scheme id (`apex`) and the custom form
   * (`custom:apex`). CustomSchemeCssGenerator::getActiveScheme() answers the
   * second only, which is why it is not reused here.
   *
   * @return \Drupal\apex_schemes\ColorSchemeInterface|null
   *   The enabled scheme, or NULL when none is named or it is not saved.
   */
  private function activeScheme(): ?ColorSchemeInterface {
    $theme = $this->themeManager->getActiveTheme()->getName();
    $id = (string) ($this->themeSettings->getSetting('schemes__active', $theme) ?? '');
    if (str_starts_with($id, 'custom:')) {
      $id = substr($id, 7);
    }
    if ($id === '') {
      return NULL;
    }
    $scheme = $this->entityTypeManager()->getStorage('color_scheme')->load($id);
    return $scheme instanceof ColorSchemeInterface && $scheme->status() ? $scheme : NULL;
  }

  /**
   * Reads the region wrappers from the scheme's generated CSS.
   *
   * @param string $css
   *   The scheme style sheet.
   *
   * @return list<array{0: list<string>, 1: list<string>}>
   *   One [outer classes, inner classes] pair per `.a.b > .c` selector.
   */
  private function regionWrappers(string $css): array {
    preg_match_all('/((?:\.[A-Za-z0-9_-]+)+)\s*>\s*((?:\.[A-Za-z0-9_-]+)+)\s*[{,]/', $css, $m, PREG_SET_ORDER);
    $pairs = [];
    foreach ($m as $match) {
      $key = $match[1] . '>' . $match[2];
      $pairs[$key] = [
        array_values(array_filter(explode('.', $match[1]))),
        array_values(array_filter(explode('.', $match[2]))),
      ];
    }
    return array_values($pairs);
  }

  /**
   * Builds the sample controls for one region.
   *
   * @param string $region
   *   The region's classes, shown so a failure can be traced.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function sample(string $region): array {
    $front = Url::fromRoute('<front>');
    return [
      'name' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $region,
        '#attributes' => ['class' => ['apex-scheme-check__name']],
      ],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        'words' => [
          '#markup' => $this->t('Body text with a text link:'),
          '#suffix' => ' ',
        ],
        'link' => [
          '#type' => 'link',
          '#title' => $this->t('a text link'),
          '#url' => $front,
        ],
      ],
      'button' => [
        '#type' => 'link',
        '#title' => $this->t('A button'),
        '#url' => $front,
        '#attributes' => ['class' => ['button']],
      ],
      'menu' => [
        '#type' => 'html_tag',
        '#tag' => 'nav',
        '#attributes' => [
          'class' => ['apex-menu', 'apex-menu--type-basic', 'apex-scheme-check__menu'],
          'aria-label' => $this->t('Sample menu'),
        ],
        'list' => [
          '#theme' => 'item_list',
          '#attributes' => ['class' => ['apex-menu__menubar']],
          '#items' => [
            [
              '#type' => 'link',
              '#title' => [
                'icon' => [
                  '#type' => 'html_tag',
                  '#tag' => 'span',
                  '#attributes' => ['class' => ['apex-menu__icon', 'apex-scheme-check__icon'], 'aria-hidden' => 'true'],
                ],
                'label' => ['#markup' => $this->t('A menu link')],
              ],
              '#url' => $front,
              '#attributes' => ['class' => ['apex-menu__link']],
              '#wrapper_attributes' => ['class' => ['apex-menu__item']],
            ],
          ],
        ],
      ],
    ];
  }

}
