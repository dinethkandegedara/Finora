<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Intelligence\Contracts\AiGatewayContract;
use App\Domains\Intelligence\Models\AiConversation;
use App\Domains\Intelligence\Models\AiMessage;
use App\Domains\Intelligence\Models\FinancialInsight;
use App\Domains\Intelligence\Services\FinancialContextSnapshotBuilder;
use App\Domains\Intelligence\Services\FinancialInsightsGeneratorService;
use App\Domains\Intelligence\Services\PiiRedactionService;
use App\Http\Controllers\Controller;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntelligenceController extends Controller
{
    public function __construct(
        private readonly FinancialInsightsGeneratorService $insightsGenerator,
        private readonly FinancialContextSnapshotBuilder $snapshotBuilder,
        private readonly PiiRedactionService $piiRedactor,
        private readonly AiGatewayContract $aiGateway,
    ) {}

    public function listInsights(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $insights = FinancialInsight::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        return response()->json(['data' => $insights]);
    }

    public function generateInsights(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $created = $this->insightsGenerator->generateForUser($user);

        return response()->json(['data' => ['generated_count' => $created]]);
    }

    public function explainContext(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'topic' => ['required', 'string', 'in:spending,debt,scenario,net_worth'],
            'preset' => ['sometimes', 'string', 'max:32'],
        ]);

        $snapshot = $this->snapshotBuilder->build($user, (string) ($validated['preset'] ?? 'this_month'));
        $prompt = sprintf('Explain my %s position using the authoritative Finora snapshot.', (string) $validated['topic']);
        $reply = $this->aiGateway->explain($prompt, $snapshot);

        return response()->json([
            'data' => [
                'topic' => $validated['topic'],
                'explanation' => $reply['content'],
                'provider' => $reply['provider'],
                'snapshot' => $snapshot,
            ],
        ]);
    }

    public function listConversations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $convs = AiConversation::query()
            ->withoutTenantScope()
            ->with('messages')
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get();

        return response()->json(['data' => $convs]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'conversation_id' => ['nullable', 'integer'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $conversation = null;
        if (! empty($validated['conversation_id'])) {
            $conversation = AiConversation::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->find((int) $validated['conversation_id']);
            if ($conversation === null) {
                throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Conversation not found.', 404);
            }
        } else {
            $conversation = AiConversation::query()->create([
                'user_id' => $user->id,
                'title' => mb_substr((string) $validated['message'], 0, 80),
                'message_count' => 0,
            ]);
        }

        $sanitized = $this->piiRedactor->redact((string) $validated['message']);
        $userMsg = AiMessage::query()->create([
            'user_id' => $user->id,
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $sanitized,
            'provider' => 'user',
            'tokens_used' => 0,
        ]);

        $snapshot = $this->snapshotBuilder->build($user, 'this_month');
        $reply = $this->aiGateway->explain($sanitized, $snapshot);

        $assistantMsg = AiMessage::query()->create([
            'user_id' => $user->id,
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $reply['content'],
            'citations_json' => [
                ['label' => 'Health Score', 'value' => "{$snapshot['health_score']}/100", 'route' => '/reports'],
                ['label' => 'Net Worth', 'value' => "{$snapshot['currency_code']} {$snapshot['net_worth']}", 'route' => '/reports'],
            ],
            'provider' => $reply['provider'],
            'tokens_used' => $reply['tokens_used'],
        ]);

        $conversation->increment('message_count', 2);

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'user_message' => $userMsg,
                'assistant_message' => $assistantMsg,
            ],
        ], 201);
    }
}
