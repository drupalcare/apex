<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Recipe\RecipeAppliedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sets the front, 403 and 404 pages from the nodes a demo recipe ships.
 *
 * A recipe applies its config before its content, and imported nodes get new
 * ids, so a sub-theme's demo recipe cannot write system.site page.front as
 * /node/N. It ships apex_subtheme_helper.recipe_pages instead, holding the
 * node UUIDs, and this subscriber turns them into /node/<id> once the
 * recipe's content exists. An alias would load "/" but would not make
 * isFrontPage() TRUE, which compares the system path (core
 * PathMatcher::isFrontPage()).
 *
 * It acts only for the recipe that ships the config object, so a later
 * recipe never resets pages the site owner has changed since. A key that is
 * empty, or whose node does not exist, is logged and skipped. Running it
 * again gives the same result.
 */
final class RecipePagesSubscriber implements EventSubscriberInterface {

  /**
   * The config object a demo recipe ships.
   */
  public const CONFIG_NAME = 'apex_subtheme_helper.recipe_pages';

  /**
   * The system.site "page" keys this subscriber may set.
   *
   * @var list<string>
   */
  private const PAGE_KEYS = ['front', '403', '404'];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityRepositoryInterface $entityRepository,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [RecipeAppliedEvent::class => 'onRecipeApplied'];
  }

  /**
   * Points system.site page.* at the shipped nodes.
   */
  public function onRecipeApplied(RecipeAppliedEvent $event): void {
    if (!$event->recipe->config->getConfigStorage()->exists(self::CONFIG_NAME)) {
      return;
    }
    $pages = $this->configFactory->get(self::CONFIG_NAME);
    $site = $this->configFactory->getEditable('system.site');
    $changed = FALSE;
    foreach (self::PAGE_KEYS as $key) {
      $uuid = $pages->get($key);
      if (!is_string($uuid) || $uuid === '') {
        continue;
      }
      $node = $this->entityRepository->loadEntityByUuid('node', $uuid);
      if ($node === NULL) {
        $this->logger->warning('Recipe @recipe names node @uuid for page.@key, and no such node exists; page.@key was left as it was.', [
          '@recipe' => $event->recipe->name,
          '@uuid' => $uuid,
          '@key' => $key,
        ]);
        continue;
      }
      $path = '/node/' . $node->id();
      if ($site->get('page.' . $key) !== $path) {
        $site->set('page.' . $key, $path);
        $changed = TRUE;
      }
    }
    if ($changed) {
      $site->save();
    }
  }

}
