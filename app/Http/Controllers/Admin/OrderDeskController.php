<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class OrderDeskController extends Controller
{
    private function getStoragePath(): string
    {
        $dir = storage_path('app/order_desk');
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        return $dir . '/order_desk_db.json';
    }

    private function readDb(): array
    {
        $file = $this->getStoragePath();
        if (!File::exists($file)) {
            return [
                'orders' => [],
                'plans' => [],
                'config' => [
                    'picks' => [
                        'modal' => 100000000,
                        'buyFee' => 0.15,
                        'sellFee' => 0.25,
                        'cap' => 20,
                        'seed' => null,
                    ],
                    'invest' => [
                        'modal' => 100000000,
                        'buyFee' => 0.15,
                        'sellFee' => 0.25,
                        'cap' => 10,
                        'seed' => null,
                    ],
                ],
            ];
        }
        $data = json_decode(File::get($file), true);
        return is_array($data) ? $data : [];
    }

    private function writeDb(array $data): void
    {
        $file = $this->getStoragePath();
        File::put($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public function index()
    {
        $htmlPath = public_path('order-desk.html');
        if (File::exists($htmlPath)) {
            return response()->file($htmlPath, ['Content-Type' => 'text/html; charset=UTF-8']);
        }
        return response('Order Desk template not found', 404);
    }

    public function getData()
    {
        return response()->json($this->readDb());
    }

    public function saveOrder(Request $request)
    {
        $order = $request->all();
        if (empty($order['id'])) {
            return response()->json(['error' => 'Missing order ID'], 400);
        }

        $db = $this->readDb();
        $orders = $db['orders'] ?? [];
        $found = false;
        foreach ($orders as $i => $o) {
            if ($o['id'] === $order['id']) {
                $orders[$i] = $order;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $orders[] = $order;
        }
        $db['orders'] = $orders;
        $this->writeDb($db);

        return response()->json(['success' => true, 'order' => $order]);
    }

    public function deleteOrder(string $id)
    {
        $db = $this->readDb();
        $orders = array_values(array_filter($db['orders'] ?? [], function ($o) use ($id) {
            return ($o['id'] ?? '') !== $id;
        }));
        $db['orders'] = $orders;
        $this->writeDb($db);

        return response()->json(['success' => true]);
    }

    public function saveConfig(Request $request, string $pf)
    {
        $cfg = $request->all();
        $db = $this->readDb();
        $db['config'][$pf] = array_merge($db['config'][$pf] ?? [], $cfg);
        $this->writeDb($db);

        return response()->json(['success' => true, 'config' => $db['config'][$pf]]);
    }

    public function savePlan(Request $request, string $id)
    {
        $plan = $request->all();
        $plan['id'] = $id;

        $db = $this->readDb();
        $plans = $db['plans'] ?? [];
        $found = false;
        foreach ($plans as $i => $p) {
            if ($p['id'] === $id) {
                $plans[$i] = $plan;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $plans[] = $plan;
        }
        $db['plans'] = $plans;
        $this->writeDb($db);

        return response()->json(['success' => true]);
    }
}
