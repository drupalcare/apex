<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionGroup;

use Drupal\ai\Attribute\FunctionGroup;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The group APEX's design-system tools are filed under.
 *
 * A `FunctionGroup` is presentation only (read by the tool-picker UI,
 * `Element/ToolsLibrary.php:80`, and `ai_api_explorer`). `FunctionCall`
 * requires a plugin id identical to or prefixed with its group, so every tool
 * is `apex_design:*`; that ties ids to this group rather than the module, so a
 * tool can move modules without invalidating saved assistant selections.
 * `ai_content_suggestions` and `ai_automators` follow the same convention.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionGroup
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionGroup(
  id: 'apex_design',
  group_name: new TranslatableMarkup('APEX design system'),
  description: new TranslatableMarkup('Read the live design system: regions, color schemes, typography and contrast. These tools report what the site currently looks like; none of them changes it.'),
)]
final class ApexDesign extends PluginBase {

}
