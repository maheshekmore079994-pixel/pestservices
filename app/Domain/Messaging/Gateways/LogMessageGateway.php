<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\MessageGateway;
use App\Domain\Messaging\GatewayResult;
use App\Models\OutboundMessage;
use Illuminate\Support\Facades\Log;

/**
 * Default gateway: writes the message to the application log. Safe for local work and
 * for a live system that has not signed up with an SMS provider yet.
 */
class LogMessageGateway implements MessageGateway
{
    public function name(): string
    {
        return 'log';
    }

    public function delivers(): bool
    {
        return false;
    }

    public function send(OutboundMessage $message): GatewayResult
    {
        Log::info('Outbound message (log gateway, not delivered)', [
            'id' => $message->id,
            'channel' => $message->channel,
            'to' => $message->to_phone,
            'template' => $message->template,
            'body' => $message->body,
        ]);

        return GatewayResult::logged();
    }
}
