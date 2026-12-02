<?php

/*
| MÃ HOÁ ĐỀ (v3) — web trung tâm chỉ lưu & phát gói đề ĐÃ MÃ HOÁ.
| Token là lớp phụ (chống truy cập bừa); độ an toàn của ĐỀ nằm ở mã 6 ký tự, không ở đây.
*/

return [

    // Token bearer dùng chung giữa phần mềm hội đồng / máy chủ thi và web. Rỗng => API tắt (404).
    'token' => env('EXAM_PKG_TOKEN'),

    // Giới hạn kích thước gói (byte).
    'max_bytes' => (int) env('EXAM_PKG_MAX_BYTES', 300 * 1024 * 1024),

    // Disk lưu gói (theo config/filesystems.php).
    'disk' => env('EXAM_PKG_DISK', 'local'),
];
