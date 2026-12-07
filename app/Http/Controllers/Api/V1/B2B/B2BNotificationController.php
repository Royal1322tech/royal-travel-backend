<?php

namespace App\Http\Controllers\Api\V1\B2B;

use App\Http\Controllers\Controller;
use App\Modules\Operations\Models\B2BNotification;
use App\Services\Notifications\B2BNotificationContext;
use App\Services\Notifications\B2BNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class B2BNotificationController extends Controller
{
    public function __construct(
        private readonly B2BNotificationContext $context,
        private readonly B2BNotificationService $notifications
    ) {}

    private function scopedQuery(
        Request $request
    ): Builder {

        $context = $this->context->resolve($request);

        return B2BNotification::query()

            ->where(
                'company_id',
                $context['company_id']
            )

            ->where(
                'user_id',
                $context['user_id']
            );
    }

    public function index(
        Request $request
    ): JsonResponse {

        $data = $request->validate([
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100'
            ],

            'unread_only' => [
                'nullable',
                'boolean'
            ],
        ]);

        $notifications = $this->scopedQuery($request)

            ->when(
                $request->boolean('unread_only'),
                fn ($query) =>
                    $query->whereNull('read_at')
            )

            ->orderByDesc('created_at')
            ->orderByDesc('id')

            ->paginate(
                (int) ($data['per_page'] ?? 20)
            )

            ->withQueryString();

        $notifications->through(
            fn (B2BNotification $notification) =>
                $notification->toClientArray()
        );

        return response()->json($notifications);
    }

    public function unreadCount(
        Request $request
    ): JsonResponse {

        $count = $this->scopedQuery($request)

            ->whereNull('read_at')
            ->count();

        return response()->json([
            'unread_count' => $count,
        ]);
    }

    public function markAsRead(
        Request $request,
        string $id
    ): JsonResponse {

        $notification = $this->scopedQuery($request)

            ->whereKey($id)
            ->firstOrFail();

        $updated = $this->scopedQuery($request)

            ->whereKey($id)
            ->whereNull('read_at')

            ->update([
                'read_at' => now(),
            ]);

        if ($updated) {

            $this->notifyClient($request);
        }

        return response()->json([
            'message' => 'Notification marked as read.',

            'data' => $notification
                ->refresh()
                ->toClientArray(),
        ]);
    }

    public function markAllAsRead(
        Request $request
    ): JsonResponse {

        $updated = $this->scopedQuery($request)

            ->whereNull('read_at')

            ->update([
                'read_at' => now(),
            ]);

        if ($updated) {

            $this->notifyClient($request);
        }

        return response()->json([
            'message' => 'All notifications marked as read.',

            'updated_count' => $updated,

            'unread_count' => $this->scopedQuery($request)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function destroy(
        Request $request,
        string $id
    ): JsonResponse {

        $notification = $this->scopedQuery($request)

            ->whereKey($id)
            ->firstOrFail();

        $notification->delete();

        $this->notifyClient($request);

        return response()->json([
            'message' => 'Notification deleted successfully.',
        ]);
    }

    private function notifyClient(
        Request $request
    ): void {

        $context = $this->context->resolve($request);

        $this->notifications->broadcastChange(
            $context['company_id'],
            $context['user_id']
        );
    }
}