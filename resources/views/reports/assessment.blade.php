<!DOCTYPE html>
<html lang="pt-BR" translate="no">
<head>
<meta charset="UTF-8">
<title>MF | Relatório de avaliação física</title>
<style>
@page { margin: 34pt 36pt 44pt; }
* { box-sizing: border-box; }
body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color:#25334b; font-size:9.4pt; line-height:1.3; }
.brand { background:#343d5a; color:white; padding:17pt 18pt 14pt; border-bottom:4pt solid #a6e336; }
.brand-name { font-size:11pt; font-weight:bold; letter-spacing:.9pt; color:#c3ed73; }
.h1 { font-weight:bold; font-size:21pt; margin-top:5pt; line-height:1.2; }
.meta { font-size:8pt; color:#d9deeb; margin-top:7pt; }
.kicker { font-size:8pt; letter-spacing:1pt; color:#526044; font-weight:bold; }
.identity { margin:12pt 0 13pt; }
table { border-collapse:collapse; width:100%; table-layout:fixed; }
.identity td { width:50%; padding:7pt 9pt; background:#f1f4f8; border:2pt solid white; vertical-align:top; }
.label { color:#526279; font-size:8pt; }
.identity-value { font-weight:bold; font-size:10pt; margin-top:2pt; overflow-wrap:break-word; word-wrap:break-word; }
.metric { border:2pt solid white; background:#eef5e5; width:25%; padding:10pt 8pt; vertical-align:top; }
.metric-value { font-size:17pt; font-weight:bold; line-height:1.3; color:#303e56; }
.unit { font-size:8pt; color:#526279; min-height:10pt; }
h2 { font-size:13pt; font-weight:bold; color:#303e56; margin:12pt 0 5pt; padding-bottom:4pt; border-bottom:1pt solid #d8e2d4; page-break-after:avoid; }
.section-number { color:#5b7c26; font-size:9pt; margin-right:5pt; }
h3 { font-size:10pt; color:#303e56; margin:7pt 0 3pt; page-break-after:avoid; }
.subtle { color:#526279; font-size:8pt; margin:3pt 0 7pt; }
.grid { margin:0 0 5pt; }
.grid thead { display:table-header-group; }
.grid th { text-align:left; background:#e9edf3; color:#34425d; font-weight:bold; font-size:8.5pt; padding:3pt 7pt; }
.grid td { padding:3pt 7pt; border-bottom:.5pt solid #e0e5ed; vertical-align:top; overflow-wrap:break-word; word-wrap:break-word; }
.grid tr { page-break-inside:avoid; }
.grid tbody tr:nth-child(even) td { background:#f7f9fb; }
.grid .num { text-align:right; font-variant-numeric:tabular-nums; }
.empty { font-size:8.5pt; color:#5d697d; padding:6pt 8pt; background:#f3f5f8; margin:0 0 5pt; }
.notice { background:#f0f5e9; border-left:3pt solid #88ae4c; padding:8pt 10pt; font-size:8.3pt; margin-top:10pt; page-break-inside:avoid; }
.footer-note { font-size:7.7pt; color:#526279; margin-top:10pt; padding-top:7pt; border-top:1pt solid #e0e5ed; }
.small { font-size:8pt; }
.keep { page-break-inside:avoid; }
</style>
</head>
<body>
<?php
// A view usa somente os dados selecionados pelo controller. Escape também de valores livres.
$e = static fn ($v): string => htmlspecialchars((string) ($v ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$renderRows = static function (array $rows) use ($e): void {
    if ($rows === []) { echo '<div class="empty">Nenhum dado deste grupo disponível para o relatório.</div>'; return; }
    echo '<table class="grid"><thead><tr><th style="width:48%">Indicador</th><th>Registro</th></tr></thead><tbody>';
    foreach ($rows as $row) echo '<tr><td>'.$e($row['label']).'</td><td>'.$e($row['value']).'</td></tr>';
    echo '</tbody></table>';
};
$renderPairedRows = static function (array $rows, string $label = 'Indicador', string $value = 'Registro') use ($e, $renderRows): void {
    if ($rows === []) { $renderRows($rows); return; }
    echo '<table class="grid"><thead><tr><th style="width:29%">'.$e($label).'</th><th style="width:21%">'.$e($value).'</th><th style="width:29%">'.$e($label).'</th><th>'.$e($value).'</th></tr></thead><tbody>';
    foreach (array_chunk($rows, 2) as $pair) {
        echo '<tr>';
        foreach ($pair as $row) echo '<td>'.$e($row['label']).'</td><td>'.$e($row['value']).'</td>';
        if (count($pair) < 2) echo '<td></td><td></td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
};
?>
<div class="brand">
    <div class="brand-name">MF SAÚDE &amp; MOVIMENTO</div>
    <div class="h1">Relatório de avaliação física</div>
    <div class="meta"><?= $e(($previewOnly ?? false) ? 'MODELO DEMONSTRATIVO · DADOS FICTÍCIOS' : 'Acompanhamento individual · Documento confidencial') ?> · Versão 2.0 · <?= $e($generatedAt) ?></div>
</div>
<table class="identity">
<tr><td><div class="label">Aluno(a)</div><div class="identity-value"><?= $e($student->name) ?></div></td><td><div class="label">Data da avaliação</div><div class="identity-value"><?= $e($assessment->evaluation_date?->format('d/m/Y')) ?></div></td></tr>
<tr><td><div class="label">Profissional responsável</div><div class="identity-value"><?= $e($assessment->evaluator?->name ?? 'Não informado') ?></div><?php if (!empty($professionalRegistration)): ?><div class="label">Registro profissional: <?= $e($professionalRegistration) ?></div><?php endif; ?></td><td><div class="label">Idade na avaliação</div><div class="identity-value"><?= $age === null ? 'Não informada' : $e($age).' anos' ?></div></td></tr>
</table>
<div class="kicker">INDICADORES PRINCIPAIS</div>
<table style="margin-top:5pt"><tr><?php foreach ($summary as $item): ?><td class="metric"><div class="label"><?= $e($item['label']) ?></div><div class="metric-value"><?= $e($item['value']) ?></div><div class="unit"><?= $e($item['unit']) ?></div></td><?php endforeach; ?></tr></table>
<div class="subtle">Valores registrados. IMC e RCQ são apresentados numericamente, sem classificação clínica.</div>
<h2><span class="section-number">01</span> Objetivos e anamnese resumida</h2>
<?php $renderRows($details['context']); ?>
<div class="subtle">Histórico de saúde, medicamentos, respostas individuais ao PAR-Q e anotações clínicas privadas não integram a versão compartilhável.</div>
<h2><span class="section-number">02</span> Composição corporal</h2>
<table class="grid"><tbody><tr><td style="width:48%">Protocolo selecionado</td><td><?= $e($details['protocol']) ?></td></tr></tbody></table>
<?php if ($details['folds'] !== []): ?><h3>Dobras cutâneas registradas</h3><?php $renderPairedRows($details['folds']); endif; ?>
<?php if ($details['weltman'] !== []): ?><h3>Medidas registradas para Weltman</h3><?php $renderPairedRows($details['weltman']); endif; ?>
<?php if ($details['bio'] !== []): ?><h3>Bioimpedância — valores transcritos do equipamento</h3><?php $renderRows($details['bio']); ?><div class="subtle">Transcrição de dados do equipamento, sem novos cálculos ou interpretação pelo sistema.</div><?php endif; ?>
<?php if ($details['folds'] === [] && $details['weltman'] === [] && $details['bio'] === []): ?><div class="empty">Sem medidas adicionais de composição corporal disponíveis.</div><?php endif; ?>
<div class="subtle">Medidas adicionais podem ter sido registradas em protocolos diferentes; confirme o contexto com o profissional.</div>
<h2><span class="section-number">03</span> Perímetros e diâmetros ósseos</h2>
<h3>Medidas centrais (cm)</h3>
<table class="grid"><thead><tr><th>Medida</th><th class="num" style="width:23%">Valor</th><th>Medida</th><th class="num" style="width:23%">Valor</th></tr></thead><tbody>
<?php foreach (array_chunk($details['central'], 2) as $pair): ?><tr><?php foreach ($pair as $row): ?><td><?= $e($row['label']) ?></td><td class="num"><?= $e($row['value']) ?></td><?php endforeach; ?><?php if (count($pair) < 2): ?><td></td><td></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table>
<h3>Medidas bilaterais (cm)</h3>
<table class="grid"><thead><tr><th style="width:43%">Medida</th><th class="num">Direita</th><th class="num">Esquerda</th><th class="num">Dif. absoluta</th></tr></thead><tbody>
<?php foreach ($details['bilateral'] as $row): ?><tr><td><?= $e($row['label']) ?></td><td class="num"><?= $e($row['right']) ?></td><td class="num"><?= $e($row['left']) ?></td><td class="num"><?= $e($row['difference']) ?></td></tr><?php endforeach; ?>
</tbody></table>
<div class="subtle">Diferença absoluta = |direita − esquerda|. É uma comparação aritmética, não uma classificação de assimetria.</div>
<h3>Diâmetros ósseos</h3><?php $renderPairedRows($details['bones']); ?>
<h2><span class="section-number">04</span> Capacidade aeróbia / VO₂Max</h2>
<?php $renderRows($details['aerobic']); ?>
<div class="subtle">Resultados de testes registrados. Estimativas de VO₂Max e classificações ainda não homologadas não são calculadas neste relatório.</div>
<h2><span class="section-number">05</span> Testes neuromotores</h2>
<h3>Flexibilidade</h3><?php $renderRows($details['flex']); ?>
<h3>Resistência muscular</h3>
<?php
$resistanceRows = [];
foreach ($details['resistance'] as $group) {
    foreach ($group['rows'] as $row) $resistanceRows[] = ['label' => $group['title'].' — '.$row['label'], 'value' => $row['value']];
}
$renderRows($resistanceRows);
?>
<h2><span class="section-number">06</span> Avaliação postural</h2>
<?php $renderRows($details['postural']); ?>
<div class="subtle">Achados selecionados pelo avaliador. Campo ausente ou seleção vazia não significa ausência de alteração; o relatório não emite laudo postural.</div>
<div class="keep"><h2><span class="section-number">07</span> Evolução e acompanhamento</h2>
<div class="subtle">Até seis avaliações concluídas, incluindo a avaliação selecionada e respeitando o perfil de acesso. Traço (—) indica valor não disponível.</div>
<table class="grid"><thead><tr><th style="width:25%">Data</th><th class="num">Peso (kg)</th><th class="num">IMC</th><th class="num">Cintura (cm)</th><th class="num">Quadril (cm)</th></tr></thead><tbody>
<?php foreach ($historyRows as $row): ?><tr><td><?= $e($row['date']) ?></td><td class="num"><?= $e($row['weight']) ?></td><td class="num"><?= $e($row['bmi']) ?></td><td class="num"><?= $e($row['waist']) ?></td><td class="num"><?= $e($row['hip']) ?></td></tr><?php endforeach; ?>
<?php if ($historyRows === []): ?><tr><td colspan="5">Nenhum registro concluído disponível.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($comparisonRows !== []): ?><h3>Diferença em relação à avaliação anterior disponível</h3><?php $renderPairedRows($comparisonRows); ?><div class="subtle">Valor atual menos valor anterior. Aumentos e reduções não representam, por si só, melhora ou piora.</div><?php else: ?><div class="empty">Não há duas avaliações com medidas comparáveis disponíveis para calcular a evolução.</div><?php endif; ?>
<div class="keep"><h2>Registro das seções</h2>
<?php $renderPairedRows(array_map(static fn ($row) => ['label' => $row['label'], 'value' => $row['status']], $sections), 'Seção', 'Status'); ?></div>
<div class="notice"><strong>Orientação de leitura.</strong> Valores registrados, sem diagnóstico, prescrição ou classificação clínica. Sem resultados experimentais, fotografias ou anotações clínicas privadas. Documento confidencial, sem assinatura digital.</div>
</body></html>
