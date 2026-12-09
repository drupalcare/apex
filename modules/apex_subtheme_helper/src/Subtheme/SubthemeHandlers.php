<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\apex_subtheme_helper\SubthemeDetectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Builds only the sub-theme handlers whose theme is in use.
 *
 * Receives the ids of the services tagged apex_subtheme_helper.subtheme from
 * core's service_id_collector (the pattern core uses for context.repository,
 * LazyContextRepository) and gets a handler from the container only when its
 * theme is in use, so a request never builds the handlers of other themes.
 */
final class SubthemeHandlers implements SubthemeHandlersInterface {

  /**
   * Handler service ids, keyed by id.
   *
   * @var array<string, true>
   */
  private readonly array $handlerIds;

  /**
   * Constructs the handler list.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param \Drupal\apex_subtheme_helper\SubthemeDetectionInterface $subthemeDetection
   *   Names the themes in use.
   * @param list<string> $handler_ids
   *   The ids of the services tagged apex_subtheme_helper.subtheme.
   */
  public function __construct(
    private readonly ContainerInterface $container,
    private readonly SubthemeDetectionInterface $subthemeDetection,
    array $handler_ids,
  ) {
    $this->handlerIds = array_fill_keys($handler_ids, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function forActiveTheme(): array {
    $handlers = [];
    foreach ($this->subthemeDetection->inUse() as $theme) {
      $id = self::SERVICE_PREFIX . $theme;
      if (!isset($this->handlerIds[$id])) {
        continue;
      }
      $handler = $this->container->get($id);
      if ($handler instanceof SubthemeInterface) {
        $handlers[] = $handler;
      }
    }
    return $handlers;
  }

}
