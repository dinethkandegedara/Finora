<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Shared\Http\ApiResponder;
use App\Shared\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = min(50, max(1, (int) $request->integer('per_page', 20)));

        $query = AuditLog::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $eventType = $request->query('event_type');
        if (is_string($eventType) && trim($eventType) !== '') {
            $query->where('event_type', trim($eventType));
        }

        $from = $request->query('from');
        if (is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $query->whereDate('created_at', '>=', $from);
        }

        $to = $request->query('to');
        if (is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $query->whereDate('created_at', '<=', $to);
        }

        $paginator = $query->paginate($perPage);

        return ApiResponder::paginated($paginator);
    }
}
