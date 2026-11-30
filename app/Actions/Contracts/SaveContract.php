<?php

declare(strict_types=1);

namespace App\Actions\Contracts;

use App\Enums\DocumentType;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveContract
{
    /** @param array<string, mixed> $attributes from ContractForm::toModelAttributes() */
    public function handle(?Contract $contract, array $attributes, User $user, ?Document $document = null): Contract
    {
        return DB::transaction(function () use ($contract, $attributes, $user, $document): Contract {
            if ($contract === null) {
                $contract = Contract::create([
                    ...$attributes,
                    'business_id' => $user->current_business_id,
                    'document_id' => $document?->id,
                ]);

                if ($document !== null && $document->type !== DocumentType::Contract) {
                    $document->update(['type' => DocumentType::Contract]);
                }

                AuditLog::record('contract.created', $contract, ['title' => $contract->title]);

                return $contract;
            }

            $contract->fill($attributes);
            $changed = array_keys($contract->getDirty());

            if ($changed !== []) {
                $contract->save();
                AuditLog::record('contract.updated', $contract, ['fields' => $changed]);
            }

            return $contract;
        });
    }
}
