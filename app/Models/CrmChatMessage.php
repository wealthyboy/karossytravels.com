<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CrmChatMessage extends Model
{
    use HasUuids;

    protected $guarded = [];

    public function room()
    {
        return $this->belongsTo(CrmChatRoom::class, 'room_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function files()
    {
        return $this->hasMany(CrmChatFile::class, 'message_id');
    }
}
