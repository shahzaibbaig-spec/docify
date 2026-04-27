<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EditorSession extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'uploaded_file_id',
        'session_data',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'session_data' => 'array',
    ];

    /**
     * Get the user that owns the editor session.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the uploaded file associated with this session.
     */
    public function uploadedFile()
    {
        return $this->belongsTo(UploadedFile::class);
    }
}
