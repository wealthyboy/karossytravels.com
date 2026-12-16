<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class CrmChatRoom extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['guest_phone'];

    protected function casts(): array
    {
        return ['is_private' => 'boolean', 'guest_phone' => 'encrypted'];
    }

    public function members()
    {
        return $this->belongsToMany(User::class, 'crm_chat_members', 'room_id', 'user_id')
            ->withPivot('last_read_at', 'visitor_messages_read');
    }

    public function messages()
    {
        return $this->hasMany(CrmChatMessage::class, 'room_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
