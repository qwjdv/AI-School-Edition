<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentIntervention;
use App\Services\StudentAccessService;
use App\Services\StudentInterventionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentInterventionController extends Controller
{
    public function index(
        Request $request,
        Student $student,
        StudentAccessService $access
    ): JsonResponse {
        $access->authorize($request->user(), $student, 'risk.view');

        return response()->json(
            StudentIntervention::query()
                ->where('student_id', $student->id)
                ->with(['assignee:id,name', 'creator:id,name', 'alert:id,title,status'])
                ->latest()
                ->paginate(20)
        );
    }

    public function store(
        Request $request,
        Student $student,
        StudentInterventionService $interventions
    ): JsonResponse {
        Gate::authorize('create', [StudentIntervention::class, $student]);

        $intervention = $interventions->create(
            array_merge($request->all(), ['student_id' => $student->id]),
            (int) $request->user()->id
        );

        return response()->json([
            'data' => $intervention->load(['assignee:id,name', 'creator:id,name']),
        ], 201);
    }

    public function show(StudentIntervention $intervention): JsonResponse
    {
        Gate::authorize('view', $intervention);

        return response()->json([
            'data' => $intervention->load([
                'student:id,full_name,institution_id,branch_id',
                'assignee:id,name',
                'creator:id,name',
                'alert:id,title,status,severity',
                'riskAssessment:id,risk_level,risk_score,assessed_at',
            ]),
        ]);
    }

    public function start(
        Request $request,
        StudentIntervention $intervention,
        StudentInterventionService $interventions
    ): JsonResponse {
        Gate::authorize('start', $intervention);

        return $this->respond(
            $interventions->start($intervention, (int) $request->user()->id)
        );
    }

    public function complete(
        Request $request,
        StudentIntervention $intervention,
        StudentInterventionService $interventions
    ): JsonResponse {
        Gate::authorize('complete', $intervention);

        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:5000'],
            'effectiveness' => ['required', 'in:ineffective,partially_effective,effective'],
        ]);

        return $this->respond(
            $interventions->complete(
                $intervention,
                $data['outcome'],
                $data['effectiveness'],
                (int) $request->user()->id
            )
        );
    }

    public function cancel(
        Request $request,
        StudentIntervention $intervention,
        StudentInterventionService $interventions
    ): JsonResponse {
        Gate::authorize('cancel', $intervention);

        return $this->respond(
            $interventions->cancel($intervention, (int) $request->user()->id)
        );
    }

    private function respond(StudentIntervention $intervention): JsonResponse
    {
        return response()->json([
            'data' => $intervention->load(['assignee:id,name', 'creator:id,name']),
        ]);
    }
}
