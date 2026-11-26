<?php

namespace App\Http\Controllers;

use App\Models\StudentAlert;
use App\Services\StudentAlertLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentAlertController extends Controller
{
    public function show(StudentAlert $alert): JsonResponse
    {
        Gate::authorize('view', $alert);

        return response()->json([
            'data' => $alert->load([
                'student:id,full_name,institution_id,branch_id',
                'riskAssessment',
                'assignee:id,name',
                'events.actor:id,name',
            ]),
        ]);
    }

    public function markRead(
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('markRead', $alert);

        return $this->respond(
            $lifecycle->markRead($alert, (int) request()->user()->id)
        );
    }

    public function acknowledge(
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('acknowledge', $alert);

        return $this->respond(
            $lifecycle->acknowledge($alert, (int) request()->user()->id)
        );
    }

    public function assign(
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('assign', $alert);

        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
        ]);

        return $this->respond(
            $lifecycle->assign($alert, (int) $data['assigned_to'], (int) $request->user()->id)
        );
    }

    public function resolve(
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('resolve', $alert);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);

        return $this->respond(
            $lifecycle->resolve($alert, (int) $request->user()->id, $data['note'] ?? null)
        );
    }

    public function dismiss(
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('dismiss', $alert);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);

        return $this->respond(
            $lifecycle->dismiss($alert, (int) $request->user()->id, $data['note'] ?? null)
        );
    }

    public function reopen(
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('reopen', $alert);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);

        return $this->respond(
            $lifecycle->reopen($alert, (int) $request->user()->id, $data['note'] ?? null)
        );
    }

    private function respond(StudentAlert $alert): JsonResponse
    {
        return response()->json(['data' => $alert->load('assignee:id,name')]);
    }
}
