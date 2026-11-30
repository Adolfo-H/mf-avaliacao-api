<?php

namespace Tests\Unit;

use App\Support\AssessmentReportDetails;
use PHPUnit\Framework\TestCase;

final class AssessmentReportDetailsTest extends TestCase
{
    public function test_maps_recorded_values_without_inventing_clinical_results(): void
    {
        $d = AssessmentReportDetails::build(
            ['objectives' => ['muscle_strengthening', 'unexpected'], 'exercises_regularly' => false,
                'resting_heart_rate' => 68, 'systolic_blood_pressure' => 120, 'diastolic_blood_pressure' => 80,
                'medications' => 'DO_NOT_EXPORT', 'clinical_notes' => 'DO_NOT_EXPORT',
                'parq_external' => ['version' => '2025', 'completed_on' => '2026-11-20', 'document_reference' => 'PRIVATE_REF']],
            ['protocol' => 'pollock_7', 'skinfolds' => ['triceps' => 12, 'abdominal' => 0],
                'bioimpedance' => ['body_fat_percentage' => 19.4, 'notes' => 'DO_NOT_EXPORT']],
            ['circumferences' => ['waist' => 80, 'forearm' => ['right' => 26, 'left' => 24], 'calf' => ['right' => 35]], 'bone_diameters' => ['wrist' => 5.5]],
            ['protocol' => 'cooper_12_min', 'test' => ['distance_m' => 1900, 'time_seconds' => 720, 'observations' => 'DO_NOT_EXPORT']],
            ['flexibility' => ['protocol' => 'wells_dillon', 'result' => 0, 'unit' => 'cm'],
                'resistance' => ['push_ups' => ['repetitions' => 0]]],
            ['anterior' => ['hip_asymmetry' => 'left_elevated', 'shoulder_asymmetry' => 'none'], 'observations' => 'DO_NOT_EXPORT'],
        );
        $this->assertSame('Pollock – 7 dobras', $d['protocol']);
        $this->assertContains(['label' => 'Objetivos registrados', 'value' => 'Fortalecimento muscular'], $d['context']);
        $this->assertContains(['label' => 'Prática regular de exercício', 'value' => 'Não'], $d['context']);
        $this->assertContains(['label' => 'Pressão arterial', 'value' => '120 / 80 mmHg'], $d['context']);
        $this->assertContains(['label' => 'Abdominal', 'value' => '0,00 mm'], $d['folds']);
        $this->assertContains(['label' => 'Gordura corporal', 'value' => '19,40 %'], $d['bio']);
        $this->assertSame('2,00', $d['bilateral'][0]['difference']);
        $this->assertNull($d['bilateral'][6]['difference']);
        $this->assertContains(['label' => 'Punho', 'value' => '5,50 cm'], $d['bones']);
        $this->assertContains(['label' => 'Distância', 'value' => '1.900,00 m'], $d['aerobic']);
        $this->assertContains(['label' => 'Resultado informado', 'value' => '0,00 cm'], $d['flex']);
        $this->assertContains(['label' => 'Repetições', 'value' => '0'], $d['resistance'][1]['rows']);
        $this->assertContains(['label' => 'Assimetria da pelve', 'value' => 'Elevação da pelve esquerda'], $d['postural']);
        $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('DO_NOT_EXPORT', $json);
        $this->assertStringNotContainsString('PRIVATE_REF', $json);
        $this->assertStringNotContainsString('unexpected', $json);
    }

    public function test_missing_fields_remain_missing_and_deltas_are_arithmetic(): void
    {
        $d = AssessmentReportDetails::build([], [], [], [], [], ['lateral' => ['alterations' => []]]);
        $this->assertSame([], $d['context']);
        $this->assertNull($d['protocol']);
        $this->assertSame([], $d['postural']);
        $this->assertNull($d['central'][0]['value']);
        $this->assertNull($d['bilateral'][0]['difference']);
        $this->assertNull(AssessmentReportDetails::delta(null, 50));
        $this->assertSame('-1,50 kg', AssessmentReportDetails::delta(70.5, 72, 2, 'kg'));
        $this->assertSame('+1,50 kg', AssessmentReportDetails::delta(72, 70.5, 2, 'kg'));
        $this->assertSame('0,00', AssessmentReportDetails::delta(0, 0));
    }
}
