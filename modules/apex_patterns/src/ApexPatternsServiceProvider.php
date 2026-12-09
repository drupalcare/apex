<?php

declare(strict_types=1);

namespace Drupal\apex_patterns;

use Drupal\apex_patterns\Ai\PatternSectionSource;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Offers the patterns in the Paragraphs Bundles AI bar, when it is installed.
 *
 * Registered here rather than in apex_patterns.services.yml: the service
 * implements an interface of paragraphs_bundles_ai, which a site without that
 * module does not have, so the definition exists only when it does.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexPatternsServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    $modules = $container->getParameter('container.modules');
    if (!is_array($modules) || !isset($modules['paragraphs_bundles_ai'])) {
      return;
    }
    $container->register('apex_patterns.ai_section_source', PatternSectionSource::class)
      ->setArguments([
        new Reference('apex_patterns.inserter'),
        new Reference('apex_patterns.registry'),
        new Reference('apex_patterns.translator'),
        new Reference('apex_patterns.tree_builder'),
        new Reference('apex_patterns.insert_content_source'),
        new Reference('entity_field.manager'),
        new Reference('paragraphs_bundles_ai.section_drafter'),
        new Reference('paragraphs_bundles_ai.section_writer'),
        new Reference('string_translation'),
      ])
      ->addTag('paragraphs_bundles_ai.section_source');
  }

}
