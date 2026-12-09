<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Controller;

use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\apex_schemes\Service\Ai\AiSchemeResult;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The two AI-backed Ajax generation endpoints.
 *
 * They live in apex_schemes rather than apex_ai_gateway because they return a
 * color scheme; the permission exists because they spend the site owner's
 * API budget.
 *
 * Both 503 when no AI transport is installed or configured, so a caller need
 * not distinguish the two cases.
 *
 * Failure responses are deliberately generic: the provider's message can echo
 * a partially masked API key (OpenAI on a 401) or an absolute server path, so
 * the detail goes to the log and the caller gets a fixed string.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeAiController extends ControllerBase {

  /**
   * Constructs a SchemeAiController object.
   *
   * @param \Drupal\apex_schemes\Service\Ai\AiColorServiceInterface $aiColorService
   *   The AI color scheme service.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   */
  public function __construct(
    private readonly AiColorServiceInterface $aiColorService,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static(
      $container->get('apex_schemes.ai_color_service'),
      $container->get('file_system'),
    );
    $instance->setStringTranslation($container->get('string_translation'));
    return $instance;
  }

  /**
   * Generates colors from an AI prompt.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with generated colors.
   */
  public function generateFromPrompt(Request $request): JsonResponse {
    $data = json_decode($request->getContent(), TRUE);
    $data = is_array($data) ? $data : [];
    $prompt = $data['prompt'] ?? '';
    $mode = is_string($data['mode'] ?? NULL) ? $data['mode'] : 'mixed';

    if (empty($prompt) || !is_string($prompt)) {
      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->t('No prompt provided.')->render(),
      ], 400);
    }

    // This message is ours, not the provider's — it names the missing module
    // or setting and is safe to return.
    if (!$this->aiColorService->isAvailable()) {
      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->aiColorService->getUnavailabilityReason(),
      ], 503);
    }

    return $this->respond(
      $this->aiColorService->generateFromPrompt($prompt, $mode),
      $this->t('AI color scheme generated successfully.')->render(),
    );
  }

  /**
   * Generates colors from an uploaded image.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request object.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON response with generated colors.
   */
  public function generateFromImage(Request $request): JsonResponse {
    $data = json_decode($request->getContent(), TRUE);
    $data = is_array($data) ? $data : [];
    $fid = $data['fid'] ?? NULL;
    $mode = is_string($data['mode'] ?? NULL) ? $data['mode'] : 'mixed';

    if (empty($fid)) {
      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->t('No image file ID provided.')->render(),
      ], 400);
    }

    try {
      $file = $this->entityTypeManager()->getStorage('file')->load($fid);

      if (!$file) {
        return new JsonResponse([
          'success' => FALSE,
          'error' => $this->t('File not found.')->render(),
        ], 404);
      }

      // The fid is request input: accept only an image the requesting user
      // owns, in a local stream scheme.
      // ColorSchemeEditForm::resolveOwnedImagePath() applies the same checks.
      $scheme = StreamWrapperManager::getScheme((string) $file->getFileUri());
      $ownsFile = (int) $file->getOwnerId() === (int) $this->currentUser()->id();
      $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
      if (!$ownsFile
        || !in_array($scheme, ['public', 'temporary'], TRUE)
        || !$isImage) {
        return new JsonResponse([
          'success' => FALSE,
          'error' => $this->t('Invalid image file.')->render(),
        ], 403);
      }

      $imagePath = $this->fileSystem->realpath($file->getFileUri());

      if (!$imagePath || !is_file($imagePath)) {
        return new JsonResponse([
          'success' => FALSE,
          'error' => $this->t('Image file not accessible.')->render(),
        ], 404);
      }
    }
    catch (\Exception $e) {
      $this->getLogger('apex_schemes')->error(
        'Failed to load image file: @message',
        ['@message' => $e->getMessage()],
      );

      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->t('Failed to load image file.')->render(),
      ], 500);
    }

    if (!$this->aiColorService->isAvailable()) {
      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->aiColorService->getUnavailabilityReason(),
      ], 503);
    }

    return $this->respond(
      $this->aiColorService->generateFromImage($imagePath, $mode),
      $this->t('Colors extracted from image successfully.')->render(),
    );
  }

  /**
   * Renders a generation outcome, revealing none of the upstream detail.
   *
   * AiSchemeResult::$error is a provider response body (see apex_ai_gateway's
   * ClaudeProvider and OpenAiProvider) or a filesystem message, and an OpenAI
   * 401 body echoes a partially masked key. It goes to the log, never to the
   * response.
   *
   * @param \Drupal\apex_schemes\Service\Ai\AiSchemeResult $result
   *   The outcome.
   * @param string $message
   *   The success message.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The response.
   */
  private function respond(
    AiSchemeResult $result,
    string $message,
  ): JsonResponse {
    if (!$result->success) {
      $this->getLogger('apex_schemes')->error(
        'AI color generation failed: @message',
        ['@message' => $result->error ?? 'Unknown error'],
      );

      return new JsonResponse([
        'success' => FALSE,
        'error' => $this->t('AI generation failed. The details were written to the log.')->render(),
      ], 500);
    }

    return new JsonResponse([
      'success' => TRUE,
      'regions' => $result->regions,
      'warnings' => $result->warnings,
      'message' => $message,
    ]);
  }

}
