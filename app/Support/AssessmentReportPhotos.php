<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\AssessmentProgressPhoto;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Exportação explícita de fotos de evolução. Nunca resolve URLs externas, nunca
 * retorna caminhos do B2 e nunca imprime a fotografia ou a exceção nos logs.
 * O consentimento de armazenamento, isoladamente, NÃO autoriza a exportação.
 */
final class AssessmentReportPhotos
{
    private const POSITIONS = [
        'front' => 'Frontal',
        'back_flexed' => 'Costas (contração)',
        'front_flexed' => 'Frontal (contração)',
        'side' => 'Lateral',
    ];
    private const MAX_SOURCE_BYTES = 5 * 1024 * 1024;
    private const MAX_PIXELS = 8_000_000;
    private const MAX_SIDE = 900;

    public static function omitted(): array
    {
        return ['requested' => false, 'count' => 0, 'rows' => [], 'current_date' => null, 'previous_date' => null, 'notice' => ''];
    }

    public function build(Assessment $current, ?Assessment $previous, User $actor): array
    {
        $result = self::omitted();
        $result['requested'] = true;
        $result['current_date'] = $current->evaluation_date?->format('d/m/Y');
        // Defesa adicional: somente avaliações concluídas do próprio escopo clínico.
        abort_unless($this->canRead($current, $actor), 403, 'Acesso a fotografias não autorizado.');
        $current->load('photoConsent');
        if (!$this->canExport($current)) {
            $result['notice'] = 'Fotografias não incluídas: falta autorização vigente de armazenamento e uso externo para esta avaliação.';
            return $result;
        }
        $current->load('progressPhotos');
        $currentPhotos = $current->progressPhotos->keyBy('position');
        $previousPhotos = collect();
        $notice = 'Registro fotográfico da avaliação selecionada. Na primeira avaliação não há comparação anterior.';
        if ($previous !== null) {
            // A mesma avaliação anterior usada nas diferenças numéricas, nunca uma futura.
            $earlier = $previous->evaluation_date->toDateString() < $current->evaluation_date->toDateString()
                || ($previous->evaluation_date->toDateString() === $current->evaluation_date->toDateString() && $previous->id < $current->id);
            abort_unless($earlier && $previous->student_id === $current->student_id && $this->canRead($previous, $actor), 403, 'Comparação fotográfica não autorizada.');
            $previous->load('photoConsent');
            if ($this->canExport($previous)) {
                $previous->load('progressPhotos');
                $previousPhotos = $previous->progressPhotos->keyBy('position');
                if ($previousPhotos->isNotEmpty()) {
                    $result['previous_date'] = $previous->evaluation_date->format('d/m/Y');
                    $notice = 'Comparação da mesma posição entre avaliações. Diferenças de luz, distância e postura podem afetar a aparência; não constituem diagnóstico.';
                } else {
                    $notice = 'A avaliação anterior não possui fotos de evolução registradas; são exibidas apenas as fotos atuais.';
                }
            } else {
                $notice = 'As fotos da avaliação anterior não foram incluídas por falta de autorização vigente; são exibidas apenas as fotos atuais autorizadas.';
            }
        }
        foreach (self::POSITIONS as $position => $label) {
            $old = $result['previous_date'] !== null && $previous !== null
                ? $this->picture($previous, $previousPhotos->get($position), $position) : null;
            $new = $this->picture($current, $currentPhotos->get($position), $position);
            // Só inclui uma posição quando existe algum registro; não cria fotos fictícias.
            if ($new === null && $old === null) continue;
            $result['rows'][] = ['position' => $position, 'label' => $label, 'previous' => $old, 'current' => $new];
            foreach ([$old, $new] as $item) {
                if (($item['src'] ?? null) !== null) $result['count']++;
            }
        }
        // Reconsulta as autorizações depois de ler o armazenamento e antes de gerar o PDF.
        // Se houver revogação durante a leitura, não exporta as imagens correspondentes.
        $current->load('photoConsent');
        if (!$this->canExport($current)) {
            $result['rows'] = [];
            $result['count'] = 0;
            $result['previous_date'] = null;
            $result['notice'] = 'Fotografias não incluídas: a autorização desta avaliação não está mais vigente.';
            return $result;
        }
        if ($result['previous_date'] !== null && $previous !== null) {
            $previous->load('photoConsent');
            if (!$this->canExport($previous)) {
                $result['previous_date'] = null;
                $result['count'] = 0;
                foreach ($result['rows'] as &$row) {
                    $row['previous'] = null;
                    if (($row['current']['src'] ?? null) !== null) $result['count']++;
                }
                unset($row);
                $result['rows'] = array_values(array_filter($result['rows'], fn (array $row): bool => $row['current'] !== null));
                $notice = 'A autorização anterior não está mais vigente; somente as fotos atuais foram incluídas.';
            }
        }
        $result['notice'] = $result['count'] > 0
            ? $notice : 'Nenhuma fotografia autorizada e disponível foi encontrada para inclusão no relatório.';
        return $result;
    }

    private function canRead(Assessment $assessment, User $actor): bool
    {
        return $actor->active && $assessment->isCompleted()
            && ($actor->isAdmin() || ($actor->isEvaluator() && $assessment->evaluator_id === $actor->id));
    }

    private function canExport(Assessment $assessment): bool
    {
        $consent = $assessment->photoConsent;
        return $consent !== null && $consent->isActive() && $consent->external_use_allowed
            && $consent->consent_date !== null
            && $consent->consent_date->toDateString() <= now('America/Sao_Paulo')->toDateString();
    }

    /** Null = foto não registrada; objeto com src nulo = registro indisponível. */
    private function picture(Assessment $assessment, ?AssessmentProgressPhoto $photo, string $position): ?array
    {
        if ($photo === null) return null;
        $unavailable = ['src' => null, 'width' => 0, 'height' => 0];
        // O caminho deve pertencer à própria avaliação e à posição esperada.
        $prefix = 'assessments/'.$assessment->uuid.'/progress/'.$position.'/';
        $path = (string) $photo->photo_path;
        if ($photo->assessment_id !== $assessment->id || !str_starts_with($path, $prefix)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.jpg$/iD', substr($path, strlen($prefix)))) {
            return $unavailable;
        }
        $stream = null;
        try {
            // Leitura pelo disco privado já configurado na aplicação. Máximo de 5 MiB.
            $stream = Storage::disk((string) config('student-photos.disk', 'student_photos_local'))->readStream($path);
            if (!is_resource($stream)) return $unavailable;
            $binary = stream_get_contents($stream, self::MAX_SOURCE_BYTES + 1);
            if (!is_string($binary) || $binary === '' || strlen($binary) > self::MAX_SOURCE_BYTES) return $unavailable;
            return self::normalizeJpeg($binary) ?? $unavailable;
        } catch (Throwable) {
            // Falha localizada: o PDF de medidas continua disponível. Sem detalhes privados.
            return $unavailable;
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }

    /** Redimensiona sem corte ou deformação, com limite de memória, remove metadados. */
    public static function normalizeJpeg(string $binary): ?array
    {
        if ($binary === '' || strlen($binary) > self::MAX_SOURCE_BYTES || !function_exists('imagecreatefromstring')) return null;
        $info = @getimagesizefromstring($binary);
        if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_JPEG) return null;
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > 8192 || $height > 8192 || $width * $height > self::MAX_PIXELS) return null;
        $source = null;
        $target = null;
        $bufferLevel = ob_get_level();
        try {
            $source = @imagecreatefromstring($binary);
            if ($source === false) return null;
            // Preservar a orientação de JPEGs antigos com EXIF, se houver suporte.
            if (function_exists('exif_read_data')) {
                $data = @exif_read_data('data://image/jpeg;base64,'.base64_encode($binary), 'IFD0');
                $orientation = (int) ($data['Orientation'] ?? 1);
                if (in_array($orientation, [2, 4, 5, 7], true)) {
                    imageflip($source, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
                }
                $rotation = match ($orientation) {3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0};
                if ($rotation !== 0) {
                    $rotated = imagerotate($source, $rotation, 0xffffff);
                    if ($rotated === false) return null;
                    imagedestroy($source);
                    $source = $rotated;
                }
            }
            $width = imagesx($source); $height = imagesy($source);
            $factor = min(1, self::MAX_SIDE / max($width, $height));
            $w = max(1, (int) round($width * $factor));
            $h = max(1, (int) round($height * $factor));
            $target = imagecreatetruecolor($w, $h);
            if ($target === false || !imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height)) return null;
            ob_start();
            $ok = imagejpeg($target, null, 82);
            $jpeg = ob_get_clean();
            if (!$ok || !is_string($jpeg) || $jpeg === '') return null;
            $scale = min(220 / $w, 235 / $h);
            return ['src' => 'data:image/jpeg;base64,'.base64_encode($jpeg), 'width' => round($w*$scale, 2), 'height' => round($h*$scale, 2)];
        } catch (Throwable) {
            return null;
        } finally {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
            if ($source instanceof \GdImage) imagedestroy($source);
            if ($target instanceof \GdImage) imagedestroy($target);
        }
    }
}
