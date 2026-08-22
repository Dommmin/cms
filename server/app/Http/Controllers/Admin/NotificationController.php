<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AdminExportStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\AdminExport;
use App\Models\Order;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\SupportConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NotificationController extends Controller
{
    private const int LOW_STOCK_THRESHOLD = 5;

    public function index(): JsonResponse
    {
        $notifications = $this->buildNotifications();
        $userId = Auth::id();
        $readIds = Cache::get('admin_read_notifications_'.$userId, []);
        if (! is_array($readIds)) {
            $readIds = [];
        }

        $unreadCount = $notifications->reject(fn ($n): bool => in_array($n['id'], $readIds, true))->count();

        return response()->json([
            'data' => $notifications->values(),
            'unread_count' => $unreadCount,
            'read_ids' => $readIds,
        ]);
    }

    public function markAsRead(Request $request): JsonResponse
    {
        $ids = $request->input('ids', []);
        if (! is_array($ids)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid IDs'], 400);
        }

        $userId = Auth::id();
        $cacheKey = 'admin_read_notifications_'.$userId;
        $existing = Cache::get($cacheKey, []);
        if (! is_array($existing)) {
            $existing = [];
        }

        $updated = array_unique(array_merge($existing, $ids));
        if (count($updated) > 100) {
            $updated = array_slice($updated, -100);
        }

        Cache::put($cacheKey, $updated, now()->addDays(30));

        return response()->json(['status' => 'success']);
    }

    public function stream(): StreamedResponse
    {
        return response()->stream(function (): void {
            set_time_limit(0);

            $startTime = time();
            $maxDuration = 25;
            $pollInterval = 3;
            $lastSentHash = '';

            while ((time() - $startTime) < $maxDuration) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $notifications = $this->buildNotifications();
                $userId = Auth::id();
                $readIds = Cache::get('admin_read_notifications_'.$userId, []);
                if (! is_array($readIds)) {
                    $readIds = [];
                }

                $unreadCount = $notifications->reject(fn ($n): bool => in_array($n['id'], $readIds, true))->count();

                $hash = md5(serialize([
                    $notifications->pluck('id')->sort()->values()->toArray(),
                    $readIds,
                ]));

                if ($hash !== $lastSentHash) {
                    $lastSentHash = $hash;
                    echo 'event: notifications'."\n";
                    echo 'data: '.json_encode([
                        'data' => $notifications->values(),
                        'unread_count' => $unreadCount,
                        'read_ids' => $readIds,
                    ])."\n\n";
                    ob_flush();
                    flush();
                }

                Sleep::sleep($pollInterval);
            }

            // Signal the client to reconnect immediately
            echo 'event: reconnect'."\n";
            echo 'data: {}'."\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    private function buildNotifications(): Collection
    {
        $notifications = collect();

        $newOrders = Order::query()
            ->where('created_at', '>=', now()->subHour())->latest()
            ->limit(5)
            ->get();

        foreach ($newOrders as $order) {
            $notifications->push([
                'id' => 'order-'.$order->id,
                'type' => 'new_order',
                'title' => 'New order #'.$order->reference_number,
                'message' => 'A new order was placed.',
                'created_at' => $order->created_at->toISOString(),
                'url' => '/panel/ecommerce/orders/'.$order->id,
            ]);
        }

        $pendingReviews = ProductReview::query()
            ->where('status', 'pending')->latest()
            ->limit(5)
            ->get();

        foreach ($pendingReviews as $review) {
            $notifications->push([
                'id' => 'review-'.$review->id,
                'type' => 'pending_review',
                'title' => 'Review awaiting approval',
                'message' => sprintf('"%s" — %s/5', $review->title, $review->rating),
                'created_at' => $review->created_at->toISOString(),
                'url' => '/panel/ecommerce/reviews',
            ]);
        }

        $lowStock = ProductVariant::query()
            ->where('stock_quantity', '<=', self::LOW_STOCK_THRESHOLD)
            ->where('stock_quantity', '>', 0)
            ->where('is_active', true)
            ->with('product:id,name')
            ->orderBy('stock_quantity')
            ->limit(5)
            ->get();

        foreach ($lowStock as $variant) {
            $notifications->push([
                'id' => 'stock-'.$variant->id,
                'type' => 'low_stock',
                'title' => 'Low stock alert',
                'message' => ($variant->product->name ?? 'Variant #'.$variant->id).sprintf(' — %s left', $variant->stock_quantity),
                'created_at' => now()->toISOString(),
                'url' => '/panel/ecommerce/products',
            ]);
        }

        $unreadConversations = SupportConversation::query()
            ->whereHas('unreadMessages')
            ->latest('last_reply_at')
            ->limit(5)
            ->get();

        foreach ($unreadConversations as $conversation) {
            $notifications->push([
                'id' => 'support-'.$conversation->id,
                'type' => 'unread_support',
                'title' => 'New support message',
                'message' => $conversation->subject,
                'created_at' => ($conversation->last_reply_at ?? $conversation->created_at)->toISOString(),
                'url' => '/panel/support/'.$conversation->id,
            ]);
        }

        $readyExports = AdminExport::query()
            ->where('user_id', Auth::id())
            ->where('status', AdminExportStatusEnum::Ready)
            ->where('ready_at', '>=', now()->subDay())
            ->latest('ready_at')
            ->limit(5)
            ->get();

        foreach ($readyExports as $export) {
            $notifications->push([
                'id' => 'export-'.$export->id,
                'type' => 'export_ready',
                'title' => 'Eksport gotowy',
                'message' => sprintf('"%s" jest gotowy do pobrania.', $export->file_name),
                'created_at' => $export->ready_at->toISOString(),
                'url' => route('admin.exports.download', $export),
            ]);
        }

        return $notifications->sortByDesc('created_at')->values();
    }
}
