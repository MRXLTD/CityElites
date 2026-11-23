<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message sent from the public Contact page. */
class ContactMessage extends Model
{
    public const TOPICS = ['creator' => 'Creator', 'brand' => 'Brand or venue', 'press' => 'Press', 'other' => 'Something else'];

    protected $fillable = ['name', 'email', 'topic', 'company', 'message', 'user_id', 'ip'];

    protected $casts = ['read_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? ucfirst($this->topic);
    }
}
