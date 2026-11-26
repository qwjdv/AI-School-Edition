<?php

namespace App\Http\Controllers;

use App\Models\StudentAlert;
use App\Models\StudentIntervention;
use App\Services\StudentAlertLifecycleService;
use App\Services\StudentAlertQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentAlertController extends Controller
{
    public function summary(Request $request, StudentAlertQueryService $alerts): JsonResponse
    {
        $visibleAlerts = $alerts->forUser($request->user());

        $statuses = (clone $visibleAlerts)
            ->reorder()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $severities = (clone $visibleAlerts)
            ->reorder()
            ->selectRaw('severity, COUNT(*) as total')
            ->groupBy('severity')
            ->pluck('total', 'severity');

        $visibleAlertIds = (clone $visibleAlerts)->select('student_alerts.id');

        $interventions = StudentIntervention::query()
            ->whereIn('alert_id', $visibleAlertIds);

        return response()->json([
            'data' => [
                'alerts' => [
                    'total' => (int) $statuses->sum(),
                    'open' => (int) $statuses->only(['new', 'acknowledged', 'in_progress'])->sum(),
                    'by_status' => $statuses,
                    'by_severity' => $severities,
                    'data_quality_open' => (clone $visibleAlerts)
                        ->where('category', 'missing_assessment')
                        ->whereIn('status', ['new', 'acknowledged', 'in_progress'])
                        ->count(),
                ],
                'interventions' => [
                    'active' => (clone $interventions)->whereIn('status', ['planned', 'in_progress'])->count(),
                    'completed' => (clone $interventions)->where('status', 'completed')->count(),
                    'effectiveness' => (clone $interventions)
                        ->where('status', 'completed')
                        ->selectRaw('effectiveness, COUNT(*) as total')
                        ->groupBy('effectiveness')
                        ->pluck('total', 'effectiveness'),
                ],
            ],
        ]);
    }

    public function index(Request $request, StudentAlertQueryService $alerts): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:new,acknowledged,in_progress,resolved,dismissed'],
            'severity' => ['nullable', 'in:info,warning,urgent,critical'],
            'category' => ['nullable', 'in:attendance,academic_performance,repeated_absence,missing_assessment,general_risk'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $alerts->forUser($request->user())
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($filters['severity'] ?? null, fn ($query, $value) => $query->where('severity', $value))
            ->when($filters['category'] ?? null, fn ($query, $value) => $query->where('category', $value))
            ->orderByDesc('detected_at');

        return response()->json(
            $query->paginate($filters['per_page'] ?? 20)
        );
    }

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
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('markRead', $alert);

        return $this->respond(
            $lifecycle->markRead($alert, (int) $request->user()->id)
        );
    }

    public function acknowledge(
        Request $request,
        StudentAlert $alert,
        StudentAlertLifecycleService $lifecycle
    ): JsonResponse {
        Gate::authorize('acknowledge', $alert);

        return $this->respond(
            $lifecycle->acknowledge($alert, (int) $request->user()->id)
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
