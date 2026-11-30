<?php

use App\Actions\Documents\ReprocessDocument;
use App\Enums\DocumentStatus;
use App\Livewire\Forms\DocumentDetailsForm;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Document;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('Document')] class extends Component
{
    #[Locked]
    public Document $document;

    public DocumentDetailsForm $form;

    public bool $editing = false;

    public function mount(Document $document): void
    {
        $this->authorize('view', $document);

        $this->document = $this->withRelations($document);
        $this->form->setFrom($this->document);
    }

    #[Computed]
    public function categories()
    {
        return Category::query()->orderBy('name')->get(['id', 'name']);
    }

    public function startEditing(): void
    {
        $this->authorize('update', $this->document);

        $this->form->setFrom($this->document);
        $this->resetValidation();
        $this->editing = true;
    }

    public function cancelEditing(): void
    {
        $this->resetValidation();
        $this->editing = false;
    }

    public function saveDetails(): void
    {
        $this->authorize('update', $this->document);

        $this->document = $this->withRelations($this->form->save($this->document));
        $this->editing = false;
    }

    /** Called every few seconds while the document is pending or processing. */
    public function refreshStatus(): void
    {
        $this->document = $this->withRelations($this->document->refresh());
    }

    public function reprocess(ReprocessDocument $reprocessDocument): void
    {
        $this->authorize('update', $this->document);
        abort_unless($this->document->status === DocumentStatus::Failed, 422, 'Only failed documents can be processed again.');

        $reprocessDocument->handle($this->document);

        $this->refreshStatus();
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->document);

        $this->document->delete(); // soft delete: the row and file are kept for recovery and audit

        AuditLog::record('document.deleted', $this->document, ['name' => $this->document->original_name]);

        session()->flash('status', "Deleted {$this->document->original_name}.");

        $this->redirectRoute('documents.index', navigate: true);
    }

    /** Everything the page shows, loaded in one place, so nothing is lazy-loaded later. */
    private function withRelations(Document $document): Document
    {
                return $document->load(['category', 'uploader', 'latestExtraction', 'invoice', 'duplicateOf']);
    }
};
?>

<div class="space-y-6" @if ($document->status->isActive()) wire:poll.3s="refreshStatus" @endif>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('documents.index') }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-900">&larr; Documents</a>
            <h2 class="mt-1 truncate text-xl font-semibold tracking-tight text-zinc-900">{{ $document->original_name }}</h2>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <x-ui.badge :color="$document->status->color()">{{ $document->status->label() }}</x-ui.badge>
                <x-ui.badge>{{ $document->type->label() }}</x-ui.badge>
                @if ($document->category)
                    <x-ui.badge :color="$document->category->color">{{ $document->category->name }}</x-ui.badge>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($document->status === \App\Enums\DocumentStatus::ReviewRequired)
                @can('update', $document)
                    <a
                        href="{{ route('documents.review', $document) }}"
                        wire:navigate
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500"
                    >
                        <flux:icon.check-badge class="size-4" />
                        Review &amp; verify
                    </a>
                @endcan
            @endif

            @can('update', $document)
                @unless ($editing)
                    <button
                        type="button"
                        wire:click="startEditing"
                        class="inline-flex items-center gap-2 rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        <flux:icon.pencil-square class="size-4" />
                        Edit details
                    </button>
                @endunless
            @endcan

            @can('delete', $document)
                <button
                    type="button"
                    wire:click="delete"
                    wire:confirm="Delete {{ $document->original_name }}? Owners can ask for it to be restored later."
                    class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-white px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50"
                >
                    <flux:icon.trash class="size-4" />
                    Delete
                </button>
            @endcan

            @if ($document->hasFile())
                <a
                    href="{{ route('documents.download', $document) }}"
                    class="inline-flex items-center gap-2 rounded-lg border border-zinc-300 bg-white px-4 py-2 text-sm font-semibold text-zinc-700 hover:bg-zinc-50"
                >
                    <flux:icon.arrow-down-tray class="size-4" />
                    Download
                </a>
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-document.preview :document="$document" />
        </div>

        <div class="space-y-6">
            @if ($editing)
                <form wire:submit="saveDetails" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
                    <h3 class="text-sm font-semibold text-zinc-900">Edit details</h3>

                    <div>
                        <label for="doc-name" class="block text-sm font-medium text-zinc-700">Name</label>
                        <div class="mt-1 flex rounded-lg border border-zinc-300 shadow-sm focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20">
                            <input id="doc-name" type="text" wire:model="form.name" class="min-w-0 flex-1 rounded-l-lg border-0 px-3 py-2 text-sm focus:outline-none">
                            <span class="flex items-center rounded-r-lg bg-zinc-50 px-3 text-sm text-zinc-500">
                                .{{ pathinfo($document->original_name, PATHINFO_EXTENSION) }}
                            </span>
                        </div>
                        @error('form.name') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="doc-category" class="block text-sm font-medium text-zinc-700">Category</label>
                        <select id="doc-category" wire:model="form.categoryId" class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                            <option value="">Uncategorised</option>
                            @foreach ($this->categories as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                        @error('form.categoryId') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="doc-type" class="block text-sm font-medium text-zinc-700">Type</label>
                        <select id="doc-type" wire:model="form.type" class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm">
                            @foreach (\App\Enums\DocumentType::cases() as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        @error('form.type') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="doc-summary" class="block text-sm font-medium text-zinc-700">Notes</label>
                        <textarea id="doc-summary" wire:model="form.summary" rows="3" class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm shadow-sm" placeholder="Anything worth remembering about this document"></textarea>
                        @error('form.summary') <p class="mt-1 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="cancelEditing" class="rounded-lg px-4 py-2 text-sm text-zinc-600 hover:bg-zinc-100">Cancel</button>
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Save</button>
                    </div>
                </form>
            @endif

            <x-document.status-banners :document="$document" />

                       @if ($document->invoice)
                <x-document.saved-record :invoice="$document->invoice" :type="$document->type" />
                <x-document.contract-link :document="$this->document" />
            @endif

            @if ($document->duplicateOf)
                <x-ui.notice tone="warning" title="Duplicate">
                    This document is a copy of
                    <a href="{{ route('invoices.show', $document->duplicateOf) }}" wire:navigate class="font-semibold underline">
                        {{ $document->duplicateOf->supplier_name }} {{ $document->duplicateOf->invoice_number }}</a>,
                    so it wasn't saved again. You can delete it if you don't need it.
                </x-ui.notice>
            @endif

            <x-document.extraction-card :document="$document" />

            <x-document.details-card :document="$document" />

            <x-document.extracted-text :document="$document" />
        </div>
    </div>
</div>
