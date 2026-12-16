<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CrmMailbox extends Model
{
    protected $fillable = ['address', 'label', 'account_id', 'folder_id', 'refresh_token', 'enabled', 'last_synced_at', 'sync_error'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function connected(): bool
    {
        return (bool) ($this->account_id && $this->folder_id && $this->getRawOriginal('refresh_token'));
    }
}
