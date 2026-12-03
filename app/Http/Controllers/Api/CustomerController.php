<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $vipThreshold = (int) config('pos.vip_threshold', 3000000);

        $orders = Order::query()
            ->with('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $grouped = [];

        foreach ($orders as $order) {
            $name = trim((string) ($order->customer_name ?? ''));
            if ($name === '') {
                continue;
            }

            $phone = trim((string) ($order->customer_phone ?? ''));
            $normalizedPhone = Customer::normalizePhone($phone);
            $key = mb_strtolower($name).'_'.$normalizedPhone;

            $formattedOrder = $order->toFrontendArray();

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'name' => $name,
                    'phone' => $phone !== '' ? $phone : '—',
                    'ordersCount' => 0,
                    'totalSpent' => 0,
                    'paidSpent' => 0,
                    'lastOrderDate' => $formattedOrder['date'],
                    'orderHistory' => [],
                ];
            }

            $grouped[$key]['ordersCount'] += 1;
            $grouped[$key]['totalSpent'] += (int) $order->total;
            if ($order->status === 'paid') {
                $grouped[$key]['paidSpent'] += (int) $order->total;
            }
            $grouped[$key]['orderHistory'][] = $formattedOrder;
        }

        $customers = array_values(array_map(function (array $customer) use ($vipThreshold): array {
            $customer['isVip'] = $customer['totalSpent'] >= $vipThreshold;

            return $customer;
        }, $grouped));

        if ($search !== '') {
            $customers = array_values(array_filter($customers, static function (array $c) use ($search): bool {
                $haystack = mb_strtolower($c['name'].' '.$c['phone']);

                return str_contains($haystack, $search);
            }));
        }

        return response()->json([
            'data' => $customers,
            'meta' => [
                'vip_threshold' => $vipThreshold,
                'total' => count($customers),
            ],
        ]);
    }
}
