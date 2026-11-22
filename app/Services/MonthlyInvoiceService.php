<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePreparation;
use App\Models\User;
use App\Services\Billing\BillingBlocked;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Monthly orchestration; prices, ledger keys and billing cursors stay in the existing engine. */
class MonthlyInvoiceService
{
    public function assertClosedMonth(Carbon $month): Carbon
    {
        $month = Invoice::billingMonthFor($month);
        if ($month->greaterThanOrEqualTo(now()->startOfMonth())) {
            throw new BillingBlocked('Bulan tagihan belum berakhir. Pilih bulan sebelumnya.');
        }

        return $month;
    }

    /** One transaction per customer: one failure does not undo other customers' drafts. */
    public function prepare(Carbon $month): Collection
    {
        $month = $this->assertClosedMonth($month);
        $results = collect();
        foreach (Customer::query()->orderBy('id')->lazyById(100) as $customer) {
            try {
                $result = app(StockReservationService::class)->run($customer->id, function () use ($customer, $month) {
                    $invoice = $this->invoiceFor($customer, $month);
                    if ($invoice && ! $invoice->isDraft()) {
                        return $this->remember($customer, $month, $invoice, 'issued', []);
                    }

                    app(InvoiceGenerationService::class)->generateForCustomer($customer, $month);
                    $invoice = $this->invoiceFor($customer, $month);
                    $preview = app(InvoiceGenerationService::class)->previewForCustomer($customer, $month);
                    $reasons = $this->reasons($invoice, $preview);
                    $status = $reasons !== [] ? 'blocked' : ($invoice ? 'ready' : 'empty');

                    return $this->remember($customer, $month, $invoice, $status, $reasons);
                });
            } catch (BillingBlocked $error) {
                $result = $this->rememberFailure($customer, $month, 'blocked', $error->getMessage());
            } catch (Throwable $error) {
                report($error);
                $result = $this->rememberFailure($customer, $month, 'failed', 'Draft belum dapat disiapkan. Coba kembali; jika tetap gagal, hubungi pengelola sistem.');
            }
            $results->push($result);
        }

        return $results;
    }

    /** Fresh review, including blocked customers who do not have an invoice yet. No writes. */
    public function review(Carbon $month): array
    {
        $month = $this->assertClosedMonth($month);
        $invoices = Invoice::query()->with('lines')->whereDate('billing_month', $month)->get()->keyBy('customer_id');
        $outcomes = InvoicePreparation::query()->whereDate('billing_month', $month)->get()->keyBy('customer_id');
        $customers = Customer::query()->orderBy('nama')->get();
        $previews = app(InvoiceGenerationService::class)->previewForCustomers(
            $customers->filter(fn (Customer $customer): bool => ! $invoices->has($customer->id) || $invoices[$customer->id]->isDraft()),
            $month,
        );
        $rows = [];
        foreach ($customers as $customer) {
            $invoice = $invoices->get($customer->id);
            $messages = [];
            if ($invoice && ! $invoice->isDraft()) {
                $status = 'issued';
            } else {
                $preview = $previews[$customer->id];
                $messages = $this->reasons($invoice, $preview);
                $status = $messages !== [] ? 'blocked' : ($invoice ? 'ready' : 'empty');
                if (! $invoice && $messages === [] && $outcomes->get($customer->id)?->status === 'failed') {
                    $status = 'failed';
                    $messages = $outcomes->get($customer->id)->messages;
                }
            }
            $rows[] = [
                'customer' => $customer->kode.' — '.$customer->nama,
                'invoice_id' => $invoice?->id, 'no' => $invoice?->no,
                'status' => $status, 'messages' => $messages,
                'total' => (float) ($invoice?->total ?? 0),
                'fingerprint' => $status === 'ready' ? $this->fingerprint($invoice) : null,
                'processed_at' => $outcomes->get($customer->id)?->processed_at?->format('d/m/Y H:i'),
            ];
        }

        return ['month' => $month->toDateString(), 'label' => $month->translatedFormat('F Y'), 'rows' => $rows];
    }

    /** Only reviewed IDs may be issued; all conditions and the reviewed contents are checked again. */
    public function issue(Carbon $month, array $reviewed, User $actor): array
    {
        $actor = $actor->fresh();
        abort_unless($actor?->is_active && $actor->role->canIssueInvoice(), 403);
        $month = $this->assertClosedMonth($month);
        $issued = 0;
        $skipped = [];
        foreach ($reviewed as $id => $fingerprint) {
            $context = Invoice::find($id);
            if (! $context) {
                $skipped[] = 'Invoice tidak lagi tersedia. Buka ulang tinjauan.';

                continue;
            }
            try {
                $reason = app(StockReservationService::class)->run($context->customer_id, function () use ($context, $month, $fingerprint, $actor) {
                    $invoice = Invoice::query()->lockForUpdate()->find($context->id);
                    if (! $invoice || ! $invoice->isDraft()) {
                        return 'Invoice sudah diterbitkan atau tidak lagi tersedia.';
                    }
                    if (! $invoice->billing_month?->isSameDay($month)) {
                        return 'Bulan invoice berubah. Buka ulang tinjauan.';
                    }
                    $reasons = $this->issuanceReasons($invoice);
                    if ($reasons !== []) {
                        $this->remember($invoice->customer, $month, $invoice, 'blocked', $reasons);

                        return implode(' ', $reasons);
                    }
                    if (! hash_equals($this->fingerprint($invoice), (string) $fingerprint)) {
                        return 'Isi invoice berubah sejak ditinjau. Buka ulang tinjauan sebelum menerbitkan.';
                    }
                    $invoice->update(['status' => 'terbit']);
                    ActivityLogger::record('invoicing.ubah_status', 'invoices', $invoice->id, [
                        'source' => 'monthly_bulk', 'issued_by' => $actor->id, 'from' => 'draft', 'to' => 'terbit',
                    ]);
                    $this->remember($invoice->customer, $month, $invoice, 'issued', []);

                    return null;
                });
                if ($reason === null) {
                    $issued++;
                } else {
                    $skipped[] = $context->no.': '.$reason;
                }
            } catch (Throwable $error) {
                report($error);
                $skipped[] = $context->no.': penerbitan gagal. Buka ulang tinjauan dan coba kembali.';
            }
        }

        return compact('issued', 'skipped');
    }

    /** Call while holding the customer and invoice locks, after staging the draft totals. */
    public function assertReadyToIssue(Invoice $invoice): void
    {
        $reasons = $this->issuanceReasons($invoice);
        if ($reasons !== []) {
            throw ValidationException::withMessages(['status' => implode(' ', $reasons)]);
        }
    }

    public function issuanceReasons(Invoice $invoice): array
    {
        $month = $invoice->billing_month ?? Invoice::billingMonthFor($invoice->periode_akhir);
        // Legacy/manual headers have no calendar billing month; their existing period remains valid.
        if ($invoice->billing_month !== null) {
            try {
                $this->assertClosedMonth($month);
            } catch (BillingBlocked $error) {
                return [$error->getMessage()];
            }
        }
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($invoice->customer, $month);
        if ($invoice->billing_month === null && str_contains((string) $preview['blocked'], 'belum berakhir')) {
            $preview['blocked'] = null;
        }

        return $this->reasons($invoice, $preview);
    }

    private function invoiceFor(Customer $customer, Carbon $month): ?Invoice
    {
        return Invoice::query()->where('customer_id', $customer->id)->whereDate('billing_month', $month)->first();
    }

    private function reasons(?Invoice $invoice, array $preview): array
    {
        $reasons = array_filter([$preview['blocked'], ...$preview['warnings']]);
        if ($preview['lines'] !== []) {
            $reasons[] = 'Ada tagihan yang belum masuk draft. Jalankan Siapkan Draft Bulanan.';
        }
        $invoice?->load('lines');
        if ($invoice && $invoice->lines->isEmpty()) {
            $reasons[] = 'Draft belum memiliki baris tagihan.';
        }
        if ($invoice) {
            if (! $invoice->ppn_auto) {
                $reasons[] = 'PPN wajib dihitung otomatis. Simpan kembali Draft untuk memperbarui perhitungan sebelum diterbitkan.';
            }
            $subtotal = (float) $invoice->lines->sum('jumlah');
            $basis = $subtotal - (float) $invoice->diskon;
            $dpp = round($basis * $invoice->dpp_numerator / max(1, $invoice->dpp_denominator));
            $ppn = $invoice->ppn_auto ? round($dpp * (float) $invoice->ppn_rate / 100) : (float) $invoice->ppn;
            $total = $invoice->ppn_auto ? round($basis + $ppn) : $basis + $ppn;
            if ($basis < 0 || $ppn < 0 || abs($subtotal - (float) $invoice->subtotal) > 0.01
                || abs($total - (float) $invoice->total) > 0.01 || abs($ppn - (float) $invoice->ppn) > 0.01
                || ($invoice->ppn_auto && abs($dpp - (float) $invoice->dpp) > 0.01)) {
                $reasons[] = 'Nominal draft belum sesuai dengan baris tagihan, diskon, atau PPN. Periksa rincian invoice.';
            }
        }

        return array_values(array_unique($reasons));
    }

    private function fingerprint(Invoice $invoice): string
    {
        return $invoice->editRevision();
    }

    private function rememberFailure(Customer $customer, Carbon $month, string $status, string $message): InvoicePreparation
    {
        return app(StockReservationService::class)->run($customer->id, function () use ($customer, $month, $status, $message) {
            $invoice = $this->invoiceFor($customer, $month);
            // Another request may have finished while this failed request rolled back.
            if ($invoice && ! $invoice->isDraft()) {
                return $this->remember($customer, $month, $invoice, 'issued', []);
            }

            return $this->remember($customer, $month, $invoice, $status, [$message]);
        });
    }

    private function remember(Customer $customer, Carbon $month, ?Invoice $invoice, string $status, array $messages): InvoicePreparation
    {
        // DATE serialization differs across SQLite and PostgreSQL. All callers hold the customer lock.
        $result = InvoicePreparation::query()->where('customer_id', $customer->id)
            ->whereDate('billing_month', $month)->first() ?? new InvoicePreparation;
        $result->fill([
            'customer_id' => $customer->id, 'billing_month' => $month,
            'invoice_id' => $invoice?->id, 'status' => $status, 'messages' => $messages, 'processed_at' => now(),
        ])->save();

        return $result;
    }
}
