<?php

declare(strict_types=1);

namespace App\Actions\Review;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Exceptions\DocumentAlreadyReviewedException;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** "It's this one": the document is a copy of an invoice we already have. No new record. */
final class MarkDocumentAsDuplicate
{
    public function handle(Document $document, User $reviewer, Invoice $original): void
    {
        if ($original->business_id !== $document->business_id) {
            throw new InvalidArgumentException('The original invoice belongs to another business.');
        }

        DB::transaction(function () use ($document, $reviewer, $original): void {
            $locked = Document::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== DocumentStatus::ReviewRequired) {
                throw DocumentAlreadyReviewedException::for($locked);
            }

            $locked->latestExtraction?->update([
                'verified_at' => now(),
                'verified_by' => $reviewer->getKey(),
                'final_fields' => ['duplicate_of_invoice_id' => $original->getKey()],
                'corrections' => [],
            ]);

            $locked->fill([
                'type' => $original->isReceipt() ? DocumentType::Receipt : DocumentType::Invoice,
                'duplicate_of_invoice_id' => $original->getKey(),
                'processing_note' => null,
            ])->save();

            $locked->transitionTo(DocumentStatus::Completed);

            AuditLog::record('document.marked_duplicate', $locked, ['invoice_id' => $original->getKey()]);
        });
    }
}
