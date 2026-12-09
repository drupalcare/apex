<?php

declare(strict_types=1);

namespace Drupal\apex_comment\Service\Comment;

use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\comment\CommentInterface;

/**
 * Interface for Comment Preprocessor service.
 *
 * This service handles the preprocessing of comment entities for APEX theme,
 * providing enhanced display options including heading order, date formatting,
 * and visibility controls for various comment elements.
 *
 * Theme settings remain in the theme; this service only processes the data
 * based on those settings. Default values are owned by ApexCommentDefaults;
 * the constants below alias it so callers keep a single source of truth.
 *
 * @package Drupal\apex_comment\Service\Comment
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CommentPreprocessorInterface {

  /**
   * Default date format for comments.
   */
  public const DEFAULT_DATE_FORMAT = ApexCommentDefaults::DATE_FORMAT;

  /**
   * Relative date format identifier.
   */
  public const DATE_FORMAT_RELATIVE = 'apex_relative';

  /**
   * Default heading tag for comment titles.
   */
  public const DEFAULT_TITLE_TAG = ApexCommentDefaults::TITLE_TAG;

  /**
   * Preprocesses comment variables for theming.
   *
   * Enhances the comment template variables with:
   * - Heading order control (before/after author info)
   * - Formatted date based on theme settings
   * - Visibility flags for author, date, picture, permalink, new indicator
   * - Unique title ID for ARIA accessibility
   * - Reply count for threaded comments.
   *
   * @param array<string, mixed> $variables
   *   The preprocess variables array, passed by reference.
   *   Expected keys:
   *   - elements: Array with '#comment' key containing CommentInterface.
   *   Modified/added keys:
   *   - heading_first: (bool) Whether heading appears before author info.
   *   - show_permalink: (bool) Whether to show permalink.
   *   - show_author: (bool) Whether to show author name.
   *   - show_date: (bool) Whether to show comment date.
   *   - show_picture: (bool) Whether to show user picture.
   *   - show_new_indicator: (bool) Whether to show new comment badge.
   *   - title_tag: (string) The heading tag (h2-h6).
   *   - formatted_date: (string) The formatted date string.
   *   - datetime: (string) ISO 8601 date for <time> element.
   *   - title_id: (string) Unique ID for aria-labelledby.
   *   - has_replies: (bool) Whether comment has child replies.
   *   - replies_count: (int) Number of direct child replies.
   */
  public function preprocess(array &$variables): void;

  /**
   * Gets the display settings for comments.
   *
   * Retrieves all comment-related theme settings with defaults.
   *
   * @return array{heading_first: bool, date_format: string, title_tag: string, show_permalink: bool, show_author: bool, show_date: bool, show_picture: bool, show_new_indicator: bool}
   *   Settings array with keys:
   *   - heading_first: (bool) Display heading before author info.
   *   - date_format: (string) Date format machine name.
   *   - title_tag: (string) Heading tag for comment title.
   *   - show_permalink: (bool) Show permalink link.
   *   - show_author: (bool) Show author name.
   *   - show_date: (bool) Show comment date.
   *   - show_picture: (bool) Show user picture.
   *   - show_new_indicator: (bool) Show new comment indicator. FALSE whenever
   *     core's history module is uninstalled, since only it reveals the badge.
   */
  public function getDisplaySettings(): array;

  /**
   * Formats a comment date according to theme settings.
   *
   * @param int $timestamp
   *   The Unix timestamp to format.
   * @param string $format
   *   The date format machine name, or 'apex_relative' for relative time.
   *
   * @return string
   *   The formatted date string.
   */
  public function formatDate(int $timestamp, string $format): string;

  /**
   * Gets the reply count for a comment.
   *
   * Queries for direct child comments (not nested descendants).
   *
   * @param \Drupal\comment\CommentInterface $comment
   *   The parent comment entity.
   *
   * @return int
   *   The number of direct child replies.
   */
  public function getReplyCount(CommentInterface $comment): int;

}
