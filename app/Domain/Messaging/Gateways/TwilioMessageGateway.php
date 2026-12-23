<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\MessageGateway;
use App\Domain\Messaging\GatewayResult;
use App\Models\OutboundMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Twilio Programmable Messaging: one HTTP API for SMS and WhatsApp.
 * Credentials come from config/services.php (TWILIO_* environment variables).
 */
class TwilioMessageGateway implements MessageGateway
{
    public function name(): string
    {
        return 'twilio';
    }

    public function delivers(): bool
    {
        return true;
    }

    public function send(OutboundMessage $message): GatewayResult
    {
        $sid = (string) config('services.twilio.sid');
        $token = (string) config('services.twilio.token');
        $from = $message->channel === 'whatsapp'
            ? (string) config('services.twilio.whatsapp_from')
            : (string) config('services.twilio.sms_from');

        if ($sid === '' || $token === '' || $from === '') {
            return GatewayResult::failed('Twilio is not configured: set TWILIO_SID, TWILIO_TOKEN and the sender numbers.');
        }

        $prefix = $message->channel === 'whatsapp' ? 'whatsapp:' : '';

        try {
            $response = Http::asForm()
                ->withBasicAuth($sid, $token)
                ->timeout(15)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'To' => $prefix.$message->to_phone,
                    'From' => str_starts_with($from, 'whatsapp:') || $prefix === '' ? $from : $prefix.$from,
                    'Body' => $message->body,
                ]);
        } catch (ConnectionException $exception) {
            return GatewayResult::failed('Could not reach Twilio: '.$exception->getMessage());
        }

        if ($response->failed()) {
            $detail = $response->json('message');

            return GatewayResult::failed(is_string($detail) ? $detail : "Twilio returned HTTP {$response->status()}.");
        }

        $providerId = $response->json('sid');

        return GatewayResult::sent(is_string($providerId) ? $providerId : null);
    }
}
