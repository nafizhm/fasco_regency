<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait HasFinanceCreator
{
    public function scopeOwnedByCurrentUser(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('created_by'), auth()->id() ?? 0);
    }
}
