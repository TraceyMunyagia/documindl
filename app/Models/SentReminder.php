<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SentReminder extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'remindable_type',
        'remindable_id',
        'reminder',
    ];

    public function remindable(): MorphTo
    {
        return $this->morphTo();
    }
}
