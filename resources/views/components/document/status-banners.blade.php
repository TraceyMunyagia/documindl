@props(['document'])

{{-- A live region: screen readers announce changes here, e.g. "Processing failed". --}}
<div class="space-y-4" role="status" aria-live="polite">
    @if ($document->status->isActive())
        <x-ui.notice tone="info">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 size-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"></circle>
                    <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                </svg>
                <div>
                    <p class="font-semibold">
                        {{ $document->status === \App\Enums\DocumentStatus::Pending ? 'Waiting to be processed' : 'Reading the document…' }}
                    </p>
                    <p class="mt-0.5">This page updates by itself. Scans and photos take longer because they're read with OCR.</p>
                </div>
            </div>
        </x-ui.notice>
    @endif

    @if ($document->status === \App\Enums\DocumentStatus::Failed)
        <x-ui.notice tone="danger" title="Processing failed">
            <p>{{ $document->failure_reason ?? 'Something went wrong.' }}</p>

            @can('update', $document)
                <button
                    type="button"
                    wire:click="reprocess"
                    wire:loading.attr="disabled"
                    class="mt-3 inline-flex items-center gap-2 rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-500 disabled:opacity-60"
                >
                    <flux:icon.arrow-path class="size-4" />
                    Try again
                </button>
            @endcan
        </x-ui.notice>
    @endif

    @if ($document->processing_note)
        <x-ui.notice tone="warning" title="Needs attention">{{ $document->processing_note }}</x-ui.notice>
    @endif
</div>
