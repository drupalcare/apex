<?php

declare(strict_types=1);

namespace Drupal\apex_copyright\Service\Copyright;

use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Provides legal link type registry service.
 *
 * Manages predefined legal link types with their labels, default URLs,
 * and SVG icons for the copyright block.
 *
 * @package Drupal\apex_copyright\Service\Copyright
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class LinkTypeRegistry implements LinkTypeRegistryInterface {

  /**
   * Cached icon markup keyed by icon name.
   *
   * @var array<string, string>
   */
  private array $iconCache = [];

  /**
   * Constructs a LinkTypeRegistry service.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list service.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getLinkTypes(): array {
    return self::DEFAULT_TYPES;
  }

  /**
   * {@inheritdoc}
   */
  public function getLinkType(string $typeId): ?array {
    return self::DEFAULT_TYPES[$typeId] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getLinkTypeOptions(): array {
    $options = [];
    foreach (self::DEFAULT_TYPES as $typeId => $typeData) {
      $options[$typeId] = $typeData['label'];
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getIcon(string $typeId): string {
    $type = $this->getLinkType($typeId);
    if ($type === NULL) {
      return '';
    }

    $iconName = $type['icon'];

    if (isset($this->iconCache[$iconName])) {
      return $this->iconCache[$iconName];
    }

    $modulePath = $this->moduleExtensionList->getPath('apex_copyright');
    $iconFile = $modulePath . '/icons/_svg-' . $iconName . '.html.twig';

    try {
      if (is_file($iconFile)) {
        $content = file_get_contents($iconFile);
        $this->iconCache[$iconName] = $content !== FALSE ? $content : '';
      }
      else {
        // Fall back to the default link icon.
        $defaultFile = $modulePath . '/icons/_svg-link.html.twig';
        $content = is_file($defaultFile) ? file_get_contents($defaultFile) : FALSE;
        $this->iconCache[$iconName] = $content !== FALSE ? $content : '';
      }
    }
    catch (\Exception) {
      $this->iconCache[$iconName] = '';
    }

    return $this->iconCache[$iconName];
  }

}
