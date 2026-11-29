<?php

namespace App\Http\Controllers;

use App\Enums\MessageChannel;
use App\Http\Resources\MessageResource;
use App\Models\Message;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    private const array FILTERS = ['all', 'whatsapp', 'email', 'failed'];

    /**
     * Every message sent to clients, newest first, with the number or address it went to.
     */
    public function index(Request $request): Response
    {
        $filter = in_array($request->string('filter')->value(), self::FILTERS, true) ? $request->string('filter')->value() : 'all';
        $search = trim($request->string('search')->value());

        $messages = Message::query()
            ->where('direction', 'outbound')
            ->with([
                'client' => fn ($query) => $query->withTrashed()->select(['id', 'name']),
                'contact:id,name',
                'messageable' => fn (MorphTo $morph) => $morph->morphWith([Subscription::class => ['product:id,name']]),
            ])
            ->when($filter === 'whatsapp', fn (Builder $query) => $query->whereIn('channel', [MessageChannel::WhatsAppApi, MessageChannel::WhatsAppLink]))
            ->when($filter === 'email', fn (Builder $query) => $query->where('channel', MessageChannel::Email))
            ->when($filter === 'failed', fn (Builder $query) => $query->where('status', 'failed'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('recipient', 'like', '%'.ltrim($search, '+').'%')
                ->orWhereHas('client', fn (Builder $query) => $query->withTrashed()->where('name', 'like', "%{$search}%"))
                ->orWhereHas('contact', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('messages/index', [
            'messages' => MessageResource::collection($messages),
            'filters' => ['filter' => $filter, 'search' => $search],
            'counts' => [
                'failed' => Message::query()->where('direction', 'outbound')->where('status', 'failed')->count(),
            ],
        ]);
    }
}
