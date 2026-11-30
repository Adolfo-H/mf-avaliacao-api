<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssessmentSectionType;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Student;
use App\Support\AssessmentReportDetails;
use App\Support\AuditLogger;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Relatório de acompanhamento v2: registros selecionados, medidas e evolução.
 * Sem classificações experimentais, fotografias, respostas clínicas livres ou
 * armazenamento do PDF no servidor. Mantém as autorizações da versão 1.
 */
final class AssessmentReportPdfController extends Controller
{
    public function show(Request $request, Student $student, Assessment $assessment): Response
    {
        $user = $request->user();
        if (! $user || (! $user->isAdmin() && ! $user->isEvaluator())) {
            abort(403, 'Acesso a relatórios clínicos não autorizado.');
        }
        // A rota também é protegida por EnsureAssessmentAccess.
        if ($assessment->student_id !== $student->id) {
            abort(404, 'Avaliação não encontrada para este aluno.');
        }
        if ($user->isEvaluator() && $assessment->evaluator_id !== $user->id) {
            abort(403, 'Você não pode acessar a avaliação de outro profissional.');
        }
        if (! $assessment->isCompleted()) {
            abort(422, 'Somente avaliações concluídas geram relatórios.');
        }

        $assessment->load([
            'evaluator:id,name', 'evaluator.evaluatorProfile:id,user_id,professional_registration',
            'anamnesis', 'bodyComposition', 'anthropometry', 'vo2Max',
            'neuromotorTests', 'posturalAssessment', 'sections',
        ]);
        $composition = $assessment->bodyComposition?->payload ?? [];
        $compositionResults = $assessment->bodyComposition?->results ?? [];
        $perimeters = $assessment->anthropometry?->payload ?? [];
        $perimeterResults = $assessment->anthropometry?->results ?? [];

        $summary = [
            ['label' => 'Peso', 'value' => $this->number(data_get($composition, 'weight_kg')), 'unit' => 'kg'],
            ['label' => 'Altura', 'value' => $this->number(data_get($composition, 'height_m')), 'unit' => 'm'],
            ['label' => 'IMC', 'value' => $this->number(data_get($compositionResults, 'bmi.value')), 'unit' => 'kg/m²'],
            ['label' => 'RCQ', 'value' => $this->number(data_get($perimeterResults, 'waist_to_hip_ratio.value'), 4), 'unit' => ''],
        ];
        $details = AssessmentReportDetails::build(
            $assessment->anamnesis?->payload ?? [],
            $composition,
            $perimeters,
            $assessment->vo2Max?->payload ?? [],
            $assessment->neuromotorTests?->payload ?? [],
            $assessment->posturalAssessment?->payload ?? [],
        );

        $sections = [];
        foreach (AssessmentSectionType::cases() as $type) {
            $item = $assessment->sections->first(fn ($section): bool => $section->section === $type);
            $sections[] = ['label' => $type->label(), 'status' => $item?->status?->label() ?? 'Não informada'];
        }

        // Nunca incluir avaliações posteriores à selecionada, inclusive no mesmo dia.
        // Mantém o escopo do avaliador e o limite de seis avaliações concluídas.
        $date = $assessment->evaluation_date->toDateString();
        $history = Assessment::query()
            ->without('sections')
            ->where('student_id', $student->id)
            ->where('status', 'completed')
            ->where(function ($query) use ($date, $assessment) {
                $query->whereDate('evaluation_date', '<', $date)
                    ->orWhere(function ($sameDay) use ($date, $assessment) {
                        $sameDay->whereDate('evaluation_date', '=', $date)->where('id', '<=', $assessment->id);
                    });
            })
            ->when($user->isEvaluator(), fn ($query) => $query->where('evaluator_id', $user->id))
            ->with(['bodyComposition', 'anthropometry'])
            ->orderByDesc('evaluation_date')->orderByDesc('id')->limit(6)->get()->reverse()->values();

        $historyRows = $history->map(fn (Assessment $item): array => [
            'date' => $item->evaluation_date?->format('d/m/Y') ?? '—',
            'weight' => $this->number(data_get($item->bodyComposition?->payload ?? [], 'weight_kg')),
            'bmi' => $this->number(data_get($item->bodyComposition?->results ?? [], 'bmi.value')),
            'waist' => $this->number(data_get($item->anthropometry?->payload ?? [], 'circumferences.waist')),
            'hip' => $this->number(data_get($item->anthropometry?->payload ?? [], 'circumferences.hip')),
        ])->all();

        $comparisonRows = [];
        if ($history->count() >= 2 && $history->last()->id === $assessment->id) {
            $previous = $history->get($history->count() - 2);
            $previousComposition = $previous->bodyComposition?->payload ?? [];
            $previousResults = $previous->bodyComposition?->results ?? [];
            $previousPerimeters = $previous->anthropometry?->payload ?? [];
            $previousPerimeterResults = $previous->anthropometry?->results ?? [];
            foreach ([
                ['Peso', data_get($composition, 'weight_kg'), data_get($previousComposition, 'weight_kg'), 2, 'kg'],
                ['IMC', data_get($compositionResults, 'bmi.value'), data_get($previousResults, 'bmi.value'), 2, 'kg/m²'],
                ['Cintura', data_get($perimeters, 'circumferences.waist'), data_get($previousPerimeters, 'circumferences.waist'), 2, 'cm'],
                ['Quadril', data_get($perimeters, 'circumferences.hip'), data_get($previousPerimeters, 'circumferences.hip'), 2, 'cm'],
                ['RCQ', data_get($perimeterResults, 'waist_to_hip_ratio.value'), data_get($previousPerimeterResults, 'waist_to_hip_ratio.value'), 4, ''],
            ] as [$label, $current, $old, $digits, $unit]) {
                $value = AssessmentReportDetails::delta($current, $old, $digits, $unit);
                if ($value !== null) $comparisonRows[] = ['label' => $label, 'value' => $value];
            }
        }

        $html = view('reports.assessment', [
            'student' => $student,
            'assessment' => $assessment,
            'generatedAt' => now('America/Sao_Paulo')->format('d/m/Y H:i'),
            'age' => $student->ageAt($assessment->evaluation_date),
            'professionalRegistration' => $assessment->evaluator?->evaluatorProfile?->professional_registration,
            'summary' => $summary,
            'details' => $details,
            'sections' => $sections,
            'historyRows' => $historyRows,
            'comparisonRows' => $comparisonRows,
        ])->render();

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        if ($font) {
            $canvas = $dompdf->getCanvas();
            $canvas->page_text(36, $canvas->get_height() - 27, 'MF Saúde & Movimento  •  Confidencial  •  Página {PAGE_NUM} / {PAGE_COUNT}', $font, 7.5, [0.33, 0.39, 0.48]);
        }
        $binary = $dompdf->output();

        AuditLogger::record(
            $request,
            'assessment.report_pdf.download',
            subject: $assessment,
            assessmentId: $assessment->id,
            studentId: $student->id,
            metadata: ['report_version' => '2.0', 'photos_included' => false]
        );
        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="mf-avaliacao-'.$assessment->uuid.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function number(mixed $value, int $digits = 2): string
    {
        if (!is_numeric($value) || !is_finite((float) $value)) return '—';
        return number_format((float) $value, $digits, ',', '.');
    }
}
