<?php

namespace App\Support;

/**
 * Dados explicitamente permitidos para o relatório compartilhável.
 * Não lê banco, não calcula classificações e não exporta campos clínicos livres.
 */
final class AssessmentReportDetails
{
    private const OBJECTIVES = [
        'muscle_mass' => 'Ganho de massa muscular', 'aerobic_capacity' => 'Capacidade aeróbia',
        'health_quality_of_life' => 'Saúde e qualidade de vida', 'muscle_strengthening' => 'Fortalecimento muscular',
        'general_conditioning' => 'Condicionamento geral', 'weight_loss' => 'Redução de peso', 'other' => 'Outro objetivo registrado',
    ];
    private const BODY_PROTOCOLS = ['pollock_7' => 'Pollock – 7 dobras', 'pollock_3' => 'Pollock – 3 dobras', 'guedes_3' => 'Guedes – 3 dobras', 'bioimpedance' => 'Bioimpedância', 'weltman' => 'Weltman'];
    private const AEROBIC_PROTOCOLS = ['cooper_12_min' => 'Cooper – 12 minutos', 'run_2400m' => 'Corrida de 2.400 m', 'walk_1_mile' => 'Caminhada de 1 milha'];
    private const FLEX_PROTOCOLS = ['wells_dillon' => 'Wells e Dillon', 'flexitest' => 'Flexiteste'];
    private const LATERAL = [
        'hip_anteversion' => 'Anteversão de quadril', 'hip_retroversion' => 'Retroversão de quadril',
        'internal_shoulder_rotation' => 'Rotação interna dos ombros', 'cervical_straightening' => 'Retificação cervical',
        'lumbar_straightening' => 'Retificação lombar', 'abdominal_protrusion' => 'Protusão abdominal',
        'cervical_hyperlordosis' => 'Hiperlordose cervical', 'lumbar_hyperlordosis' => 'Hiperlordose lombar',
        'thoracic_hyperkyphosis' => 'Hipercifose torácica', 'flat_foot' => 'Pé plano', 'high_arch_foot' => 'Pé cavo',
        'calcaneus_foot' => 'Pé calcâneo', 'equinus_foot' => 'Pé equino', 'flexed_knee' => 'Genu flexo', 'recurvatum_knee' => 'Genu recurvado',
    ];
    private const POSTERIOR = [
        'cervical_scoliosis' => 'Escoliose cervical', 'thoracic_scoliosis' => 'Escoliose torácica', 'lumbar_scoliosis' => 'Escoliose lombar',
        'scapular_protraction' => 'Protração escapular', 'scapular_retraction' => 'Retração escapular',
        'scapular_depression' => 'Depressão escapular', 'valgus_foot' => 'Pé valgo', 'varus_foot' => 'Pé varo', 'trapezius_shortening' => 'Encurtamento de trapézio',
    ];
    private const ANTERIOR = ['genu_valgum' => 'Genu valgo', 'genu_varum' => 'Genu varo', 'adducted_foot' => 'Pé aduto', 'abducted_foot' => 'Pé abduto'];
    private const SHOULDERS = ['none' => 'Nenhuma elevação', 'right_elevated' => 'Elevação do ombro direito', 'left_elevated' => 'Elevação do ombro esquerdo'];
    private const HIPS = ['none' => 'Nenhuma elevação', 'right_elevated' => 'Elevação da pelve direita', 'left_elevated' => 'Elevação da pelve esquerda'];
    private const CENTRAL = ['waist' => 'Cintura', 'hip' => 'Quadril', 'abdomen' => 'Abdômen', 'chest' => 'Tórax', 'shoulder' => 'Ombros', 'neck' => 'Pescoço'];
    private const BILATERAL = ['forearm' => 'Antebraço', 'relaxed_arm' => 'Braço relaxado', 'flexed_arm' => 'Braço flexionado', 'proximal_thigh' => 'Coxa proximal', 'medial_thigh' => 'Coxa medial', 'distal_thigh' => 'Coxa distal', 'calf' => 'Panturrilha'];
    private const SKINFOLDS = ['subscapular' => 'Subescapular', 'chest' => 'Peitoral', 'suprailiac' => 'Supra-ilíaca', 'thigh' => 'Coxa', 'triceps' => 'Tricipital', 'midaxillary' => 'Axilar média', 'abdominal' => 'Abdominal'];

    public static function build(array $anamnesis, array $composition, array $anthropometry, array $vo2, array $neuromotor, array $posture): array
    {
        $a = self::get($anamnesis, 'systolic_blood_pressure');
        $b = self::get($anamnesis, 'diastolic_blood_pressure');
        $pressure = self::numeric($a) !== null && self::numeric($b) !== null
            ? self::number($a, 0).' / '.self::number($b, 0).' mmHg' : null;
        $context = self::rows([
            ['Objetivos registrados', self::choices(self::get($anamnesis, 'objectives'), self::OBJECTIVES)],
            ['Prática regular de exercício', self::boolean(self::get($anamnesis, 'exercises_regularly'))],
            ['Frequência semanal', self::number(self::get($anamnesis, 'exercise_frequency_per_week'), 0, 'vezes/semana')],
            ['Duração habitual', self::number(self::get($anamnesis, 'exercise_duration_minutes'), 0, 'min')],
            ['Frequência cardíaca de repouso', self::number(self::get($anamnesis, 'resting_heart_rate'), 0, 'bpm')],
            ['Pressão arterial', $pressure],
            ['Pressão sistólica', $pressure === null ? self::number($a, 0, 'mmHg') : null],
            ['Pressão diastólica', $pressure === null ? self::number($b, 0, 'mmHg') : null],
            ['PAR-Q+ externo', self::externalParq($anamnesis)],
        ]);
        $protocol = self::choice(self::get($composition, 'protocol'), self::BODY_PROTOCOLS);
        $folds = self::measurements($composition, 'skinfolds', self::SKINFOLDS, 'mm');
        $weltman = self::measurements($composition, 'weltman', ['abdomen_upper_cm' => 'Abdômen superior', 'abdomen_umbilicus_cm' => 'Abdômen umbilical'], 'cm');
        $bio = self::rows([
            ['Fabricante', self::text(self::get($composition, 'bioimpedance.manufacturer'), 120)],
            ['Equipamento', self::text(self::get($composition, 'bioimpedance.model'), 120)],
            ['Versão do software', self::text(self::get($composition, 'bioimpedance.software_version'), 120)],
            ['Data da medição', self::date(self::get($composition, 'bioimpedance.measured_on'))],
            ['Peso informado pelo equipamento', self::number(self::get($composition, 'bioimpedance.reported_weight_kg'), 2, 'kg')],
            ['Gordura corporal', self::number(self::get($composition, 'bioimpedance.body_fat_percentage'), 2, '%')],
            ['Massa gorda', self::number(self::get($composition, 'bioimpedance.fat_mass_kg'), 2, 'kg')],
            ['Massa livre de gordura', self::number(self::get($composition, 'bioimpedance.fat_free_mass_kg'), 2, 'kg')],
            ['Massa muscular esquelética', self::number(self::get($composition, 'bioimpedance.skeletal_muscle_mass_kg'), 2, 'kg')],
            ['Água corporal total', self::number(self::get($composition, 'bioimpedance.total_body_water_percentage'), 2, '%')],
            ['Resistência', self::number(self::get($composition, 'bioimpedance.resistance_ohm'), 2, 'Ω')],
            ['Reatância', self::number(self::get($composition, 'bioimpedance.reactance_ohm'), 2, 'Ω')],
        ]);
        // Tabelas podem coexistir quando o protocolo mudou: são registros, não resultados inferidos do protocolo atual.
        $central = [];
        foreach (self::CENTRAL as $key => $label) {
            $central[] = ['label' => $label, 'value' => self::number(self::get($anthropometry, 'circumferences.'.$key))];
        }
        $bilateral = [];
        foreach (self::BILATERAL as $key => $label) {
            $right = self::numeric(self::get($anthropometry, 'circumferences.'.$key.'.right'));
            $left = self::numeric(self::get($anthropometry, 'circumferences.'.$key.'.left'));
            $bilateral[] = ['label' => $label, 'right' => self::number($right), 'left' => self::number($left), 'difference' => $right !== null && $left !== null ? self::number(abs($right - $left)) : null];
        }
        $bones = self::measurements($anthropometry, 'bone_diameters', ['wrist' => 'Punho', 'humerus' => 'Úmero', 'femur' => 'Fêmur'], 'cm');
        $aerobic = self::rows([
            ['Nível de atividade informado', self::choice(self::get($vo2, 'activity_level'), ['active' => 'Ativo', 'sedentary' => 'Sedentário'])],
            ['Protocolo do teste', self::choice(self::get($vo2, 'protocol'), self::AEROBIC_PROTOCOLS)],
            ['Data do teste', self::date(self::get($vo2, 'test.test_date'))],
            ['Distância', self::number(self::get($vo2, 'test.distance_m'), 2, 'm')],
            ['Tempo', self::number(self::get($vo2, 'test.time_seconds'), 0, 's')],
            ['Frequência cardíaca', self::number(self::get($vo2, 'test.heart_rate_bpm'), 0, 'bpm')],
            ['Peso utilizado no teste', self::number(self::get($vo2, 'test.weight_kg'), 2, 'kg')],
        ]);
        $flex = self::rows([
            ['Protocolo', self::choice(self::get($neuromotor, 'flexibility.protocol'), self::FLEX_PROTOCOLS)],
            ['Resultado informado', self::withUnit(self::get($neuromotor, 'flexibility.result'), self::get($neuromotor, 'flexibility.unit'))],
            ['Data do teste', self::date(self::get($neuromotor, 'flexibility.test_date'))],
        ]);
        $resistance = [];
        foreach (['abdominal_flexion' => 'Flexão abdominal', 'push_ups' => 'Flexão de braços'] as $key => $label) {
            $prefix = 'resistance.'.$key.'.';
            $resistance[] = ['title' => $label, 'rows' => self::rows([
                ['Protocolo informado', self::text(self::get($neuromotor, $prefix.'protocol'), 255)],
                ['Repetições', self::number(self::get($neuromotor, $prefix.'repetitions'), 0)],
                ['Tempo', self::number(self::get($neuromotor, $prefix.'time_seconds'), 0, 's')],
                ['Resultado informado', self::withUnit(self::get($neuromotor, $prefix.'result'), self::get($neuromotor, $prefix.'unit'))],
                ['Data do teste', self::date(self::get($neuromotor, $prefix.'test_date'))],
            ])];
        }
        $postural = self::rows([
            ['Vista lateral', self::choices(self::get($posture, 'lateral.alterations'), self::LATERAL)],
            ['Vista posterior', self::choices(self::get($posture, 'posterior.alterations'), self::POSTERIOR)],
            ['Vista anterior', self::choices(self::get($posture, 'anterior.alterations'), self::ANTERIOR)],
            ['Assimetria dos ombros', self::choice(self::get($posture, 'anterior.shoulder_asymmetry'), self::SHOULDERS)],
            ['Assimetria da pelve', self::choice(self::get($posture, 'anterior.hip_asymmetry'), self::HIPS)],
        ]);
        return compact('context', 'protocol', 'folds', 'weltman', 'bio', 'central', 'bilateral', 'bones', 'aerobic', 'flex', 'resistance', 'postural');
    }

    /** Differences are descriptive, not good/bad indicators. Both values must exist. */
    public static function delta(mixed $current, mixed $previous, int $digits = 2, string $unit = ''): ?string
    {
        $current = self::numeric($current);
        $previous = self::numeric($previous);
        if ($current === null || $previous === null) return null;
        $d = round($current - $previous, $digits);
        return ($d > 0 ? '+' : '').self::number($d, $digits, $unit);
    }

    private static function get(array $source, string $path): mixed
    {
        $value = $source;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) return null;
            $value = $value[$key];
        }
        return $value;
    }
    private static function numeric(mixed $v): ?float
    {
        if (!is_numeric($v)) return null;
        $n = (float) $v;
        return is_finite($n) ? $n : null;
    }
    private static function number(mixed $v, int $digits = 2, string $unit = ''): ?string
    {
        $n = self::numeric($v);
        return $n === null ? null : number_format($n, $digits, ',', '.').($unit !== '' ? ' '.$unit : '');
    }
    private static function text(mixed $v, int $max): ?string
    {
        if (!is_string($v) || trim($v) === '') return null;
        // PCRE truncates by Unicode code point without depending on an optional CLI extension.
        return preg_match('/^.{0,'.$max.'}/us', trim($v), $m) === 1 ? $m[0] : null;
    }
    private static function withUnit(mixed $v, mixed $unit): ?string
    {
        return self::number($v, 2, self::text($unit, 50) ?? '');
    }
    private static function choice(mixed $v, array $labels): ?string
    {
        return is_string($v) ? ($labels[$v] ?? null) : null;
    }
    private static function choices(mixed $v, array $labels): ?string
    {
        if (!is_array($v)) return null;
        // Empty selection is not proof that no alterations exist.
        $out = [];
        foreach ($v as $item) if (is_string($item) && isset($labels[$item])) $out[] = $labels[$item];
        return $out === [] ? null : implode('; ', array_unique($out));
    }
    private static function boolean(mixed $v): ?string
    {
        return match ($v) { true, 1, '1' => 'Sim', false, 0, '0' => 'Não', default => null };
    }
    private static function date(mixed $v): ?string
    {
        if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|T| )/', $v, $m)) return null;
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
        return $m[3].'/'.$m[2].'/'.$m[1];
    }
    private static function externalParq(array $a): ?string
    {
        $date = self::date(self::get($a, 'parq_external.completed_on'));
        $version = self::get($a, 'parq_external.version');
        $ref = self::get($a, 'parq_external.document_reference');
        return $date && is_string($version) && preg_match('/^20\d{2}$/D', $version) && is_string($ref) && trim($ref) !== ''
            ? 'Referência registrada em '.$date.' (versão '.$version.'); não equivale a liberação clínica.' : null;
    }
    private static function rows(array $items): array
    {
        $out = [];
        foreach ($items as [$label, $value]) {
            if ($value !== null) $out[] = ['label' => $label, 'value' => $value];
        }
        return $out;
    }
    private static function measurements(array $source, string $prefix, array $labels, string $unit): array
    {
        $out = [];
        foreach ($labels as $key => $label) {
            $v = self::number(self::get($source, $prefix.'.'.$key), 2, $unit);
            if ($v !== null) $out[] = ['label' => $label, 'value' => $v];
        }
        return $out;
    }
}
