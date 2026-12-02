<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MÃ HOÁ ĐỀ (v3): web trung tâm chỉ LƯU & PHÁT gói đề ĐÃ MÃ HOÁ (blob), KHÔNG giải mã, KHÔNG giữ đề dạng rõ.
 * Xem đặc tả dac-ta-ma-hoa-de-thi.md mục 5.4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_packages', function (Blueprint $t) {
            $t->id();
            $t->string('exam_id')->index();
            $t->unsignedInteger('version')->default(1);
            $t->string('exam_start_at')->nullable();
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->string('sha256', 64);
            $t->string('storage_path');
            $t->string('uploaded_by')->nullable();
            $t->string('status')->default('active'); // active | superseded | revoked
            $t->timestamps();
            $t->unique(['exam_id', 'version']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('actor')->nullable();
            $t->string('action');
            $t->string('target')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('exam_packages');
    }
};
