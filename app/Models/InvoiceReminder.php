<?php

namespace App\Models;

use App\Enums\ReminderKind;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saved before the message is sent, so it can never be sent twice. Not in the activity log: the invoice itself is logged. */
class InvoiceReminder extends Model
{
    use BelongsToAccount, HasPublicId;

    protected $fillable = ['kind', 'sent_at'];

    protected $casts = ['kind' => ReminderKind::class, 'sent_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
