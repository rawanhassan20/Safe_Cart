<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppNotification extends Model
{
    protected $table = 'notifications';

    protected $fillable = ['user_id', 'title', 'message', 'link', 'is_read'];

    protected function casts(): array
    {
        return ['is_read' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Small helper used by controllers: notify(User $user, ...)
    public static function notifyUser(User $user, string $title, string $message, ?string $link = null): void
    {
        static::create([
            'user_id' => $user->id,
            'title' => $title,
            'message' => $message,
            'link' => $link,
        ]);
    }
}
