<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

use Drupal\apex\Service\Document\StandaloneStylesheetsInterface;

/**
 * The style sheets a standalone page links (old name).
 *
 * @deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use
 *   \Drupal\apex\Service\Document\StandaloneStylesheetsInterface instead.
 *
 * @see https://www.drupal.org/project/apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BlueprintStylesheetsInterface extends StandaloneStylesheetsInterface {

}
