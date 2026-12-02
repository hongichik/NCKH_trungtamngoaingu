<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Server chores that normally need SSH (`php artisan ...`), exposed as
 * super-admin-only links for shared hosting without a terminal.
 */
class MaintenanceController extends Controller
{
    public function storageLink(): RedirectResponse
    {
        $link = public_path('storage');

        if ($this->isSymlink($link)) {
            return redirect()->route('admin.dashboard')->with('status', 'Storage link đã tồn tại (public/storage), không cần tạo lại.');
        }

        if (file_exists($link)) {
            return redirect()->route('admin.dashboard')->withErrors(
                'Đã có một thư mục/file thật tên "public/storage". Hãy xoá hoặc đổi tên nó (qua File Manager) rồi mở lại link này.'
            );
        }

        if (! function_exists('symlink')) {
            return redirect()->route('admin.dashboard')->withErrors(
                'Hosting đã tắt hàm symlink() của PHP nên không tạo được storage link. Hãy nhờ nhà cung cấp hosting bật hàm này.'
            );
        }

        try {
            Artisan::call('storage:link');
        } catch (Throwable $e) {
            return redirect()->route('admin.dashboard')->withErrors('Không tạo được storage link: '.$e->getMessage());
        }

        return $this->isSymlink($link)
            ? redirect()->route('admin.dashboard')->with('status', 'Đã tạo storage link thành công. Ảnh tải lên sẽ hiển thị bình thường.')
            : redirect()->route('admin.dashboard')->withErrors('Không tạo được storage link: '.trim(Artisan::output()));
    }

    /**
     * Nhận diện symlink đa nền tảng.
     *
     * Trên Windows, PHP is_link() thường trả về FALSE cho symlink trỏ tới THƯ MỤC
     * (và is_dir() cũng trả FALSE), khiến storage link đã có bị nhầm là "thư mục thật".
     * Vì vậy phải dựa thêm vào readlink()/linkinfo() mới nhận ra đúng.
     */
    private function isSymlink(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        // Windows: symlink/junction tới thư mục vẫn đọc được đích qua readlink().
        if (@readlink($path) !== false) {
            return true;
        }

        // Dự phòng: điểm reparse mà PHP không coi là file/thư mục thường = link.
        return @linkinfo($path) > 0 && ! is_file($path) && ! is_dir($path);
    }
}
