<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\Message;
use App\Models\Subscription;
use App\Services\WhatsApp\WhatsAppTemplates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subject = $this->messageable;

        return [
            'id' => $this->id,
            'channel' => $this->channel->value,
            'channel_label' => $this->channel->label(),
            'template' => $this->template,
            'template_label' => WhatsAppTemplates::definitions()[$this->template]['label'] ?? Str::headline($this->template),
            'recipient' => $this->recipient,
            'body' => $this->body,
            'status' => $this->status,
            'error' => $this->error,
            'client_id' => $this->client_id,
            'client_name' => $this->client?->name,
            'contact_name' => $this->contact?->name,
            'invoice_id' => $subject instanceof Invoice ? $subject->id : null,
            'subject_label' => match (true) {
                $subject instanceof Invoice => $subject->number ?? 'Draft invoice',
                $subject instanceof Subscription => $subject->product?->name,
                default => null,
            },
            'sent_at' => ($this->sent_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
