<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/** Isolasi data antar toko: semua query & insert terikat ke toko milik user yang login. */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $q) {
            if ($user = auth()->user()) {
                // tenant_id null (admin platform) tidak boleh melihat data toko mana pun.
                $q->where($q->getModel()->getTable().'.tenant_id', $user->tenant_id ?? 0);
            }
        });

        static::creating(function ($model) {
            if ($user = auth()->user()) {
                $model->tenant_id = $user->tenant_id;
            }
        });
    }
}
