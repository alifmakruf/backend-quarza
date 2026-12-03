<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'all');
        $search = mb_strtolower(trim((string) $request->query('search', '')));

        $query = Transaction::query()
            ->with(['order.items'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($status === 'paid' || $status === 'cancelled') {
            $query->where('status', $status);
        }

        $rows = $query->get()->filter(function (Transaction $trx) use ($search): bool {
            if ($search === '') {
                return true;
            }

            $haystack = mb_strtolower(implode(' ', [
                $trx->trx_number,
                $trx->order?->order_number ?? '',
                $trx->order?->customer_name ?? '',
                $trx->order?->sales_name ?? '',
                $trx->cancel_reason ?? '',
            ]));

            return str_contains($haystack, $search);
        })->map(fn (Transaction $trx) => $trx->toFrontendArray())->values();

        return response()->json([
            'data' => $rows,
        ]);
    }
}
