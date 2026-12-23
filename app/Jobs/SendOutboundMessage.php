<?php

namespace App\Jobs;

use App\Domain\Messaging\Contracts\MessageGateway;
use App\Models\OutboundMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOutboundMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $messageId) {}

    public function handle(MessageGateway $gateway): void
    {
        $message = OutboundMessage::query()->find($this->messageId);
        if ($message === null || ! in_array($message->status, ['queued', 'failed'], true)) {
            return;
        }

        $message->forceFill(['attempts' => $message->attempts + 1, 'provider' => $gateway->name()])->save();
        $result = $gateway->send($message);

        $message->forceFill([
            'status' => $result->status,
            'provider_message_id' => $result->providerMessageId,
            'error' => $result->error,
            'sent_at' => in_array($result->status, ['sent', 'logged'], true) ? now() : null,
        ])->save();

        if ($result->status === 'failed' && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 120);
        }
    }
}
