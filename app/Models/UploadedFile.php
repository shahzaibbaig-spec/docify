<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UploadedFile extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'original_name',
        'stored_name',
        'path',
        'mime_type',
        'size',
        'expires_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'expires_at' => 'datetime',
        'size' => 'integer',
    ];

    /**
     * Get the user that owns the uploaded file.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the editor sessions for this uploaded file.
     */
    public function editorSessions()
    {
        return $this->hasMany(EditorSession::class);
    }

    /**
     * Check if the file has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Get the full storage path.
     */
    public function getFullPathAttribute(): string
    {
        return storage_path('app/public/' . $this->path);
    }

    /**
     * Get the public URL for the file.
     */
    public function getPublicUrlAttribute(): string
    {
        return asset('storage/' . $this->path);
    }
}
