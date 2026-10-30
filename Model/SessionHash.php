<?php
/**
 * Copyright © Byte8 Ltd. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Byte8\AiVisibility\Model;

use Magento\Framework\Session\SessionManagerInterface;

/**
 * A one-way hash of the current session id: enough to tie a referral to an
 * order placed later in the same session, without storing the id itself.
 */
class SessionHash
{
    public function __construct(private readonly SessionManagerInterface $session)
    {
    }

    public function current(): ?string
    {
        $id = (string) $this->session->getSessionId();

        return $id === '' ? null : hash('sha256', $id);
    }
}
