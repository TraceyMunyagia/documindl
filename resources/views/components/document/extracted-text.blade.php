@props(['document'])

@if ($document->extracted_text)
    <details class="group rounded-xl border border-zinc-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer items-center justify-between gap-2 px-5 py-4 text-sm font-semibold text-zinc-900">
            Extracted text
            <span class="flex items-center gap-2">
                <x-ui.badge :color="$document->extraction_method === \App\Enums\ExtractionMethod::Ocr ? 'amber' : 'emerald'">
                    {{ $document->extraction_method?->label() }}
                </x-ui.badge>
                <flux:icon.chevron-down class="size-4 text-zinc-400 transition group-open:rotate-180" />
            </span>
        </summary>
        <div class="border-t border-zinc-100 px-5 py-4">
            <pre class="max-h-96 overflow-auto whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-zinc-700">{{ $document->extracted_text }}</pre>
            <p class="mt-3 text-xs text-zinc-400">
                {{ number_format(mb_strlen($document->extracted_text)) }} characters ·
                processed <x-ui.datetime :value="$document->processed_at" />
            </p>
        </div>
    </details>
@endif
