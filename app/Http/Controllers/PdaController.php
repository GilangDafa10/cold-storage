<?php

namespace App\Http\Controllers;

use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanGateOut;
use App\Http\Resources\PdaResource;
use App\Models\Pick;
use App\Models\User;
use App\Services\PdaPickService;
use App\UserRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PdaController extends Controller
{
    public function login(Request $request)
    {
        $request->session()->put('url.intended', route('pda.workspace'));

        return response()->view('pda.login')->header('Cache-Control', 'no-store');
    }

    public function passwordLogin(Request $request)
    {
        $request->session()->put('url.intended', route('pda.workspace'));

        return redirect()->route('cold-storage.login');
    }

    public function authenticatePin(Request $request)
    {
        $data = $request->validate(['username' => 'required|string|max:255', 'pin' => 'required|regex:/^[0-9]{6}$/']);
        $key = 'pda-pin:'.hash('sha256', mb_strtolower(trim($data['username'])).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['pin' => 'Terlalu banyak percobaan. Tunggu satu menit lalu coba kembali.']);
        }
        RateLimiter::hit($key, 60);
        $user = User::where('username', mb_strtolower(trim($data['username'])))->where('role', UserRole::FORKLIFT_DRIVER)->where('is_active', true)->first();
        if (! $user?->pda_pin || ! Hash::check($data['pin'], $user->pda_pin)) {
            throw ValidationException::withMessages(['pin' => 'Username atau PIN tidak sesuai.']);
        }
        if ($request->user() && $request->user()->id !== $user->id) {
            throw ValidationException::withMessages(['pin' => 'Gunakan Ganti Operator di Mode PDA sebelum masuk dengan akun lain.']);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        RateLimiter::clear($key);

        return redirect()->route('pda.workspace');
    }

    public function workspace()
    {
        $user = auth()->user();
        if (! $user || ! $user->is_active) {
            return redirect(Route::has('role-portal')
                ? url('cold-storage/forklift')
                : route('pda.login'));
        }

        if ($user->role->canAccessBackOffice()) {
            return redirect(RoomMap::getUrl(panel: 'admin'));
        }
        if ($user->role === UserRole::GATE_SECURITY) {
            return redirect(ScanGateOut::getUrl(panel: 'admin'));
        }

        // Role portals own the workspace when installed; keep older deployments compatible.
        if (Route::has('role-portal')) {
            return redirect(url('cold-storage/forklift'));
        }

        // Only the generic Forklift shell is cacheable, never an administrative page.
        return response()->view('pda.workspace-forklift')
            ->header('Cache-Control', 'no-cache')->header('X-PDA-Shell', 'forklift');
    }

    public function menu(string $menu)
    {
        abort_unless(auth()->user()?->is_active && auth()->user()?->role === UserRole::FORKLIFT_DRIVER, 403);
        abort_unless(in_array($menu, ['putaway', 'move'], true), 404);

        return response()->view('pda.workspace-forklift', ['onlineMenu' => $menu])->header('Cache-Control', 'no-store');
    }

    public function worker()
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $assets = [route('pda.workspace'), asset('images/logo-pt-kent-128.webp'), asset('images/login-background.webp')];
        $visited = [];
        $visit = function (string $key) use (&$visit, &$assets, &$visited, $manifest) {
            if (isset($visited[$key])) {
                return;
            }
            $visited[$key] = true;
            $entry = $manifest[$key];
            $assets[] = asset('build/'.$entry['file']);
            foreach ($entry['css'] ?? [] as $css) {
                $assets[] = asset('build/'.$css);
            }
            foreach ($entry['assets'] ?? [] as $file) {
                $assets[] = asset('build/'.$file);
            }
            foreach (array_merge($entry['imports'] ?? [], $entry['dynamicImports'] ?? []) as $import) {
                $visit($import);
            }
        };
        $visit('resources/js/pda-offline.js');
        $assets = array_values(array_unique($assets));
        $worker = str_replace(['__PDA_ASSETS__', '__PDA_VERSION__'], [json_encode($assets, JSON_UNESCAPED_SLASHES), hash('sha256', json_encode($assets).file_get_contents(resource_path('js/pda-worker.js')).file_get_contents(resource_path('views/pda/workspace-forklift.blade.php')))], file_get_contents(resource_path('js/pda-worker.js')));

        return response($worker)->header('Content-Type', 'application/javascript')->header('Cache-Control', 'no-cache');
    }

    public function api(Request $request, string $action = 'snapshot')
    {
        $error = fn ($message, $status, $data = null) => response()->json(['status' => 'error', 'message' => $message, 'data' => $data], $status);
        if (! $request->user()) {
            return $error('Sesi login berakhir. Login kembali; antrean di PDA tetap tersimpan.', 401);
        }
        if (! $request->user()->is_active || ! $request->user()->role->canScanPick()) {
            return $error('Anda tidak memiliki akses Mode PDA.', 403);
        }
        try {
            $data = $request->validate(['device_id' => 'required|uuid']);
            $service = app(PdaPickService::class);
            if ($action === 'handover') {
                abort_unless($request->user()->role === UserRole::FORKLIFT_DRIVER, 403);
                if (Pick::where('pda_user_id', $request->user()->id)->where('pda_device_id', $data['device_id'])->whereNull('picked_at')->exists()) {
                    throw ValidationException::withMessages(['device_id' => 'Masih ada tugas disiapkan untuk operator ini. Selesaikan pengambilan atau kirim laporan kendala sebelum berganti operator.']);
                }
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return (new PdaResource(['login_url' => route('pda.login')]))->response()->header('Cache-Control', 'no-store');
            }
            if ($action === 'snapshot') {
                $result = $service->snapshot($request->user(), $data['device_id']);
                $result['server_time'] = now()->toISOString();
                $result['csrf_token'] = csrf_token();
            } else {
                $request->validate(['pick_id' => 'required|integer|min:1']);
                $reportEvent = null;
                if ($action === 'report') {
                    $reportEvent = $request->validate([
                        'pick_id' => 'required|integer|min:1', 'device_id' => 'required|uuid', 'event_id' => 'required|uuid', 'claim_token' => 'required|uuid',
                        'reason' => 'required|string|min:5|max:1000', 'occurred_at' => 'required|date',
                    ]);
                    // A lost receipt can be retried after an Admin regenerates the pick list.
                    if ($receipt = $service->reportedReceipt($request->user(), $reportEvent)) {
                        return (new PdaResource($receipt))->response()->header('Cache-Control', 'no-store');
                    }
                }
                $pick = Pick::findOrFail($request->integer('pick_id'));
                if ($pick->outboundOrder->dock_finalization && $request->user()->role !== UserRole::FORKLIFT_DRIVER && in_array($action, ['claim', 'report-claim', 'sync', 'report'], true)) {
                    abort(403);
                }
                $result = match ($action) {
                    'claim' => $service->claim($pick, $request->user(), $data['device_id']),
                    'report-claim' => $service->claim($pick, $request->user(), $data['device_id'], true),
                    'sync' => $service->synchronize($pick, $request->user(), $request->validate([
                        'device_id' => 'required|uuid', 'event_id' => 'required|uuid', 'claim_token' => 'required|uuid',
                        'operation' => 'sometimes|in:dock_exit', 'barcode' => 'sometimes|string|max:255',
                        'quantity' => 'required|numeric|min:0.01|decimal:0,2', 'unit' => 'sometimes|in:dus,kg', 'gross_remaining' => 'nullable|numeric|min:0',
                        'occurred_at' => 'required|date',
                    ])),
                    'release' => $this->release($request, $pick, $service),
                    'report' => $service->report($pick, $request->user(), $reportEvent),
                    default => abort(404),
                };
            }

            return (new PdaResource($result))->response()->header('Cache-Control', 'no-store');
        } catch (ValidationException $e) {
            return $error(collect($e->errors())->flatten()->first(), 422, ['errors' => $e->errors()]);
        } catch (ModelNotFoundException $e) {
            return $error('Tugas sudah tidak tersedia. Hubungi Supervisor; antrean tetap tersimpan.', 409);
        } catch (QueryException $e) {
            if (in_array($e->getCode(), ['23000', '23505'])) {
                return $error('ID kiriman sudah digunakan. Hubungi Supervisor.', 409);
            }
            throw $e;
        } catch (HttpExceptionInterface $e) {
            return $error('Tindakan tidak diizinkan.', $e->getStatusCode());
        } catch (\RuntimeException $e) {
            return $error(match ($e->getMessage()) {
                'wrong-cage' => 'Barcode cage tidak cocok dengan tugas loading dock.',
                'legacy-exit-pending' => 'Cage masih memiliki transaksi lama yang belum keluar. Hubungi Admin untuk rekonsiliasi.',
                'legacy-task' => 'Tugas lama menggunakan alur sebelumnya. Perbarui daftar tugas.',
                'stock-inaccessible' => 'Cage tertutup cage lain. Periksa kondisi fisik bersama Supervisor.',
                'stock-not-pickable', 'stock-expired' => 'Kondisi atau expiry cage sudah tidak memenuhi syarat. Hubungi Supervisor.',
                'invalid-quantity', 'invalid-weight', 'remaining-weight-zero', 'remaining-weight-not-reduced' => 'Jumlah atau hasil timbang ulang tidak valid. Hubungi Supervisor.',
                default => 'Data stok berubah atau sedang diproses. Antrean tetap disimpan; hubungi Supervisor atau coba sinkronkan lagi.',
            }, 409);
        }
    }

    private function release(Request $request, Pick $pick, PdaPickService $service): array
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);
        $service->release($pick, $request->user(), $data['reason']);

        return ['released' => true];
    }
}
