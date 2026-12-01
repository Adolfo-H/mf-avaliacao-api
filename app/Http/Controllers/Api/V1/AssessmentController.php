<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssessmentStatus;
use App\Enums\AssessmentSectionStatus;
use App\Enums\AssessmentSectionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAssessmentRequest;
use App\Http\Requests\Api\V1\UpdateAssessmentRequest;
use App\Http\Resources\Api\V1\AssessmentResource;
use App\Models\Assessment;
use App\Models\Student;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssessmentController extends Controller
{
    public function index(
        Request $request
    ): AnonymousResourceCollection {
        $user =
            $request->user();

        if ($user->isReception()) {
            abort(
                403,
                'Você não possui permissão para acessar avaliações.'
            );
        }

        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'student_uuid' => [
                'nullable',
                'uuid',
            ],

            'evaluator_id' => [
                'nullable',
                'integer',
            ],

            'status' => [
                'nullable',
                Rule::enum(
                    AssessmentStatus::class
                ),
            ],

            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:date_from',
            ],

            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $search = trim(
            (string) (
                $validated['search']
                ?? ''
            )
        );

        $assessments =
            Assessment::query()
                ->when(
                    $user->isEvaluator(),
                    fn ($query) =>
                        $query->where(
                            'evaluator_id',
                            $user->id
                        )
                )
                ->with([
                    'student',
                    'evaluator',
                    'createdBy',
                    'updatedBy',
                ])
                ->when(
                    $search !== '',
                    function ($query) use ($search): void {
                        $query->whereHas(
                            'student',
                            function ($query) use ($search): void {
                                $query->where(
                                    'name',
                                    'like',
                                    "%{$search}%"
                                );
                            }
                        );
                    }
                )
                ->when(
                    ! empty(
                        $validated[
                            'student_uuid'
                        ]
                    ),
                    function ($query) use ($validated): void {
                        $studentUuid =
                            $validated[
                                'student_uuid'
                            ];

                        $query->whereHas(
                            'student',
                            function ($query) use ($studentUuid): void {
                                $query->where(
                                    'uuid',
                                    $studentUuid
                                );
                            }
                        );
                    }
                )
                ->when(
                    isset(
                        $validated[
                            'evaluator_id'
                        ]
                    ),
                    fn ($query) => $query->where(
                        'evaluator_id',
                        $validated[
                            'evaluator_id'
                        ]
                    )
                )
                ->when(
                    ! empty(
                        $validated[
                            'status'
                        ]
                    ),
                    fn ($query) => $query->where(
                        'status',
                        $validated[
                            'status'
                        ]
                    )
                )
                ->when(
                    ! empty(
                        $validated[
                            'date_from'
                        ]
                    ),
                    fn ($query) => $query->whereDate(
                        'evaluation_date',
                        '>=',
                        $validated[
                            'date_from'
                        ]
                    )
                )
                ->when(
                    ! empty(
                        $validated[
                            'date_to'
                        ]
                    ),
                    fn ($query) => $query->whereDate(
                        'evaluation_date',
                        '<=',
                        $validated[
                            'date_to'
                        ]
                    )
                )
                ->orderByDesc(
                    'evaluation_date'
                )
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString();

        return AssessmentResource::collection(
            $assessments
        );
    }

    public function store(
        StoreAssessmentRequest $request
    ): AssessmentResource {
        $data =
            $request->validated();

        $student =
            Student::query()
                ->where(
                    'uuid',
                    $data[
                        'student_uuid'
                    ]
                )
                ->firstOrFail();

        $assessment =
            DB::transaction(
                function () use (
                    $data,
                    $student,
                    $request
                ): Assessment {
                    return Assessment::create([
                        'student_id' => $student->id,

                        'evaluator_id' => $data[
                                'evaluator_id'
                            ],

                        'evaluation_date' => $data[
                                'evaluation_date'
                            ],

                        'status' => AssessmentStatus::Draft,

                        'completed_at' => null,

                        'created_by' => $request
                            ->user()
                            ->id,

                        'updated_by' => $request
                            ->user()
                            ->id,
                    ]);
                }
            );

        AuditLogger::record(
            $request,
            'assessment.create',
            subject:
                $assessment,
            assessmentId:
                $assessment->id,
            studentId:
                $assessment->student_id,
            metadata: [
                'evaluator_id' =>
                    $assessment
                        ->evaluator_id,

                'evaluation_date' =>
                    $assessment
                        ->evaluation_date
                        ->format(
                            'Y-m-d'
                        ),
            ]
        );

        return new AssessmentResource(
            $assessment->load([
                'student',
                'evaluator',
                'createdBy',
                'updatedBy',
            ])
        );
    }

    public function show(
        Assessment $assessment
    ): AssessmentResource {
        AuditLogger::record(
            request(),
            'assessment.view',
            subject:
                $assessment,
            assessmentId:
                $assessment->id,
            studentId:
                $assessment->student_id
        );

        return new AssessmentResource(
            $assessment->load([
                'student',
                'evaluator',
                'createdBy',
                'updatedBy',
            ])
        );
    }

    public function update(
        UpdateAssessmentRequest $request,
        Assessment $assessment
    ): AssessmentResource {
        if ($assessment->isCompleted()) {
            abort(
                422,
                'Avaliações concluídas não podem ser alteradas.'
            );
        }

        $data =
            $request->validated();

        $studentChangeRequested =
            false;

        if (
            array_key_exists(
                'student_uuid',
                $data
            )
        ) {
            $requestedStudent =
                Student::query()
                    ->where(
                        'uuid',
                        $data[
                            'student_uuid'
                        ]
                    )
                    ->firstOrFail();

            $studentChangeRequested =
                $requestedStudent->id !==
                $assessment->student_id;
        }

        $dateChangeRequested =
            array_key_exists(
                'evaluation_date',
                $data
            )
            &&
            $data['evaluation_date'] !==
                $assessment
                    ->evaluation_date
                    ->format('Y-m-d');

        $identityChangeRequested =
            $studentChangeRequested
            || $dateChangeRequested;

        if (
            $identityChangeRequested
            &&
            $assessment
                ->hasStartedContent()
        ) {
            abort(
                422,
                'Aluno e data da avaliação não podem ser alterados após o início do preenchimento.'
            );
        }

        $beforeUpdate = [
            'student_id' =>
                (int)
                    $assessment
                        ->student_id,

            'evaluator_id' =>
                (int)
                    $assessment
                        ->evaluator_id,

            'evaluation_date' =>
                $assessment
                    ->evaluation_date
                    ->format(
                        'Y-m-d'
                    ),
        ];

        DB::transaction(
            function () use (
                $data,
                $request,
                $assessment
            ): void {
                $payload = [];

                if (
                    array_key_exists(
                        'student_uuid',
                        $data
                    )
                ) {
                    $student =
                        Student::query()
                            ->where(
                                'uuid',
                                $data[
                                    'student_uuid'
                                ]
                            )
                            ->firstOrFail();

                    $payload[
                        'student_id'
                    ] = $student->id;
                }

                if (
                    array_key_exists(
                        'evaluator_id',
                        $data
                    )
                ) {
                    $payload[
                        'evaluator_id'
                    ] =
                        $data[
                            'evaluator_id'
                        ];
                }

                if (
                    array_key_exists(
                        'evaluation_date',
                        $data
                    )
                ) {
                    $payload[
                        'evaluation_date'
                    ] =
                        $data[
                            'evaluation_date'
                        ];
                }

                $payload[
                    'updated_by'
                ] =
                    $request
                        ->user()
                        ->id;

                $assessment->update(
                    $payload
                );
            }
        );

        $updatedAssessment =
            $assessment->fresh();

        $afterUpdate = [
            'student_id' =>
                (int)
                    $updatedAssessment
                        ->student_id,

            'evaluator_id' =>
                (int)
                    $updatedAssessment
                        ->evaluator_id,

            'evaluation_date' =>
                $updatedAssessment
                    ->evaluation_date
                    ->format(
                        'Y-m-d'
                    ),
        ];

        $oldValues = [];
        $newValues = [];

        foreach (
            $beforeUpdate as
                $field => $oldValue
        ) {
            $newValue =
                $afterUpdate[
                    $field
                ];

            if (
                $oldValue
                === $newValue
            ) {
                continue;
            }

            $oldValues[
                $field
            ] = $oldValue;

            $newValues[
                $field
            ] = $newValue;
        }

        if ($oldValues !== []) {
            AuditLogger::record(
                $request,
                'assessment.update',
                subject:
                    $updatedAssessment,
                assessmentId:
                    $updatedAssessment
                        ->id,
                studentId:
                    $updatedAssessment
                        ->student_id,
                metadata: [
                    'old_values' =>
                        $oldValues,

                    'new_values' =>
                        $newValues,
                ]
            );
        }

        return new AssessmentResource(
            $assessment
                ->fresh()
                ->load([
                    'student',
                    'evaluator',
                    'createdBy',
                    'updatedBy',
                ])
        );
    }

    public function complete(
        Request $request,
        Assessment $assessment
    ): AssessmentResource|JsonResponse {
        if ($assessment->isCompleted()) {
            return new AssessmentResource(
                $assessment->load([
                    'student',
                    'evaluator',
                    'createdBy',
                    'updatedBy',
                    'sections',
                ])
            );
        }

        // O profissional precisa indicar explicitamente quais testes não realizou.
        // A estrutura das sete seções continua íntegra; nunca marcar teste inexistente como concluído.
        $input = $request->validate([
            'skip_sections' => ['sometimes', 'array', 'max:2'],
            'skip_sections.*' => ['required', 'string', 'distinct', 'in:vo2_max,neuromotor_tests'],
        ]);
        $requestedSkips = $input['skip_sections'] ?? [];
        $assessment->load('sections');


        $expectedSections =
            collect(
                AssessmentSectionType::cases()
            )
                ->map(
                    fn (
                        AssessmentSectionType $section
                    ): string =>
                        $section->value
                )
                ->values();

        $actualSections =
            $assessment
                ->sections
                ->map(
                    fn ($section): string =>
                        $section
                            ->section
                            ->value
                )
                ->values();

        $missingSections =
            $expectedSections
                ->diff($actualSections)
                ->values();

        $unexpectedSections =
            $actualSections
                ->diff($expectedSections)
                ->values();

        $hasInvalidSectionStructure =
            $missingSections->isNotEmpty()
            || $unexpectedSections->isNotEmpty()
            || $actualSections->count()
                !== $expectedSections->count()
            || $actualSections
                ->unique()
                ->count()
                !== $actualSections->count();

        if ($hasInvalidSectionStructure) {
            return response()->json(
                [
                    'message' =>
                        'A avaliação está inconsistente: todas as seções obrigatórias precisam existir antes da conclusão.',

                    'missing_sections' =>
                        $missingSections->all(),

                    'unexpected_sections' =>
                        $unexpectedSections->all(),

                    'expected_section_count' =>
                        $expectedSections->count(),

                    'actual_section_count' =>
                        $actualSections->count(),
                ],
                422
            );
        }

        $skipped = [];
        foreach ($requestedSkips as $key) {
            $section = $assessment->sections->first(fn ($item) => $item->section->value === $key);
            // Não descartar medições já existentes, nem permitir pular uma seção em preenchimento.
            $hasData = $key === AssessmentSectionType::Vo2Max->value
                ? $assessment->vo2Max()->exists() : $assessment->neuromotorTests()->exists();
            if ($section?->status !== AssessmentSectionStatus::NotStarted || $hasData) {
                return response()->json(['message' => 'Só é possível marcar como não realizado um teste que não foi iniciado e não possui registros.'], 422);
            }
            $skipped[] = $key;
        }
        $incompleteSections =
            $assessment
                ->sections
                ->filter(
                    fn ($section): bool =>
                        $section->status !==
                        AssessmentSectionStatus::Completed
                        && ! in_array($section->section->value, $skipped, true)
                )
                ->map(
                    fn ($section): array => [
                        'key' =>
                            $section
                                ->section
                                ->value,

                        'label' =>
                            $section
                                ->section
                                ->label(),

                        'status' =>
                            $section
                                ->status
                                ->value,

                        'status_label' =>
                            $section
                                ->status
                                ->label(),
                    ]
                )
                ->values();

        if (
            $incompleteSections
                ->isNotEmpty()
        ) {
            return response()->json([
                'message' =>
                    'Conclua todas as seções antes de finalizar a avaliação.',

                'pending_sections' =>
                    $incompleteSections,
            ], 422);
        }

        DB::transaction(
            function () use (
                $assessment,
                $request
            ): void {
                $assessment->update([
                    'status' =>
                        AssessmentStatus::Completed,

                    'completed_at' =>
                        now(),

                    'updated_by' =>
                        $request
                            ->user()
                            ->id,
                ]);
            }
        );

        $assessment->refresh();

        AuditLogger::record(
            $request,
            'assessment.complete',
            subject:
                $assessment,
            assessmentId:
                $assessment->id,
            studentId:
                $assessment
                    ->student_id,
            metadata: [
                'not_performed_sections' => $skipped,
                'completed_at' =>
                    $assessment
                        ->completed_at
                        ?->toISOString(),
            ]
        );

        return new AssessmentResource(
            $assessment
                ->fresh()
                ->load([
                    'student',
                    'evaluator',
                    'createdBy',
                    'updatedBy',
                    'sections',
                ])
        );
    }

}
