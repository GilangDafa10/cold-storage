<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLogger;
use App\UserRole;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class InitializePdaPins extends Command
{
    protected $signature = 'pda:initialize-pins {--output= : File privat untuk menyerahkan PIN baru (tidak boleh sudah ada)}';

    protected $description = 'Buat PIN acak personal hanya bagi akun Forklift aktif yang belum memiliki PIN';

    public function handle(): int
    {
        $path = $this->option('output');
        if (! is_string($path) || $path === '' || ! is_dir(dirname($path))) {
            $this->error('Tentukan --output ke file baru di direktori privat yang sudah ada.');

            return self::FAILURE;
        }
        $oldUmask = umask(0077);
        $handle = @fopen($path, 'x');
        umask($oldUmask);
        if ($handle === false) {
            $this->error('File output sudah ada atau tidak dapat dibuat; tidak ada PIN diubah.');

            return self::FAILURE;
        }
        try {
            $count = DB::transaction(function () use ($handle) {
                $users = User::where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('pda_pin')->orWhere('pda_pin', ''))
                    ->orderBy('id')->lockForUpdate()->get();
                $lines = ["PIN PDA personal — simpan dan serahkan hanya kepada pemilik akun.\n"];
                $used = [];
                foreach ($users as $user) {
                    do {
                        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    } while (isset($used[$pin]) || preg_match('/^(\d)\1{5}$/', $pin));
                    $used[$pin] = true;
                    $user->update(['pda_pin' => $pin]);
                    ActivityLogger::record('pda.pin_initialized', 'users', $user->id);
                    $lines[] = "Username: {$user->username}\nNama: {$user->name}\nPIN: {$pin}\n";
                }
                $text = implode("\n", $lines);
                if (fwrite($handle, $text) !== strlen($text) || ! fflush($handle) || ! fsync($handle)) {
                    throw new RuntimeException('File PIN gagal tersimpan; perubahan akun dibatalkan.');
                }

                return $users->count();
            });
        } catch (Throwable $error) {
            fclose($handle);
            unlink($path);
            throw $error;
        }
        fclose($handle);
        $this->info($count.' akun diinisialisasi. PIN hanya ditulis ke file privat: '.$path);

        return self::SUCCESS;
    }
}
