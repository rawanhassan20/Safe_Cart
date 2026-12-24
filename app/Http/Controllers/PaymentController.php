<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    // Safe Cart local checkout page.
    public function show(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);

        if ($this->alreadyPaid($transaction)) {
            return redirect()->route('transactions.show', $transaction)
                ->with('success', 'Payment already recorded (held). No further payment is due.');
        }

        if ($transaction->status !== 'awaiting_payment') {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Payment is only available after the agreement is accepted.');
        }

        $methods = Payment::METHODS;
        $wallet = Wallet::where('user_id', $request->user()->id)->first();
        $walletBalance = $wallet ? (float) $wallet->balance : 0.00;

        return view('payments.show', compact('transaction', 'methods', 'walletBalance'));
    }

    // Locally processed checkout: validates the selected method and its test-only
    // input, records one held Payment in our database and moves the transaction
    // to "paid". No external provider is contacted.
    public function process(Request $request, Transaction $transaction)
    {
        $user = $request->user();
        abort_unless($transaction->buyer_id === $user->id, 403);

        // Duplicate prevention: a held payment already exists.
        if ($this->alreadyPaid($transaction)) {
            return redirect()->route('transactions.show', $transaction)
                ->with('success', 'Payment already recorded (held). No further payment is due.');
        }

        // Only transactions that accepted the agreement can be paid.
        if ($transaction->status !== 'awaiting_payment') {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Payment is only available after the agreement is accepted.');
        }

        $data = $request->validate(['method' => ['required', 'string', Rule::in(array_keys(Payment::METHODS))]]);
        $data = array_merge($data, $request->validate($this->methodRules($data['method'])));

        try {
            $payment = DB::transaction(function () use ($transaction, $user, $data) {
                // Lock the transaction row to prevent concurrent duplicate payments.
                $locked = Transaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();

                if ($this->alreadyPaid($locked)) {
                    return null;
                }

                $voucher = null;
                $wallet = null;

                if ($data['method'] === 'local_transfer'
                    && $data['test_card_code'] === Payment::TEST_CARD_DECLINED) {
                    throw ValidationException::withMessages([
                        'test_card_code' => 'Test payment was declined. No payment was recorded.',
                    ]);
                }

                if ($data['method'] === 'voucher') {
                    $voucher = $this->lockValidVoucher($data['voucher_code'], (float) $locked->amount);
                }

                if ($data['method'] === 'wallet') {
                    $wallet = Wallet::firstOrCreate(['user_id' => $user->id], ['balance' => 0.00]);
                    if ((float) $wallet->balance < (float) $locked->amount) {
                        throw new \DomainException('Insufficient Safe Cart Wallet balance.');
                    }
                }

                $payment = Payment::create([
                    'transaction_id' => $locked->id,
                    'payer_id' => $user->id,
                    'amount' => $locked->amount,
                    'method' => $data['method'],
                    'reference' => 'SC-' . strtoupper(Str::random(10)),
                    'status' => 'held',
                    'paid_at' => now(),
                ]);

                if ($voucher) {
                    $voucher->update([
                        'used_at' => now(),
                        'used_by_id' => $user->id,
                        'payment_id' => $payment->id,
                    ]);
                }

                if ($wallet) {
                    $wallet->debit((float) $payment->amount, 'Payment for transaction #' . $locked->id, $payment->id);
                }

                $locked->update(['status' => 'paid']);

                return $payment;
            });
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['method' => $e->getMessage()]);
        }

        if (! $payment) {
            return redirect()->route('transactions.show', $transaction)
                ->with('success', 'Payment already recorded (held). No further payment is due.');
        }

        $success = $payment->method === 'wallet'
            ? 'EGP ' . number_format($payment->amount, 2) . ' was deducted from your Safe Cart Wallet.'
            : 'Payment confirmed and held until delivery is confirmed.';

        return redirect()->route('transactions.show', $transaction)
            ->with('success', $success)
            ->with('payment_confirmation', [
                'reference' => $payment->reference,
                'method' => $payment->methodLabel(),
                'amount' => $payment->amount,
            ]);
    }

    private function methodRules(string $method): array
    {
        return match ($method) {
            'local_transfer' => [
                'test_card_code' => ['required', 'string', Rule::in([Payment::TEST_CARD_APPROVED, Payment::TEST_CARD_DECLINED])],
            ],
            'voucher' => ['voucher_code' => ['required', 'string', 'max:64']],
            default => [],
        };
    }

    private function lockValidVoucher(string $code, float $amount): Voucher
    {
        $voucher = Voucher::whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])
            ->lockForUpdate()
            ->first();

        if (! $voucher) {
            throw ValidationException::withMessages(['voucher_code' => 'Voucher code not found.']);
        }

        $reason = $voucher->invalidityReason($amount);
        if ($reason) {
            throw ValidationException::withMessages(['voucher_code' => $reason]);
        }

        return $voucher;
    }

    // True only when this transaction already has a held simulated payment.
    // We check for a payment with status 'held'. If the payment has paid_at set,
    // it's already been completed and we only consider it "already paid" if the
    // transaction status is also 'paid' (show context). If paid_at is null,
    // it's a pending held payment and we consider it "already paid" regardless
    // of transaction status (initiate context), because the later check
    // $transaction->status !== 'awaiting_payment' will handle the other case.
    private function alreadyPaid(Transaction $transaction): bool
    {
        $payment = \App\Models\Payment::where('transaction_id', $transaction->id)
            ->where('status', 'held')
            ->first();

        if (! $payment) {
            return false;
        }

        // If the payment has been completed (paid_at is set), only consider it
        // "already paid" if the transaction status is also 'paid' (show context).
        // This preserves the existing behavior for the payments.show page.
        if ($payment->paid_at) {
            return $transaction->status === 'paid';
        }

        // If the payment has paid_at null, it's a pending held payment.
        // Consider it "already paid" to prevent duplicate initiation,
        // because the later check $transaction->status !== 'awaiting_payment'
        // will handle the case where the transaction is not in a state to accept payment.
        return true;
    }
}