<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrayerMessageRead extends Model
{
    use HasFactory;

    protected $table = 'prayer_message_reads';

    protected $fillable = [
        'user_id',
        'priere_id',
        'comment_id',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function priere(): BelongsTo
    {
        return $this->belongsTo(Priere::class, 'priere_id');
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(Priere::class, 'comment_id');
    }
}