<?php

namespace App\Http\Controllers\Api\V1\Inbox;

use App\Http\Controllers\Controller;
use App\Models\BankConnection;
use App\Models\Business;
use App\Models\MoneyAccount;
use App\Services\AuditLogService;
use App\Services\BankFeeds\BankFeedSync;
use App\Services\Businesses\BusinessAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Bank feed connections. `reconcile` capability and the plan feature `bank_feeds`. */
class BankConnectionsController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly BankFeedSync $sync, private readonly AuditLogService $audit) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business);

        return response()->json(['data' => BankConnection::query()->forBusiness($business)->orderBy('id')->get()->map(fn (BankConnection $c): array => $this->present($c))]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business);
        $data = $request->validate(['account_id' => ['required', 'string', 'max:40'], 'provider' => ['required', 'string', 'max:30'], 'consent_ref' => ['required', 'string', 'max:2000'], 'expires_at' => ['sometimes', 'nullable', 'date', 'after:now']]);

        if (BankFeedSync::providerFor($data['provider']) === null) {
            throw ValidationException::withMessages(['provider' => 'That bank feed provider is not available.']);
        }

        $account = MoneyAccount::query()->forBusiness($business)->where('ulid', $data['account_id'])->firstOrFail();
        $c = BankConnection::create(['business_id' => $business->id, 'money_account_id' => $account->id, 'provider' => $data['provider'], 'consent_ref' => $data['consent_ref'], 'expires_at' => $data['expires_at'] ?? null, 'status' => 'active']);
        $this->audit->record('bank_feed.connected', $request->user(), $business, ['connection' => $c->ulid, 'provider' => $c->provider], $request->ip());

        return response()->json(['data' => $this->present($c)], 201);
    }

    public function sync(Request $request, Business $business, string $connection): JsonResponse
    {
        $this->can($request, $business);
        $c = $this->find($business, $connection);
        $result = $this->sync->sync($c);

        return response()->json(['data' => $this->present($c->refresh()) + ['result' => $result]]);
    }

    public function destroy(Request $request, Business $business, string $connection): JsonResponse
    {
        $this->can($request, $business);
        $c = $this->find($business, $connection);
        $c->delete();
        $this->audit->record('bank_feed.disconnected', $request->user(), $business, ['connection' => $c->ulid], $request->ip());

        return response()->json(null, 204);
    }

    private function find(Business $business, string $ulid): BankConnection
    {
        return BankConnection::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function can(Request $request, Business $business): void
    {
        abort_unless($this->access->can($request->user(), $business, 'reconcile'), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function present(BankConnection $c): array
    {
        return ['id' => $c->ulid, 'account_id' => MoneyAccount::query()->whereKey($c->money_account_id)->value('ulid'), 'provider' => $c->provider, 'status' => $c->status, 'last_synced_at' => $c->last_synced_at, 'expires_at' => $c->expires_at, 'last_error' => $c->last_error];
    }
}
