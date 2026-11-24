<?php

namespace App\Http\Controllers;

use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanGateOut;
use App\Http\Resources\PdaResource;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CageLookupService;
use App\Services\PdaDeviceService;
use App\Services\PdaPickService;
use App\Services\PdaPutawayService;
use App\UserRole;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PdaController extends Controller
{
    public function login(Request $request)
    {
        return redirect()->route('cold-storage.login');
    }

    public function passwordLogin(Request $request)
    {
        return redirect()->route('cold-storage.login');
    }

    public function authenticatePin(Request $request)
    {
        return app(RolePortalController::class)->authenticate($request, 'forklift');
    }

    public function workspace()
    {
        $user = auth()->user();
        if (! $user || ! $user->is_active) {
            return redirect()->route('cold-storage.login');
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
        if (! auth()->check()) {
            return redirect()->route('cold-storage.login');
        }
        abort_unless(auth()->user()?->is_active && auth()->user()?->role === UserRole::FORKLIFT_DRIVER, 403);
        abort_unless(in_array($menu, ['putaway', 'move'], true), 404);
        abort_unless(auth()->user()->canWorkRoom(), 403);

        return response()->view('pda.workspace-forklift', ['onlineMenu' => $menu])->header('Cache-Control', 'no-store');
    }

    public function worker()
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $assets = [UserRole::FORKLIFT_DRIVER->portalUrl(), route('pda.workspace'), asset('images/logo-pt-kent-128.webp'), asset('images/login-background.webp')];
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

        return response($worker)->header('Content-Type', 'application/javascript')->header('Cache-Control', 'no-cache')
            ->header('Service-Worker-Allowed', '/cold-storage/');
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
                $request->validate(['queue_empty' => 'sometimes|boolean']);
                $deviceState = app(PdaDeviceService::class)->logoutState($request->user(), $data['device_id'], $request->boolean('queue_empty'));
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $message = $deviceState['retained']
                    ? 'Anda sudah logout. Akun tetap terikat ke PDA asal. Untuk pindah perangkat, login kembali dari PDA asal, selesaikan tugas, sinkronkan antrean, lalu logout. '.PdaDeviceService::RELEASE_HELP
                    : 'Anda sudah logout. Akun dapat digunakan pada PDA lain.';
                $request->session()->flash('pda_logout_notice', $message);

                return (new PdaResource(['login_url' => route('cold-storage.login'), 'pda_released' => $deviceState['released'], 'pda_retained' => $deviceState['retained']]))->response()->header('Cache-Control', 'no-store');
            }

            return app(PdaDeviceService::class)->run($request->user(), $data['device_id'], function () use ($request, $action, $data, $service) {
                if ($action === 'activity') {
                    return (new PdaResource(['active' => true]))->response()->header('Cache-Control', 'no-store');
                }
                if ($action === 'device-release') {
                    abort_unless($request->user()->role === UserRole::FORKLIFT_DRIVER, 403);
                    $request->validate(['queue_empty' => 'required|accepted']);
                    app(PdaDeviceService::class)->release($request->user(), $request->user(), $data['device_id'], 'Operator mengganti PDA setelah tugas dan antrean selesai.');
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return (new PdaResource(['login_url' => route('cold-storage.login')]))->response()->header('Cache-Control', 'no-store');
                }
                if ($action === 'snapshot') {
                    $result = $service->snapshot($request->user(), $data['device_id']);
                    $result['server_time'] = now()->toISOString();
                    $result['csrf_token'] = csrf_token();
                } elseif ($action === 'scan-identity') {
                    $scan = $request->validate(['barcode' => 'required|string|max:255']);
                    $lookup = app(CageLookupService::class);
                    $lookup->assertReceiptOpen(trim($scan['barcode']));
                    $cage = $lookup->resolveActiveCage(trim($scan['barcode']));
                    if (! $cage) {
                        throw ValidationException::withMessages(['barcode' => 'Kode tidak ditemukan pada stok aktif.']);
                    }
                    $result = ['cage_id' => $cage->id, 'code' => $cage->cage_id, 'receipt_number' => $cage->receipt_number];
                } elseif (in_array($action, ['putaway-claim', 'putaway-sync', 'putaway-cancel'], true)) {
                    $result = $this->putaway($request, $action);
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
                    $legacyReplay = $action === 'sync' && $pick->gateout_at && ! $pick->room_prepared_at
                        && $pick->pda_event_id !== null && $pick->pda_event_id === $request->input('event_id');
                    if ($pick->outboundOrder->dock_finalization && $request->user()->role !== UserRole::FORKLIFT_DRIVER
                        && in_array($action, ['claim', 'report-claim', 'sync', 'report'], true) && ! $legacyReplay) {
                        abort(403);
                    }
                    $result = match ($action) {
                        'claim' => $service->claim($pick, $request->user(), $data['device_id']),
                        'report-claim' => $service->claim($pick, $request->user(), $data['device_id'], true),
                        'sync' => $this->synchronize($pick, $request->user(), $request->validate([
                            'device_id' => 'required|uuid', 'event_id' => 'required|uuid', 'claim_token' => 'required|uuid',
                            'operation' => 'sometimes|in:dock_exit,room_prepare', 'barcode' => 'sometimes|string|max:255',
                            'quantity' => 'required|numeric|min:0.01|decimal:0,2', 'unit' => 'sometimes|in:dus,kg', 'gross_remaining' => 'nullable|numeric|min:0',
                            'occurred_at' => 'required|date',
                        ])),
                        'release' => $this->release($request, $pick, $service),
                        'report' => $service->report($pick, $request->user(), $reportEvent),
                        default => abort(404),
                    };
                }

                return ($result instanceof JsonResponse ? $result : (new PdaResource($result))->response())
                    ->header('Cache-Control', 'no-store');
            }, activity: ! $request->isMethod('GET') || $request->header('X-PDA-Activity') === '1');
        } catch (ValidationException $e) {
            if (isset($e->errors()['pda_device'])) {
                return $error(collect($e->errors())->flatten()->first(), 409, ['device_conflict' => true, 'csrf_token' => csrf_token()]);
            }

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
                'stock-inaccessible' => 'Cage terhalang tumpukan atau petak depan. Periksa kondisi fisik bersama Supervisor.',
                'stock-not-pickable', 'stock-expired' => 'Kondisi atau expiry cage sudah tidak memenuhi syarat. Hubungi Supervisor.',
                'invalid-quantity' => 'Jumlah aktual tidak valid atau melebihi saldo yang dapat diambil. Periksa jumlah dan alokasi tugas.',
                'invalid-weight' => 'Berat kotor sisa harus lebih besar dari tare dan lebih kecil dari berat kotor awal. Periksa hasil timbang.',
                'remaining-weight-zero' => 'Masih ada dus tersisa, tetapi berat bersih sisa nol. Periksa jumlah dus dan hasil timbang.',
                'remaining-weight-not-reduced' => 'Berat sisa belum berkurang. Periksa hasil timbang setelah barang diambil.',
                'stock-busy' => 'Stok sedang diproses operator lain. Tunggu sebentar lalu sinkronkan kembali.',
                'already-picked' => 'Tugas sudah diproses. Perbarui daftar dan periksa antrean sebelum mengambil ulang.',
                default => 'Data stok berubah atau sedang diproses. Antrean tetap disimpan; hubungi Supervisor atau coba sinkronkan lagi.',
            }, 409);
        }
    }

    private function putaway(Request $request, string $action): array|JsonResponse
    {
        $data = $request->validate(['cage_id' => 'required|integer|min:1', 'device_id' => 'required|uuid']);
        $cage = Cage::findOrFail($data['cage_id']);
        $service = app(PdaPutawayService::class);
        if ($action === 'putaway-claim') {
            return $service->claim($cage, $request->user(), $data['device_id']);
        }
        if ($action === 'putaway-cancel') {
            $cancel = $request->validate(['claim_token' => 'required|uuid', 'physical_not_placed' => 'required|accepted']);

            return $service->cancel($cage, $request->user(), $data['device_id'], $cancel['claim_token']);
        }

        return $this->synchronize($cage, $request->user(), $request->validate([
            'event_id' => 'required|uuid', 'device_id' => 'required|uuid', 'claim_token' => 'required|uuid',
            'location_id' => 'required|integer|min:1', 'barcode' => 'required|string|max:255',
            'location_code' => 'required|string|max:255', 'occurred_at' => 'required|date',
        ]));
    }

    private function synchronize(Cage|Pick $target, User $operator, array $event): array|JsonResponse
    {
        try {
            return $target instanceof Cage
                ? app(PdaPutawayService::class)->synchronize($target, $operator, $event)
                : app(PdaPickService::class)->synchronize($target, $operator, $event);
        } catch (ValidationException $error) {
            $errors = $error->errors();
            $reason = collect($errors)->flatten()->first();
            $status = 422;
        } catch (\RuntimeException $error) {
            $reason = match ($error->getMessage()) {
                'location-full' => 'Petak tujuan sudah penuh, diblokir, atau sedang dikunci.',
                'putaway-claimed', 'pick-claimed' => 'Tugas sudah dipegang PDA lain.',
                'already-picked', 'already-processed' => 'Tugas sudah diproses.',
                'stock-inaccessible' => 'Cage terhalang tumpukan atau petak depan.',
                'stock-not-pickable', 'stock-expired' => 'Kondisi stok atau kedaluwarsa cage tidak memenuhi syarat.',
                default => throw $error,
            };
            $errors = [];
            $status = 409;
        }

        $cage = $target instanceof Cage ? $target : $target->cage;
        ActivityLogger::recordPdaSyncConflict($operator, $target->getTable(), $target->id, [
            'event_id' => strtolower($event['event_id']),
            'reason' => $reason,
            'cage_code' => $cage?->cage_id,
            'receipt_number' => $cage?->receipt_number,
            'order' => $target instanceof Pick ? $target->outboundOrder?->no : $cage?->inboundOrder?->no,
            'location_code' => $event['location_code'] ?? null,
        ]);

        return response()->json(['status' => 'error', 'message' => $reason.' Kiriman dicatat untuk rekonsiliasi Admin.',
            'data' => ['reconciliation_required' => true, 'errors' => $errors]], $status);
    }

    private function release(Request $request, Pick $pick, PdaPickService $service): array
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);
        $service->release($pick, $request->user(), $data['reason']);

        return ['released' => true];
    }
}
