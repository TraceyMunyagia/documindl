<?php

namespace App\Console\Commands;

use App\Ai\Extraction\FieldExtractionService;
use App\Contracts\DocumentClassifier;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Document;
use Illuminate\Console\Command;

class ReExtractCommand extends Command
{
    protected $signature = 'documind:reextract
        {document? : One document ID}
        {--all-missing : Every document waiting for review that has text but no extraction yet}';

    protected $description = 'Run field extraction again for documents waiting for review (text is not re-read)';

    public function handle(FieldExtractionService $fields, DocumentClassifier $classifier): int
    {
        if (! $this->argument('document') && ! $this->option('all-missing')) {
            $this->components->error('Give a document ID, or use --all-missing.');

            return self::FAILURE;
        }

        // Console: no signed-in user, so every business is included.
        $documents = Document::query()
            ->where('status', DocumentStatus::ReviewRequired->value)
            ->whereNotNull('extracted_text')
            ->when($this->argument('document'), fn ($query, $id) => $query->whereKey($id))
            ->when($this->option('all-missing'), fn ($query) => $query->whereDoesntHave('extractions'))
            ->get();

        if ($documents->isEmpty()) {
            $this->components->info('Nothing to re-extract.');

            return self::SUCCESS;
        }

        foreach ($documents as $document) {
            $hint = $document->type !== DocumentType::Other
                ? $document->type
                : $classifier->classify($document->extracted_text);

            $extraction = $fields->run($document, $hint, mayRetry: false);

            if ($document->type === DocumentType::Other) {
                $document->update(['type' => $extraction->detected_type]);
            }

            $this->components->twoColumnDetail(
                "#{$document->id} {$document->original_name}",
                "{$extraction->provider} · " . count($extraction->missing_fields) . ' missing',
            );
        }

        return self::SUCCESS;
    }
}
