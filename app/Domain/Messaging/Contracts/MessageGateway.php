<?php

namespace App\Domain\Messaging\Contracts;

use App\Domain\Messaging\GatewayResult;
use App\Models\OutboundMessage;

interface MessageGateway
{
    /** Short machine name recorded on every message this gateway handles (log, twilio). */
    public function name(): string;

    /** Whether this gateway really delivers messages to phones. */
    public function delivers(): bool;

    public function send(OutboundMessage $message): GatewayResult;
}
