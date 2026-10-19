<?php

namespace App\Http\Controllers;

use App\Http\Resources\PdaResource;
use App\Models\Pick;
use App\Services\PdaPickService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PdaController extends Controller
{
    public function workspace()
    {
        // Generic shell only: private snapshots and credentials are never embedded in cached HTML.
        return response()->view('pda.workspace')->header('Cache-Control', 'no-cache');
    }

    public function worker()
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $assets = [route('pda.workspace')];
        $visit = function (string $key) use (&$visit, &$assets, $manifest) {
            $entry = $manifest[$key];
            $assets[] = asset('build/'.$entry['file']);
            foreach ($entry['css'] ?? [] as $css) {
                $assets[] = asset('build/'.$css);
            }
            foreach ($entry['imports'] ?? [] as $import) {
                $visit($import);
            }
        };
        $visit('resources/js/pda-offline.js');
        $assets = array_values(array_unique($assets));
        $worker = str_replace(['__PDA_ASSETS__', '__PDA_VERSION__'], [json_encode($assets, JSON_UNESCAPED_SLASHES), hash('sha256', json_encode($assets).file_get_contents(resource_path('js/pda-worker.js')))], file_get_contents(resource_path('js/pda-worker.js')));

        return response($worker)->header('Content-Type', 'application/javascript')->header('Cache-Control', 'no-cache');
    }

    public function api(Request $request, string $action = 'snapshot')
    {
        $error = fn ($message, $status, $data = null) => response()->json(['status' => 'error', 'message' => $message, 'data' => $data], $status);
        if (! $request->user()) {
            return $error('Sesi login berakhir. Login kembali; antrean di PDA tetap tersimpan.', 401);
        }
        if (! $request->user()->role->canScanPick()) {
            return $error('Anda tidak memiliki akses Mode PDA.', 403);
        }
        try {
            $data = $request->validate(['device_id' => 'required|uuid']);
            $service = app(PdaPickService::class);
            if ($action === 'snapshot') {
                $result = $service->snapshot($request->user(), $data['device_id']);
                $result['server_time'] = now()->toISOString();
                $result['csrf_token'] = csrf_token();
            } else {
                $request->validate(['pick_id' => 'required|integer|min:1']);
                $pick = Pick::findOrFail($request->integer('pick_id'));
                $result = match ($action) {
                    'claim' => $service->claim($pick, $request->user(), $data['device_id']),
                    'sync' => $service->synchronize($pick, $request->user(), $request->validate([
                        'device_id' => 'required|uuid', 'event_id' => 'required|uuid', 'claim_token' => 'required|uuid',
                        'quantity' => 'required|integer|min:1', 'gross_remaining' => 'nullable|numeric|min:0',
                        'occurred_at' => 'required|date',
                    ])),
                    'release' => $this->release($request, $pick, $service),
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
