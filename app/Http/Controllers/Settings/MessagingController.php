<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Contracts\MessageGateway;
use App\Domain\Messaging\MessagingSettings;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization messaging preferences (administrators only): channel, which events send, test send.
 */
class MessagingController extends Controller
{
    public function edit(Request $request, OrganizationAccess $access, MessageGateway $gateway): Response
    {
        $organization = $this->organization($request, $access);

        return Inertia::render('settings/messaging', [
            'settings' => MessagingSettings::for($organization),
            'events' => MessagingSettings::EVENTS,
            'channels' => MessagingSettings::CHANNELS,
            'gateway' => ['name' => $gateway->name(), 'delivers' => $gateway->delivers()],
            'organizationName' => $organization->name,
        ]);
    }

    public function update(Request $request, OrganizationAccess $access, RecordAuditEvent $audit): RedirectResponse
    {
        $organization = $this->organization($request, $access);
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'channel' => ['required', Rule::in(MessagingSettings::CHANNELS)],
            'sender_name' => ['nullable', 'string', 'max:40'],
            // The list of enabled event keys; anything not listed is switched off.
            'events' => ['present', 'array'],
            'events.*' => ['string', Rule::in(array_keys(MessagingSettings::EVENTS))],
        ]);

        $settings = $organization->settings ?? [];
        $settings['messaging'] = [
            'enabled' => (bool) $validated['enabled'],
            'channel' => $validated['channel'],
            'sender_name' => $validated['sender_name'] ?? null,
            'events' => collect(array_keys(MessagingSettings::EVENTS))
                ->mapWithKeys(fn (string $event): array => [$event => in_array($event, $validated['events'], true)])
                ->all(),
        ];
        $organization->forceFill(['settings' => $settings])->save();
        $audit->handle($request, $organization->id, 'settings.messaging.updated', $organization, $settings['messaging']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Messaging settings saved.']);

        return back();
    }

    public function test(Request $request, OrganizationAccess $access, QueueMessage $queue, MessageGateway $gateway): RedirectResponse
    {
        $organization = $this->organization($request, $access);
        $validated = $request->validate(['phone' => ['required', 'string', 'max:32']]);
        /** @var User $user */
        $user = $request->user();

        $message = $queue->handle(
            organization: $organization,
            template: 'test',
            phone: $validated['phone'],
            vars: [],
            recipient: ['type' => 'test', 'id' => (string) $user->id, 'name' => $user->name],
            triggeredBy: $user->id,
            variant: (string) now()->getTimestamp(),
            force: true,
        );

        if ($message === null) {
            return back()->withErrors(['phone' => 'That does not look like a mobile number we can send to.']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $gateway->delivers()
                ? "Test message queued to {$message->to_phone}. Check Messages sent for the result."
                : 'Test message written to the log (no SMS provider configured yet). See Messages sent.',
        ]);

        return back();
    }

    private function organization(Request $request, OrganizationAccess $access): Organization
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->isOrganizationAdministrator($user), 403);

        return Organization::query()->findOrFail($access->currentOrganizationId($user));
    }
}
