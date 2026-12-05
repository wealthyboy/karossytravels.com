<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class StaffSession extends Model {
    public $timestamps = false;
    protected $guarded = [];
    protected function casts(): array { return ['started_at'=>'datetime', 'last_seen_at'=>'datetime', 'last_active_at'=>'datetime', 'ended_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
}
