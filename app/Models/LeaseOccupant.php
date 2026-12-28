<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone living in the room. reported_on is when they were reported to the local authority. */
class LeaseOccupant extends Model
{
    use Auditable, BelongsToAccount, HasPublicId;

    protected $fillable = ['renter_id', 'moved_in', 'moved_out', 'reported_on'];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function renter(): BelongsTo
    {
        return $this->belongsTo(Renter::class);
    }

    protected function auditFields(): array
    {
        return ['moved_in', 'moved_out', 'reported_on'];
    }

    protected function auditLabel(): string
    {
        return $this->lease->room->title().' · '.$this->renter->name;
    }
}
