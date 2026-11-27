<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Models\Concerns\BelongsToBusiness;
use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $document_id
 * @property string $provider
 * @property string|null $model
 * @property DocumentType $detected_type
 * @property array<string, mixed> $fields
 * @property array<string, float|int> $confidence
 * @property list<string> $missing_fields
 * @property list<string> $warnings
 * @property string|null $summary
 * @property int $prompt_tokens
 * @property int $output_tokens
 * @property string $estimated_cost_usd
 * @property int $latency_ms
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property array<string, mixed>|null $final_fields
 * @property array<string, array{ai: mixed, final: mixed}>|null $corrections
 * @property int|null $review_seconds
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DocumentExtraction extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'document_id',
        'provider',
        'model',
        'detected_type',
        'fields',
        'confidence',
        'missing_fields',
        'warnings',
        'summary',
        'prompt_tokens',
        'output_tokens',
        'estimated_cost_usd',
        'latency_ms',
        'verified_at',
        'verified_by',
        'final_fields',
        'corrections',
        'review_seconds',
    ];

    protected function casts(): array
    {
        return [
            'detected_type' => DocumentType::class,
            'fields' => 'array',
            'confidence' => 'array',
            'missing_fields' => 'array',
            'warnings' => 'array',
            'estimated_cost_usd' => 'decimal:6',
            'verified_at' => 'datetime',
            'final_fields' => 'array',
            'corrections' => 'array',
            'review_seconds' => 'integer',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function field(string $name): mixed
    {
        return $this->fields[$name] ?? null;
    }

    /** "total" or "tax" as Money. */
    public function money(string $name): ?Money
    {
        $cents = $this->fields["{$name}_cents"] ?? null;

        return $cents === null
            ? null
            : new Money((int) $cents, $this->fields['currency'] ?? config('documind.default_currency'));
    }

    public function confidenceLevel(string $field): string
    {
        $score = (float) ($this->confidence[$field] ?? 0);

        return match (true) {
            $score >= 0.85 => 'high',
            $score >= 0.6 => 'medium',
            default => 'low',
        };
    }

    public function usedAi(): bool
    {
        return ! in_array($this->provider, ['rules', 'manual'], true);
    }
}
