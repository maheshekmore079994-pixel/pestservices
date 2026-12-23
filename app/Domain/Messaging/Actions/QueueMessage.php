<?php

namespace App\Domain\Messaging\Actions;

use App\Domain\Messaging\MessagingSettings;
use App\Domain\Messaging\Templates;
use App\Jobs\SendOutboundMessage;
use App\Models\Organization;
use App\Models\OutboundMessage;
use App\Support\PhoneNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a message should go out, records it, and queues delivery.
 * Returns null when nothing was queued (event switched off, no phone, or already sent).
 */
class QueueMessage
{
    /**
     * @param  array<string, string|int|float|null>  $vars
     * @param  array{type: string, id?: string|null, name?: string|null}  $recipient
     */
    public function handle(
        Organization $organization,
        string $template,
        ?string $phone,
        array $vars,
        array $recipient,
        ?Model $related = null,
        ?string $branchId = null,
        ?int $triggeredBy = null,
        ?string $locale = null,
        ?string $variant = null,
        bool $force = false,
    ): ?OutboundMessage {
        if (! Templates::exists($template)) {
            return null;
        }
        if (! $force && ! MessagingSettings::eventEnabled($organization, $template)) {
            return null;
        }

        $to = self::toE164($phone);
        if ($to === null) {
            return null;
        }

        $settings = MessagingSettings::for($organization);
        $locale = $locale !== null && array_key_exists($locale, (array) config('naturepest.locales')) ? $locale : $organization->default_locale;
        $body = Templates::render($template, $locale, ['org' => $settings['sender_name'], ...$vars]);
        $relatedType = $related?->getMorphClass();
        $relatedId = $related === null ? null : (string) $related->getKey();
        $key = hash('sha256', implode('|', [$template, $relatedType ?? '', $relatedId ?? '', $to, $variant ?? '']));

        try {
            $message = DB::transaction(fn () => OutboundMessage::create([
                'organization_id' => $organization->id,
                'branch_id' => $branchId,
                'channel' => $settings['channel'],
                'template' => $template,
                'locale' => $locale,
                'recipient_type' => $recipient['type'],
                'recipient_id' => $recipient['id'] ?? null,
                'recipient_name' => $recipient['name'] ?? null,
                'to_phone' => $to,
                'body' => $body,
                'status' => 'queued',
                'related_type' => $relatedType,
                'related_id' => $relatedId,
                'triggered_by' => $triggeredBy,
                'idempotency_key' => $key,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null; // Already queued or sent for this exact event.
        }

        SendOutboundMessage::dispatch($message->id)->afterCommit();

        return $message;
    }

    /** "+91 98765 43210", "09876543210" and "9876543210" all become +919876543210. */
    public static function toE164(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $raw = preg_replace('/[^\d+]/', '', $phone) ?? '';
        if (str_starts_with($raw, '+') && strlen($raw) >= 11) {
            return '+'.preg_replace('/\D/', '', $raw);
        }
        $national = PhoneNumbers::normalize($phone);
        if ($national === null || strlen($national) < 10) {
            return null;
        }
        if (strlen($national) === 10) {
            return '+'.config('naturepest.messaging.default_country_code', '91').$national;
        }

        return '+'.$national;
    }
}
