<?php

namespace App\Policies;

use App\Enums\BusinessRole;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use App\Tasks\ApproverPicker;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->current_business_id !== null;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->belongsToBusiness($invoice->business_id);
    }

    /** Correcting details: managers, or the person who uploaded or submitted the invoice. */
    public function update(User $user, Invoice $invoice): bool
    {
        if ($user->roleIn($invoice->business_id)?->canManage() ?? false) {
            return true;
        }

        return $user->belongsToBusiness($invoice->business_id) && $this->isTheirs($user, $invoice);
    }

    public function submit(User $user, Invoice $invoice): bool
    {
        return $this->update($user, $invoice);
    }

    public function approve(User $user, Invoice $invoice): bool
    {
        return app(ApproverPicker::class)->mayDecide($user, $invoice);
    }

    public function reject(User $user, Invoice $invoice): bool
    {
        return $this->approve($user, $invoice);
    }

    private function isTheirs(User $user, Invoice $invoice): bool
    {
        if ($invoice->submitted_by === $user->getKey()) {
            return true;
        }

        return $invoice->document_id !== null
            && Document::withTrashed()->whereKey($invoice->document_id)->value('uploaded_by') === $user->getKey();
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->hasRoleIn($invoice->business_id, BusinessRole::Owner);
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        return $user->roleIn($invoice->business_id)?->canManage() ?? false;
    }

    /** Correcting a recorded payment is owner-only. */
    public function undoPayment(User $user, Invoice $invoice): bool
    {
        return $user->hasRoleIn($invoice->business_id, BusinessRole::Owner);
    }
}
