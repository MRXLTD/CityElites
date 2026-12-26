<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message sent from the public Contact page, or a member's Support request from the app (topic `support`). */
class ContactMessage extends Model
{
    public const TOPICS = ['creator' => 'Creator', 'brand' => 'Brand', 'press' => 'Press', 'other' => 'Something else', 'support' => 'Support (app)'];

    protected $fillable = ['name', 'email', 'topic', 'company', 'message', 'user_id', 'ip'];

    protected $casts = ['read_at' => 'datetime', 'replied_at' => 'datetime', 'closed_at' => 'datetime'];

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? ucfirst($this->topic);
    }
}
