<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\apex_region_backgrounds\RegionBackgroundsDefaults;
use Drupal\Component\Transliteration\TransliterationInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\file\Upload\ManagedFileElementHelper;

/**
 * Builds the per-region Backgrounds tab form fields.
 *
 * Uses `#type => 'file'` (same as core's logo/favicon upload in
 * ThemeSettingsForm) instead of `managed_file` — no Ajax, no Media
 * entities. The uploaded file is saved to a per-region subdirectory
 * under `public://apex-region-backgrounds/{region-name}/` and the
 * stream-wrapper URI is persisted in theme settings.
 *
 * Image-detail controls (Size, Position, Repeat, Blend mode) are
 * conditionally rendered only when an image is already saved.
 * Gradient sub-fields use `#states` on the checkbox toggle.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class RegionBackgroundFormBuilder implements RegionBackgroundFormBuilderInterface {

  use StringTranslationTrait;

  /**
   * Base directory for uploaded background files.
   */
  private const UPLOAD_BASE = 'public://apex-region-backgrounds';

  /**
   * Maximum accepted upload size, in bytes.
   */
  private const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

  /**
   * Longest edge kept for a stored background image, in pixels.
   *
   * Derived from this module's image styles: the widest derivative is
   * `apex_region_bg_hd` at 2880px, so anything past ~1.4x that can never
   * reach a visitor.
   *
   * Core's `FileImageDimensions` scales an oversized upload down to this box
   * instead of rejecting it. The stored file is bounded in the admin's own
   * authenticated request, so derivative generation triggered by a first
   * anonymous request can never be handed an unbounded image.
   */
  private const MAX_IMAGE_DIMENSION = 4000;

  /**
   * Constructs a RegionBackgroundFormBuilder.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Drupal\Component\Transliteration\TransliterationInterface $transliteration
   *   The transliteration service for filename sanitization.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the two color fields per region: pattern, picker wrapper,
   *   server-side hex check and the schema-derived `#maxlength`.
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface|null $schemaBoundResolver
   *   Derives this form's bounds from the config schema that owns them, so a
   *   form bound cannot end up stricter than the schema. Nullable so a builder
   *   constructed without the container still works; that path gets no bound.
   * @param \Drupal\file\Upload\ManagedFileElementHelper|null $managedFileElementHelper
   *   Core 11.5's upload saver; NULL on 11.3 and 11.4, where it does not exist
   *   and the legacy function is called instead.
   */
  public function __construct(
    TranslationInterface $stringTranslation,
    private readonly FileSystemInterface $fileSystem,
    private readonly TransliterationInterface $transliteration,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly ?SchemaBoundResolverInterface $schemaBoundResolver = NULL,
    private readonly ?ManagedFileElementHelper $managedFileElementHelper = NULL,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * Applies the schema-declared bound for one background setting.
   *
   * The bounded properties are declared once in
   * `ApexRegionBackgroundsConfigSchema::FIELDS` and generated onto all 18
   * regions, so a form bound typed here would be a second owner. A bound
   * stricter than the schema would block every later save of the theme
   * settings form on a field nobody edited.
   *
   * @param array<string, mixed> $element
   *   The form element.
   * @param string $settingKey
   *   The full `region_backgrounds__{region}__{property}` key.
   * @param bool $numeric
   *   TRUE for a number element, FALSE for a textfield.
   *
   * @return array<string, mixed>
   *   The element, unchanged when no resolver is available.
   */
  private function bounded(
    array $element,
    string $settingKey,
    bool $numeric,
  ): array {
    if ($this->schemaBoundResolver === NULL) {
      return $element;
    }

    return $numeric
      ? $this->schemaBoundResolver->applyNumericBound(
          $element,
          'apex_theme.settings',
          $settingKey,
        )
      : $this->schemaBoundResolver->applyStringBound(
          $element,
          'apex_theme.settings',
          $settingKey,
        );
  }

  /**
   * {@inheritdoc}
   */
  public function buildFields(
    array &$element,
    string $regionId,
    string $themeName,
  ): void {
    $key = static fn (string $property): string
      => RegionBackgroundSettingsLoader::settingKey($regionId, $property);

    $imageUriKey = $key('image_file_uri');
    $gradientOnKey = $key('gradient_on');
    $gradientOnSelector = ':input[name="' . $gradientOnKey . '"]';

    $visibleWhenGradient = [
      'visible' => [$gradientOnSelector => ['checked' => TRUE]],
    ];

    $element['#tree'] = FALSE;
    $element['#attributes']['class'][]
      = 'apex-region-backgrounds__tab';

    $currentUri = $this->stringSetting($imageUriKey, $themeName, '');
    $hasSavedImage = $currentUri !== '';

    // ── Background image fieldset ────────────────────────────
    $element['bg_image_wrapper'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Background image'),
      '#description' => $this->t('The Size, Repeat, Blend mode and Position settings apply only to the uploaded image. Until an image is uploaded they have no effect.'),
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];

    $imageDesc = $this->t('Allowed: PNG, JPG, WebP, GIF, AVIF. Max file size: 10 MB.');
    if ($hasSavedImage) {
      $imageDesc = $this->t('Current file: %path. Max file size: 10 MB. Upload a new file to replace, or check "Remove".', [
        '%path' => $currentUri,
      ]);
    }

    $element['bg_image_wrapper'][$imageUriKey . '_upload'] = [
      '#type' => 'file',
      '#title' => $this->t('Upload image'),
      '#description' => $imageDesc,
      '#attributes' => [
        'accept' => 'image/png,image/jpeg,image/webp,image/gif,image/avif',
      ],
      '#parents' => [$imageUriKey . '_upload'],
    ];

    if ($hasSavedImage) {
      $element['bg_image_wrapper'][$imageUriKey . '_remove'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Remove current background image'),
        '#default_value' => FALSE,
        '#parents' => [$imageUriKey . '_remove'],
      ];
    }

    // Trust boundary: the stored URI is not rendered as a field, hidden or
    // otherwise. It is server state (the upload handler's output, a path under
    // self::UPLOAD_BASE) and a hidden element would hand it to the browser and
    // write back whatever returned verbatim to {theme}.settings and the
    // generated CSS `url()`. A foreign value cannot reach site CSS, since
    // ImageStyle::buildUri() (ImageStyle.php:290-315) rebuilds every
    // derivative under a local writable scheme, but it would still paint 404s.
    //
    // Removing the element is the whole guard: core fills form values only
    // from declared elements' `#parents` (FormBuilder.php:1381-1384), so a POST
    // key with no element never becomes a form value.
    //
    // The two handlers that move this key run server-side: the upload path
    // sets it from the file it just moved, and the remove path reads the
    // previous value from theme settings.
    //
    // Image detail fields are always visible; with no image saved they show
    // defaults (cover, no-repeat, 50/50), persisted for the next upload.
    $this->buildImageDetailFields(
      $element['bg_image_wrapper'],
      $key,
      $themeName,
    );

    // ── Background color fieldset ────────────────────────────
    $element['bg_color_wrapper'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Background color'),
      '#description' => $this->t('Pick a solid color, or tick "Create gradient" to blend it into a second color. Lower the opacity below 100% to paint a tint overlay on top of the image.'),
      '#attributes' => [
        'class' => ['apex-admin-fieldset--bordered'],
      ],
    ];

    $element['bg_color_wrapper'][$gradientOnKey] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Create gradient (blend to a second color)'),
      '#default_value' => $this->boolSetting($gradientOnKey, $themeName),
      '#parents' => [$gradientOnKey],
    ];

    // Row 1: Color + Opacity.
    $element['bg_color_wrapper']['color_row_1'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'apex-admin-fields-row',
          'apex-admin-fields-row--equal',
        ],
      ],
    ];
    $element['bg_color_wrapper']['color_row_1'][$key('color_hex')]
      = $this->colorField(
        $this->t('Color'),
        $this->stringSetting($key('color_hex'), $themeName, ''),
        'bg-stop-1',
        $key('color_hex'),
      );
    $element['bg_color_wrapper']['color_row_1'][$key('color_opacity')] = $this->bounded([
      '#type' => 'number',
      '#title' => $this->t('Opacity'),
      '#field_suffix' => '%',
      '#default_value' => $this->intSetting(
        $key('color_opacity'),
        $themeName,
        RegionBackgroundsDefaults::COLOR_OPACITY,
      ),
      '#parents' => [$key('color_opacity')],
    ], $key('color_opacity'), TRUE);

    // Row 2: Second color + Opacity + Gradient angle.
    $element['bg_color_wrapper']['color_row_2'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'apex-admin-fields-row',
          'apex-admin-fields-row--equal',
        ],
      ],
      '#states' => $visibleWhenGradient,
    ];
    $element['bg_color_wrapper']['color_row_2'][$key('gradient_color_2')]
      = $this->colorField(
        $this->t('Second color'),
        $this->stringSetting(
          $key('gradient_color_2'),
          $themeName,
          '',
        ),
        'bg-stop-2',
        $key('gradient_color_2'),
      );
    $element['bg_color_wrapper']['color_row_2'][$key('gradient_opacity_2')]
      = $this->bounded([
        '#type' => 'number',
        '#title' => $this->t('Opacity'),
        '#field_suffix' => '%',
        '#default_value' => $this->intSetting(
          $key('gradient_opacity_2'),
          $themeName,
          RegionBackgroundsDefaults::GRADIENT_OPACITY_2,
        ),
        '#parents' => [$key('gradient_opacity_2')],
      ], $key('gradient_opacity_2'), TRUE);
    $element['bg_color_wrapper']['color_row_2'][$key('gradient_angle')] = $this->bounded([
      '#type' => 'number',
      '#title' => $this->t('Angle'),
      '#field_suffix' => '°',
      '#default_value' => $this->intSetting(
        $key('gradient_angle'),
        $themeName,
        RegionBackgroundsDefaults::GRADIENT_ANGLE,
      ),
      '#parents' => [$key('gradient_angle')],
    ], $key('gradient_angle'), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function processImageUploads(
    array &$form,
    FormStateInterface $formState,
    string $themeName,
  ): void {
    $regions = $this->supportedRegionIds();
    foreach ($regions as $regionId) {
      $uriKey = RegionBackgroundSettingsLoader::settingKey(
        $regionId,
        'image_file_uri',
      );
      $uploadKey = $uriKey . '_upload';
      $removeKey = $uriKey . '_remove';

      $this->processOneRegion(
        $form,
        $formState,
        $themeName,
        $regionId,
        $uriKey,
        $uploadKey,
        $removeKey,
      );

      // The upload widget and the remove checkbox are transient controls, not
      // settings, and have already been acted on. Their `#parents` put them
      // in form state, where ThemeSettingsForm::submitForm() would persist
      // them to {theme}.settings with no schema entry. Dropping them here
      // keeps them out of config.
      $formState->unsetValue($uploadKey);
      $formState->unsetValue($removeKey);
    }
  }

  /**
   * Applies one region's removal request or pending upload.
   *
   * @param array<string, mixed> $form
   *   The submitted form.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   * @param string $themeName
   *   The theme whose settings hold the current URI.
   * @param string $regionId
   *   The region machine name.
   * @param string $uriKey
   *   Flat settings key holding the stored image URI.
   * @param string $uploadKey
   *   Flat key of the transient upload control.
   * @param string $removeKey
   *   Flat key of the transient remove checkbox.
   */
  private function processOneRegion(
    array &$form,
    FormStateInterface $formState,
    string $themeName,
    string $regionId,
    string $uriKey,
    string $uploadKey,
    string $removeKey,
  ): void {
    // Check for removal first. The URI comes from theme settings, never from
    // form state, or a caller could name an arbitrary path for deleteFile()
    // (see buildFields()).
    if ($formState->getValue($removeKey)) {
      $oldUri = $this->stringSetting($uriKey, $themeName, '');
      if ($oldUri !== '') {
        $this->deleteFile($oldUri);
      }
      $formState->setValue($uriKey, '');
      return;
    }

    // The file element sits inside the image fieldset wrapper.
    $element = $form['apex_settings'][$regionId]['backgrounds']['bg_image_wrapper'][$uploadKey] ?? NULL;
    if (!is_array($element)) {
      return;
    }
    $element['#upload_validators'] = [
      'FileExtension' => [
        'extensions' => 'png jpg jpeg gif webp avif',
      ],
      'FileSizeLimit' => [
        'fileLimit' => self::MAX_UPLOAD_BYTES,
      ],
      // An allowed extension is not a promise of an allowed file. Core's own
      // constraints apply: FileIsImage rejects anything the image toolkit
      // cannot open, and FileImageDimensions scales an oversized upload into
      // self::MAX_IMAGE_DIMENSION. Neither stops a polyglot (valid GIF magic
      // bytes with an HTML tail); core's sites/*/files/.htaccess does, and on
      // a server without an equivalent rule it is a deployment concern.
      'FileIsImage' => [],
      'FileImageDimensions' => [
        'maxDimensions' => self::MAX_IMAGE_DIMENSION . 'x' . self::MAX_IMAGE_DIMENSION,
      ],
    ];
    // Core 11.5 moved this to the ManagedFileElementHelper service and
    // deprecated the function, which is removed in 13.0
    // (https://www.drupal.org/node/3382414). This module supports ^11.3,
    // where that service does not exist, so the function stays as the
    // fallback until 11.3 and 11.4 support is dropped. Its deprecation is
    // ignored in phpstan-ignores.neon (unmatched before 11.5).
    if ($this->managedFileElementHelper !== NULL) {
      $file = $this->managedFileElementHelper->saveFileUploads(
        $element,
        $formState,
        0,
      );
    }
    else {
      $file = _file_save_upload_from_form(
        $element,
        $formState,
        0,
      );
    }
    if (!$file) {
      return;
    }

    $regionDir = self::regionDirName($regionId);
    $destination = self::UPLOAD_BASE . '/' . $regionDir;
    $this->fileSystem->prepareDirectory(
      $destination,
      FileSystemInterface::CREATE_DIRECTORY
      | FileSystemInterface::MODIFY_PERMISSIONS,
    );
    $cleanName = $this->cleanFilename($file->getFilename());
    try {
      $savedUri = $this->fileSystem->move(
        $file->getFileUri(),
        $destination . '/' . $cleanName,
        FileExists::Rename,
      );
      $formState->setValue($uriKey, $savedUri);
    }
    catch (\Exception) {
      $formState->setValue($uriKey, '');
    }
    finally {
      // _file_save_upload_from_form() created a managed `file` entity at
      // temporary://<name> (this module stores a URI string, not a fid), and
      // FileSystemInterface::move() does not touch it. Left behind, core's
      // FileUriUnique constraint would reject the next upload of the same
      // filename until the row aged out
      // (system.file.temporary_maximum_age). Deleting the placeholder is safe
      // on both paths: on success the bytes have already moved.
      $file->delete();
    }
  }

  /**
   * Returns the list of supported region IDs.
   *
   * @return array<int, string>
   *   The 18 region machine names.
   */
  private function supportedRegionIds(): array {
    return RegionBackgroundSettingsLoader::SUPPORTED_REGIONS;
  }

  /**
   * Converts a region ID to a dash-separated directory name.
   *
   * @param string $regionId
   *   The region machine name (e.g. `main_container`).
   *
   * @return string
   *   The directory name (e.g. `main-container`).
   */
  private static function regionDirName(string $regionId): string {
    return str_replace('_', '-', $regionId);
  }

  /**
   * Transliterates and sanitizes a filename.
   *
   * @param string $filename
   *   The original filename.
   *
   * @return string
   *   A safe, ASCII-only filename.
   */
  private function cleanFilename(string $filename): string {
    $transliteration = $this->transliteration;
    $filename = $transliteration->transliterate($filename);
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '-', $filename);
    $filename = preg_replace('/-+/', '-', $filename);
    return trim($filename, '-');
  }

  /**
   * Deletes a file at the given URI if it exists.
   *
   * @param string $uri
   *   The stream-wrapper URI.
   */
  private function deleteFile(string $uri): void {
    $realPath = $this->fileSystem->realpath($uri);
    if ($realPath !== FALSE && is_file($realPath)) {
      $this->fileSystem->delete($uri);
    }
  }

  /**
   * Appends Size / Repeat / Blend / Position fields.
   *
   * @param array<string, mixed> $wrapper
   *   The image fieldset wrapper, passed by reference.
   * @param \Closure $key
   *   Flat-key builder closure.
   * @param string $themeName
   *   Theme to read defaults from.
   */
  private function buildImageDetailFields(
    array &$wrapper,
    \Closure $key,
    string $themeName,
  ): void {
    // Row 1: Size / Repeat / Blend mode (3 selects).
    $wrapper['image_row_1'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'apex-admin-fields-row',
          'apex-admin-fields-row--equal',
        ],
      ],
    ];
    $wrapper['image_row_1'][$key('image_size')] = [
      '#type' => 'select',
      '#title' => $this->t('Size'),
      '#options' => [
        'cover' => $this->t('Cover'),
        'contain' => $this->t('Contain'),
        'auto' => $this->t('Auto'),
      ],
      '#default_value' => $this->stringSetting(
        $key('image_size'),
        $themeName,
        RegionBackgroundsDefaults::IMAGE_SIZE,
      ),
      '#parents' => [$key('image_size')],
    ];
    $wrapper['image_row_1'][$key('image_repeat')] = [
      '#type' => 'select',
      '#title' => $this->t('Repeat'),
      '#options' => [
        'no-repeat' => $this->t('No repeat'),
        'repeat' => $this->t('Repeat'),
        'repeat-x' => $this->t('Repeat X'),
        'repeat-y' => $this->t('Repeat Y'),
      ],
      '#default_value' => $this->stringSetting(
        $key('image_repeat'),
        $themeName,
        RegionBackgroundsDefaults::IMAGE_REPEAT,
      ),
      '#parents' => [$key('image_repeat')],
    ];
    $wrapper['image_row_1'][$key('blend_mode')] = [
      '#type' => 'select',
      '#title' => $this->t('Blend mode'),
      '#options' => [
        'normal' => $this->t('Normal'),
        'multiply' => $this->t('Multiply'),
        'screen' => $this->t('Screen'),
        'overlay' => $this->t('Overlay'),
        'soft-light' => $this->t('Soft light'),
        'luminosity' => $this->t('Luminosity'),
        'color' => $this->t('Color'),
      ],
      '#default_value' => $this->stringSetting(
        $key('blend_mode'),
        $themeName,
        RegionBackgroundsDefaults::BLEND_MODE,
      ),
      '#parents' => [$key('blend_mode')],
    ];

    // Row 2: Position X / Position Y (2 numbers).
    $wrapper['image_row_2'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'apex-admin-fields-row',
          'apex-admin-fields-row--equal',
        ],
      ],
    ];
    $wrapper['image_row_2'][$key('image_position_x')] = $this->bounded([
      '#type' => 'number',
      '#title' => $this->t('Position X'),
      '#field_suffix' => '%',
      '#default_value' => $this->intSetting(
        $key('image_position_x'),
        $themeName,
        RegionBackgroundsDefaults::IMAGE_POSITION_X,
      ),
      '#parents' => [$key('image_position_x')],
    ], $key('image_position_x'), TRUE);
    $wrapper['image_row_2'][$key('image_position_y')] = $this->bounded([
      '#type' => 'number',
      '#title' => $this->t('Position Y'),
      '#field_suffix' => '%',
      '#default_value' => $this->intSetting(
        $key('image_position_y'),
        $themeName,
        RegionBackgroundsDefaults::IMAGE_POSITION_Y,
      ),
      '#parents' => [$key('image_position_y')],
    ], $key('image_position_y'), TRUE);
  }

  /**
   * Builds one APEX color picker field definition.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The field label.
   * @param string $defaultValue
   *   The stored hex value (or empty string).
   * @param string $modifier
   *   The wrapper modifier suffix.
   * @param string $flatKey
   *   Full theme settings key for #parents.
   *
   * @return array<string, mixed>
   *   A render-array form element.
   */
  private function colorField(
    TranslatableMarkup $title,
    string $defaultValue,
    string $modifier,
    string $flatKey,
  ): array {
    return $this->colorFieldBuilder->build(
      $title,
      $defaultValue,
      'apex_theme.settings',
      $flatKey,
      properties: ['#parents' => [$flatKey]],
      attributes: ['placeholder' => '#rrggbb'],
      wrapperAttributes: [
        'class' => ['apex-color-field__wrapper--' . $modifier],
      ],
    );
  }

  /**
   * Reads a string theme setting with a default.
   */
  private function stringSetting(
    string $key,
    string $themeName,
    string $default,
  ): string {
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);
    return is_string($value) ? $value : $default;
  }

  /**
   * Reads an integer theme setting with a default.
   */
  private function intSetting(
    string $key,
    string $themeName,
    int $default,
  ): int {
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);
    if ($value === NULL || $value === '') {
      return $default;
    }
    return (int) $value;
  }

  /**
   * Reads a boolean theme setting.
   */
  private function boolSetting(string $key, string $themeName): bool {
    return (bool) $this->themeSettingsProvider->getSetting($key, $themeName);
  }

}
