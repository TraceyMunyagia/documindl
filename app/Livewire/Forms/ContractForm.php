<?php

namespace App\Livewire\Forms;

use App\Enums\ContractBilling;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ContractForm extends Form
{
    public string $title = '';

    public string $counterparty = '';

    public string $reference = '';

    public string $start_date = '';

    public string $end_date = '';

    public bool $auto_renews = false;

    public string $renewal_months = '';

    public string $notice_days = '';

    public string $value = '';

    public string $currency = 'KES';

    public string $billing_period = '';

    public string $owner_id = '';

    public string $notes = '';

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'counterparty' => ['required', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->start_date !== '' && $value < $this->start_date) {
                    $fail('The end date must be on or after the start date.');
                }
            }],
            'auto_renews' => ['boolean', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value && ($this->end_date === '' || $this->renewal_months === '')) {
                    $fail('An auto-renewing contract needs an end date and the length of each renewal.');
                }
            }],
            'renewal_months' => ['nullable', 'integer', 'between:1,120'],
            'notice_days' => ['nullable', 'integer', 'between:0,730'],
            'value' => ['nullable', 'regex:/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'billing_period' => ['nullable', Rule::enum(ContractBilling::class)],
            'owner_id' => ['nullable', Rule::exists('business_user', 'user_id')->where('business_id', auth()->user()->current_business_id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function messages(): array
    {
        return ['value.regex' => 'Enter an amount like 85,000 or 85000.50.'];
    }

    public function fillFrom(Contract $contract): void
    {
        $this->title = $contract->title;
        $this->counterparty = $contract->counterparty;
        $this->reference = (string) $contract->reference;
        $this->start_date = (string) $contract->start_date?->toDateString();
        $this->end_date = (string) $contract->end_date?->toDateString();
        $this->auto_renews = $contract->auto_renews;
        $this->renewal_months = (string) $contract->renewal_months;
        $this->notice_days = (string) $contract->notice_days;
        $this->value = $contract->value_cents === null ? '' : number_format($contract->value_cents / 100, 2, '.', '');
        $this->currency = $contract->currency;
        $this->billing_period = (string) $contract->billing_period?->value;
        $this->owner_id = (string) $contract->owner_id;
        $this->notes = (string) $contract->notes;
    }

    /** @param array<string, string|int|bool> $suggestions already cleaned by ContractExtractor */
    public function fillFromSuggestions(array $suggestions): void
    {
        foreach (['title', 'counterparty', 'reference', 'start_date', 'end_date', 'renewal_months', 'notice_days', 'value', 'currency', 'billing_period'] as $field) {
            if (isset($suggestions[$field])) {
                $this->{$field} = (string) $suggestions[$field];
            }
        }

        if (isset($suggestions['auto_renews'])) {
            $this->auto_renews = (bool) $suggestions['auto_renews'];
        }
    }

    /** @return array<string, mixed> */
    public function toModelAttributes(): array
    {
        $blank = fn (string $value): ?string => trim($value) === '' ? null : trim($value);

        return [
            'title' => trim($this->title),
            'counterparty' => trim($this->counterparty),
            'reference' => $blank($this->reference),
            'start_date' => $blank($this->start_date),
            'end_date' => $blank($this->end_date),
            'auto_renews' => $this->auto_renews,
            'renewal_months' => $this->auto_renews && $this->renewal_months !== '' ? (int) $this->renewal_months : null,
            'notice_days' => $this->notice_days === '' ? null : (int) $this->notice_days,
            'value_cents' => self::cents($this->value),
            'currency' => $this->currency,
            'billing_period' => $blank($this->billing_period),
            'owner_id' => $this->owner_id === '' ? null : (int) $this->owner_id,
            'notes' => $blank($this->notes),
        ];
    }

    /** "85,000.5" → 8500050, without floating-point rounding. */
    public static function cents(string $value): ?int
    {
        $value = str_replace(',', '', trim($value));

        if ($value === '') {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /** People in this business, for the "Responsible" dropdown. */
    public static function memberOptions(): Collection
    {
        return User::query()
            ->whereHas('businesses', fn (Builder $query) => $query->where('businesses.id', auth()->user()->current_business_id))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
