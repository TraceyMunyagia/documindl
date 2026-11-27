<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\ExtractionMethod;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Concerns\BelongsToBusiness;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int|null $category_id
 * @property int|null $uploaded_by
 * @property string $original_name
 * @property string $disk
 * @property string|null $path
 * @property string|null $mime_type
 * @property int $size_bytes
 * @property DocumentType $type
 * @property DocumentStatus $status
 * @property string|null $extracted_text
 * @property string|null $summary
 * @property string|null $failure_reason
 * @property int|null $duplicate_of_invoice_id
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string $extension
 */
class Document extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'business_id',
        'category_id',
        'uploaded_by',
        'original_name',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'checksum',
        'duplicate_of_invoice_id',
        'type',
        'status',
        'extracted_text',
        'summary',
        'failure_reason',
        'processing_note',
        'extraction_method',
        'processed_at',
    ];

    protected $attributes = [
        'status' => 'pending',
        'type' => 'other',
        'disk' => 'documents',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'size_bytes' => 'integer',
            'processed_at' => 'datetime',
            'extraction_method' => ExtractionMethod::class,
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'duplicate_of_invoice_id');
    }

    /** @return MorphMany<Task, $this> */
    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    /** @return HasMany<DocumentExtraction, $this> */
    public function extractions(): HasMany
    {
        return $this->hasMany(DocumentExtraction::class);
    }

    /**
     * The newest extraction run, loaded efficiently even for lists of documents.
     *
     * @return HasOne<DocumentExtraction, $this>
     */
    public function latestExtraction(): HasOne
    {
        return $this->hasOne(DocumentExtraction::class)->latestOfMany();
    }

    /** @return Attribute<lowercase-string, never> */
    protected function extension(): Attribute
    {
        return Attribute::get(fn (): string => strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION)));
    }

    /**
     * Case-insensitive "contains" search across name, summary and linked invoice.
     *
     * @param  Builder<Document>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        // Escape LIKE wildcards so "50%" searches for the literal text "50%".
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like): void {
            $query->where('documents.original_name', 'ilike', $like)
                ->orWhere('documents.summary', 'ilike', $like)
                ->orWhereHas('invoice', function (Builder $invoice) use ($like): void {
                    $invoice->where('supplier_name', 'ilike', $like)
                        ->orWhere('invoice_number', 'ilike', $like);
                });
        });
    }

    /**
     * Documents waiting for review that this user may verify. Mirrors DocumentPolicy::update:
     * owners and managers review everything; employees review their own uploads.
     *
     * @param  Builder<Document>  $query
     */
    public function scopeReviewableBy(Builder $query, User $user): void
    {
        $query->where('documents.status', DocumentStatus::ReviewRequired->value);

        $role = $user->current_business_id ? $user->roleIn($user->current_business_id) : null;

        if (! ($role?->canManage() ?? false)) {
            $query->where('documents.uploaded_by', $user->getKey());
        }
    }

    public function hasFile(): bool
    {
        return $this->path !== null;
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, ['image/jpeg', 'image/png'], true);
    }

    /** Same rule as Week 1, now persisted. */
    public function transitionTo(DocumentStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidStatusTransitionException::between((string) $this->getKey(), $this->status, $next);
        }

        $this->status = $next;
        $this->save();
    }
}
