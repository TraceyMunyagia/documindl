@props(['document'])

<div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
    <h3 class="text-sm font-semibold text-zinc-900">Details</h3>
    <dl class="mt-4 space-y-3 text-sm">
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-500">Uploaded by</dt>
            <dd class="text-right text-zinc-900">{{ $document->uploader?->name ?? '—' }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-500">Uploaded</dt>
            <dd class="text-right text-zinc-900"><x-ui.datetime :value="$document->created_at" /></dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-500">Size</dt>
            <dd class="text-right text-zinc-900">
                {{ $document->size_bytes > 0 ? \Illuminate\Support\Number::fileSize($document->size_bytes, precision: 1) : '—' }}
            </dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-500">File type</dt>
            <dd class="text-right text-zinc-900">{{ $document->mime_type ?? '—' }}</dd>
        </div>
        <div class="flex justify-between gap-4">
            <dt class="text-zinc-500">Checksum</dt>
            <dd class="text-right font-mono text-xs text-zinc-900" title="{{ $document->checksum }}">
                {{ $document->checksum ? \Illuminate\Support\Str::limit($document->checksum, 12, '…') : '—' }}
            </dd>
        </div>
    </dl>
</div>
