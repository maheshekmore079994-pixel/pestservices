<?php

namespace App\Domain\Messaging;

use App\Models\Organization;

/**
 * Organization-level messaging preferences stored in `organizations.settings['messaging']`.
 */
class MessagingSettings
{
    public const EVENTS = [
        'appointment.scheduled' => 'Client: visit booked',
        'appointment.rescheduled' => 'Client: visit moved to a new time',
        'appointment.cancelled' => 'Client: visit cancelled',
        'appointment.en_route' => 'Client: technician on the way',
        'visit.completed' => 'Client: service done, report link',
        'appointment.assigned' => 'Technician: new visit assigned',
    ];

    public const CHANNELS = ['sms', 'whatsapp'];

    /** @return array{enabled: bool, channel: string, events: array<string, bool>, sender_name: string} */
    public static function for(Organization $organization): array
    {
        /** @var array<string, mixed> $stored */
        $stored = is_array($organization->settings['messaging'] ?? null) ? $organization->settings['messaging'] : [];
        $events = [];
        foreach (array_keys(self::EVENTS) as $event) {
            $events[$event] = (bool) (($stored['events'][$event] ?? true));
        }
        $channel = is_string($stored['channel'] ?? null) && in_array($stored['channel'], self::CHANNELS, true)
            ? $stored['channel']
            : 'sms';

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'channel' => $channel,
            'events' => $events,
            'sender_name' => is_string($stored['sender_name'] ?? null) && $stored['sender_name'] !== ''
                ? $stored['sender_name']
                : $organization->name,
        ];
    }

    public static function eventEnabled(Organization $organization, string $event): bool
    {
        $settings = self::for($organization);

        return $settings['enabled'] && ($settings['events'][$event] ?? false);
    }
}
