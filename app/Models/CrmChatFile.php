<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CrmChatFile extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['path'];

    public function message()
    {
        return $this->belongsTo(CrmChatMessage::class, 'message_id');
    }
}
