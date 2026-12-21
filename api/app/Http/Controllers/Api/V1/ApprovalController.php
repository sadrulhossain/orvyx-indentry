<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApprovalDecisionRequest;
use App\Http\Requests\Api\V1\ApprovalRequestRequest;
use App\Http\Resources\Api\V1\ApprovalResource;
use App\Models\Approval;
use App\Models\Quotation;
use App\Services\ApprovalService;
use App\Support\ListQuery;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApprovalController extends Controller
{
    private const WITH = ['requester', 'decider', 'quotation.currency', 'quotation.buyer'];

    /**
     * List approval requests
     *
     * `?status=` (pending, approved, rejected, withdrawn), `?mine=1` (asked by me), `?quotation_id=`, `?sort=`, `?per_page=` (max 100). Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Approval::class);

        return ApprovalResource::collection(ListQuery::apply(
            Approval::query()->with(self::WITH),
            $request,
            search: [],
            sortable: ['status', 'created_at', 'decided_at'],
            filters: [
                'status' => fn (Builder $q, string $v) => $q->where('status', $v),
                'mine' => fn (Builder $q, string $v) => $v === '1' ? $q->where('requested_by', $request->user()?->id) : $q,
                'quotation_id' => fn (Builder $q, string $v) => $q->where('approvable_type', ApprovalService::TYPE)->where('approvable_id', (int) $v),
            ],
            default: '-created_at',
        )->paginate(ListQuery::perPage($request)));
    }

    /** Ask for approval of a draft quotation that trips a rule; the people who may decide are notified */
    public function request(ApprovalRequestRequest $request, Quotation $quotation): JsonResponse
    {
        Gate::authorize('view', $quotation);

        if ($quotation->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft quotation needs approval.']);
        }

        $status = ApprovalService::status($quotation);

        if (! $status['required']) {
            throw ValidationException::withMessages(['approval' => 'No approval rule applies to this quotation.']);
        }

        if ($status['state'] === 'pending') {
            throw ValidationException::withMessages(['approval' => 'A request is already waiting for a decision.']);
        }

        if ($status['state'] === 'approved') {
            throw ValidationException::withMessages(['approval' => 'This quotation is already approved.']);
        }

        $approval = Approval::query()->create([
            'approvable_type' => ApprovalService::TYPE, 'approvable_id' => $quotation->id, 'status' => 'pending',
            'requested_by' => $request->user()->id, 'reasons' => $status['reasons'], 'fingerprint' => ApprovalService::fingerprint($quotation),
            'request_note' => $request->validated('note'),
        ]);

        foreach (ApprovalService::approvers($request->user()->id) as $user) {
            Notify::send([$user], 'approval.requested', [
                'name' => $user->name, 'requester' => $request->user()->name, 'code' => $quotation->label(), 'reasons' => implode(', ', $status['reasons']),
            ], '/approvals');
        }

        return (new ApprovalResource($approval->load(self::WITH)))->response()->setStatusCode(201);
    }

    /** Approve or reject a pending request (not your own); the requester is told */
    public function decide(ApprovalDecisionRequest $request, Approval $approval): ApprovalResource
    {
        $this->mustBePending($approval);
        $quotation = $approval->quotation;
        $outcome = $request->validated('outcome');

        if ($outcome === 'approved' && $quotation !== null && $approval->fingerprint !== ApprovalService::fingerprint($quotation)) {
            throw ValidationException::withMessages(['approval' => 'The quotation changed after approval was asked for. Ask again.']);
        }

        DB::transaction(fn () => $approval->update([
            'status' => $outcome, 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $request->validated('note'),
        ]));

        if ($approval->requester !== null && $quotation !== null) {
            Notify::send([$approval->requester], 'approval.decided', [
                'name' => $approval->requester->name, 'code' => $quotation->label(), 'outcome' => $outcome, 'decider' => $request->user()->name, 'note' => (string) $request->validated('note'),
            ], "/quotations/{$quotation->id}");
        }

        return new ApprovalResource($approval->load(self::WITH));
    }

    /** Take back a pending request */
    public function withdraw(Approval $approval): ApprovalResource
    {
        Gate::authorize('withdraw', $approval);
        $this->mustBePending($approval);
        $approval->update(['status' => 'withdrawn']);

        return new ApprovalResource($approval->load(self::WITH));
    }

    private function mustBePending(Approval $approval): void
    {
        if ($approval->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'This request has already been dealt with.']);
        }
    }
}
