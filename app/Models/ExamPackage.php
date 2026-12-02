<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Gói đề ĐÃ MÃ HOÁ do hội đồng đẩy lên, web phát lại cho máy chủ thi. Web KHÔNG giải mã.
 */
class ExamPackage extends Model
{
    protected $fillable = [
        'exam_id', 'version', 'exam_start_at', 'size_bytes', 'sha256', 'storage_path', 'uploaded_by', 'status',
    ];

    protected $casts = [
        'version' => 'integer',
        'size_bytes' => 'integer',
    ];
}
