<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\Component\Utility\Html;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Fills an editor's inserted pattern: sample words, saved sample media.
 *
 * Words are the library's, in the edited entity's language. Pictures are
 * saved, reused sample media (owner decision D3), and only when the editor
 * may create that media type; otherwise the field stays empty and messages()
 * says so.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class InsertContentSource implements PatternContentSourceInterface {

  use StringTranslationTrait;

  /**
   * Messages of the current build.
   *
   * @var array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  private array $messages = [];

  /**
   * Node ids already referenced in the current build.
   *
   * @var list<int|string>
   */
  private array $usedNodes = [];

  /**
   * The language of the entity being edited; NULL for the visitor's.
   */
  private ?string $langcode = NULL;

  /**
   * Constructs the source.
   *
   * @param \Drupal\apex_patterns\Service\Tree\SampleContentSource $samples
   *   The library's source: words, images, node references.
   * @param \Drupal\apex_patterns\Service\Sample\SampleContentInterface $sampleContent
   *   Picks the sample image for a hint.
   * @param \Drupal\apex_patterns\Service\Tree\SampleMediaProviderInterface $mediaProvider
   *   Creates and reuses the saved sample media.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The editor.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   Translates the messages.
   */
  public function __construct(
    private readonly SampleContentSource $samples,
    private readonly SampleContentInterface $sampleContent,
    private readonly SampleMediaProviderInterface $mediaProvider,
    private readonly AccountInterface $currentUser,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * A copy of this source for one host entity.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $host
   *   The entity the pattern is inserted into.
   *
   * @return static
   *   A new source in the host's language; the shared service is untouched.
   */
  public function forEntity(ContentEntityInterface $host): static {
    $copy = clone $this;
    $copy->langcode = $host->language()->getId();
    $copy->messages = [];
    $copy->usedNodes = [];
    return $copy;
  }

  /**
   * {@inheritdoc}
   */
  public function value(FieldDefinitionInterface $definition, string $hint): mixed {
    if ($definition->getType() === 'entity_reference' && (string) $definition->getSetting('target_type') === 'node') {
      // A real page: the library's unsaved sample page would be created on
      // save. Each repeated item gets a page not used yet in this insert.
      $value = $this->samples->realNode($definition, $this->usedNodes);
      if ($value !== NULL) {
        $this->usedNodes[] = $value['target_id'];
      }
      return $value;
    }
    if ($definition->getType() !== 'entity_reference' || (string) $definition->getSetting('target_type') !== 'media') {
      return $this->samples->withLangcode($this->langcode)->value($definition, $hint);
    }
    // A captioned picture gets its own shared media item per caption key and
    // language (SampleMediaProvider), so the plain sample stays captionless.
    [$imageHint, $captionKey] = SampleContentSource::splitCaption($hint);
    $image = $this->sampleContent->image($imageHint);
    $caption = $captionKey === NULL ? NULL : $this->sampleContent->rich($captionKey, $this->langcode);
    // Plain text for a 255-character string field: block ends become spaces,
    // entities are decoded once (Twig escapes on output), whitespace collapses.
    if ($caption !== NULL) {
      $plain = Html::decodeEntities(strip_tags(str_replace(['</p>', '<br>', '<br />'], ' ', $caption)));
      $caption = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $plain)), 0, 255);
    }
    if ($image === NULL) {
      return NULL;
    }
    foreach ($this->samples->imageMediaTypes($definition) as $type) {
      $media = $this->mediaProvider->media($type['bundle'], $type['source_field'], $image['file'], $image['alt'], $this->currentUser, $captionKey === NULL ? NULL : $captionKey . ':' . $this->langcode, $caption);
      if ($media !== NULL) {
        return ['target_id' => $media->id()];
      }
      $this->messages['media:' . $type['bundle']] = $this->t('The sample picture was left out: you may not create @type media. Add your own picture to the section.', ['@type' => $type['label']]);
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function langcode(): ?string {
    return $this->langcode;
  }

  /**
   * {@inheritdoc}
   */
  public function reset(): void {
    $this->messages = [];
    $this->usedNodes = [];
  }

  /**
   * {@inheritdoc}
   */
  public function messages(): array {
    return array_values($this->messages);
  }

}
