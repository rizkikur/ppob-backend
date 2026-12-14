<?php

namespace App\Domain\Wallet\Http\Resources;

use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Wallet\Models\TopupRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TopupRequest */
class TopupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $expectedTransferCents = $this->expectedTransferCents();
        $now = now();
        $windowClosed = $this->transferWindowClosed($now);
        $destination = $this->isManualTransfer()
            ? ($this->gateway_payload['transfer_destination'] ?? null)
            : null;

        return [
            'id' => $this->id,
            'amount' => $this->amount_cents?->toCents(),
            'amount_display' => $this->amount_cents?->format(),
            'unique_code' => $this->unique_code,
            'unique_code_display' => $this->formattedUniqueCode(),
            'total_transfer' => $expectedTransferCents,
            'total_transfer_display' => Money::fromCents($expectedTransferCents)->format(),
            'method' => $this->method,
            'payment_gateway' => $this->payment_gateway,
            'gateway_ref' => $this->gateway_ref,
            'payment_url' => $this->getPaymentUrl(),
            'transfer_destination' => $destination,
            'status' => $this->displayStatus($now),
            'server_now' => $now->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'transfer_window_closed' => $windowClosed,
            'requires_reconciliation' => $this->requiresReconciliation(),
            'can_upload_proof' => $this->canUploadProof($now),
            'has_proof' => $this->hasProof(),
            'proof_uploaded_at' => $this->proof_uploaded_at?->toISOString(),
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'verified_amount' => $this->verified_amount_cents?->toCents(),
            'verified_amount_display' => $this->verified_amount_cents?->format(),
            'unique_code_revenue' => $this->unique_code_revenue_cents?->toCents(),
            'unique_code_revenue_display' => $this->unique_code_revenue_cents?->format(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
