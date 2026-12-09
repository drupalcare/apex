<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\file\FileInterface;

/**
 * Serves sample words and installed sample images (data/samples.json).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SampleContent implements SampleContentInterface {

  /**
   * String fields that carry a short label rather than a heading.
   */
  private const LABEL_FIELDS = [
    'pb_content_tab_name' => 'tab-name',
    'pb_content_link_section_title' => 'link-label',
    'pb_content_modal_button' => 'action-label',
  ];

  /**
   * String fields that hold a machine value no sample word can fill.
   */
  private const NO_WORD_FIELDS = [
    'pb_content_gms_icon_name',
  ];

  /**
   * The decoded samples file.
   *
   * @var array<string, mixed>|null
   */
  private ?array $samples = NULL;

  /**
   * The next index to hand out, per word kind.
   *
   * @var array<string, int>
   */
  private array $turn = [];

  /**
   * The next index to hand out, per image aspect.
   *
   * @var array<string, int>
   */
  private array $imageTurn = [];

  /**
   * Installed sample files by file name, once looked up.
   *
   * @var array<string, \Drupal\file\FileInterface>|null
   */
  private ?array $installed = NULL;

  /**
   * Installed icon files by Material name, NULL for one not installed.
   *
   * @var array<string, \Drupal\file\FileInterface|null>
   */
  private array $icons = [];

  /**
   * Constructs the sample content service.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Loads the installed sample file entities.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Turns a sample word into the visitor's language (SampleStrings).
   * @param string|null $samplesPath
   *   Absolute path to the samples file. NULL derives it from this file's own
   *   location, which is what production uses; a test passes a path.
   * @param \Drupal\Core\StringTranslation\TranslationInterface|null $stringTranslation
   *   Translates a word into a given language (word() with a langcode).
   *   NULL leaves every word in the visitor's language.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PatternTranslatorInterface $translator,
    private readonly ?string $samplesPath = NULL,
    private readonly ?TranslationInterface $stringTranslation = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function word(string $kind, ?string $langcode = NULL): string {
    $words = $this->load()['words'][$kind] ?? NULL;
    if (!is_array($words) || $words === []) {
      throw new \InvalidArgumentException(sprintf('The samples have no "%s" words.', $kind));
    }
    $index = $this->turn[$kind] ?? 0;
    $this->turn[$kind] = $index + 1;
    $word = $this->translator->translate((string) $words[$index % count($words)]);
    if ($langcode !== NULL && $this->stringTranslation !== NULL && $word instanceof TranslatableMarkup) {
      // The same string and context, asked for in that language. Every
      // sample word is already a t() literal in the generated SampleStrings,
      // so translators see it; this only picks the language.
      $word = $this->stringTranslation->translate($word->getUntranslatedString(), $word->getArguments(), ['langcode' => $langcode] + $word->getOptions());
    }
    return (string) $word;
  }

  /**
   * {@inheritdoc}
   */
  public function rich(string $key, ?string $langcode = NULL): ?string {
    $passage = $this->load()['rich'][$key] ?? NULL;
    if (!is_string($passage) || $passage === '') {
      return NULL;
    }
    $text = $this->translator->translate($passage);
    if ($langcode !== NULL && $this->stringTranslation !== NULL && $text instanceof TranslatableMarkup) {
      // As word(): the passage is a t() literal in SampleStrings already.
      $text = $this->stringTranslation->translate($text->getUntranslatedString(), $text->getArguments(), ['langcode' => $langcode] + $text->getOptions());
    }
    return (string) $text;
  }

  /**
   * {@inheritdoc}
   */
  public function wordKindFor(string $fieldName, string $fieldType, string $hint): ?string {
    if (in_array($fieldName, self::NO_WORD_FIELDS, TRUE)) {
      return NULL;
    }
    if ($fieldType === 'link') {
      return 'link-label';
    }
    if (in_array($fieldType, ['text', 'text_long', 'text_with_summary', 'string_long'], TRUE)) {
      return $this->bodyKind($hint);
    }
    if ($fieldType === 'string') {
      return self::LABEL_FIELDS[$fieldName] ?? 'title';
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function image(string $hint): ?array {
    $installed = $this->installedFiles();
    if ($installed === []) {
      return NULL;
    }
    $aspect = $this->aspectOf($hint);
    $candidates = [];
    foreach ($this->declaredImages() as $image) {
      if (isset($installed[$image['file']]) && ($aspect === NULL || $image['aspect'] === $aspect)) {
        $candidates[] = $image;
      }
    }
    if ($candidates === []) {
      // No image of that shape is installed: any installed one is better than
      // none, and the hint is a suggestion, not a contract.
      foreach ($this->declaredImages() as $image) {
        if (isset($installed[$image['file']])) {
          $candidates[] = $image;
        }
      }
    }
    if ($candidates === []) {
      return NULL;
    }
    $key = $aspect ?? '*';
    $index = $this->imageTurn[$key] ?? 0;
    $this->imageTurn[$key] = $index + 1;
    $image = $candidates[$index % count($candidates)];
    return [
      'file' => $installed[$image['file']],
      'alt' => (string) $this->translator->translate($image['alt']),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function icon(string $name): ?FileInterface {
    if (preg_match('/^[a-z0-9_]+$/', $name) !== 1 || !$this->entityTypeManager->hasDefinition('file')) {
      return NULL;
    }
    if (!array_key_exists($name, $this->icons)) {
      $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => self::ICON_DIRECTORY . '/' . $name . '.svg']);
      $file = reset($files);
      $this->icons[$name] = $file instanceof FileInterface && $file->isPermanent() ? $file : NULL;
    }
    return $this->icons[$name];
  }

  /**
   * {@inheritdoc}
   */
  public function unprintedFields(): array {
    $fields = $this->load()['unprinted_fields'] ?? [];
    return is_array($fields) ? $fields : [];
  }

  /**
   * {@inheritdoc}
   */
  public function declaredImages(): array {
    $images = [];
    foreach ($this->load()['images'] as $image) {
      $images[] = [
        'file' => (string) $image['file'],
        'alt' => (string) $image['alt'],
        'aspect' => (string) $image['aspect'],
      ];
    }
    return $images;
  }

  /**
   * The body word kind for a length hint such as "Under 60 words".
   *
   * @param string $hint
   *   The content hint.
   *
   * @return string
   *   body-short, body-medium or body-long.
   */
  private function bodyKind(string $hint): string {
    if (preg_match('/(\d+)\s*words/i', $hint, $match) === 1) {
      $words = (int) $match[1];
      return match (TRUE) {
        $words <= 20 => 'body-short',
        $words <= 60 => 'body-medium',
        default => 'body-long',
      };
    }
    return 'body-short';
  }

  /**
   * The image aspect a hint asks for, when it names one.
   *
   * @param string $hint
   *   The content hint.
   *
   * @return string|null
   *   An aspect of data/samples.json, or NULL for "any".
   */
  private function aspectOf(string $hint): ?string {
    if (preg_match('/\b(16:9|21:9|4:3|1:1|3:4)\b/', $hint, $match) === 1) {
      return $match[1];
    }
    if (stripos($hint, 'portrait') !== FALSE) {
      return '3:4';
    }
    if (stripos($hint, 'landscape') !== FALSE || stripos($hint, 'wide') !== FALSE) {
      return '16:9';
    }
    return NULL;
  }

  /**
   * The installed sample files, keyed by file name.
   *
   * @return array<string, \Drupal\file\FileInterface>
   *   Permanent file entities found in SAMPLE_DIRECTORY.
   */
  private function installedFiles(): array {
    if ($this->installed !== NULL) {
      return $this->installed;
    }
    $this->installed = [];
    if (!$this->entityTypeManager->hasDefinition('file')) {
      return $this->installed;
    }
    $uris = [];
    foreach ($this->declaredImages() as $image) {
      $uris[] = self::SAMPLE_DIRECTORY . '/' . $image['file'];
    }
    $files = $this->entityTypeManager->getStorage('file')->loadByProperties(['uri' => $uris]);
    foreach ($files as $file) {
      if ($file instanceof FileInterface && $file->isPermanent()) {
        $this->installed[basename($file->getFileUri())] = $file;
      }
    }
    return $this->installed;
  }

  /**
   * Reads data/samples.json once.
   *
   * @return array<string, mixed>
   *   The decoded samples.
   */
  private function load(): array {
    if ($this->samples !== NULL) {
      return $this->samples;
    }
    $path = $this->samplesPath ?? dirname(__DIR__, 3) . '/data/samples.json';
    $raw = is_file($path) ? file_get_contents($path) : FALSE;
    $parsed = $raw === FALSE ? NULL : json_decode($raw, TRUE);
    if (!is_array($parsed) || !is_array($parsed['words'] ?? NULL) || !is_array($parsed['images'] ?? NULL)) {
      throw new \RuntimeException(sprintf('The pattern samples are not readable at %s.', $path));
    }
    $this->samples = $parsed;
    return $this->samples;
  }

}
