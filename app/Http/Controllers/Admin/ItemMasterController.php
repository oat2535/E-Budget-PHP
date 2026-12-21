<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ItemMasterRequest;
use App\Models\BudgetItemMaster;
use App\Services\ItemMasterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class ItemMasterController extends Controller
{
    public function index(): View
    {
        return view('admin.item_master', [
            'sub_categories' => ItemMasterService::subCategories(),
        ]);
    }

    public function list(): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => ItemMasterService::list()]);
    }

    public function store(ItemMasterRequest $request): JsonResponse
    {
        return $this->saved(fn () => ItemMasterService::save($request->validated()), 'เพิ่มรายการเรียบร้อย', 201);
    }

    public function update(ItemMasterRequest $request, BudgetItemMaster $item): JsonResponse
    {
        return $this->saved(fn () => ItemMasterService::save($request->validated(), $item), 'บันทึกการแก้ไขเรียบร้อย');
    }

    public function destroy(BudgetItemMaster $item): JsonResponse
    {
        try {
            ItemMasterService::delete($item);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            Log::error('Item master delete failed: '.$e->getMessage(), ['id' => $item->id]);

            return response()->json(['status' => 'error', 'message' => 'ลบรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'], 500);
        }

        return response()->json(['status' => 'success', 'message' => 'ลบรายการเรียบร้อย']);
    }

    private function saved(callable $save, string $message, int $status = 200): JsonResponse
    {
        try {
            $item = $save();
        } catch (Throwable $e) {
            Log::error('Item master save failed: '.$e->getMessage());

            return response()->json(['status' => 'error', 'message' => 'บันทึกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง'], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => ItemMasterService::present($item, ItemMasterService::usageOf($item)),
        ], $status);
    }
}
