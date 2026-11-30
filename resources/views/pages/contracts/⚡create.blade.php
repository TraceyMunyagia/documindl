<?php

use App\Actions\Contracts\SaveContract;
use App\Agreements\ContractExtractor;
use App\Exceptions\ContractExtractionException;
use App\Livewire\Forms\ContractForm;
use App\Models\Contract;
use App\Models\Document;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.documind')] #[Title('New contract')] class extends Component
{
    public ContractForm $form;

    #[Locked]
    public ?int $documentId = null;

    public bool $aiFilled = false;

    public function mount(): void
    {
        abort_unless($this->canManage(), 403);

        $this->form->currency = auth()->user()->currentBusiness->currency;

        if ($id = request()->integer('document')) {
            $document = Document::query()->findOrFail($id); // this business only

            if ($existing = Contract::query()->where('document_id', $document->id)->first()) {
                $this->redirectRoute('contracts.show', $existing, navigate: true);

                return;
            }

            $this->documentId = $document->id;
            $this->form->title = pathinfo($document->original_name, PATHINFO_FILENAME);
        }
    }

    #[Computed]
    public function document(): ?Document
    {
        return $this->documentId === null ? null : Document::query()->find($this->documentId);
    }

    #[Computed]
    public function members()
    {
        return ContractForm::memberOptions();
    }

    public function fillWithAi(ContractExtractor $extractor): void
    {
        abort_unless($this->canManage() && $this->document !== null, 403);

        try {
            $this->form->fillFromSuggestions($extractor->suggest($this->document));
            $this->aiFilled = true;
        } catch (ContractExtractionException $exception) {
            $this->addError('ai', $exception->getMessage());
        }
    }

    public function save(SaveContract $save): void
    {
        abort_unless($this->canManage(), 403);

        $this->form->validate();

        $contract = $save->handle(null, $this->form->toModelAttributes(), auth()->user(), $this->document);

        session()->flash('status', 'Contract saved. Reminders will go out before its key dates.');
        $this->redirectRoute('contracts.show', $contract, navigate: true);
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->roleIn($user->currentBusiness)?->canManage() ?? false;
    }
};
?>

<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <a href="{{ route('contracts.index') }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-900">← Contracts</a>
        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900">New contract</h2>
        @if ($this->document)
            <p class="mt-1 text-sm text-zinc-500">
                From
                <a href="{{ route('documents.show', $this->document) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-500">{{ $this->document->original_name }}</a>
            </p>
        @endif
    </div>

    @if ($this->document)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-100 bg-indigo-50/60 p-4">
            <p class="text-sm text-indigo-900">Let DocuMind read the document and suggest the details.</p>
            <button type="button" wire:click="fillWithAi" wire:loading.attr="disabled" wire:target="fillWithAi" class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-indigo-700 shadow-sm ring-1 ring-indigo-200 hover:bg-indigo-50 disabled:opacity-50">
                <span wire:loading.remove wire:target="fillWithAi">Fill in with AI</span>
                <span wire:loading wire:target="fillWithAi">Reading…</span>
            </button>
        </div>
        @error('ai') <x-ui.notice tone="warning">{{ $message }}</x-ui.notice> @enderror
    @endif

    @if ($aiFilled)
        <x-ui.notice tone="info">
            The AI filled in what it could find. Check every field against the document before saving – suggestions can be wrong.
        </x-ui.notice>
    @endif

    <form wire:submit="save" class="space-y-6 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm">
        <x-contract.fields :members="$this->members" />

        <div class="flex justify-end gap-3 border-t border-zinc-100 pt-5">
            <a href="{{ route('contracts.index') }}" wire:navigate class="rounded-lg px-4 py-2 text-sm font-medium text-zinc-600 hover:text-zinc-900">Cancel</a>
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">Save contract</button>
        </div>
    </form>
</div>
