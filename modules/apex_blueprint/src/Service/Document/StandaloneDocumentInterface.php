<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Document;

use Drupal\apex\Service\Document\StandaloneDocumentInterface as ApexStandaloneDocumentInterface;

/**
 * The shared plumbing of an APEX standalone page (old name).
 *
 * @deprecated in apex:1.0.0 and is removed from apex:2.0.0. Use
 *   \Drupal\apex\Service\Document\StandaloneDocumentInterface instead.
 *
 * @see https://www.drupal.org/project/apex
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface StandaloneDocumentInterface extends ApexStandaloneDocumentInterface {

}
