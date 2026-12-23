<?php

namespace App\Http\Controllers;

use App\Domain\Messaging\Contracts\MessageGateway;
use App\Domain\Messaging\MessagingSettings;
use App\Models\OutboundMessage;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Messages sent": every SMS / WhatsApp the system queued, with its delivery outcome.
 */
class MessageController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access, MessageGateway $gateway): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'messages.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'queued', 'sent', 'logged', 'failed', 'skipped'])],
            'channel' => ['nullable', Rule::in(['all', 'sms', 'whatsapp'])],
            'template' => ['nullable', Rule::in(['all', ...array_keys(MessagingSettings::EVENTS), 'test'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $channel = (string) ($filters['channel'] ?? 'all');
        $template = (string) ($filters['template'] ?? 'all');

        $messages = OutboundMessage::query()
            ->where('organization_id', $organizationId)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('to_phone', 'like', "%{$search}%")
                ->orWhere('recipient_name', 'like', "%{$search}%")
                ->orWhere('body', 'like', "%{$search}%")))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($channel !== 'all', fn ($query) => $query->where('channel', $channel))
            ->when($template !== 'all', fn ($query) => $query->where('template', $template))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $counts = OutboundMessage::query()
            ->where('organization_id', $organizationId)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return Inertia::render('messages/index', [
            'messages' => [
                'data' => $messages->getCollection()->map(fn (OutboundMessage $message) => [
                    'id' => $message->id,
                    'channel' => $message->channel,
                    'template' => $message->template,
                    'event' => MessagingSettings::EVENTS[$message->template] ?? ($message->template === 'test' ? 'Test message' : $message->template),
                    'recipientType' => $message->recipient_type,
                    'recipientName' => $message->recipient_name,
                    'toPhone' => $message->to_phone,
                    'body' => $message->body,
                    'status' => $message->status,
                    'provider' => $message->provider,
                    'providerMessageId' => $message->provider_message_id,
                    'error' => $message->error,
                    'attempts' => $message->attempts,
                    'createdAt' => $message->created_at->toIso8601String(),
                    'sentAt' => $message->sent_at?->toIso8601String(),
                ])->values(),
                'meta' => ['currentPage' => $messages->currentPage(), 'lastPage' => $messages->lastPage(), 'total' => $messages->total(), 'from' => $messages->firstItem(), 'to' => $messages->lastItem()],
            ],
            'counts' => [
                'sent' => (int) ($counts->get('sent') ?? 0),
                'logged' => (int) ($counts->get('logged') ?? 0),
                'failed' => (int) ($counts->get('failed') ?? 0),
                'queued' => (int) ($counts->get('queued') ?? 0),
            ],
            'gateway' => ['name' => $gateway->name(), 'delivers' => $gateway->delivers()],
            'filters' => ['search' => $search, 'status' => $status, 'channel' => $channel, 'template' => $template],
            'options' => ['templates' => [...MessagingSettings::EVENTS, 'test' => 'Test message']],
            'canConfigure' => $access->isOrganizationAdministrator($user),
        ]);
    }
}
